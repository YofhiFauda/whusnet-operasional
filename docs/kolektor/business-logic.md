# Business Logic — Modul Kolektor

Semua logika uang ada di service, bukan controller. Controller tipis: validasi request, resolusi aktor, delegasi, redirect.

| Service | Tanggung jawab |
|---|---|
| `CollectorWorklistService` | Satu-satunya sumber "tagihan mana yang boleh ditagih" — `dueInvoices()` (kolektor, periode sudah berjalan) & `outstandingInvoices()` (admin, tanpa filter periode) |
| `CollectorPaymentService` | Pencatatan batch pembayaran: validasi baris, transaksi all-or-nothing, idempotency, notifikasi pop_admin |
| `CollectorBalanceService` | Dua angka uang (saldo & kurang setor) + jejak Region kolektor untuk gerbang visibilitas |
| `CollectorDepositService` | Siklus hidup setoran: setor → cross check → terverifikasi / kurang setor / lebih setor → lunas / hapus buku |
| `CollectorVisitService` | Catatan kunjungan (termasuk yang gagal) + laporan aging |
| `App\Traits\RecordsCollectorBatch` | Bentuk I/O batch pembayaran, dipakai bersama controller admin & kolektor |

---

## 1. Kapan Boleh Ditagih — berbasis periode (2026-09-23)

Tagihan boleh ditagih kolektor begitu **periodenya berjalan**: `billing_period <= bulan ini`. Tagihan bulanan terbit tanggal 1 → hari itu juga muncul di Worklist; batas bayar riil akhir bulan; mulai tanggal 1 bulan berikutnya jadi piutang (`Invoice::isPiutang()`). `due_date` cuma label UI dan **tidak** dibaca Worklist.

> Dulu (s.d. 2026-09-22) pakai jendela `config('billing.collector_due_window_days')` = `due_date <= hari ini + 7`. Dihapus karena membandingkan tanggal yang sudah tak bermakna, dan menyimpang dari aturan piutang yang berbasis periode. Jangan dihidupkan lagi.

Aturan yang tetap berlaku:

1. **Seleksi per PELANGGAN, tampilan per INVOICE.** Pelanggan masuk daftar kalau punya **minimal satu** tagihan belum lunas dengan periode sudah berjalan. Begitu masuk, **seluruh** tagihan tertunggaknya ikut tampil. Kalau tidak begitu, tunggakan lama dan tagihan berjalan pecah ke dua kunjungan, padahal kolektor cuma lewat sebulan sekali.
2. **Filter ini BUKAN pencegah "nagih 2× ke pelanggan sama".** Dobel tagih sudah tertutup struktural: bayar → `remaining_amount` turun → lunas → invoice keluar dari daftar; ditambah penolakan di `CollectorPaymentService::validateRows()` untuk invoice `lunas`/`batal` dan nominal melebihi sisa. Yang dicegah filter adalah **nagih tagihan yang periodenya belum dimulai**.

**Worksheet Admin sengaja TANPA filter periode** — admin bukan pengetuk pintu, dia butuh gambaran penuh untuk cross check.

---

## 2. Pencatatan Pembayaran

Satu endpoint logika, dua jalur masuk:

| Jalur | Rute | Sumber `$collector` | Digerbang |
|---|---|---|---|
| Admin bayar mewakili | `POST /payment-batches/{collector}` | route parameter | `payments.create` |
| Kolektor bayar sendiri | `POST /collector-worklist/pay` | `auth()->user()` | `kolektor.pay` |

> **Kenapa rute kolektor tanpa parameter.** Begitu kolektor boleh mengirim id kolektor, kolektor A bisa mencatat pembayaran atas nama kolektor B — dan saldo/setoran keduanya langsung tak bisa dipercaya.

### Jaminan per batch

- **Idempotensi DULU, baru validasi.** Kebalikannya membuat submit ulang dijawab `422 "invoice sudah lunas"` padahal pembayarannya justru berhasil.
- **Satu transaksi, all-or-nothing.** Gagal satu baris ⇒ seluruh batch ditolak, dengan alasan per baris.
- **Validasi dua fase.** Fase cepat tanpa lock (untuk pesan gagal yang enak dibaca) + re-validasi otoritatif di bawah `lockForUpdate` (untuk race dengan jalur bayar lain).
  → Re-validasi itu memeriksa **status DAN nominal**, bukan nominal saja. Alasannya spesifik: `Invoice::recalculateFromPayments()` early-return untuk invoice `batal`, sehingga `remaining_amount`-nya tetap utuh dan pemeriksaan nominal saja lolos. Kalau admin membatalkan invoice di antara dua fase, payment tetap tersimpan, invoice tetap `batal`, dan uangnya masuk saldo kolektor menempel pada tagihan yang sudah mati.
- **1 invoice = 1 payment.** "Bayar semua tunggakan" = banyak payment sekaligus, bukan satu payment dipecah.
- **Notifikasi di LUAR wilayah `try`.** Batas transaksi dan batas penanganan error harus sejajar — lihat §12 R1.

### Batas nominal & tanggal

| Aturan | Alasan |
|---|---|
| `amount` + saldo yang dipakai ≤ sisa tagihan | **Diubah 2026-10-05** (keputusan user, opsi 2). Batch kolektor, teknisi, dan portal staf **tidak menerima lebih bayar**. Sebelumnya (ADHOC-84, 2026-09-23) kelebihan otomatis masuk saldo; sekarang kelebihan hanya bisa dicatat lewat form Tagihan admin (`quick-payment-modal`), yang tetap membolehkan lebih bayar dengan konfirmasi. Penjaga: `CollectorPaymentService::validateRows()` (per baris, pesan "Kelebihan hanya bisa dicatat lewat Tagihan admin") dan validasi klien di `collector-pay-script`/`StaffKolektorPaymentForm` |
| `use_balance_amount` ≤ sisa tagihan | Saldo dipakai per tagihan hanya sampai sisanya. Saldo satu pelanggan dijumlahkan **per pelanggan** di seluruh baris batch (`validateRows()` menyimpan `$balanceUsedByCustomer`), jadi dua tagihan tidak bisa sama-sama memakai saldo penuh |
| `amount` > 0 | `PaymentObserver::creating()` menolak ≤ 0 dari semua jalur |
| `collected_date` ≤ hari ini | Tanggal masa depan merusak pemotongan pendapatan per periode dan melahirkan kunjungan bertanggal besok |

`payment_date` = tanggal posting kantor. `collected_date` = tanggal uang diterima di lapangan. Dua kolom terpisah supaya kolektor yang telat setor tidak menggeser pendapatan ke bulan berikutnya.

### Cicilan

Nominal boleh di bawah sisa. Invoice jadi `sebagian`, sisanya tetap muncul di worklist sampai lunas, dan saldo kolektor bertambah **sebesar uang yang diterima** — bukan sebesar nilai tagihan.

### Pakai saldo pelanggan (2026-10-05)

Pola sama dengan form Bayar admin, tampil sebagai checkbox **"Pakai saldo"** per tagihan (default tidak dicentang):

- Dicentang → saldo terisi otomatis `min(saldo tersisa, sisa tagihan)`, dan uang tunai = sisa tagihan − saldo.
- Dilepas → saldo 0, tunai kembali ke sisa tagihan penuh.
- Saldo tetap bisa diubah manual, tapi selalu dibatasi `min(saldo tersedia, sisa tagihan)`.
- Saldo satu pelanggan dibagi berurutan antar tagihannya dalam satu batch.
- Bayar penuh dari saldo (tunai 0) tercatat sebagai metode `saldo`, sama seperti admin.
- Saldo **bukan** uang fisik: total yang masuk setoran kolektor hanya `amount` (tunai).

