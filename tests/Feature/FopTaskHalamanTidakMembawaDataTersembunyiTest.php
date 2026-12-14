<?php

namespace Tests\Feature;

use App\Enums\TaskStatus;
use App\Models\City;
use App\Models\District;
use App\Models\FopTask;
use App\Models\Pop;
use App\Models\Role;
use App\Models\User;
use App\Models\Village;
use Database\Seeders\ActionSeeder;
use Database\Seeders\FeatureSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Regresi audit Lighthouse /fop-tasks (2026-11-24, data 50k: skor desktop 89
 * / mobile 83, HTML 1,36 MB, TBT mobile 620 ms). Penyebab, dari terbesar:
 *   1. `allTasksData` — SEMUA task aktif di-embed untuk dropdown "Task
 *      Tujuan" modal Switch Teknisi (±430 KB), padahal modal hanya memakai
 *      task SE-TANGGAL ⇒ sekarang endpoint fop-tasks.switch-targets.
 *   2. `openEditModal(json_encode($task))` — model + semua relasi eager-load
 *      (±6 KB/task, dirender dua kali) ⇒ FopTask::editModalPayload().
 *   3. Modal Tambah/Edit & drawer Filter (±1.300 elemen, 2×518 opsi Desa)
 *      selalu di DOM ⇒ <template x-if> dipasang saat pertama dibuka.
 *   4. Tabel desktop + kartu mobile sama-sama dirender ⇒ <template
 *      data-mount-when> sesuai lebar layar.
 */
class FopTaskHalamanTidakMembawaDataTersembunyiTest extends TestCase
{
    use RefreshDatabase;

    private User $fopUser;

    private Village $village;

    private Pop $pop;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(FeatureSeeder::class);
        $this->seed(ActionSeeder::class);
        $this->seed(RoleSeeder::class);
        $this->seed(RolePermissionSeeder::class);

        $this->fopUser = User::factory()->create(['role_id' => Role::where('code', 'fop')->value('id')]);
        $this->giveAllPopScope($this->fopUser);

