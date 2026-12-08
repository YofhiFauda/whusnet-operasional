<?php

namespace Tests\Feature\Network;

use App\Enums\CableStatus;
use App\Enums\ScopeType;
use App\Models\City;
use App\Models\District;
use App\Models\FopTask;
use App\Models\InfrastructureCable;
use App\Models\NetworkNode;
use App\Models\NetworkNodeType;
use App\Models\Pop;
use App\Models\Role;
use App\Models\User;
use App\Models\Village;
use App\Services\InfrastructureCableService;
use Database\Seeders\ActionSeeder;
use Database\Seeders\FeatureSeeder;
use Database\Seeders\NetworkNodeTypeSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Ruas kabel (ADHOC-326): kabel lapangan kini punya identitas sendiri —
 * "dari A ke B pakai kabel X". Dulu kabel cuma meter roll yang menempel ke
 * satu node; ujung diisi ulang per laporan dan FOP tidak bisa menjadwalkan
 * perbaikan kabel tertentu.
 */
class RuasKabelAntarNodeTest extends TestCase
{
    use RefreshDatabase;

    private Pop $cabang;

    private Pop $mini;

    private NetworkNode $olt;

    private NetworkNode $pon;

    private NetworkNode $odpA;

    private NetworkNode $odpB;

    private User $fop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(FeatureSeeder::class);
        $this->seed(ActionSeeder::class);
        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);
        $this->seed(NetworkNodeTypeSeeder::class);
        $this->seed(RolePermissionSeeder::class);

        $this->cabang = Pop::factory()->create(['type' => 'cabang', 'name' => 'Cabang K1']);
        $this->mini = Pop::factory()->create(['type' => 'mini_pop', 'parent_id' => $this->cabang->id, 'name' => 'K1-M1']);
        $this->olt = NetworkNode::factory()->create([
            'node_type_id' => $this->typeId('olt_chassis'), 'anchor_pop_id' => $this->mini->id, 'code' => 'OLT-K', 'name' => 'OLT-K',
        ]);
        $this->pon = NetworkNode::factory()->pon(NetworkNode::factory()->slot($this->olt, 1)->create(), 1)->create();
        $this->odpA = $this->odp('ODP-KA', $this->pon);
        $this->odpB = $this->odp('ODP-KB', $this->pon);

        $role = Role::where('code', 'fop')->firstOrFail();
        $this->fop = User::factory()->create(['role_id' => $role->id]);
        $this->fop->roleScopes()->create(['role_id' => $role->id, 'scope_type' => ScopeType::ALL_POP]);
    }

    private function typeId(string $code): int
    {
        return (int) NetworkNodeType::where('code', $code)->value('id');
    }

    private function odp(string $code, NetworkNode $parent): NetworkNode
    {
        return NetworkNode::factory()->child($parent)->create(['node_type_id' => $this->typeId('odp'), 'code' => $code, 'name' => $code]);
    }

    private function service(): InfrastructureCableService
    {
        return app(InfrastructureCableService::class);
    }

    private function cable(string $code = 'DC-8C-KA-KB', ?NetworkNode $a = null, ?NetworkNode $b = null): InfrastructureCable
    {
        return $this->service()->create([
            'pop_id' => $this->cabang->id, 'code' => $code,
            'end_a_node_id' => ($a ?? $this->odpA)->id, 'end_b_node_id' => ($b ?? $this->odpB)->id,
            'design_length_m' => 250,
        ], $this->fop);
    }

    #[Test]
    public function kabel_baru_tercatat_rencana_dari_a_ke_b(): void
    {
        $cable = $this->cable();

        $this->assertSame(CableStatus::RENCANA, $cable->status);
        $this->assertSame('ODP-KA → ODP-KB', $cable->load('endA', 'endB')->routeLabel());
        $this->assertDatabaseHas('audit_logs', ['module' => 'Master Kabel', 'action' => 'create', 'auditable_id' => $cable->id]);
    }

    #[Test]
    public function kode_kabel_unik_per_cabang_tapi_boleh_kembar_di_cabang_lain(): void
    {
        $this->cable('KBL-1');

        try {
            $this->cable('KBL-1');
            $this->fail('Kode kembar di Cabang yang sama harus ditolak.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('code', $exception->errors());
        }

        $lain = Pop::factory()->create(['type' => 'cabang']);
        $x = NetworkNode::factory()->create(['node_type_id' => $this->typeId('olt_chassis'), 'anchor_pop_id' => $lain->id]);
        $y = NetworkNode::factory()->create(['node_type_id' => $this->typeId('olt_chassis'), 'anchor_pop_id' => $lain->id]);
        $other = $this->service()->create(['pop_id' => $lain->id, 'code' => 'KBL-1', 'end_a_node_id' => $x->id, 'end_b_node_id' => $y->id], $this->fop);
        $this->assertSame('KBL-1', $other->code);
    }

    #[Test]
    public function ujung_kabel_wajib_dua_node_berbeda_di_cabang_kabel_dan_bukan_posisi(): void
    {
        $lain = Pop::factory()->create(['type' => 'cabang']);
        $foreign = NetworkNode::factory()->create(['node_type_id' => $this->typeId('olt_chassis'), 'anchor_pop_id' => $lain->id]);

        foreach ([[$this->odpA, $this->odpA, 'end_b_node_id'], [$this->odpA, $foreign, 'end_b_node_id'], [$this->pon, $this->odpB, 'end_a_node_id']] as [$a, $b, $field]) {
            try {
                $this->cable('X-'.uniqid(), $a, $b);
                $this->fail("Ujung {$a->code} → {$b->code} harus ditolak.");
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey($field, $exception->errors());
            }
        }
        $this->assertSame(0, InfrastructureCable::count());
    }

    #[Test]
    public function pasang_kabel_mengaktifkan_dan_menjadikan_ujung_b_anak_ujung_a(): void
    {
        $cable = $this->cable();

        $result = $this->service()->install($cable, $this->fop);

        $this->assertSame(CableStatus::AKTIF, $result['cable']->status);
        $this->assertTrue($result['adopted']);
        $this->assertSame($this->odpA->id, $this->odpB->refresh()->parent_id);
        $this->assertDatabaseHas('audit_logs', ['module' => 'Network Node', 'action' => 'move', 'auditable_id' => $this->odpB->id]);
    }

    #[Test]
    public function pasang_kabel_yang_jenis_nodenya_tak_boleh_bertingkat_tetap_aktif_tanpa_ubah_pohon(): void
    {
        // OLT tidak boleh ditaruh di bawah ODP (aturan tipe) — kabel fisik
        // tetap tercatat, pohon tidak disentuh.
        $cable = $this->cable('KBL-ODP-OLT', $this->odpA, $this->olt);

        $result = $this->service()->install($cable, $this->fop);

        $this->assertSame(CableStatus::AKTIF, $result['cable']->status);
        $this->assertFalse($result['adopted']);
        $this->assertStringContainsString('tidak berubah', (string) $result['note']);
        $this->assertNull($this->olt->refresh()->parent_id);
        $this->assertSame($this->mini->id, $this->olt->anchor_pop_id);
    }

    #[Test]
    public function penerima_yang_sudah_disuplai_kabel_lain_tidak_dipindah(): void
    {
        $odpC = $this->odp('ODP-KC', $this->pon);
        $this->service()->install($this->cable('KBL-A-B'), $this->fop);

        $result = $this->service()->install($this->cable('KBL-C-B', $odpC, $this->odpB), $this->fop);

        $this->assertFalse($result['adopted']);
        $this->assertSame($this->odpA->id, $this->odpB->refresh()->parent_id);
    }

    #[Test]
    public function dua_kabel_terpasang_dengan_ujung_sama_ditolak(): void
    {
        $this->service()->install($this->cable('KBL-1'), $this->fop);
        $twin = $this->cable('KBL-2');

        $this->expectException(ValidationException::class);
        $this->service()->install($twin, $this->fop);
    }

    #[Test]
    public function ujung_terkunci_setelah_kabel_aktif(): void
    {
        $odpC = $this->odp('ODP-KC', $this->pon);
        $cable = $this->cable();
        $this->service()->update($cable, ['code' => $cable->code, 'end_b_node_id' => $odpC->id], $this->fop);
        $this->assertSame($odpC->id, $cable->refresh()->end_b_node_id);

        $this->service()->install($cable, $this->fop);

        try {
            $this->service()->update($cable, ['code' => $cable->code, 'end_b_node_id' => $this->odpB->id], $this->fop);
            $this->fail('Ujung kabel aktif harus terkunci.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('end_a_node_id', $exception->errors());
        }
        // Data deskriptif tetap boleh diubah.
        $this->service()->update($cable, ['code' => 'KBL-BARU', 'notes' => 'Label diganti'], $this->fop);
        $this->assertSame('KBL-BARU', $cable->refresh()->code);
    }

    #[Test]
    public function status_manual_tidak_bisa_mengaktifkan_kabel_rencana(): void
    {
        $cable = $this->cable();

        try {
            $this->service()->changeStatus($cable, CableStatus::AKTIF, $this->fop);
            $this->fail('Aktif wajib lewat laporan Pasang kabel.');
        } catch (ValidationException) {
            $this->assertSame(CableStatus::RENCANA, $cable->refresh()->status);
        }

        $this->service()->install($cable, $this->fop);
        $this->service()->changeStatus($cable, CableStatus::GANGGUAN, $this->fop, 'Putus tertabrak truk');
        $this->assertSame(CableStatus::GANGGUAN, $cable->refresh()->status);
        $this->assertSame(CableStatus::AKTIF, $this->service()->repair($cable, $this->fop)->status);
        $this->assertSame(CableStatus::DIBONGKAR, $this->service()->dismantle($cable, $this->fop)->status);
    }

    #[Test]
    public function leluhur_bersama_kedua_ujung_jadi_area_kerja(): void
    {
        $this->assertSame($this->pon->id, $this->service()->commonAncestor($this->cable())->id);

        $other = NetworkNode::factory()->create(['node_type_id' => $this->typeId('olt_chassis'), 'anchor_pop_id' => $this->mini->id]);
        $this->assertNull($this->service()->commonAncestor($this->cable('KBL-LINTAS', $this->olt, $other)));
    }

    #[Test]
    public function fop_menambah_kabel_dari_master_kabel_lalu_diarahkan_ke_detail(): void
    {
        $response = $this->actingAs($this->fop)->post(route('network.cables.store'), [
            'pop_id' => $this->cabang->id, 'code' => 'DC-8C-KA-KB',
            'end_a_node_id' => $this->odpA->id, 'end_b_node_id' => $this->odpB->id, 'design_length_m' => '250',
        ]);

        $cable = InfrastructureCable::sole();
        $response->assertRedirect(route('network.cables.show', $cable));
        $this->actingAs($this->fop)->get(route('network.cables.show', $cable))
            ->assertOk()->assertSee('DC-8C-KA-KB')->assertSee('ODP-KA')->assertSee('ODP-KB')->assertSee('Rencana');
        $this->actingAs($this->fop)->get(route('network.cables.index'))->assertOk()->assertSee('ODP-KA → ODP-KB');
        $this->actingAs($this->fop)->get(route('network.cables.search', ['q' => 'KA', 'pop' => $this->mini->id]))
            ->assertOk()->assertJsonPath('options.0.code', 'DC-8C-KA-KB');
    }

    #[Test]
    public function ujung_kembar_dari_form_kembali_ke_form_dengan_pesan(): void
    {
        $this->actingAs($this->fop)->from(route('network.cables.create'))->post(route('network.cables.store'), [
            'pop_id' => $this->cabang->id, 'code' => 'KBL-X', 'end_a_node_id' => $this->odpA->id, 'end_b_node_id' => $this->odpA->id,
        ])->assertRedirect(route('network.cables.create'))->assertSessionHasErrors('end_b_node_id');

        $this->assertSame(0, InfrastructureCable::count());
    }

    #[Test]
    public function teknisi_hanya_boleh_melihat_kabel(): void
    {
        $cable = $this->cable();
        $role = Role::where('code', 'teknisi')->firstOrFail();
        $teknisi = User::factory()->create(['role_id' => $role->id]);
        $teknisi->roleScopes()->create(['role_id' => $role->id, 'scope_type' => ScopeType::ALL_POP]);

        $this->actingAs($teknisi)->get(route('network.cables.show', $cable))->assertOk();
        $this->actingAs($teknisi)->get(route('network.cables.create'))->assertForbidden();
        $this->actingAs($teknisi)->patch(route('network.cables.status', $cable), ['status' => 'dibongkar'])->assertForbidden();
        $this->assertSame(CableStatus::RENCANA, $cable->refresh()->status);
    }

    #[Test]
    public function ubah_status_manual_dari_detail_kabel(): void
    {
        $cable = $this->cable();
        $this->service()->install($cable, $this->fop);

        $this->actingAs($this->fop)->patch(route('network.cables.status', $cable), ['status' => 'gangguan', 'note' => 'Putus'])
            ->assertRedirect(route('network.cables.show', $cable));

        $this->assertSame(CableStatus::GANGGUAN, $cable->refresh()->status);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function storeFopTask(array $extra): TestResponse
    {
        $technician = User::factory()->create(['role_id' => Role::where('code', 'teknisi')->firstOrFail()->id, 'status' => 'active']);
        $village = Village::create([
            'district_id' => District::create(['city_id' => City::create(['name' => 'Kota'])->id, 'name' => 'Kec'])->id,
            'name' => 'Desa', 'postal_code' => '63491',
        ]);

        return $this->actingAs($this->fop)->post(route('fop-tasks.store'), [
            'category' => 'INFR REQ', 'task_date' => now()->format('Y-m-d H:i:s'), 'tugas' => 'Tarik kabel ODP KA ke KB',
            'infra_plan_action_type' => 'cable_install',
            'village_id' => $village->id, 'pop_id' => $this->cabang->id, 'issue' => 'Kabel baru', 'status' => 'terjadwal',
            'priority' => 'Medium', 'technicians' => [$technician->id], ...$extra,
        ]);
    }

    #[Test]
    public function fop_menjadwalkan_ke_kabel_area_kerja_otomatis_leluhur_bersama_ujung(): void
    {
        $cable = $this->cable();

        // Dropdown titik yang tertinggal (ODP A saja) DIABAIKAN — kabel menang.
        $this->storeFopTask(['scope_infrastructure_cable_id' => $cable->id, 'scope_mini_pop_id' => $this->mini->id])
            ->assertSessionHasNoErrors();

        $fopTask = FopTask::query()->where('tugas', 'Tarik kabel ODP KA ke KB')->sole();
        $this->assertSame($cable->id, $fopTask->scope_infrastructure_cable_id);
        $this->assertSame($this->pon->id, $fopTask->scope_infrastructure_port_id);
        $this->assertSame('port:'.$this->pon->id, $fopTask->scope_snapshot['key']);
        $this->assertSame($cable->code.' · ODP-KA → ODP-KB', $fopTask->load('scopeCable.endA', 'scopeCable.endB')->editModalPayload()['scope_cable']['label']);
    }

    #[Test]
    public function kabel_cabang_lain_atau_sudah_dibongkar_tidak_bisa_dijadwalkan(): void
    {
        $cable = $this->cable();
        $this->service()->changeStatus($cable, CableStatus::DIBONGKAR, $this->fop);

        $this->storeFopTask(['scope_infrastructure_cable_id' => $cable->id])->assertSessionHasErrors('scope_infrastructure_cable_id');
        $this->assertFalse(FopTask::query()->where('tugas', 'Tarik kabel ODP KA ke KB')->exists());
    }

    #[Test]
    public function migrasi_hapus_ujung_sambungan_menolak_jalan_bila_masih_ada_isi(): void
    {
        // Keadaan sebelum ADHOC-326: kolom ujung masih ada dan (tak terduga) terisi.
        Schema::table('task_infrastructure_actions', function (Blueprint $table): void {
            $table->unsignedBigInteger('end_to_network_node_id')->nullable();
        });
        $taskId = DB::table('tasks')->insertGetId(['task_number' => 'TASK-END-1', 'pop_id' => $this->cabang->id, 'task_type' => 'INFR REQ', 'title' => 'Ujung']);
        $fopTaskId = DB::table('fop_tasks')->insertGetId(['task_number' => 'TFOP-END-1', 'category' => 'INFR REQ', 'tugas' => 'Ujung']);
        DB::table('task_infrastructure_actions')->insert([
            'task_id' => $taskId, 'fop_task_id' => $fopTaskId, 'action_key' => 'end-1', 'action_type' => 'install',
            'mutation_hash' => 'h', 'mutation' => '{}', 'performed_by' => $this->fop->id, 'performed_at' => now(),
            'end_to_network_node_id' => $this->odpB->id,
        ]);

        $migration = require base_path('database/migrations/2026_11_25_130100_link_infrastructure_cables_and_drop_action_end_columns.php');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('ujung sambungan lama');
        $migration->up();
    }

    #[Test]
    public function kabel_cabang_lain_tidak_terlihat_oleh_aktor_ber_scope_cabang(): void
    {
        $cable = $this->cable();
        $lain = Pop::factory()->create(['type' => 'cabang']);
        $role = Role::where('code', 'fop')->firstOrFail();
        $scoped = User::factory()->create(['role_id' => $role->id]);
        $scoped->roleScopes()->create(['role_id' => $role->id, 'scope_type' => ScopeType::SELECTED_POP])
            ->targets()->create(['pop_id' => $lain->id]);

        $this->assertFalse($this->service()->canAccess($scoped, $cable));
        $this->assertSame(0, $this->service()->scopedQuery($scoped)->count());
        $this->assertSame(1, $this->service()->scopedQuery($this->fop)->count());
        $this->actingAs($scoped)->get(route('network.cables.show', $cable))->assertForbidden();
        $this->actingAs($scoped)->get(route('network.cables.index'))->assertOk()->assertDontSee($cable->code);
    }
}