Tabel bayar kolektor dan worksheet admin memakai markup yang sama (`partials/collector-pay-table.blade.php`). Di portal staf, saldo tampil sebagai kartu per tagihan (`StaffKolektorPaymentForm.tsx`) dengan rincian "Sisa tagihan / Dari saldo / Uang tunai".

### Transfer dan Lainnya

- **Transfer** wajib memilih rekening aktif dari master (`bank_accounts`); `bank_name` dan `account_number` di payment diambil sebagai snapshot dari master, bukan dari input. Nama pengirim opsional.
- **Lainnya** wajib mengisi keterangan metode (mis. OVO, Dana).
- Metode batch: `cash`, `transfer`, `lainnya`, plus `saldo` otomatis. `qris` sudah dihapus dari sistem.

### Jalur masuk selain kolektor

| Jalur | Endpoint | Aturan |
|---|---|---|
| Teknisi | `POST /technician-payments` | Sama dengan kolektor, tanpa cek `collector_id`. Batas Region scope tetap. Tidak menulis buku kunjungan. |
| Portal staf (QR) | `POST /customer-portal/kolektor/payments`, `…/teknisi/payments` | Token one-shot, aturan batch yang sama. Worklist mengirim `customer.balance` dan `bank_accounts` untuk form. |
| Worksheet admin | `POST /payment-batches/{collector}` | Memakai tabel bayar yang sama, jadi juga tidak menerima lebih bayar. Untuk kelebihan, pakai Tagihan admin. |

---

## 3. Saldo — angka TURUNAN

```
saldo(X) = Σ payment (collected_by = X, status VALID, collector_deposit_id IS NULL)
```

**Dilarang** membuat kolom `users.saldo` yang di-`+=`/`-=`. Begitu ada payment di-reject/void/dikoreksi, kolom itu tidak ikut berubah dan mulai bohong.

Konsekuensi yang membuktikan pilihan ini benar: **payment ditolak ⇒ saldo turun sendiri**, tanpa kompensasi manual di mana pun.

Pola yang diikuti sudah ada di repo: `Invoice::recalculateFromPayments()` — nilai boleh disimpan, tapi hanya satu fungsi yang boleh menulisnya, dan selalu hitung ulang dari payment.

### Saldo kolektor yang punya agent (Fase 10)

```
saldo(kolektor) = Σ payment sendiri (seperti di atas)
                + Σ physicalReceivedAmount() setoran agent
                    (recipient_id = kolektor, status ≠ menunggu_verifikasi, forwarded_deposit_id IS NULL)
physicalReceivedAmount() = declared_amount − max(difference, 0)
```

- Yang masuk saldo kolektor adalah **uang fisik yang dia terima**, bukan angka tercatat agent. Kurang setor agent tetap kewajiban **agent** (`openShortfallDeposits` per penyetor), tak pernah muncul sebagai selisih kolektor.
- Setoran agent yang **dihapus buku** tetap ikut: hapus buku menutup kekurangan agent, tapi uang yang memang diterima kolektor tetap di tangannya.
- Saldo agent = rumus lama atas `collected_by = agent`.

---

## 4. Setoran — siklus hidup

```
menunggu_verifikasi ──┬─ difference = 0 ─→ terverifikasi        (terminal)
                      ├─ difference < 0 ─→ selisih (kurang setor)
                      └─ difference > 0 ─→ lebih_setor           (terminal)

selisih ──┬─ dilunasi setoran berikutnya ─→ selisih_lunas        (terminal)
          └─ hapus buku Owner ───────────→ dihapus_buku          (terminal)
```

### Setor

Kolektor menyetorkan **seluruh** saldonya — tidak ada setoran parsial ("tidak boleh ada saldo mengendap"). Setelah setor, Saldo Belum Disetor = 0.

Yang disimpan adalah **relasi ke payment**, bukan totalnya. Kolektor boleh terus menagih selagi setoran menunggu verifikasi; penagihan sesudah submit masuk saldo **baru** dan tidak menggeser angka yang sedang dihitung admin.

### Dua tingkat setoran (Fase 10)

Satu tabel `collector_deposits`, dibedakan `recipient_id`:

| Tingkat | `recipient_id` | Yang menghitung | Hapus buku |
|---|---|---|---|
| Agent → kolektor induk | kolektor induk | **hanya** kolektor penerima | `agent_worksheet.approve` (admin, Owner) |
| Kolektor → admin | `NULL` | pemegang `collector_worksheet.validate` | `collector_worksheet.approve` (Owner) |

- Agent tanpa kolektor induk ditolak menyetor ("Akun agent belum punya kolektor induk").
- Setoran kolektor **menautkan** setoran agent yang sudah ia hitung (`forwarded_deposit_id`, di bawah `lockForUpdate` yang sama dengan payment) dan `computedAmount()`-nya ikut menjumlahkan `physicalReceivedAmount()` mereka. Kolektor tanpa tagihan sendiri tetap bisa menyetor selama ada setoran agent terhitung.
- Guard Region verifikasi ikut memeriksa pembayaran di dalam setoran agent yang diteruskan — tanpa itu setoran kolektor yang isinya cuma setoran agent lolos dengan "0 dari 0 terlihat".
- Kas admin (`AdminCashBalanceService`) dan antrian verifikasi admin (`ActionQueueBadgeService`) memakai `toAdmin()`: setoran agent juga ber-`verified_by` (kolektor), tapi uangnya belum sampai kantor.
- Notifikasi setoran agent hanya ke kolektor induk; broadcast `CollectorDepositUpdated` ikut ke `App.Models.User.{recipient_id}`.
- Cross check admin di Detail Kolektor tab Setoran merinci per sumber: "Tagihan sendiri" + tiap setoran agent (nama, nomor, jumlah pelanggan, uang fisik, badge kurang/lebih setor, daftar pelanggan).

### Cross check

```
difference = declared_amount − (Σ payment setoran ini + settlement_amount)
```

- `declared_amount` = uang fisik yang **dihitung admin di meja**. Bukan angka yang diketik kolektor: kalau kolektor mendeklarasikan sendiri, dia mengontrol kedua sisi persamaan dan cross check kehilangan artinya.
- `difference ≠ 0` ⇒ **`note` WAJIB**. Selisih tak boleh lewat sebagai angka tanpa penjelasan.
- Pencocokan **invoice** otomatis (tiap payment sudah terikat `invoice_id`). Yang dicocokkan manusia hanya uang fisik vs total sistem — menyuruh admin mencocokkan 1000 invoice/hari mengembalikan masalah yang mau dipecahkan modul ini.

### Pelunasan selisih — field terpisah, WAJIB

```
Total pembayaran hari ini (sistem)  : 280.000
Pelunasan selisih Setoran #12       :  30.000
──────────────────────────────────────────────
Diharapkan                          : 310.000
Uang fisik (declared)               : 310.000
Selisih                             :       0
```

Kalau uang pelunasan cuma dilebur ke `declared_amount`, hasilnya `difference = +30.000` alias **lebih setor** — selisih baru yang menggantung, dan laporan selisih tak pernah nol.

Mendukung **cicilan**: `settled_amount` mengakumulasi pelunasan; sisa kewajiban = kurang setor − `settled_amount`. Status pindah ke `selisih_lunas` hanya setelah sisanya habis.

### Kurang setor vs lebih setor — kenapa status berbeda

Arah uangnya berbeda, jadi konsekuensinya berbeda:

| | Kurang setor (`selisih`) | Lebih setor (`lebih_setor`) |
|---|---|---|
| Artinya | uang perusahaan di tangan kolektor | uang lebih yang diserahkan kolektor |
| Tindak lanjut | ditagih pulang | dikembalikan fisik saat itu juga |
| Status | **bukan terminal** — wajib punya jalan pulang | **terminal** |
| Masuk "Kurang Setor" | ya | tidak |
| Bisa dilunasi setoran berikutnya | ya | tidak relevan |
| Bisa dihapus buku | ya (Owner) | tidak |

Waktu keduanya berbagi status `selisih`, lebih setor nyangkut: badge merah permanen "Kurang setor Rp0", tak bisa dipilih untuk pelunasan, dan satu-satunya jalan keluar adalah hapus buku bernilai nol. **Status yang artinya berbeda tidak boleh berbagi nama.**

### Hapus buku

Titik di mana kerugian diakui. Owner saja, wajib beralasan, dan tetap tunduk pada guard "bukan penyetor sendiri" + guard Region yang sama dengan verifikasi.

---

## 5. Batas koreksi — reject payment

| Kondisi payment | Reject boleh? | Efek |
|---|---|---|
| Belum masuk setoran | ya | saldo turun sendiri |
| Setoran `menunggu_verifikasi` | ya | total setoran ikut berubah — makanya yang disimpan relasi, bukan angka |
| Setoran **sudah terverifikasi** (termasuk `lebih_setor`, `selisih`, `selisih_lunas`, `dihapus_buku`) | **tidak** | ditolak `PaymentRejectionService::assertRejectable()` |

Alasannya bukan teknis: setoran terverifikasi adalah dokumen serah-terima uang yang disepakati dua pihak. Mengubahnya belakangan berarti jejak uang bisa dihapus diam-diam. Koreksi yang benar = pembayaran pembalik yang menerbitkan Kurang/Lebih Setor baru; setoran lama tak pernah disentuh.

Implementasinya bersandar pada `DepositStatus::isVerified()` (`!== MENUNGGU_VERIFIKASI`), jadi status baru apa pun otomatis ikut terkunci.

Aturan ini tinggal di **`PaymentRejectionService`** (dipindah dari `PaymentController::reject()`, Fase 10/3) dan dipakai dua jalur: admin di halaman Pembayaran (gerbang Region), dan **kolektor** untuk pembayaran agent anaknya (`POST /agent-worksheet/{agent}/payments/{payment}/reject`, tab "Sudah Bayar"; pembayaran wajib `collected_by = agent`, kolektor wajib induknya — selain itu 404). Notifikasi ke kolektor/agent menaut ke Worklist, bukan halaman Pembayaran yang tak bisa mereka buka.

### Batalkan verifikasi setoran (Fase 10/3, mencabut sebagian "final")

Keputusan lama "setoran terverifikasi = dokumen final" **direvisi**: final dimulai begitu uangnya **pindah tangan lagi**, bukan saat dihitung. Sebelum itu uangnya masih di tangan verifikator, jadi membetulkan salah ketik tidak menghapus jejak siapa pun — audit `verifikasi_dibatalkan` (dengan nilai lama), notifikasi penyetor, dan realtime tetap ada.

`CollectorDepositService::unverify()` — dua tingkat (agent → kolektor, kolektor → admin), setoran kembali `menunggu_verifikasi` lalu dihitung ulang. Aturan di model (`CollectorDeposit::unverifyBlocker()` / `unverifyActorBlocker()`), dipakai service **dan** tampilan tombol:

| Syarat | Kalau dilanggar |
|---|---|
| Status `terverifikasi` / `selisih` / `lebih_setor` | `selisih_lunas` & `dihapus_buku` dibuka dari tempat lain dulu |
| `settled_amount = 0` | batalkan setoran pelunasnya dulu |
| Setoran agent belum diteruskan (`forwarded_deposit_id` NULL) | batalkan dari tingkat atas dulu |
| Setoran ke admin belum masuk Setoran Kas (`cash_deposit_id` NULL) | final |
| Pelaku = verifikator, atau pemegang `collector_worksheet.validate` (admin lain, Owner) — lolos guard Region | kolektor lain / admin region lain ditolak |
| Pelaku ≠ penyetor | kolektor tak bisa menghapus catatan kurang setor miliknya |
| Alasan wajib | |

Pelunasan yang dibawa setoran itu ikut dibalik di transaksi yang sama: `settled_amount` setoran lama berkurang, `selisih_lunas` kembali `selisih` (kurang setor lama muncul lagi — memang benar). Kalau setoran yang dilunasi sudah dihapus buku, pembatalan ditolak.

**Kwitansi tidak mengunci pembatalan** (keputusan user 2026-12-07): kwitansi menyatakan pelanggan sudah bayar; pembatalan verifikasi hanya membuka ulang hitungan uang antar-penagih — pembayarannya tetap sah.

---

## 6. Visit Log — satu-satunya kontrol anti-fraud

