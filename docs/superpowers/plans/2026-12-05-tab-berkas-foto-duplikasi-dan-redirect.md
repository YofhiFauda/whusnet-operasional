# Tab Berkas: Duplikasi Foto Lapangan + Redirect ke Tab Berkas Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Tab "Dokumen & Berkas" di Detail Pelanggan menampilkan juga foto ODP, foto rumah, foto pemasangan lapangan, foto TTD pelanggan, dan foto bukti speedtest (sudah ada di Tab Survey / Tab Pemasangan, sekarang diduplikasi read-only ke Tab Berkas). Setelah upload dokumen baru (termasuk tipe FAB) lewat modal di Tab Berkas, redirect mendarat kembali di Tab Berkas — bukan Tab Ringkasan.

**Architecture:** UI-only, tanpa model/migration baru. (1) Tambah blok galeri 5 foto inline di section "Dokumen & Berkas" milik `resources/views/customers/show.blade.php`, ambil dari `$customer->surveys()->latest()->first()`, `$customer->installations()->latest()->first()`, `$customer->customerTechnicalDetail`, reuse helper `foto_publik()` dan markup kartu yang sama persis dengan Tab Survey/Pemasangan. (2) `CustomerDocumentController::store()` menambah fragment `#dokumen` ke URL redirect; halaman detail baca `location.hash` saat dimuat (elemen `x-data x-init` kecil, niru pola `#terminate` yang sudah ada) dan panggil `switchTab()` yang sudah ada.

**Tech Stack:** Laravel 13 Blade, Alpine.js 3 (sudah dipakai di halaman ini), PHPUnit 12.

**Spec:** Disepakati langsung di percakapan (brainstorming singkat, tanpa file spec terpisah — perubahan kecil, 2 area kode).

## Global Constraints

- Bahasa kerja: Indonesia (kode, komentar, commit). Komentar baru hanya untuk *kenapa*, bukan *apa*.
- Jangan bikin partial/abstraksi baru untuk hal yang cuma dipakai sekali — ikuti gaya section "Dokumen & Berkas" yang sudah inline di `show.blade.php` (beda dari Tab Survey/Pemasangan yang partial).
- `vendor/bin/pint` sebelum commit tiap task yang ubah PHP.
- Test cukup yang terdampak — JANGAN jalankan full suite (`php artisan test --compact` dengan filter/file saja).
- Redirect pakai pola PRG yang sudah ada (`RedirectsToCustomer` trait) — jangan bikin jalur redirect baru di luar trait itu.

## Review Focus

- **Pelanggan belum punya survey/installation/tech detail sama sekali** (baru didaftarkan, status `registered`) — galeri 5 foto harus tetap render tanpa error (null-safe), tampil sebagai 5 placeholder "Belum diunggah", bukan exception atau section hilang.
- **User tanpa permission `customers.detail.documents.view`** — galeri foto baru ini TIDAK boleh bocor ke user itu; harus tetap kena blok "Akses dokumen dibatasi" yang sudah ada.
- **Upload dokumen gagal validasi** (file terlalu besar / tipe salah) — redirect balik `back()->withErrors()` bawaan Laravel (dari `$request->validate()`), BUKAN lewat `redirectToCustomer()`, jadi fragment `#dokumen` tidak relevan di jalur ini; tidak perlu diubah, tapi perlu dipastikan tidak ikut dipasangi fragment yang salah.
- **Request upload tanpa permission `customers.detail.view`** (fallback branch `RedirectsToCustomer`) — fragment `#dokumen` jangan ditempel ke fallback route (`customers.create` dsb.), karena tab itu tidak ada di halaman fallback.
- **Hash router jalan di hash lain yang sudah dipakai** (`#terminate`) — router generik baru jangan sampai override/konflik dengan `x-init` `#terminate` yang sudah ada di Tab Paket & Layanan; keduanya harus tetap bisa jalan sendiri-sendiri sesuai hash yang cocok.

---

### Task 1: Redirect upload dokumen mendarat di Tab Berkas

**Files:**
- Modify: `app/Http/Controllers/Concerns/RedirectsToCustomer.php`
- Modify: `app/Http/Controllers/CustomerDocumentController.php:67-68`
- Modify: `tests/Feature/CustomerDocumentTest.php` (3 assertion yang sudah ada, baris 58, 99, 106)
- Test: `tests/Feature/CustomerDocumentTest.php` (tambah 1 test baru)

