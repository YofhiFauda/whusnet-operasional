<?php

namespace Tests\Feature;

use App\Enums\FopTaskPriority;
use App\Enums\ScopeType;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Http\Middleware\ResolveStagedUploads;
use App\Models\Customer;
use App\Models\FopTask;
use App\Models\Pop;
use App\Models\Role;
use App\Models\Task;
use App\Models\TaskMaintenance;
use App\Models\User;
use App\Services\StagedUploadService;
use Database\Seeders\ActionSeeder;
use Database\Seeders\FeatureSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\WorkflowTransitionPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Upload latar foto (Lapis 2 kompresi, docs/plan/kompress/rancangan-kompresi-
 * foto-sisi-perangkat.md §4): foto dikirim sendiri ke staging selagi form
 * diisi, form hanya membawa token, lalu ResolveStagedUploads memasang foto
 * kembali supaya controller lama jalan tanpa perubahan.
 */
class FotoUploadLatarStagingTest extends TestCase
{
    use RefreshDatabase;

    private User $technician;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::fake('public');

        $this->seed(FeatureSeeder::class);
        $this->seed(ActionSeeder::class);
        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);
        $this->seed(WorkflowTransitionPermissionSeeder::class);
        $this->seed(RolePermissionSeeder::class);

        $teknisiRole = Role::where('name', 'Teknisi')->firstOrFail();
        $this->technician = User::factory()->create(['role_id' => $teknisiRole->id]);
        $this->technician->roleScopes()->create(['role_id' => $teknisiRole->id, 'scope_type' => ScopeType::ALL_POP]);

        // Route uji untuk perilaku middleware murni (nama bersarang, prioritas
        // file asli) tanpa fixture laporan yang berat.
        Route::post('/_uji/staged', function (Request $request) {
            return response()->json([
                'files' => collect($request->allFiles())->map(fn ($f) => is_array($f) ? 'array' : $f->getClientOriginalName())->all(),
                'nested' => $request->file('rows.0.foto')?->getClientOriginalName(),
                'opm_size' => $request->file('opm_photo')?->getSize(),
                'has_staged_input' => $request->has('_staged'),
            ]);
        })->middleware(['web', 'auth', ResolveStagedUploads::class]);
    }

    private function stage(User $user, string $name = 'opm.jpg'): string
    {
        return $this->actingAs($user)
            ->post(route('uploads.staging.store'), ['file' => UploadedFile::fake()->image($name, 1600, 1200)])
            ->assertOk()
            ->json('token');
    }

    #[Test]
    public function foto_staging_disimpan_di_disk_privat_milik_pengunggah(): void
    {
        $token = $this->stage($this->technician);

        $this->assertIsString($token);
        $files = Storage::disk('local')->files('staging/'.$this->technician->id);
        $this->assertCount(1, $files);
        $this->assertStringEndsWith('.jpg', $files[0]);
        $this->assertSame([], Storage::disk('public')->allFiles(), 'Staging tidak boleh punya URL publik.');
    }

    #[Test]
    public function staging_menolak_bukan_gambar_dan_melebihi_batas_5_mb(): void
    {
        $this->actingAs($this->technician)
            ->postJson(route('uploads.staging.store'), ['file' => UploadedFile::fake()->create('kontrak.pdf', 100, 'application/pdf')])
            ->assertUnprocessable();

        $this->actingAs($this->technician)
            ->postJson(route('uploads.staging.store'), ['file' => UploadedFile::fake()->image('besar.jpg')->size(6000)])
            ->assertUnprocessable();

        $this->assertSame([], Storage::disk('local')->allFiles('staging'));
    }

    #[Test]
    public function staging_menolak_saat_kuota_file_aktif_penuh(): void
    {
        for ($i = 0; $i < StagedUploadService::MAX_ACTIVE_PER_USER; $i++) {
            Storage::disk('local')->put("staging/{$this->technician->id}/isi-{$i}.jpg", 'x');
        }

        $this->actingAs($this->technician)
            ->postJson(route('uploads.staging.store'), ['file' => UploadedFile::fake()->image('opm.jpg')])
            ->assertStatus(429);
    }

    #[Test]
    public function staging_butuh_login(): void
    {
        $this->postJson(route('uploads.staging.store'), ['file' => UploadedFile::fake()->image('opm.jpg')])
            ->assertUnauthorized();
    }

    #[Test]
    public function token_dipasang_kembali_sebagai_file_termasuk_nama_field_bersarang(): void
    {
        $opm = $this->stage($this->technician, 'opm.jpg');
        $kabel = $this->stage($this->technician, 'kabel.jpg');

        $this->actingAs($this->technician)
            ->post('/_uji/staged', ['_staged' => ['opm_photo' => $opm, 'rows' => [['foto' => $kabel]]]])
            ->assertOk()
            ->assertJsonPath('files.opm_photo', 'opm.jpg')
            ->assertJsonPath('nested', 'kabel.jpg')
            ->assertJsonPath('has_staged_input', false);
    }

    #[Test]
    public function file_asli_di_request_menang_atas_token(): void
    {
        $token = $this->stage($this->technician, 'staging.jpg');
        $asli = UploadedFile::fake()->image('asli.jpg', 10, 10);

        $this->actingAs($this->technician)
            ->post('/_uji/staged', ['opm_photo' => $asli, '_staged' => ['opm_photo' => $token]])
            ->assertOk()
            ->assertJsonPath('files.opm_photo', 'asli.jpg');
    }

    #[Test]
    public function token_milik_user_lain_rusak_atau_kedaluwarsa_diabaikan(): void
    {
        $orangLain = User::factory()->create(['role_id' => $this->technician->role_id]);
        $tokenOrangLain = $this->stage($orangLain);
        $tokenSendiri = $this->stage($this->technician);

        $this->actingAs($this->technician)
            ->post('/_uji/staged', ['_staged' => ['opm_photo' => $tokenOrangLain, 'speedtest_photo' => 'bukan-token']])
            ->assertOk()
            ->assertJsonPath('files', []);

        $this->travel(StagedUploadService::TTL_HOURS + 1)->hours();

        $this->actingAs($this->technician)
            ->post('/_uji/staged', ['_staged' => ['opm_photo' => $tokenSendiri]])
            ->assertOk()
            ->assertJsonPath('files', []);
    }

    #[Test]
    public function token_tidak_berlaku_di_route_tanpa_middleware(): void
    {
        $token = $this->stage($this->technician);
        Route::post('/_uji/tanpa-middleware', fn (Request $r) => response()->json(['ada' => $r->hasFile('opm_photo')]))
            ->middleware(['web', 'auth']);

        $this->actingAs($this->technician)
            ->post('/_uji/tanpa-middleware', ['_staged' => ['opm_photo' => $token]])
            ->assertJsonPath('ada', false);
    }

    /**
     * Alur nyata pilot: laporan Maintenance disimpan hanya dengan token —
     * controller lama menerima foto persis seperti upload biasa.
     */
    #[Test]
    public function laporan_maintenance_tersimpan_dengan_foto_dari_token(): void
    {
        $task = $this->maintenanceTaskBerjalan();

        $opm = $this->stage($this->technician, 'opm.jpg');
        $speed = $this->stage($this->technician, 'speed.jpg');

        $this->actingAs($this->technician)
            ->post(route('tasks.maintenance.store', $task), [
                'kendala_teknis' => 'Redaman normal setelah sambung ulang.',
                '_staged' => ['opm_photo' => $opm, 'speedtest_photo' => $speed],
            ])
            ->assertSessionHasNoErrors();

        $maintenance = TaskMaintenance::where('task_id', $task->id)->firstOrFail();
        $this->assertNotNull($maintenance->opm_photo);
        $this->assertNotNull($maintenance->speedtest_photo);
        Storage::disk('public')->assertExists($maintenance->opm_photo);
        Storage::disk('public')->assertExists($maintenance->speedtest_photo);
        $this->assertStringEndsWith('.jpg', $maintenance->opm_photo);
        $this->assertSame(TaskStatus::SELESAI, $task->refresh()->status);
    }

    /**
     * Penanda "simpan gagal" yang dibaca staged-upload.js. Flash `error` dari
     * catch controller (Aktivasi Pemasangan: "Terjadi kesalahan: …", tanpa
     * withInput) WAJIB ikut — dulu cuma error validasi, sehingga uji end-user
     * 2026-12-09 kehilangan 3 foto + seluruh ketikan setelah Aktivasi gagal.
     */
    #[Test]
    public function halaman_menandai_simpan_gagal_untuk_error_validasi_dan_flash_error(): void
    {
        $task = $this->maintenanceTaskBerjalan();
        $url = route('tasks.maintenance.report', $task);

        $this->actingAs($this->technician)->get($url)
            ->assertOk()->assertSee('data-form-has-errors="0"', false);

        // Catch controller: flash error TANPA withInput → draft di HP yang dipasang.
        $this->actingAs($this->technician)->withSession(['error' => 'Terjadi kesalahan: SQLSTATE…'])->get($url)
            ->assertOk()->assertSee('data-form-has-errors="1"', false)->assertSee('data-form-has-old-input="0"', false);

        $this->actingAs($this->technician)->withSession(['_old_input' => ['kendala_teknis' => 'isi lama']])->get($url)
            ->assertOk()->assertSee('data-form-has-old-input="1"', false);

        $this->actingAs($this->technician)
            ->withSession(['errors' => (new ViewErrorBag)->put('default', new MessageBag(['kendala_teknis' => 'Wajib']))])
            ->get($url)
            ->assertOk()->assertSee('data-form-has-errors="1"', false);
    }

    private function maintenanceTaskBerjalan(): Task
    {
        $pop = Pop::create(['code' => 'STG-1', 'pop_code' => 'STG', 'registration_prefix' => 'C', 'cid_prefix' => 'D', 'name' => 'Cabang Staging', 'type' => 'cabang', 'status' => 'active']);
        $customer = Customer::create([
            'customer_code' => 'TEST-STG-001', 'full_name' => 'Pelanggan Staging', 'primary_phone' => '0812000111',
            'status' => 'active', 'pop_id' => $pop->id, 'data_completeness_status' => 'siap_billing', 'registration_date' => now(),
        ]);
        $task = Task::create([
            'task_number' => 'TASK-STG-001', 'customer_id' => $customer->id, 'pop_id' => $pop->id,
            'task_type' => TaskType::MAINTENANCE->value, 'title' => 'Maintenance staging', 'status' => TaskStatus::IN_PROGRESS->value,
            'started_at' => now(), 'created_by' => $this->technician->id, 'updated_by' => $this->technician->id,
        ]);
        $task->teamMembers()->create(['user_id' => $this->technician->id, 'role_in_task' => 'lead']);
        FopTask::create([
            'task_number' => 'TFOP-STG-001', 'task_date' => now(), 'category' => TaskType::MAINTENANCE->value,
            'tugas' => 'Uji staging', 'pop_id' => $pop->id, 'customer_id' => $customer->id, 'task_id' => $task->id,
            'issue' => 'Uji staging', 'status' => TaskStatus::DRAFT->value, 'priority' => FopTaskPriority::MEDIUM->value,
        ]);

        return $task;
    }

    #[Test]
    public function prune_hanya_menghapus_staging_lewat_24_jam(): void
    {
        $this->stage($this->technician, 'lama.jpg');
        $this->stage($this->technician, 'baru.jpg');
        $disk = Storage::disk('local');
        [$lama] = $disk->files('staging/'.$this->technician->id);
        touch($disk->path($lama), now()->subHours(StagedUploadService::TTL_HOURS + 2)->getTimestamp());

        $this->artisan('uploads:prune-staging')->assertSuccessful();

        $this->assertFalse($disk->exists($lama));
        $this->assertCount(1, $disk->allFiles('staging'));
    }
}