        $city = City::create(['name' => 'Ponorogo']);
        $district = District::create(['city_id' => $city->id, 'name' => 'Babadan']);
        $this->village = Village::create(['district_id' => $district->id, 'name' => 'Polorejo', 'postal_code' => '63491']);
        $this->pop = Pop::create([
            'name' => 'Region Polorejo', 'code' => 'POP-PLR', 'type' => 'branch',
            'address' => 'Polorejo', 'status' => 'active', 'city_id' => $city->id,
        ]);
    }

    private function makeFopTask(array $overrides = []): FopTask
    {
        static $seq = 0;
        $seq++;

        return FopTask::create(array_merge([
            'task_number' => 'TFOP-2026-RINGAN-'.str_pad((string) $seq, 4, '0', STR_PAD_LEFT),
            'task_date' => now(),
            'category' => 'MTN',
            'tugas' => 'Task '.$seq,
            'village_id' => $this->village->id,
            'pop_id' => $this->pop->id,
            'issue' => 'Issue '.$seq,
            'status' => 'terjadwal',
            'priority' => 'low',
        ], $overrides));
    }

    public function test_task_tanggal_lain_tidak_ikut_di_html_index_dan_url_kandidat_dirender_server(): void
    {
        $this->makeFopTask(['tugas' => 'Tampil Hari Ini']);
        $besok = $this->makeFopTask(['task_date' => now()->addDays(40), 'tugas' => 'Jauh Di Depan']);

        // Paksa task besok keluar dari halaman tabel (paginate 20) supaya
        // satu-satunya jalan ia muncul di HTML adalah embed lama.
        foreach (range(1, 21) as $i) {
            $this->makeFopTask();
        }

        $html = $this->actingAs($this->fopUser)->get(route('fop-tasks.index'))->assertOk()->getContent();

        $this->assertStringNotContainsString('allTasksData', $html);
        $this->assertStringNotContainsString($besok->task_number, $html, 'Task di luar halaman tabel masih ikut di-embed ke HTML.');
        $this->assertStringContainsString('switchTargetsUrl: '.json_encode(route('fop-tasks.switch-targets')), $html);
    }

    public function test_kandidat_switch_hanya_tanggal_diminta_tanpa_lapor_nanti_dan_tanggal_wajib(): void
    {
        $hariIni = $this->makeFopTask();
        $laporNanti = $this->makeFopTask(['status' => TaskStatus::LAPOR_NANTI->value]);
        $selesai = $this->makeFopTask(['status' => TaskStatus::SELESAI->value]);
        $besok = $this->makeFopTask(['task_date' => now()->addDay()]);

        $ids = collect($this->actingAs($this->fopUser)
            ->getJson(route('fop-tasks.switch-targets', ['date' => now()->toDateString()]))
            ->assertOk()
            ->json('tasks'))->pluck('id')->all();

        $this->assertContains($hariIni->id, $ids);
        $this->assertNotContains($laporNanti->id, $ids, 'Lapor Nanti terkunci ke tim teknisinya — bukan tujuan switch.');
        $this->assertNotContains($selesai->id, $ids);
        $this->assertNotContains($besok->id, $ids, 'Switch teknisi cuma ke task se-tanggal.');

        $this->getJson(route('fop-tasks.switch-targets'))->assertStatus(422);
        $this->getJson(route('fop-tasks.switch-targets', ['date' => '24-11-2026']))->assertStatus(422);
    }

    public function test_kandidat_switch_butuh_izin_halaman_fop_tasks(): void
    {
        $teknisi = User::factory()->create(['role_id' => Role::where('code', 'teknisi')->value('id')]);
        $this->giveAllPopScope($teknisi);

        $this->actingAs($teknisi)
            ->getJson(route('fop-tasks.switch-targets', ['date' => now()->toDateString()]))
            ->assertForbidden();
    }

    public function test_payload_modal_edit_hanya_kolom_yang_dibaca_modal(): void
    {
        $task = $this->makeFopTask(['notes' => 'Catatan', 'client_request_date' => now()->addDay()]);
        $task->technicians()->sync([User::factory()->create()->id]);
        $task->load(['village', 'technicians', 'statusHistories', 'ticket']);

        $payload = $task->editModalPayload();

        foreach (['id', 'task_number', 'task_date', 'category', 'tugas', 'village_id', 'pop_id', 'issue', 'notes', 'status', 'priority', 'client_request_date', 'ticket'] as $key) {
            $this->assertArrayHasKey($key, $payload);
        }
        foreach (['village', 'technicians', 'status_histories', 'customer', 'task'] as $relation) {
            $this->assertArrayNotHasKey($relation, $payload, "Relasi {$relation} ikut terserialkan ke tombol Edit.");
        }

        // Format kolom identik dengan json_encode($task) lama yang dibaca JS.
        $legacy = json_decode(json_encode($task), true);
        foreach (['task_date', 'client_request_date', 'category', 'status', 'priority'] as $key) {
            $this->assertSame($legacy[$key], json_decode(json_encode($payload), true)[$key], "Format {$key} berubah.");
        }
    }

    /**
     * Audit Accessibility Lighthouse 2026-11-24 (desktop 83 / mobile 86):
     * checkbox & select prioritas per baris tanpa nama, label filter tanpa
     * `for`, dan <span aria-label> tanpa role di pagination.
     */
    public function test_kontrol_form_dan_pagination_punya_nama_aksesibel(): void
    {
        $task = $this->makeFopTask();
        foreach (range(1, 21) as $i) {
            $this->makeFopTask();
        }

        // Owner: select prioritas inline hanya dirender bagi yang boleh edit tipe task.
        $this->loginAsAdmin();
        $html = $this->get(route('fop-tasks.index'))->assertOk()->getContent();

        $this->assertStringContainsString('aria-label="Pilih semua task di halaman ini"', $html);
        $this->assertStringContainsString('aria-label="Pilih task '.$task->task_number.'"', $html);
        $this->assertStringContainsString('aria-label="Prioritas '.$task->task_number.'"', $html);

        foreach (['fop-filter', 'fop-drawer'] as $prefix) {
            foreach (['search', 'category', 'priority', 'village_id', 'team_id'] as $field) {
                $this->assertStringContainsString('for="'.$prefix.'-'.$field.'"', $html);
                $this->assertStringContainsString('id="'.$prefix.'-'.$field.'"', $html);
            }
        }

        // Kontrol baris tanpa nama aksesibel = regresi.
        $this->assertDoesNotMatchRegularExpression('#<input type="checkbox"(?![^>]*aria-label)[^>]*toggleSelect#', $html);
        $this->assertDoesNotMatchRegularExpression('#<select(?![^>]*aria-label)[^>]*updatePriority#', $html);

        $this->assertStringContainsString('<span role="link" aria-disabled="true" aria-label="', $html);
        $this->assertStringNotContainsString('<span aria-disabled="true" aria-label=', $html);

        // Dialog global (mis. ajakan aktifkan notifikasi) ikut diaudit di tiap halaman.
        $this->assertStringContainsString('onclick="window.Dialog.close()" aria-label="Tutup"', $html);
    }

    public function test_modal_drawer_dan_tampilan_per_viewport_ditunda_di_template(): void
    {
        $this->makeFopTask();

        $html = $this->actingAs($this->fopUser)->get(route('fop-tasks.index'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('#<template x-if="modalMounted">\s*<div x-show="modal\.open"#', $html);
        $this->assertMatchesRegularExpression('#<template x-if="filterDrawerMounted">\s*<div x-show="filterDrawerOpen"#', $html);
        $this->assertMatchesRegularExpression('#id="fop-tasks-mobile-feed">\s*<template data-mount-when="\(max-width: 767\.98px\)">#', $html);
        $this->assertMatchesRegularExpression('#<tbody[^>]*>\s*<template data-mount-when="\(min-width: 768px\)">#', $html);
        $this->assertMatchesRegularExpression('#<template data-mount-when="\(min-width: 768px\)">\s*<form method="GET" action="'.preg_quote(route('fop-tasks.index'), '#').'" class="hidden md:flex#', $html);

        // Pemasangnya ada, dan modal tak lagi bergantung pada $refs di dalam
        // dirinya sendiri untuk URL opsi scope infrastruktur.
        $this->assertStringContainsString("this.\$watch('modal.open'", $html);
        // Pembukaan pertama ditunda satu task — tanpa ini @click.away kotak yang
        // baru terpasang menangkap klik pembuka & langsung menutup modal/drawer.
        $this->assertStringContainsString('setTimeout(() => { this.modal.open = true; }, 0);', $html);
        $this->assertStringContainsString('setTimeout(() => { this.filterDrawerOpen = true; }, 0);', $html);
        $this->assertStringContainsString('infraScopeOptionsUrl: '.json_encode(route('fop-tasks.infrastructure-scope-options')), $html);
        $this->assertStringNotContainsString('$refs.infraScopeBox?.dataset', $html);
    }
}