**Interfaces:**
- Produces: `RedirectsToCustomer::redirectToCustomer(Customer $customer, ?string $fallbackRoute = null, ?string $fragment = null): RedirectResponse` — kalau actor punya `customers.detail.view` DAN `$fragment` tidak null, URL hasil `route('customers.show', $customer->id)` ditempeli `'#'.$fragment`. Fallback branch (tanpa `customers.detail.view`) tidak pernah dapat fragment, apa pun nilainya.

- [ ] **Step 1: Tulis failing test — upload dokumen redirect ke `#dokumen`**

Tambah di `tests/Feature/CustomerDocumentTest.php`, setelah `test_technician_can_upload_customer_document`:

```php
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
```

Juga update 3 assertion lama yang sekarang pasti gagal (exact string match, Location header bakal punya fragment):
- Baris 58 (`test_technician_can_upload_customer_document`): `$response->assertRedirect(route('customers.show', $customer->id));` → tambah `.'#dokumen'`.
- Baris 99 & 106 (`test_technician_can_upload_baa_and_bast_documents`): sama, tambah `.'#dokumen'` di kedua `assertRedirect(...)`.

- [ ] **Step 2: Jalankan test, pastikan gagal**

Run: `php artisan test --compact --filter=CustomerDocumentTest`
Expected: 4 test gagal (3 assertion lama yang baru diubah expect fragment yang belum ada, + 1 test baru) — Location header tidak mengandung `#dokumen`.

- [ ] **Step 3: Implement**

`RedirectsToCustomer::redirectToCustomer()` — tambah parameter ke-3 `?string $fragment = null`. Kalau user punya `customers.detail.view`, build URL dari `route('customers.show', $customer->id)`, tempel `'#'.$fragment` hanya kalau `$fragment` tidak null, lalu `redirect()->to($url)`. Fallback branch (`$fallbackRoute`/`back()`) tidak berubah sama sekali.

`CustomerDocumentController::store()` baris 67-68 — ubah pemanggilan jadi `$this->redirectToCustomer($customer, fragment: 'dokumen')->with('success', ...)`.

- [ ] **Step 4: Jalankan test, pastikan lulus**

Run: `php artisan test --compact --filter=CustomerDocumentTest`
Expected: PASS semua.

- [ ] **Step 5: `vendor/bin/pint --dirty --format agent`, lalu commit**

```bash
git add app/Http/Controllers/Concerns/RedirectsToCustomer.php app/Http/Controllers/CustomerDocumentController.php tests/Feature/CustomerDocumentTest.php
git commit -m "fix: redirect upload dokumen pelanggan balik ke Tab Berkas"
```

---

### Task 2: Router hash generik di halaman Detail Pelanggan

**Files:**
- Modify: `resources/views/customers/show.blade.php` (anchor: `<div class="p-2 md:p-6 text-xs" id="details-container">`, sekitar baris 280-282)
- Test: `tests/Feature/CustomerDocumentTest.php` (tambah 1 test — cek markup router ter-render)

**Interfaces:**
- Consumes: fungsi JS `switchTab(tabId)` yang sudah ada di file ini (didefinisikan di `@section('scripts')`).
- Produces: tidak ada interface baru untuk task lain — ini task mandiri (tidak dikonsumsi Task 3).

- [ ] **Step 1: Tulis failing test — markup router hash ada di halaman**

Tambah di `tests/Feature/CustomerDocumentTest.php`:

```php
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
```

- [ ] **Step 2: Jalankan test, pastikan gagal**

Run: `php artisan test --compact --filter=test_customer_detail_page_has_generic_hash_tab_router`
Expected: FAIL — teks `window.location.hash` belum ada di halaman.

- [ ] **Step 3: Implement**

Di `resources/views/customers/show.blade.php`, tepat sebelum `<!-- TAB 1: RINGKASAN (OVERVIEW) -->` (di dalam `#details-container`, sebelum tab pertama), tambah elemen kosong yang hanya untuk baca hash:

```blade
{{-- Router hash generik: dipakai redirect sehabis aksi (mis. upload
     dokumen) yang nempelin "#<tab-id>" di URL supaya halaman ini mendarat
     langsung di tab yang relevan, bukan selalu Ringkasan. Niru pola
     x-init '#terminate' di Tab Paket & Layanan (bagian "Putus Langganan")
     — x-init dijamin jalan SETELAH Alpine siap, beda dari taruh langsung
     di <script> biasa yang bisa duluan dari Alpine.store ter-registrasi
     (lihat mountTab() di @section('scripts')). --}}
<div x-data x-init="
    const hashTab = window.location.hash.slice(1);
    if (hashTab && document.getElementById('tab-content-' + hashTab)) {
        switchTab(hashTab);
    }
"></div>
```

- [ ] **Step 4: Jalankan test, pastikan lulus**

Run: `php artisan test --compact --filter=CustomerDocumentTest`
Expected: PASS semua (termasuk test Task 1).

- [ ] **Step 5: `vendor/bin/pint --dirty --format agent`, lalu commit**

```bash
git add resources/views/customers/show.blade.php tests/Feature/CustomerDocumentTest.php
git commit -m "feat: tambah router hash generik di Detail Pelanggan untuk deep-link tab"
```

---

### Task 3: Duplikasi 5 foto lapangan ke Tab Berkas

**Files:**
- Modify: `resources/views/customers/show.blade.php` (section "TAB 12: DOKUMEN & BERKAS", sekitar baris 1699-1718 — tambah blok baru setelah header card "LAMPIRAN DOKUMEN PENDUKUNG", sebelum `@if($customer->documents->isNotEmpty())`)
- Test: `tests/Feature/CustomerDocumentTest.php` (tambah 2 test)

**Interfaces:**
- Consumes: `App\Models\Customer::surveys(): HasMany` (kolom `survey_photo`, `house_photo`), `Customer::installations(): HasMany` (kolom `installation_photo`, `signature_photo`), `Customer::customerTechnicalDetail(): HasOne` (kolom `speedtest_photo`), helper `foto_publik(?string $path): ?string` (`app/Helpers/helpers.php:67`).

- [ ] **Step 1: Tulis failing test — 5 label foto tampil di Tab Berkas**

Tambah di `tests/Feature/CustomerDocumentTest.php`:

```php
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
    $response->assertSeeInOrder([
        'Foto ODP (Survey)',
        'Foto Rumah Pelanggan',
        'FOTO PEMASANGAN LAPANGAN',
        'FOTO TTD PELANGGAN',
        'FOTO BUKTI SPEED TEST',
    ]);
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
    $response->assertSee('Belum diunggah');
}
```

Catatan: cek dulu nama kolom aktual tabel `customer_surveys`, `installations` (atau nama tabel installations yang benar — cek `Customer::installations()` di `app/Models/Customer.php:581`) dan `customer_technical_details` lewat `database-schema` sebelum `create([...])` — kalau ada kolom wajib lain (`customer_id` sudah otomatis dari relasi `create()`), isi nilai minimal yang valid supaya tidak kena constraint DB.

- [ ] **Step 2: Jalankan test, pastikan gagal**

Run: `php artisan test --compact --filter=CustomerDocumentTest`
Expected: 2 test baru gagal — label-label foto belum ada di Tab Berkas (baru ada di Tab Survey/Pemasangan).

- [ ] **Step 3: Implement**

Di `resources/views/customers/show.blade.php`, dalam blok `<!-- TAB 12: DOKUMEN & BERKAS -->`, di dalam `@if(auth()->user()->hasPermission('customers.detail.documents.view'))`, SEBELUM `@if($customer->documents->isNotEmpty())`, tambah:

```blade
@php
    $latestSurveyForBerkas = $customer->surveys()->latest()->first();
    $latestInstallationForBerkas = $customer->installations()->latest()->first();
    $techForBerkas = $customer->customerTechnicalDetail;
@endphp

{{-- Duplikasi read-only dari Tab Survey & Tab Pemasangan — satu tempat
     buat verifikasi cepat tanpa pindah tab. Sumber data TETAP di survey
     terakhir/installation terakhir/customerTechnicalDetail, bukan kolom
     baru — jangan bikin tabel/kolom duplikat buat ini. --}}
<div>
    <span class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-2">FOTO LAPANGAN (SURVEY & PEMASANGAN)</span>
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
        @foreach ([
            ['path' => $latestSurveyForBerkas?->survey_photo, 'title' => 'Foto ODP (Survey)', 'icon' => 'fa-network-wired'],
            ['path' => $latestSurveyForBerkas?->house_photo, 'title' => 'Foto Rumah Pelanggan', 'icon' => 'fa-house-user'],
            ['path' => $latestInstallationForBerkas?->installation_photo, 'title' => 'FOTO PEMASANGAN LAPANGAN', 'icon' => 'fa-wifi'],
            ['path' => $latestInstallationForBerkas?->signature_photo, 'title' => 'FOTO TTD PELANGGAN', 'icon' => 'fa-signature'],
            ['path' => $techForBerkas?->speedtest_photo, 'title' => 'FOTO BUKTI SPEED TEST', 'icon' => 'fa-gauge-high'],
        ] as $photo)
            <div class="border border-slate-200 dark:border-slate-700 rounded-lg p-3 bg-slate-50 dark:bg-slate-900/40 text-center">
                @php $url = foto_publik($photo['path']); @endphp
                @if($url)
                    <div class="h-32 rounded mb-2 overflow-hidden bg-slate-200 dark:bg-slate-700">
                        <img src="{{ $url }}" alt="{{ $photo['title'] }}" class="w-full h-32 object-cover">
                    </div>
                    <span class="block text-xs font-bold text-slate-800 dark:text-slate-200">{{ $photo['title'] }}</span>
                    <a href="{{ $url }}" target="_blank" class="text-[10px] text-sky-600 font-bold hover:underline">Lihat Full Resolusi ↗</a>
                @elseif($photo['path'])
                    <div class="h-32 bg-slate-200 dark:bg-slate-700 rounded mb-2 flex flex-col items-center justify-center text-slate-500">
                        <i class="fa-solid fa-triangle-exclamation text-3xl mb-1 text-yellow-500"></i>
                        <span class="text-[10px] font-mono">FILE TIDAK ADA</span>
                    </div>
                    <span class="block text-xs font-bold text-slate-800 dark:text-slate-200">{{ $photo['title'] }}</span>
                    <span class="text-[10px] text-yellow-600 dark:text-yellow-400 font-semibold">Berkas hilang di penyimpanan</span>
                @else
                    <div class="h-32 bg-slate-200 dark:bg-slate-700 rounded mb-2 flex flex-col items-center justify-center text-slate-500">
                        <i class="fa-solid {{ $photo['icon'] }} text-3xl mb-1 text-slate-400"></i>
                        <span class="text-[10px] font-mono">TIDAK ADA FILE</span>
                    </div>
                    <span class="block text-xs font-bold text-slate-800 dark:text-slate-200">{{ $photo['title'] }}</span>
                    <span class="text-[10px] text-slate-400 font-semibold">Belum diunggah</span>
                @endif
            </div>
        @endforeach
    </div>
</div>
```

- [ ] **Step 4: Jalankan test, pastikan lulus**

Run: `php artisan test --compact --filter=CustomerDocumentTest`
Expected: PASS semua (termasuk Task 1 & 2).

- [ ] **Step 5: `vendor/bin/pint --dirty --format agent`, lalu commit**

```bash
git add resources/views/customers/show.blade.php tests/Feature/CustomerDocumentTest.php
git commit -m "feat: duplikasi foto ODP/rumah/pemasangan/TTD/speedtest ke Tab Berkas"
```

---

### Task 4: Verifikasi gabungan manual (tanpa kode)

**Files:** tidak ada (verifikasi UI).

- [ ] **Step 1:** `npm run build` (atau pastikan `composer dev`/`npm run dev` jalan) supaya aset ter-build — perubahan ini Blade murni, tidak sentuh Alpine plugin baru, tapi tetap wajib build sebelum lihat di browser.
- [ ] **Step 2:** Buka Detail Pelanggan yang punya data survey + installation lengkap → buka Tab Berkas → cek 5 foto baru tampil di atas daftar dokumen upload, dan tombol "Lihat Full Resolusi" tiap foto berfungsi.
- [ ] **Step 3:** Upload dokumen baru (pilih tipe FAB) lewat modal di Tab Berkas → submit → pastikan halaman mendarat dengan Tab Berkas yang aktif (bukan Ringkasan), dan dokumen baru langsung kelihatan di grid "LAMPIRAN DOKUMEN PENDUKUNG".
- [ ] **Step 4:** Buka Detail Pelanggan lain yang punya pending "Request Putus Langganan" via link `#terminate` → pastikan router hash baru TIDAK mengganggu — tetap jatuh ke Tab Paket & Layanan seperti sebelumnya (Review Focus poin 5).
