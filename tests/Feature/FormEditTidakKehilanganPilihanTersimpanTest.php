<?php

namespace Tests\Feature;

use App\Enums\ScopeType;
use App\Models\Pop;
use App\Models\Role;
use App\Models\User;
use App\Models\UserRoleScope;
use App\Models\UserRoleScopeTarget;
use App\Models\WorkTool;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Insiden 2026-11-30 (ADHOC-345): BladeIndentationStripper membuat
 * `@checked(...)` menempel ke atribut berikutnya (`checkedx-model="selected"`)
 * sehingga browser membaca pilihan tersimpan sebagai TIDAK dipilih — form
 * tampil kosong lalu menimpa data saat disimpan.
 *
 * Test ini per FORM NYATA yang terdampak (bukan sekadar pola template),
 * dirender lewat Blade sungguhan lalu dibaca parser HTML seperti browser.
 * Role Matrix dijaga RoleMatrixTidakMembuangIzinTanpaViewIndukTest.
 */
class FormEditTidakKehilanganPilihanTersimpanTest extends TestCase
{
    use RefreshDatabase;

    private function parse(string $html): DOMXPath
    {
        $dom = new DOMDocument;
        libxml_use_internal_errors(true);
        $dom->loadHTML($html);
        libxml_clear_errors();

        return new DOMXPath($dom);
    }

    private function satu(DOMXPath $xpath, string $query): DOMElement
    {
        $node = $xpath->query($query)->item(0);
        $this->assertInstanceOf(DOMElement::class, $node, "Elemen {$query} tidak dirender.");

        return $node;
    }

    #[Test]
    public function edit_user_menampilkan_pop_scope_dan_status_approver_yang_tersimpan(): void
    {
        $this->loginAsAdmin();
        $pop = Pop::factory()->create(['type' => 'cabang']);
        $popLain = Pop::factory()->create(['type' => 'cabang']);
        $role = Role::where('code', 'fop')->firstOrFail();
        $user = User::factory()->create(['role_id' => $role->id, 'status' => 'active', 'is_pengajuan_barang_approver' => true]);
        $scope = UserRoleScope::create(['user_id' => $user->id, 'role_id' => $role->id, 'scope_type' => ScopeType::SELECTED_POP]);
        UserRoleScopeTarget::create(['user_role_scope_id' => $scope->id, 'pop_id' => $pop->id]);

        $xpath = $this->parse($this->get(route('users.edit', $user))->assertOk()->getContent());

        $popTerpilih = $this->satu($xpath, '//input[@name="pop_ids[]"][@value="'.$pop->id.'"]');
        $this->assertTrue($popTerpilih->hasAttribute('checked'), 'Region scope tersimpan harus tampil tercentang — kalau tidak, Simpan menghapus scope user.');
        $this->assertTrue($popTerpilih->hasAttribute('x-model'), 'x-model harus utuh (dulu jadi `checkedx-model`).');

        $popTidakTerpilih = $this->satu($xpath, '//input[@name="pop_ids[]"][@value="'.$popLain->id.'"]');
        $this->assertFalse($popTidakTerpilih->hasAttribute('checked'));
        $this->assertTrue($popTidakTerpilih->hasAttribute('x-model'));

        $approver = $this->satu($xpath, '//input[@id="is_pengajuan_barang_approver"]');
        $this->assertTrue($approver->hasAttribute('checked'), 'Status approver tersimpan harus tampil tercentang.');
        $this->assertTrue($approver->hasAttribute('class'));
    }

    #[Test]
    public function checklist_alat_kerja_menampilkan_alat_yang_sudah_dipilih(): void
    {
        $dipilih = WorkTool::query()->forceCreate(['code' => 'TL-1', 'name' => 'Tangga', 'is_active' => true, 'sort_order' => 1]);
        $tidak = WorkTool::query()->forceCreate(['code' => 'TL-2', 'name' => 'Splicer', 'is_active' => true, 'sort_order' => 2]);

        $html = Blade::render(
            '<x-work-tool-checklist name="work_tools" :tools="$tools" :rows="$rows" />',
            ['tools' => collect([$dipilih, $tidak]), 'rows' => [['work_tool_id' => $dipilih->id, 'tool_name' => 'Tangga', 'note' => null]]]
        );
        $xpath = $this->parse('<!doctype html><html><body>'.$html.'</body></html>');

        $cbDipilih = $this->satu($xpath, '//input[@name="work_tools_ids[]"][@value="'.$dipilih->id.'"]');
        $this->assertTrue($cbDipilih->hasAttribute('checked'), 'Alat kerja yang sudah dipilih harus tampil tercentang.');
        $this->assertTrue($cbDipilih->hasAttribute('class'));

        $cbTidak = $this->satu($xpath, '//input[@name="work_tools_ids[]"][@value="'.$tidak->id.'"]');
        $this->assertFalse($cbTidak->hasAttribute('checked'));
    }
}