Setoran hanya menangkap "laporan jujur, kas tidak jujur". Skenario "laporan tidak jujur" lolos 100% tanpa tabel ini — lihat [README § Konsep Inti](README.md#3-setoran-cuma-menangkap-setengah-kecurangan--sisanya-ditutup-visit-log).

### Dua jalur pengisian, beda kewenangan

| Hasil | Sumber | Catatan |
|---|---|---|
| `bayar` | **otomatis** dari payment yang tersimpan | ditulis di dalam transaksi pembayaran yang sama ⇒ mustahil ada payment tanpa jejak kunjungan |
| `tidak_ada_orang`, `menolak`, `janji_bayar` | diinput kolektor | `VisitResult::manualValues()` |

**`bayar` tidak bisa diketik manual** — kalau bisa, kolektor yang mengantongi uang tinggal mencatat "bayar" tanpa payment.

**`bayar` juga tidak bisa DIHAPUS lewat input manual.** Larangan itu sempat hanya separuh: kolektor tak bisa membuatnya, tapi bisa menimpanya dengan "tidak ada orang" sore hari — dan jejak pembayaran lenyap dari laporan. Sekarang jalur manual menolak menimpa baris `bayar`; koreksi harus lewat pembatalan payment.

### Satu kunjungan = satu pintu, satu hari

Unique `(collector_id, customer_id, visited_at)`. Pelanggan yang melunasi 3 tagihan sekaligus tetap **satu** kunjungan; kalau tidak, "total kunjungan" membengkak dan pola aslinya tertutup.

Bayar sore **menimpa** "tidak ada orang" pagi — yang berlaku hasil akhir hari itu. Atribut basi dibersihkan dua arah: `payment_id` dinolkan saat hasil jadi non-bayar, `note` manual dinolkan saat baris menjadi `bayar`.

### Aturan input

- Pilihan pelanggan dibatasi ke **worklist hari itu** — tak bisa mencatat kunjungan ke pintu yang tak didatangi.
- `visited_at` boleh mundur, **tidak boleh maju**. Mencatat menyusul itu normal (sinyal mati di lapangan); mencatat untuk besok bukan laporan, itu rencana.
- `promised_date` **wajib** untuk `janji_bayar`, dan **dibuang** untuk hasil lain — kalau ikut disimpan, laporan "janji jatuh tempo" memungut baris yang bukan janji.

### Laporan aging

Per pelanggan tertunggak: jumlah kunjungan gagal, total kunjungan, terakhir dikunjungi, nilai tunggakan. Diurutkan dari yang paling sering gagal; ≥3 kunjungan gagal ditandai.

Satu baris belum tentu berarti apa-apa — **pengulangannya** yang layak diaudit.

---

## 7. RBAC & Region Scope

### Role gabungan "PIC Gudang + Kolektor" (ADHOC-386, 2026-12-15)

Role `pic_gudang_kolektor` = teknisi lapangan + PIC gudang Region + **kolektor penuh**. Dalam urusan bayar dia **murni kolektor** (keputusan user, opsi 1): hanya pelanggan tugasan (`collector_id`), lewat Worklist, snapshot `kolektor`, satu saldo. Pelanggan Region-nya yang bukan tugasan **ditolak** — jalur teknisi (Catat Pembayaran teknisi, portal staf teknisi, QR jalur teknisi, batch teknisi dari Worksheet Admin) menolaknya lewat `User::isTechnicianPayer()`.

Saldo dihitung dari `payments.collected_by`, **bukan** role. Jadi saat `pic_gudang` diganti ke role gabungan, uang yang dia catat lewat jalur teknisi otomatis tampil di Worksheet Kolektor-nya dan ikut setoran kolektor berikutnya; snapshot lama tetap `teknisi`. Arah sebaliknya (gabungan → `pic_gudang`/`teknisi`) juga boleh: saldo tampil di Worksheet Teknisi.

Detail: `docs/superpowers/specs/2026-12-15-pic-gudang-kolektor-design.md`.

### Gerbang halaman kas kolektor — all-or-nothing

`CollectorWorksheetController::show()` menolak penonton yang tidak membawahi **seluruh** Region jejak uang kolektor. Jejak Region dihitung `CollectorBalanceService::popFootprint()` dari gabungan: pelanggan yang dipegang + payment yang ditagih + setoran yang diserahkan.

Sengaja **bukan** "saring yang boleh": halaman ini menyajikan **angka total** (saldo, kurang setor, nilai setoran). Total yang diam-diam disaring bukan menyembunyikan baris — ia **berbohong**, dan admin menghitung uang fisik dengan patokan yang salah.

Sejalan dengan syarat verifikasi: kalau seorang admin tak berwenang menutup setoran karena ada Region di luar jangkauannya, dia juga tak berkepentingan membaca posisi kasnya.

Kolektor tanpa jejak uang (baru dibuat) boleh dibuka — halaman kosong tak membocorkan apa pun.

### Guard uang lain

| Guard | Lokasi |
|---|---|
| Verifikator ≠ penyetor (berlaku juga untuk Owner) | `CollectorDepositService::assertVerifierIsNotDepositor()` |
| Verifikator/approver harus bisa melihat SELURUH payment setoran | `assertVerifierCanSeeAllPayments()` — dipakai `verify()`, `writeOff()`, **dan setoran target pelunasan** |
| Pelunasan divalidasi ulang terhadap baris terkunci | di dalam `DB::transaction()` `verify()` |
| Nomor setoran digenerate di bawah lock | `lockForUpdate()` saat membaca nomor terakhir — tanpa itu dua setoran bersamaan menabrak unique index, dan kolektor menerima error tepat saat menyerahkan uang |
| Kolektor tak bisa dinonaktifkan saat pegang saldo / punya kurang setor | `UserController::update()` |
| Role penagih (kolektor/gabungan/agent) tak bisa diganti keluar selama masih pegang pelanggan tugasan atau agent aktif; ke role non-penagih **dan** non-teknisi juga ditolak selama ada saldo / setoran menunggu verifikasi / selisih terbuka (ADHOC-386) | `CollectorRoleChangeGuard` via `UserController::update()` |
| Pelanggan milik kolektor itu **dan** dalam Region scope-nya | `validateRows()`, `dueInvoices()`, `assertCustomerBelongsToCollector()` |

> Guard Region `writeOff()` terasa mubazir hari ini (hanya Owner memegang `collector_worksheet.approve`), tapi permission itu digenerate dan bisa diberikan ke role ber-scope lewat Role Matrix kapan saja. **Menutup kerugian adalah kewenangan yang lebih besar dari memverifikasi, jadi guard-nya tak boleh lebih longgar.**

### Dua lapis scope di worklist kolektor

`collector_id = auth()->id()` **dan** `applyUserScope()`. Assign yang benar menjamin keduanya sejalan, tapi scope Region bisa dipersempit belakangan (kolektor dipindah region) tanpa assign lamanya dibersihkan — tanpa lapis kedua, pelanggan region lama tetap muncul dan bisa ditagih.

---

## 8. Assign Pelanggan

Dua jalur masuk, **satu method dan satu blok guard**:

| Jalur | Rute | Sumber kolektor |
|---|---|---|
| Panel index | `POST /collector-worksheet/assign` | `collector_id` di body |
| Tab Atur Pelanggan | `POST /collector-worksheet/{collector}/assign` | route parameter |

Guard yang berlaku di kedua jalur: target wajib ber-role `kolektor`, dan **Region tiap pelanggan wajib masuk scope kolektor** — gagal satu pelanggan ⇒ seluruh batch dibatalkan.

> Menyalin guard ke method kedua dilarang. Dua jalur tulis dengan dua salinan guard adalah cara tercepat salah satunya ketinggalan.

### Assign pelanggan ke agent (Fase 10)

Satu service, satu guard: `AgentAssignmentService::assign()` / `release()` — dipakai Worksheet Agent (kolektor) dan admin (dibuka dari Detail Kolektor tab Atur Pelanggan).

- Satu pelanggan = satu agent (`customers.collecting_agent_id`). Pelanggan wajib milik kolektor induk agent (`collector_id = parent_collector_id`) dan di dalam Region scope agent; gagal satu ⇒ seluruh batch batal.
- Kandidat hanya pelanggan kolektor yang **belum** dibagikan. Pindah antar-agent = lepas dulu.
- Ganti kolektor atau pindah region ⇒ agent **selalu** dilepas (`CustomerObserver::updating()`, semua jalur).
- Kolektor tidak bisa menagih pelanggan yang sedang dipegang agent (`CollectorPaymentService::validateRows`); Worklist kolektor menyembunyikan pelanggan itu.
- Kolektor induk agent tak bisa diganti selama agent masih memegang uang (saldo, setoran menunggu, atau setoran terhitung yang belum diteruskan). Kolektor yang masih punya agent aktif tak bisa dinonaktifkan.

### Pelanggan pindah Region — kolektor selalu dilepas (ADHOC-107, final 2026-09-29)

Kalau `customers.pop_id` berganti, `CustomerObserver::updating()` men-NULL-kan `collector_id` **tanpa syarat** — termasuk kolektor ber-`all_pop` atau yang scope-nya mencakup Region baru (keputusan user 2026-09-28: "pelanggan A di JETIS dengan kolektor Wahyu pindah ke SANDYA → lepas dari Wahyu"). Pelanggan tidak terikat kolektor siapa pun sampai admin region baru meng-assign lewat Worksheet Kolektor (daftar pelanggan tanpa kolektor). Dulu (ADHOC-104) kolektor cuma dilepas kalau tidak punya akses Region baru.

Aman terhadap uang: piutang wajib lunas dulu sebelum pindah, dan tagihan bulan berjalan yang belum dibayar ikut pindah ke region baru (lihat `docs/billing-pembayaran/README.md` §Pelanggan Pindah Region) — kolektor lama tidak meninggalkan tagihan yang belum tertagih di regionnya. Konsekuensi: tagihan bulan pertama di region baru tidak masuk worklist siapa pun sampai kolektor baru di-assign.

Ini bukan salinan guard assign: arahnya **melepas**, bukan memberi, dan jalan dari semua jalur pindah Region. Perubahan `collector_id` tercatat di `audit_logs` (save yang sama). **Belum ada:** notifikasi ke kolektor yang dilepas (`kabariPerubahanRute()` tidak dipanggil dari observer).

---

## 9. Notifikasi

| Peristiwa | Penerima | Sifat |
|---|---|---|
| Batch pembayaran tercatat | `pop_admin` di Region terkait | informatif |
| Setoran menunggu verifikasi | `admin` + `pop_admin` di Region setoran | menuntut tindakan (uang sudah pindah tangan, belum dihitung) |
| Hasil verifikasi setoran | kolektor penyetor | judul mengikuti `status->label()` |
| Hapus buku | kolektor penyetor | menutup kewajibannya — wajib tahu (2026-08-11) |
| Pembayaran ditolak | pencatatnya (kolektor kalau ada) | — |
| Pelanggan di-assign / dilepas | kolektor bersangkutan | rute berubah — wajib tahu sebelum berangkat (2026-08-11) |

**Semua notifikasi dikirim SESUDAH commit dan kegagalannya ditelan** (`report()`). Kabar yang tak terkirim adalah masalah operasional, bukan alasan menganulir uang yang sudah diterima dari pelanggan.

**Hapus buku sebelumnya tidak memberi tahu siapa pun.** Kewajiban kolektor dihapus dan satu-satunya cara dia tahu adalah kebetulan membuka Worklist lalu melihat angkanya berubah sendiri — persis pola "berubah diam-diam" yang modul ini justru ada untuk mencegah.

### Realtime — dua event, satu pasang kanal

Ditambahkan 2026-08-11.

| Event | Aksi yang dibawa | Dipicu dari |
|---|---|---|
| `CollectorDepositUpdated` | `diajukan`, `diverifikasi`, `dilunasi`, `dihapus_buku` | `CollectorDepositService` |
| `CollectorActivityUpdated` | `pembayaran_dicatat`, `pembayaran_ditolak`, `pelanggan_diassign`, `pelanggan_dilepas` | `CollectorPaymentService`, `PaymentController::reject`, `CollectorWorksheetController::assign/release` |

Sebelum ini dua sisi saling menunggu tanpa saling tahu: admin tidak tahu kolektor mana yang baru menyetor atau baru mencatat pembayaran sampai dia memuat ulang Worksheet, dan kolektor tidak tahu setorannya sudah diperiksa atau belum — sementara saldonya bisa naik (mencatat pembayaran) maupun turun (verifikasi, penolakan) kapan saja.

Perubahan **rute** paling berbahaya di lapangan: sebelum ini assign/lepas tidak memberi tahu siapa pun (`grep -c notify` = 0 di controllernya). Pelanggan yang dilepas setelah kolektor berangkat berarti dia menagih orang yang bukan lagi tanggungannya — kunjungan sia-sia, dan kalau uangnya terlanjur diterima, uang yang tak punya tempat mendarat di sistem.

Disiarkan ke **dua kanal sekaligus**, satu per audiens:

| Kanal | Audiens | Otorisasi |
|---|---|---|
| `collector-activity.{popId}` | admin (Worksheet index & detail) | `collector_worksheet.view` + Region scope lewat `EffectiveAccessService` |
| `App.Models.User.{collectorId}` | kolektor (Worklist) | kanal yang sudah dipakai notifikasi — penerimanya persis satu orang |
| `cash-deposits` (2026-08-21) | Owner/atasan (Setoran Kas) — `App\Events\CashDepositUpdated` | `cash_deposit.view`. Global, BUKAN per-Region: pemeriksanya sudah bypass scope Region |
| `App.Models.User.{adminId}` (2026-08-21) | admin penyetor sendiri (Worksheet, setoran kasnya SENDIRI ke Owner) — `App\Events\CashDepositUpdated` | kanal generik yang sama, ditambahkan ke `activityChannels()` |

> Kanalnya sempat bernama `collector-deposits.{popId}`, diganti begitu isinya melampaui setoran. Nama yang berbohong tentang isinya adalah utang yang menyesatkan orang berikutnya — sama kelasnya dengan `firstPageToPng()` yang cuma membaca halaman 1.

**Pembayaran yang TIDAK ditagih kolektor tidak menyiarkan apa pun.** Pembayaran yang diterima langsung di kantor tak punya `collected_by`, jadi tak ada saldo kolektor yang berubah; menyiarkannya cuma bikin bising di layar orang yang tidak berkepentingan. Dijaga test `AktivitasKasKolektorRealtimeTest::test_pembayaran_non_kolektor_tidak_menyiarkan_apa_pun`.

**`ShouldBroadcastNow`, bukan `ShouldBroadcast`/queue.** Alasannya sama dengan `AppNotification` (§6.3/§8) dan `NotificationsMarkedRead`: ini kabar tentang uang yang sedang dihitung dua orang di dua layar. Menggantungnya pada worker berarti menambah satu cara lagi untuk gagal diam-diam. Volumenya pun kecil — beberapa setoran per kolektor per hari — jadi tak ada alasan biaya untuk mengantre.

**Payload SENGAJA tidak membawa saldo.** Saldo adalah angka turunan (§3) — menyiarkannya lewat payload melahirkan sumber kebenaran kedua yang gampang menyimpang dari `CollectorBalanceService`. Dijaga test `SetoranKolektorRealtimeTest::test_payload_tidak_membawa_saldo`.

**Perubahan 2026-08-21 — auto-tambal DOM, bukan cuma aba-aba lagi.** Sebelumnya event ini murni ABA-ABA: klien cuma nampilin toast + bilah "Muat ulang", penyegaran tetap keputusan manusia — alasannya, halaman ini menghitung **uang fisik**, dan angka yang berubah diam-diam saat admin sedang menghitung uang di meja berisiko dia meneruskan hitungan dengan patokan yang salah tanpa sadar.

User (pemilik produk) diberi tahu risiko itu secara eksplisit, lalu **memilih mencabutnya** — minta SPA-like penuh, nol refresh manual/polling, "termasuk pas form kebuka" (ADHOC-45). Sekarang `partials/collector-realtime.blade.php` fetch-ulang halaman & tambal elemen `#live-content` otomatis tiap event masuk (pola sama `refreshFopTaskRow`/`refreshTaskCard`, ADHOC-44) — TANPA syarat "skip kalau modal/form lagi kebuka". Konsekuensinya: kalau admin lagi ngetik nominal di form yang ada di dalam `#live-content` pas event lain masuk (mis. kolektor lain baru setor), ketikannya bisa ketiban data fresh. Ini keputusan sadar yang diambil user, bukan regresi — kalau mau dibalik, ubah di `collector-realtime.blade.php` (titik tunggal, komentar di sana menjelaskan hal yang sama).

Payload TETAP tidak membawa saldo (alasan §1 di atas gak berubah) — client menambal dengan fetch-ulang halaman, bukan menghitung dari payload event.

Dispatch-nya menumpang `safelyNotify()` yang sama dengan notifikasi — kegagalan menyiarkan tidak boleh membatalkan setoran yang uangnya sudah pindah tangan.

---

## 10. Penomoran

| Entitas | Format |
|---|---|
| Setoran | `SETOR-{tahun}-{4 digit}` |
| Payment | `PAY-{invoice_number}-{NN}` (BUG 13, ID_NUMBERING_RULES §16.2) |

`deposit_number` dijaga unique index; generator memakai `max + 1` per tahun.

---

## 11. Idempotensi

| Aksi | Kunci | Catatan |
|---|---|---|
| Batch pembayaran | `payment_batches.idempotency_key` | klien menurunkan key dari **tanda tangan baris** yang dikirim |
| Setoran | `collector_deposits.idempotency_key` | key mengandung komponen acak; dua tab tidak lagi berbagi key |

### Key mengidentifikasi ISI KIRIMAN, bukan sesi

Aturan ini lahir dari dua kesalahan berturut-turut, dan keduanya layak diingat karena arah gejalanya berlawanan:

| Bentuk key | Bug yang muncul | Gejala |
|---|---|---|
| Baru tiap panggilan | Retry sesudah kegagalan pasca-commit = batch baru ⇒ **pelanggan terkredit dua kali** | uang lebih |
| Satu key dipakai ulang sampai sukses | Bayar baris A lalu baris B sebelum jawaban A tiba ⇒ B dijawab `already_processed`, **uang baris B tak pernah tercatat** | uang hilang, **toast hijau** |
| **Turunan tanda tangan baris** (sekarang) | — | — |

Tanda tangan = `invoice_id:amount:method:collected_date` tiap baris, disortir dan digabung. Disimpan di `Map` klien, dibuang begitu sukses.

Aman di tiga arah sekaligus:

- **retry kiriman yang sama** → tanda tangan sama → key sama → server menjawab `already_processed`, tak ada pembayaran kedua;
- **kiriman baris lain yang tumpang tindih** → tanda tangan beda → key beda → dua-duanya tercatat;
- **cicilan 50rb kedua di hari yang sama** → tanda tangan lama sudah dibuang setelah sukses → key baru → dihitung sebagai kiriman baru, bukan pengulangan.

Yang berbahaya dari bentuk kedua bukan besarnya kerugian, tapi **gejalanya yang menyerupai keberhasilan**. Bug yang menampilkan toast hijau tidak akan dilaporkan siapa pun.

---

## 12. Kwitansi — sumbu DOKUMEN

Dua sumbu berjalan sendiri-sendiri dan **tidak boleh saling menyandera**:

```
Sumbu KAS     : bayar → setor → cross check → terverifikasi   ← selesai hari itu
Sumbu DOKUMEN : cetak → upload → cocokkan → matched            ← status sendiri
```

Rancangan awal menggantung "Status Verifikasi Kolektor: Berhasil" pada selesainya OCR. Itu salah urut: verifikasi adalah penghitungan **uang fisik** oleh dua orang di meja; menundanya karena berkas gambar gagal dibaca berarti kas perusahaan menunggu mesin.

### Kapan kwitansi boleh terbit — dan siapa yang menerbitkannya

> **Pembayaran agent (Fase 10):** "dihitung kolektor" belum cukup. Kwitansinya baru jadi kandidat cetak di halaman kolektor penerima setelah setoran **penerus** (setoran kolektor ke admin) selesai diverifikasi admin. Satu aturan untuk daftar kandidat dan endpoint cetak: `Payment::scopeReceiptPrintableFor()`. Patokannya `recipient_id`, bukan agent kolektor hari ini.

**Kwitansi adalah dokumen KANTOR, bukan dokumen lapangan.** Dua konsekuensi yang dua-duanya ditegakkan kode:

| Aturan | Cara ditegakkan |
|---|---|
| Kolektor **tidak bisa** menerbitkan kwitansi | `collector_worksheet.print` tak diberikan ke role `kolektor` |
| Kwitansi baru boleh dicetak **setelah setorannya diperiksa kantor** | kandidat cetak & endpoint cetak menyaring `collectorDeposit.status != menunggu_verifikasi` |

Selama uangnya masih di tas kolektor — belum disetor, atau sudah disetor tapi belum dihitung admin — kantor belum punya dasar menerbitkan bukti apa pun.

Dua penyaring lain yang menyertainya:

- **Sumbernya `payments`, bukan `invoices`.** Satu baris kandidat berarti uangnya sudah diterima dan tercatat. Pelanggan yang belum bayar tak punya baris `payment`, jadi mustahil ikut tercetak.
- **`payment_status` wajib `valid`.** Pembayaran yang **ditolak** (uang tak pernah sampai kantor) tak boleh dicetak — kertas resmi yang menyatakan pelanggan sudah bayar untuk uang yang kantor sendiri sudah tolak adalah dokumen yang melawan catatannya sendiri.

> **Yang dipakai `status != menunggu_verifikasi`, bukan "harus `terverifikasi`".** Setoran yang berakhir **Kurang Setor** pun sudah selesai diperiksa kantor. Pelanggan yang membayar penuh tidak boleh kehilangan kwitansinya cuma karena kolektor kurang menyetor — itu urusan kantor dengan kolektornya, bukan urusan pelanggan.

### Apa yang kwitansi ini SEBENARNYA lakukan

Kwitansi dicetak **setelah** pembayaran tersimpan. Karena itu ia **bukan kontrol anti-fraud**: kolektor yang menerima uang lalu tak melaporkannya tidak pernah mencetak kwitansi — tak ada berkas yang hilang, tak ada alarm. Yang menangkap kasus itu tetap Visit Log (§6).

Nilai kwitansi = **bukti bagi pelanggan** saat sengketa "saya sudah bayar", dan arsip bagi CS supaya tak perlu bertanya ke kolektor.

### Urutan baca — empat jalur, dari yang paling pasti

Diperbarui 2026-08-11. Urutannya ditentukan di **satu tempat**: `ReceiptNumberExtractor::extractAll()`.

```
1. TEKS   lapisan teks PDF        pasti, gratis, seluruh halaman sekaligus
2. QR     raster halaman + decode untuk berkas yang isinya cuma piksel
3. MANUAL admin memilih sendiri   selalu tersedia, tak boleh disandera mesin
```

**Kenapa TEKS di depan.** Kwitansi mencetak nomornya **dua kali** — sebagai QR *dan* sebagai teks di sampingnya. Dokumen hasil "Print → Save as PDF" membawa teks itu apa adanya, jadi nomornya bisa diambil tanpa render, tanpa DPI, tanpa blur.

**Kenapa QR tetap ada.** Untuk berkas yang memang tidak punya lapisan teks: foto/scan kertas. Di situ nomor tercetak hanyalah gambar tinta, dan QR unggul dibanding mengenali teks — error correction High (~30% modul boleh rusak), tahan miring, dan punya checksum internal sehingga **rusak = gagal baca, bukan salah baca**. Untuk urusan uang, gagal jujur lebih murah daripada benar-tapi-salah.

**Kenapa tidak ada OCR.** OCR Gemini pernah ada sebagai jalur cadangan, tapi **dihapus 2026-09-26 (ADHOC-99)** tanpa pernah diaktifkan: probabilistik dan berbiaya, bisa salah baca satu digit lalu menempelkan kwitansi diam-diam ke pelanggan lain dengan status "Cocok" ([analisa](../plan/kolektor/analisa-risiko-ocr-kwitansi.md)), dan mengirim data pelanggan ke pihak ketiga. QR sobek/buram jatuh ke pencocokan manual.

`ReceiptMatchMethod` punya tiga nilai (`teks`, `qr`, `manual`) justru supaya kolom itu jujur waktu ada kwitansi salah tempel: metode menentukan seberapa jauh harus ditelusuri.

### Satu LEMBAR memuat banyak kwitansi — tapi satu kwitansi tetap satu halaman

Diperbarui 2026-08-14: tata letak diganti dari grid 2 kolom (8 kwitansi/lembar, digunting) jadi
satu kolom bergaya struk — field lengkap (alamat, invoice, total/sisa tagihan, catatan), **satu
pembayaran = satu halaman A4** (`page-break-after` per kartu). QR + `payment_number` sebagai teks
tetap dicetak di tiap halaman — dua penanda itu tidak boleh hilang, itulah yang dibaca ulang jalur
TEKS/QR di atas. Konsekuensi paling nyata: mencetak 50 pembayaran sekarang menghasilkan 50
halaman, bukan ~7 lembar gunting — trade-off sadar demi keterbacaan dan format kwitansi yang
konsisten dengan struk (`payments/receipt.blade.php`) dan lembar A4 (`payments/show.blade.php`),
bukan lagi bentuk keempat yang menyimpang sendiri.

Admin yang menekan Print lalu "Save as PDF" tetap menghasilkan **satu berkas untuk banyak
pembayaran** (satu PDF multi-halaman) — itulah bentuk yang dipakai verifikasi massal, cuma
jumlah halamannya sekarang mengikuti jumlah kwitansi, bukan dibagi 8.

Konsekuensinya di data **tidak berubah**: satu baris `payment_receipts` **per nomor**. Model "satu
baris = satu pembayaran" tetap utuh, sehingga UI, Region scope, pencocokan manual, dan `detach`
bekerja tanpa perubahan. Berkas satuan lewat jalur yang sama persis — daftarnya cuma berisi satu.

### Berkas unggahan = arsip LEMBAR, bukan dokumen kwitansi

Seluruh baris dari satu lembar menunjuk **berkas yang sama**. Berkas itu arsip bahwa kertasnya benar tercetak dan diserahkan — bukan "kwitansi pelanggan X".

**Kwitansi satuan tidak disimpan sebagai berkas.** Ia dirender ulang dari data lewat halaman cetak dengan satu `payment_id` — rute yang memang sudah ada:

```
GET /collector-worksheet/{collector}/receipts/print?payment_ids[]=X
GET /payments/{payment}/kwitansi
```

Daftar Berkas Kwitansi menyediakan dua tautan per baris: **Kwitansi** (satuan, dari data) dan **Lembar asal** (unggahan apa adanya).

> **Sempat dicoba memotong lembar jadi PNG per kwitansi (2026-08-11), lalu DIBATALKAN hari itu juga.** Dua alasan, dan keduanya layak diingat sebelum ada yang mencobanya lagi:
>
> 1. **Menebak geometri cetakan sendiri.** Empat pendekatan dicoba — titik tengah antar nomor, jarak kata, celah kosong, grid dari rentang isi — dan tiap kali muncul kasus tepi baru: potongan menelan kartu tetangga, kehilangan sisi kiri/kanannya, atau menyeret URL kaki halaman. Kwitansi ini dicetak oleh sistem sendiri; menebak-nebak posisi hasil cetakan sendiri memang pendekatan yang salah sejak awal.
> 2. **Gambar beku menyimpan klaim yang bisa jadi bohong.** Kwitansi menampilkan `payment_status`. Pembayaran yang kelak **ditolak** akan terus terpampang "Lunas Rp 138.000" di PNG selamanya, sementara halaman yang dirender dari data menampilkan "Ditolak". Untuk audit, arsip yang melawan catatannya sendiri lebih berbahaya daripada tidak ada arsip.
>
> Yang membuktikan pelanggan sudah bayar tetap baris `payments` + `audit_logs` + jejak `payment_batches`/`collector_deposits` — bukan kwitansi. Kwitansi dicetak SESUDAH pembayaran tersimpan; ia turunan, bukan sumber (§12).

Nomor yang payment-nya tidak ada tetap dibuatkan barisnya sendiri berstatus `MISMATCH`: pekerjaan yang tertinggal harus kelihatan, dan **satu nomor bermasalah tidak boleh menggagalkan tujuh lainnya**.

### Angka nyata (lembar 200 kwitansi, 26 halaman, 2,97 MB)

| Jalur | Waktu | Ditemukan | Akurasi |
|---|---|---|---|
| TEKS | **0,64 dtk** | 200 | **200/200 = 100%** |
| QR (halaman penuh) | 37,2 dtk | 0 | **0%** |
| QR (per ubin, tak diterapkan) | ±51 dtk | 8/8 di halaman 1 | ~100% |

Pemrosesan penuh (baca + tulis 200 baris + audit): **1,14 dtk**.

QR gagal total bukan karena QR-nya rusak — pemindaian per ubin menemukan kedelapan QR di halaman 1. `Zxing` menyerah waktu disodori satu halaman A4 berisi 8 QR kecil; decoder itu mengharapkan satu QR yang menonjol.

> ⚠️ **Jangan pernah men-scan ulang hasil cetakan.** Lembar yang di-scan jadi gambar kehilangan lapisan teks, dan yang tersisa cuma QR halaman-penuh — terbukti nol. Ditambah batas `MAX_PAGES = 10` pada raster dan eskalasi 400 DPI yang dilewati untuk dokumen >3 halaman, hasil akhirnya **200 pencocokan manual** (35–70 menit kerja orang). Simpan PDF hasil Print apa adanya.

Batas praktis satu unggahan: ±114 KB/halaman terhadap batas 8 MB/berkas ⇒ ±70 halaman ≈ 560 kwitansi. Di atas itu dipecah.

Yang dicetak di kertas ada **dua**, dan keduanya perlu:

| Penanda | Dibaca oleh | Saat |
|---|---|---|
| QR (SVG, error correction **High**) | mesin | jalur utama |
| `payment_number` sebagai teks polos | lapisan teks PDF, lalu manusia | berkas PDF; manusia saat QR sobek/buram/fotokopi |

Error correction High dipilih sadar: kertas kwitansi terlipat, kena air, difotokopi. Level H menoleransi ~30% modul rusak — itu selisih antara pencocokan otomatis dan kerja manual admin.

Isi QR **bukan URL**: kertas yang sudah dicetak tak boleh terikat domain yang bisa berubah, dan pembacanya adalah sistem ini sendiri.

### Satu pembaca gagal tidak menghentikan rantai

Tiap pembaca dibungkus `try/catch`; yang meledak dicatat lalu **dilewati**, bukan menghentikan yang berikutnya. `Zxing\QrReader` melempar untuk gambar yang GD-nya tak bisa buka (mis. WEBP di build tanpa dukungan WEBP) — dan `getimagesize()` tetap mengenali berkas itu, jadi penjaga "ini gambar?" pun lolos. Exception-nya dikumpulkan jadi `ReceiptReadFailure` (lihat di bawah), bukan merambat mentah ke pemanggil.

Ketersediaan pembaca QR dicek `gd || imagick` — decoder memakai Imagick bila ada dan baru jatuh ke GD. Memeriksa GD saja membuat server ber-imagick-tanpa-gd melewatkan jalur gratis itu diam-diam, dan setiap kwitansi jatuh ke kerja manual tanpa satu pun pesan yang menjelaskan kenapa.

### Kegagalan teknis vs "tidak terbaca"

Dua hal berbeda, dan hanya satu yang layak diulang:

| Keadaan | Hasil | Perlakuan |
|---|---|---|
| Semua pembaca jalan normal, nomornya memang tak ada | `null` | langsung `FAILED` — diulang berapa kali pun hasilnya sama |
| Pembaca meledak (decoder error) | `ReceiptReadFailure` | **dilempar ulang** selama jatah percobaan tersisa, supaya queue benar-benar mengulang |

Jatah percobaan = `PaymentReceiptService::MAX_ATTEMPTS`, dan `MatchPaymentReceipt::$tries` mengambil angka dari konstanta yang sama — dua angka yang menggambarkan satu aturan tidak boleh ditulis dua kali.

> Sebelumnya service menelan semua exception, jadi `$tries` pada job cuma konfigurasi mati: kegagalan teknis sesaat langsung menandai kwitansi `FAILED` pada percobaan pertama.

Satu konsekuensi khusus koneksi queue **`sync`**: job berjalan seketika di dalam request upload, jadi exception-nya akan merambat jadi 500 padahal unggahannya sendiri sudah berhasil. Karena itu `dispatch()` dibungkus `try/catch` + `report()`. Pada Horizon (async) blok itu tak pernah kena.

### Urutan pembacaan & gerbang ganda

```
upload → queue → TEKS PDF ─ kosong ─→ QR (khanamiryan) ─ gagal ─→ FAILED (manusia)
                     │                        │
                     └──── nomor terbaca ─────┘
                                   ▼
                    ada payment dengan nomor itu?
                       ya → MATCHED        tidak → MISMATCH
```

**Dua gerbang, bukan satu.** Gerbang pertama pola `PAY-[A-Z0-9-]{5,40}` (longgar, lihat ID_NUMBERING_RULES §16.3); gerbang kedua keberadaan payment-nya di database. Nomor yang lolos pola tapi tak menunjuk pembayaran mana pun berakhir `MISMATCH` — **tidak pernah** dicocokkan asal. Inilah yang menahan QR salah cetak.

### Override manual wajib ada

Status dokumen tak boleh disandera keberhasilan mesin. QR sobek/buram adalah kejadian normal, dan kwitansinya tetap harus sampai ke pelanggan yang benar. Admin bisa mencocokkan berkas `MISMATCH`/`FAILED` ke pembayaran mana pun **dalam Region scope-nya**, dan melepas kaitan yang keliru (dicatat di audit log).

### Aturan berkas

| Aturan | Alasan |
|---|---|
| Disk **`local`** (privat), tak pernah `public` | kwitansi memuat nama & nominal pelanggan; akses hanya lewat controller bercek permission + Region scope |
| Checksum SHA-256 **unique** | memilih folder scan dua kali tidak melahirkan dua pekerjaan untuk dokumen identik |
| Maks 8 MB/berkas, 100 berkas/upload | batas praktis; sisanya dibagi beberapa kali |
| Pembacaan di **queue**, `tries = 3` | admin tak menunggu; berkas yang tak terbaca berhenti membebani queue dan segera jadi urusan manusia |
| `pop_id` disalin dari payment saat cocok | berkas ikut Region scope begitu diketahui pemiliknya |

### Siapa boleh melihat berkas mana

| Keadaan berkas | Gerbang |
|---|---|
| Punya `pop_id` (pernah tercocokkan) | Region scope penuh |
| Belum pernah tercocokkan (`pop_id` null) | **hanya pengunggahnya**, atau pemegang akses seluruh Region |

Dua koreksi yang lahir dari review dan penting dipahami:

1. **`detach()` TIDAK menolkan `pop_id`.** Melepas kaitan tidak membuat dokumen kembali "tak diketahui miliknya" — Region-nya sudah pernah diketahui. Menolkannya justru **melebarkan** akses, karena gerbang melewatkan berkas ber-`pop_id` null.
2. **Berkas yatim dibatasi ke pengunggahnya**, bukan ke semua pemegang permission halaman. Tanpa itu, daftar kwitansi membeberkan seluruh berkas yatim di sistem — nama berkas, pengunggah, nomor yang terbaca — ke tiap admin, lintas region.

### Batas yang belum tertutup

`payment_number` baru ada **setelah** pembayaran tersimpan, jadi kwitansi dicetak sesudah kolektor submit — **pelanggan tidak menerima apa pun di tempat**. Ini arsip internal, bukan bukti yang dipegang pelanggan saat itu juga. Kalau kelak pelanggan harus pegang bukti seketika, butuh langkah tambahan (kwitansi dibawa kunjungan berikutnya, atau notifikasi WA saat payment tercatat).

---

## 13. Perbaikan Hasil Review — kenapa aturannya begitu

Review 2026-08-08 atas Fase 1–3 menemukan 9 temuan fungsional + 2 sisa dari perbaikannya. Semua sudah ditutup. Yang perlu diingat sebagai **aturan**, bukan sekadar riwayat:

| # | Aturan yang lahir |
|---|---|
| 1 | Halaman yang menyajikan angka total wajib bergerbang **all-or-nothing**, bukan disaring diam-diam |
| 2 | **Batas transaksi dan batas penanganan error harus sejajar** — sesudah commit, tak ada yang boleh mengubah jawaban jadi "gagal" |
| 3 | Data turunan-sistem tak boleh bisa **dibuat maupun dihapus** oleh input manual |
| 4 | Aturan yang sama harus ditegakkan di **semua** jalur masuk (`collected_date` di jalur bayar & kunjungan) |
| 5 | Pemeriksaan di luar transaksi hanya UX; yang otoritatif adalah pemeriksaan ulang **di bawah lock** |
| 6 | Status yang artinya berbeda tidak boleh berbagi nama |
| 7 | Kewenangan yang lebih besar tidak boleh punya guard yang lebih longgar |
| 8 | Paginator di halaman ber-tab wajib `withQueryString()` |
| 9 | Idempotency key tidak boleh bergantung pada waktu render saja |
| R1 | Memperbaiki satu contoh dari sebuah pola **bukan berarti polanya hilang** — sisir semua tempat sejenis |
| R2 | Teks yang menggambarkan status harus **diturunkan dari status**, bukan di-hardcode |

### Tambahan dari review Fase 4 (11 temuan)

| Aturan yang lahir | Dari |
|---|---|
| **Idempotency key mengidentifikasi ISI KIRIMAN**, bukan sesi/tab. Perbaikan yang menukar "uang dobel" jadi "uang hilang" bukan perbaikan | key dipakai bersama antar-permintaan yang sedang jalan |
| Bug yang **gejalanya menyerupai keberhasilan** paling berbahaya — tak akan dilaporkan siapa pun | toast hijau padahal uang tak tercatat |
| Re-validasi di bawah lock harus memeriksa **semua** syarat yang diperiksa fase cepat, bukan sebagiannya | status invoice terlewat, hanya nominal yang dicek ulang |
| Satu komponen yang gagal tidak boleh menghentikan **rantai fallback** — justru fallback itu alasan rantainya ada | pembaca QR meledak ⇒ jalur berikutnya tak pernah dicoba (kasus OCR, sebelum dihapus) |
| Pemeriksaan ketersediaan harus mencerminkan **semua** jalur yang dipakai library, bukan satu yang kita ingat | cek GD saja padahal decoder pakai Imagick bila ada |
| Mencabut kaitan tak boleh **melebarkan** akses; informasi yang sudah diketahui jangan dibuang | `detach()` menolkan `pop_id` |
| Data tanpa pemilik tetap butuh gerbang — "belum bisa di-scope" bukan berarti "boleh dilihat semua orang" | daftar berkas yatim bocor lintas region |
| Kewenangan menulis ke sebuah catatan tak boleh lebih longgar daripada kewenangan membacanya | setoran target pelunasan tak diotorisasi Region |
| Nomor berurut yang dibaca tanpa lock akan tabrakan tepat di saat tersibuk | `deposit_number` `max + 1` |
| Konfigurasi yang menjanjikan perilaku (`$tries`) harus benar-benar terjadi, atau dihapus | service menelan semua exception |

Rincian mekanisme tiap temuan: [`docs/plan/kolektor/review-fase-1-3.md`](../plan/kolektor/review-fase-1-3.md).
