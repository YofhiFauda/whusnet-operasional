<?php

namespace Tests\Feature;

use App\Enums\ScopeType;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\CustomerDocument;
use App\Models\Permission;
use App\Models\Pop;
use App\Models\Role;
use App\Models\User;
use App\Models\UserRoleScope;
use App\Models\UserRoleScopeTarget;
use Database\Seeders\ActionSeeder;
use Database\Seeders\FeatureSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CustomerDocumentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(FeatureSeeder::class);
        $this->seed(ActionSeeder::class);
        $this->seed(RoleSeeder::class);
        $this->seed(PermissionSeeder::class);
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_technician_can_upload_customer_document(): void
    {
        // FileUploadService::uploadCustomerRegistrationDoc() dkk nulis ke disk
        // 'public', bukan 'local' — fake disk harus samain biar assertExists match.
        Storage::fake('public');

        $pop = $this->createPop('DOC1');
        $helpdesk = $this->createUserWithRole('Helpdesk');
        $helpdesk->pops()->attach($pop->id);
        $this->grantPopScope($helpdesk, $pop);
        $customer = $this->createCustomer($pop, 'TEST-DOC-001');

        $response = $this->actingAs($helpdesk)
            ->from(route('customers.show', $customer->id))
            ->post(route('customers.documents.store', $customer->id), [
                'document_type' => 'rumah',
                'document_file' => UploadedFile::fake()->image('rumah.jpg'),
            ]);

        $response->assertRedirect(route('customers.show', $customer->id).'#dokumen');

        $document = CustomerDocument::firstOrFail();
        $this->assertSame($customer->id, $document->customer_id);
        $this->assertSame('rumah', $document->document_type->value);
        $this->assertSame($helpdesk->id, $document->uploaded_by);
        Storage::disk('public')->assertExists($document->file_path);

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $helpdesk->id,
            'module' => 'Dokumen Pelanggan',
            'action' => 'upload',
            'auditable_type' => CustomerDocument::class,
            'auditable_id' => $document->id,
        ]);

        $auditLog = AuditLog::where('auditable_type', CustomerDocument::class)
            ->where('auditable_id', $document->id)
            ->where('action', 'upload')
            ->firstOrFail();

        $this->assertNull($auditLog->old_values);
        $this->assertSame($customer->id, $auditLog->new_values['customer_id']);
        $this->assertSame('rumah', $auditLog->new_values['document_type']);
    }

    public function test_upload_document_redirects_to_dokumen_tab(): void
    {
        Storage::fake('public');

        $pop = $this->createPop('DOC11');
        $helpdesk = $this->createUserWithRole('Helpdesk');
        $helpdesk->pops()->attach($pop->id);
        $this->grantPopScope($helpdesk, $pop);
        $customer = $this->createCustomer($pop, 'TEST-DOC-011');

        $this->actingAs($helpdesk)
            ->post(route('customers.documents.store', $customer->id), [
                'document_type' => 'fab',
                'document_file' => UploadedFile::fake()->image('fab.jpg'),
            ])
            ->assertRedirect(route('customers.show', $customer->id).'#dokumen');
    }

    public function test_technician_can_upload_baa_and_bast_documents(): void
    {
        Storage::fake('public');

        $pop = $this->createPop('DOC10');
        $helpdesk = $this->createUserWithRole('Helpdesk');
        $helpdesk->pops()->attach($pop->id);
        $this->grantPopScope($helpdesk, $pop);
        $customer = $this->createCustomer($pop, 'TEST-DOC-010');

        $this->actingAs($helpdesk)
            ->post(route('customers.documents.store', $customer->id), [
                'document_type' => 'baa',
                'document_file' => UploadedFile::fake()->create('baa.pdf', 10, 'application/pdf'),
            ])
            ->assertRedirect(route('customers.show', $customer->id).'#dokumen');

        $this->actingAs($helpdesk)
            ->post(route('customers.documents.store', $customer->id), [
                'document_type' => 'bast',
                'document_file' => UploadedFile::fake()->create('bast.pdf', 10, 'application/pdf'),
            ])
            ->assertRedirect(route('customers.show', $customer->id).'#dokumen');

        $baa = CustomerDocument::where('document_type', 'baa')->firstOrFail();
        $bast = CustomerDocument::where('document_type', 'bast')->firstOrFail();
        Storage::disk('public')->assertExists($baa->file_path);
        Storage::disk('public')->assertExists($bast->file_path);

        $this->actingAs($helpdesk)
            ->get(route('customers.show', $customer->id))
            ->assertOk()
            ->assertSee('Berita Acara Aktivasi (BAA)')
            ->assertSee('Berita Acara Serah Terima (BAST)');
    }

    public function test_customer_document_is_visible_on_customer_detail_for_permitted_user(): void
    {
        Storage::fake('local');

        $pop = $this->createPop('DOC2');
        $user = $this->createUserWithRole('NOC');
        $user->pops()->attach($pop->id);
        $this->grantPopScope($user, $pop);
        $customer = $this->createCustomer($pop, 'TEST-DOC-002');

        $document = $this->createDocument($customer, $user, 'rumah');

        $response = $this->actingAs($user)
            ->get(route('customers.show', $customer->id));

        $response->assertStatus(200);
        $response->assertSee('LAMPIRAN DOKUMEN PENDUKUNG');
        $response->assertSee('Foto Rumah');
        $response->assertSee(route('customers.documents.show', $document->id));
    }

    /**
     * Laporan user 2026-11-14: Dokumen FAB (PDF, disimpan di disk public saat
     * Registrasi) tidak bisa dipratinjau di tab Dokumen & Berkas — kartu PDF
     * cuma ikon statis. Sekarang kartu memuat thumbnail <object> PDF dan
     * membuka modal pratinjau dengan URL dari server.
     */
    public function test_dokumen_fab_pdf_bisa_dipratinjau_di_tab_dokumen(): void
    {
        Storage::fake('public');

        $pop = $this->createPop('DOC9');
        $user = $this->createUserWithRole('NOC');
        $user->pops()->attach($pop->id);
        $this->grantPopScope($user, $pop);
        $customer = $this->createCustomer($pop, 'TEST-DOC-009');

        $path = 'registrations/fab/fab_TEST-DOC-009.pdf';
        Storage::disk('public')->put($path, '%PDF-1.7 fake');
        $document = CustomerDocument::create([
            'customer_id' => $customer->id,
            'document_type' => 'fab',
            'file_path' => $path,
            'uploaded_by' => $user->id,
        ]);
        $documentUrl = route('customers.documents.show', $document->id);

        $this->actingAs($user)
            ->get(route('customers.show', $customer->id))
            ->assertOk()
            ->assertSee('Formulir Akan Berlangganan Bisnis (FAB)')
            ->assertSee('data-url="'.$documentUrl.'"', false)
            ->assertSee('data-image="0"', false)
            ->assertSee('<object data="'.$documentUrl.'#toolbar=0', false)
            ->assertSee('id="document-preview-modal"', false);

        $this->actingAs($user)
            ->get($documentUrl)
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_tab_berkas_duplikasi_foto_survey_dan_pemasangan(): void
    {
        Storage::fake('public');

        $pop = $this->createPop('DOC13');
        $user = $this->createUserWithRole('NOC');
        $user->pops()->attach($pop->id);
        $this->grantPopScope($user, $pop);
        $customer = $this->createCustomer($pop, 'TEST-DOC-013');

        Storage::disk('public')->put('survey/odp.jpg', 'fake');
        Storage::disk('public')->put('survey/rumah.jpg', 'fake');
        Storage::disk('public')->put('installation/pasang.jpg', 'fake');
        Storage::disk('public')->put('installation/ttd.jpg', 'fake');
        Storage::disk('public')->put('installation/speedtest.jpg', 'fake');

        $customer->surveys()->create([
            'survey_status' => 'completed',
            'survey_photo' => 'survey/odp.jpg',
            'house_photo' => 'survey/rumah.jpg',
        ]);
        $customer->installations()->create([
            'installation_photo' => 'installation/pasang.jpg',
            'signature_photo' => 'installation/ttd.jpg',
        ]);
        $customer->customerTechnicalDetail()->create([
            'speedtest_photo' => 'installation/speedtest.jpg',
        ]);

        $response = $this->actingAs($user)->get(route('customers.show', $customer->id));

        $response->assertOk();

        // Foto-foto ini SUDAH tampil di Tab Survey/Pemasangan sebelum task ini
        // — assertSee biasa gak membuktikan apa-apa (template x-if Alpine tetap
        // ter-render mentah di HTML awal). Yang dibuktikan di sini: kartu foto
        // yang sama muncul 2x (tab asal + duplikasi di Tab Berkas). Per kartu
        // URL-nya muncul 3x (<img src> + data-url thumbnail + data-url tombol
        // "Lihat Foto", sejak pratinjau foto jadi modal 2026-12-08) → 6x.
        $html = $response->getContent();
        foreach (['survey/odp.jpg', 'survey/rumah.jpg', 'installation/pasang.jpg', 'installation/ttd.jpg', 'installation/speedtest.jpg'] as $path) {
            $this->assertSame(6, substr_count($html, asset('storage/'.$path)), "Foto {$path} harus muncul di 2 kartu (tab asal + duplikasi Tab Berkas).");
        }
    }

    /**
     * Foto survey & pemasangan dulu dibuka lewat link "Lihat Full Resolusi ↗"
     * ke tab baru (permintaan user 2026-12-08: preview foto harus modal, sama
     * seperti dokumen di Tab Berkas). Yang dibuktikan: tiap foto yang ada
     * dirender sebagai pemicu modal (data-url + data-image="1"), tidak ada lagi
     * link tab baru langsung ke foto, dan modalnya ikut dirender — termasuk di
     * halaman customers.fieldwork yang juga memakai partial Tab Pemasangan.
     */
    public function test_foto_survey_dan_pemasangan_dipratinjau_lewat_modal(): void
    {
        Storage::fake('public');

        $pop = $this->createPop('DOC16');
        $user = $this->createUserWithRole('NOC');
        $user->pops()->attach($pop->id);
        $this->grantPopScope($user, $pop);
        $customer = $this->createCustomer($pop, 'TEST-DOC-016');

        Storage::disk('public')->put('survey/odp.jpg', 'fake');
        Storage::disk('public')->put('installation/pasang.jpg', 'fake');
        $customer->surveys()->create([
            'survey_status' => 'completed',
            'survey_photo' => 'survey/odp.jpg',
        ]);
        $customer->installations()->create([
            'installation_photo' => 'installation/pasang.jpg',
        ]);

        $odpUrl = asset('storage/survey/odp.jpg');
        $pasangUrl = asset('storage/installation/pasang.jpg');

        $html = $this->actingAs($user)->get(route('customers.show', $customer->id))
            ->assertOk()
            ->assertSee('id="document-preview-modal"', false)
            ->assertSee('function openDocumentPreview', false)
            ->assertDontSee('Lihat Full Resolusi')
            ->getContent();

        foreach ([$odpUrl, $pasangUrl] as $url) {
            // 2 kartu (tab asal + Tab Berkas) × 2 pemicu (thumbnail + "Lihat Foto").
            $this->assertSame(4, substr_count($html, 'data-url="'.$url.'"'), "Foto {$url} harus membuka modal.");
            $this->assertStringNotContainsString('href="'.$url.'"', $html, "Foto {$url} tidak boleh lagi link langsung ke tab baru.");
        }
        $this->assertSame(1, substr_count($html, 'id="document-preview-modal"'), 'Modal pratinjau cukup satu per halaman.');

        $this->actingAs($user)->get(route('customers.fieldwork', $customer->id))
            ->assertOk()
            ->assertSee('data-url="'.$pasangUrl.'"', false)
            ->assertSee('id="document-preview-modal"', false)
            ->assertSee('function openDocumentPreview', false);
    }

    /**
     * Review akhir branch eb480d75 (Minor #1): Tab Berkas sempat query ulang
     * `->surveys()->latest()->first()` / `->installations()->latest()->first()`
     * (urut by created_at), BEDA sama Ringkasan (CustomerController::show()
     * pakai `sortByDesc('id')` dari koleksi yang SUDAH di-load lewat
     * `$customer->load([...])`). Fix: Tab Berkas reuse `$latestSurvey`/
     * `$latestInstallation` yang controller sudah hitung & kirim ke view,
     * bukan query sendiri — otomatis konsisten tie-break-nya DAN gak nambah
     * 2 query per page load.
     *
     * Dicoba dulu buktiin lewat skenario 2 baris survey/installation dengan
     * created_at sama (buat buktiin tie-break beneran beda) — GAGAL dipakai:
     * `_survey.blade.php`/`_installation.blade.php` yang me-loop SEMUA
     * record (bukan cuma whichever dipilih variabel $latest*) sudah CRASH
     * sendiri (500, `LazyLoadingViolationException` pada `$survey->technician`)
     * begitu ada ≥2 baris survey ATAU ≥2 baris installation untuk satu
     * pelanggan — bug PRE-EXISTING, di luar scope PR ini, dilaporkan ke user
     * (lihat progress.md final review), BUKAN dites/diperbaiki di sini.
     * Jadi pembuktian konsistensi di sini dilakukan lewat jumlah query
     * (Tab Berkas tidak boleh menembak query baru ke customer_surveys/
     * customer_installations — keduanya harus reuse hasil eager load).
     */
    public function test_tab_berkas_reuse_variabel_latest_survey_dan_installation_dari_controller(): void
    {
        Storage::fake('public');

        $pop = $this->createPop('DOC15');
        $user = $this->createUserWithRole('NOC');
        $user->pops()->attach($pop->id);
        $this->grantPopScope($user, $pop);
        $customer = $this->createCustomer($pop, 'TEST-DOC-015');

        Storage::disk('public')->put('survey/odp.jpg', 'fake');
        $customer->surveys()->create([
            'survey_status' => 'completed',
            'survey_photo' => 'survey/odp.jpg',
        ]);
        Storage::disk('public')->put('installation/pasang.jpg', 'fake');
        $customer->installations()->create([
            'installation_photo' => 'installation/pasang.jpg',
        ]);

        DB::enableQueryLog();
        $response = $this->actingAs($user)->get(route('customers.show', $customer->id));
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $response->assertOk();

        $surveyQueries = array_filter($queries, fn ($q) => str_contains($q['query'], 'customer_surveys'));
        $installationQueries = array_filter($queries, fn ($q) => str_contains($q['query'], 'customer_installations'));

        // customer_surveys: HANYA eager load (Tab Survey & Tab Berkas
        // sekarang dua-duanya reuse properti $customer->surveys, bug crash
        // multi-survey ADHOC 2026-12-05 juga sekaligus membenahi ini).
        // customer_installations: eager load + 1 query lain di luar scope
        // tab ini (cek "Perangkat Tambahan").
        $this->assertCount(1, $surveyQueries, 'Tab Berkas harus reuse $latestSurvey dari controller, bukan query ulang customer_surveys.');
        $this->assertCount(2, $installationQueries, 'Tab Berkas harus reuse $latestInstallation dari controller, bukan query ulang customer_installations.');

        // Foto tetap benar-benar terduplikasi (2 kartu: tab asal + Tab Berkas,
        // 3x URL per kartu: img + 2 pemicu modal), bukan cuma soal jumlah query.
        $html = $response->getContent();
        $this->assertSame(6, substr_count($html, asset('storage/survey/odp.jpg')));
        $this->assertSame(6, substr_count($html, asset('storage/installation/pasang.jpg')));
    }

    public function test_tab_berkas_foto_placeholder_saat_belum_ada_survey_dan_pemasangan(): void
    {
        Storage::fake('public');

        $pop = $this->createPop('DOC14');
        $user = $this->createUserWithRole('NOC');
        $user->pops()->attach($pop->id);
        $this->grantPopScope($user, $pop);
        $customer = $this->createCustomer($pop, 'TEST-DOC-014');

        $response = $this->actingAs($user)->get(route('customers.show', $customer->id));

        $response->assertOk();
        $response->assertSee('FOTO BUKTI SPEED TEST');
        // Review akhir (Minor #5): 1 assertSee gak buktiin SEMUA 5 kartu
        // placeholder — cuma kartu pertama yang ketemu. 'Belum diunggah'
        // HANYA muncul di galeri Tab Berkas kalau survey/installation kosong
        // (Tab Survey/Pemasangan sendiri fallback ke pesan beda, "Belum Ada
        // Data Survey/Pemasangan", bukan per-kartu) — jadi hitungannya murni
        // milik 5 kartu Tab Berkas.
        $this->assertSame(5, substr_count($response->getContent(), 'Belum diunggah'));
    }

    /**
     * Review akhir (Minor #5): branch "FILE TIDAK ADA" (path kesimpan di DB
     * tapi file beneran udah gak ada di disk) belum ada test.
     */
    public function test_tab_berkas_foto_file_tidak_ada_saat_path_tersimpan_tapi_file_hilang(): void
    {
        Storage::fake('public');

        $pop = $this->createPop('DOC16');
        $user = $this->createUserWithRole('NOC');
        $user->pops()->attach($pop->id);
        $this->grantPopScope($user, $pop);
        $customer = $this->createCustomer($pop, 'TEST-DOC-016');

        // Path tersimpan di kolom, tapi filenya SENGAJA tidak pernah ditaruh
        // di disk fake — foto_publik() harus balik null, bukan URL 404.
        $customer->surveys()->create([
            'survey_status' => 'completed',
            'survey_photo' => 'survey/hilang.jpg',
        ]);

        $response = $this->actingAs($user)->get(route('customers.show', $customer->id));

        $response->assertOk();
        $response->assertSee('Foto ODP (Survey)');
        $response->assertSee('FILE TIDAK ADA');
        $response->assertSee('Berkas hilang di penyimpanan');
    }

    public function test_customer_detail_page_has_generic_hash_tab_router(): void
    {
        Storage::fake('local');

        $pop = $this->createPop('DOC12');
        $user = $this->createUserWithRole('NOC');
        $user->pops()->attach($pop->id);
        $this->grantPopScope($user, $pop);
        $customer = $this->createCustomer($pop, 'TEST-DOC-012');

        $this->actingAs($user)
            ->get(route('customers.show', $customer->id))
            ->assertOk()
            ->assertSee('window.location.hash', false);
    }

    public function test_user_without_document_permission_cannot_access_customer_document(): void
    {
        Storage::fake('local');

        $pop = $this->createPop('DOC3');
        $finance = $this->createUserWithRole('Atasan');
        $technician = $this->createUserWithRole('Teknisi');
        $customer = $this->createCustomer($pop, 'TEST-DOC-003');

        $document = $this->createDocument($customer, $technician, 'kontrak');

        $response = $this->actingAs($finance)
            ->get(route('customers.documents.show', $document->id));

        $response->assertStatus(403);
    }

    public function test_user_without_document_permission_does_not_see_documents_on_detail(): void
    {
        Storage::fake('local');

        $pop = $this->createPop('DOC4');
        $finance = $this->createUserWithRole('Atasan');
        $technician = $this->createUserWithRole('Teknisi');
        $customer = $this->createCustomer($pop, 'TEST-DOC-004');

        $this->createDocument($customer, $technician, 'survey');

        // Review branch final (eb480d75): pelanggan ini juga dikasih foto
        // survey beneran — buktikan galeri duplikasi Tab Berkas (ADHOC
        // foto ODP/rumah/pemasangan/TTD/speedtest) TIDAK bocor ke user
        // tanpa `customers.detail.documents.view`, bukan cuma daftar
        // dokumen upload manual yang sudah dites sebelumnya.
        Storage::fake('public');
        Storage::disk('public')->put('survey/odp-leak-check.jpg', 'fake');
        $customer->surveys()->create([
            'survey_status' => 'completed',
            'survey_photo' => 'survey/odp-leak-check.jpg',
        ]);

        $response = $this->actingAs($finance)
            ->get(route('customers.show', $customer->id));

        $response->assertStatus(200);
        $response->assertSee('Akses dokumen dibatasi');
        $response->assertDontSee('Foto Survey');
        $response->assertDontSee('Upload Dokumen');
        // Header baru doang yang boleh diklaim: Tab Survey asli (pre-existing,
        // di luar scope perubahan ini) pakai permission beda
        // (customers.detail.survey.view) dan TETAP nampilin foto ini ke Atasan
        // — itu bukan kebocoran dari galeri duplikasi, jangan diklaim diperbaiki
        // di sini (lihat progress.md, "Declined to judge" di review akhir).
        $response->assertDontSee('FOTO LAPANGAN (SURVEY & PEMASANGAN)');
    }

    /**
     * Review akhir (Minor #6): belum ada test yang membuktikan fallback
     * `redirectToCustomer()` (actor tanpa `customers.detail.view`) TIDAK
     * ikut dapat fragment `#dokumen` — fallback-nya `back()`, gak ada Tab
     * Berkas di halaman manapun yang dia balik ke sana.
     */
    public function test_upload_document_oleh_role_tanpa_detail_view_redirect_back_tanpa_fragment(): void
    {
        Storage::fake('public');

        $role = Role::create(['name' => 'Upload Only', 'code' => 'upload-only-'.uniqid(), 'is_system' => false]);
        $role->permissions()->attach(Permission::where('code', 'customers.detail.documents.upload')->firstOrFail());
        $uploader = User::factory()->create(['role_id' => $role->id, 'status' => 'active']);
        $this->assertFalse($uploader->hasPermission('customers.detail.view'));

        $pop = $this->createPop('DOC17');
        $uploader->pops()->attach($pop->id);
        $this->grantPopScope($uploader, $pop);
        $customer = $this->createCustomer($pop, 'TEST-DOC-017');

        $referer = route('customers.index');

        $this->actingAs($uploader)
            ->from($referer)
            ->post(route('customers.documents.store', $customer->id), [
                'document_type' => 'fab',
                'document_file' => UploadedFile::fake()->image('fab.jpg'),
            ])
            ->assertRedirect($referer);
    }

    /**
     * Review akhir (Minor #6): upload gagal validasi (document_type kosong)
     * lewat `$request->validate()` bawaan Laravel → `back()->withErrors()`,
     * TIDAK pernah lewat `redirectToCustomer()` sama sekali — buktikan
     * gak ikut kebawa fragment `#dokumen` yang gak relevan di jalur ini.
     */
    public function test_upload_document_gagal_validasi_redirect_back_tanpa_fragment(): void
    {
        Storage::fake('public');

        $pop = $this->createPop('DOC18');
        $helpdesk = $this->createUserWithRole('Helpdesk');
        $helpdesk->pops()->attach($pop->id);
        $this->grantPopScope($helpdesk, $pop);
        $customer = $this->createCustomer($pop, 'TEST-DOC-018');

        $referer = route('customers.show', $customer->id);

        $response = $this->actingAs($helpdesk)
            ->from($referer)
            ->post(route('customers.documents.store', $customer->id), [
                'document_type' => '',
                'document_file' => UploadedFile::fake()->image('x.jpg'),
            ]);

        $response->assertRedirect($referer);
        $response->assertSessionHasErrors('document_type');
        $this->assertDatabaseMissing('customer_documents', ['customer_id' => $customer->id]);
    }

    public function test_user_without_upload_permission_cannot_upload_customer_document(): void
    {
        Storage::fake('local');

        $pop = $this->createPop('DOC5');
        $technician = $this->createUserWithRole('Teknisi');
        $customer = $this->createCustomer($pop, 'TEST-DOC-005');

        $response = $this->actingAs($technician)
            ->post(route('customers.documents.store', $customer->id), [
                'document_type' => 'pemasangan',
                'document_file' => UploadedFile::fake()->image('installation.jpg'),
            ]);

        $response->assertStatus(403);
        $this->assertDatabaseMissing('customer_documents', [
            'customer_id' => $customer->id,
        ]);
    }

    private function createPop(string $code): Pop
    {
        return Pop::create([
            'code' => $code,
            'pop_code' => $code,
            'registration_prefix' => 'C',
            'cid_prefix' => 'D',
            'name' => 'Region '.$code,
            'type' => 'cabang',
            'status' => 'active',
        ]);
    }

    private function createCustomer(Pop $pop, string $code): Customer
    {
        return Customer::create([
            'customer_code' => $code,
            'full_name' => 'Customer Document '.$code,
            'primary_phone' => '0812345678',
            'pop_id' => $pop->id,
            'status' => 'installed',
            'data_completeness_status' => 'draft',
            'registration_date' => now(),
        ]);
    }

    private function createUserWithRole(string $roleName): User
    {
        $user = User::factory()->create();
        $role = Role::where('name', $roleName)->firstOrFail();
        $user->role_id = $role->id;
        $user->save();

        return $user;
    }

    private function grantPopScope(User $user, Pop $pop): void
    {
        $scope = UserRoleScope::create([
            'user_id' => $user->id,
            'role_id' => $user->role_id,
            'scope_type' => ScopeType::SELECTED_POP,
        ]);
        UserRoleScopeTarget::create([
            'user_role_scope_id' => $scope->id,
            'pop_id' => $pop->id,
        ]);
    }

    private function createDocument(Customer $customer, User $uploader, string $type): CustomerDocument
    {
        $path = "customer-documents/{$customer->id}/{$type}.jpg";
        Storage::disk('local')->put($path, 'fake-document');

        return CustomerDocument::create([
            'customer_id' => $customer->id,
            'document_type' => $type,
            'file_path' => $path,
            'uploaded_by' => $uploader->id,
        ]);
    }
}
