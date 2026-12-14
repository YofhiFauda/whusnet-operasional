# Rancangan — Agent Penagih di Bawah Kolektor

**Tanggal:** 2026-12-07
**Status:** rancangan **disetujui user 2026-12-07**. **Fase 1–4 dikoding 2026-12-07** (commit lokal di `dev`, belum push; plan `plan-agent-penagih-fase-1-2.md`, `plan-agent-penagih-fase-3.md`). Fase 3: kwitansi **tidak** mengunci unverify (keputusan user). Fase 4: Setoran Kas + Laporan Bayar Kolektor sampai tingkat agent; `CollectorMonthlyReportService` tidak diubah (rekap per region, tak membaca penagih).
**Pemicu:** permintaan user — *"Admin memerintahkan para kolektornya untuk melakukan penagihan … kolektor mempunyai banyak agent yang menagih uang kepada pelanggan yang dikelola kolektor tersebut, Agent lapor ke Kolektor, Kolektor setor ke Admin, Admin cross check nominal dan pelanggannya, salah input bisa di-undo. Lalu Admin menyerahkan ke Setoran Kas."*

Konteks modul yang wajib dibaca dulu: [`docs/kolektor/README.md`](../../kolektor/README.md), [`business-logic.md`](../../kolektor/business-logic.md), [`database-schema.md`](../../kolektor/database-schema.md), [`analisa-setoran-kas-admin.md`](analisa-setoran-kas-admin.md).

---

## 1. Diagnosa awal — kondisi sistem sekarang

### 1.1 Rantai uang hari ini: tiga tingkat

```
Pelanggan ──bayar──▶ KOLEKTOR ──setor──▶ ADMIN ──setor kas──▶ OWNER
                     (Worklist)          (Worksheet Admin)     (Setoran Kas)
```

| Tingkat | Tempat | Data | Service |
|---|---|---|---|
| Pelanggan → Kolektor | `/collector-worklist` | `payments.collected_by` = kolektor, `payments.collector_deposit_id` NULL = saldo kolektor | `CollectorPaymentService`, `CollectorBalanceService` |
| Kolektor → Admin | `/collector-worksheet/{collector}` tab Setoran | `collector_deposits` (status `menunggu_verifikasi` → `terverifikasi`/`selisih`/`lebih_setor` → `selisih_lunas`/`dihapus_buku`) | `CollectorDepositService` |
| Admin → Owner | `/cash-deposits` | `collector_deposits.cash_deposit_id`, `payments.cash_deposit_id` | `AdminCashBalanceService`, `CashDepositService` |

Prinsip yang sudah tertanam dan **wajib dipertahankan** di tingkat baru:
- Saldo = **angka turunan** dari payment, tanpa kolom saldo.
- Setor = **seluruh** saldo, tanpa setoran parsial.
- Uang fisik (`declared_amount`) dihitung **pihak penerima**, bukan diketik penyetor.
- Kalau ada selisih, `note` wajib diisi. Verifikator tidak boleh sama dengan penyetor.
- Pembayaran tidak bisa diketik langsung sebagai hasil kunjungan `bayar`. Visit Log menjadi kontrol anti-fraud.

### 1.2 Yang belum ada / masalahnya

1. **Tidak ada tingkat di bawah kolektor.** Di lapangan, kolektor punya beberapa agent yang benar-benar mengetuk pintu, tetapi sistem hanya mengenal kolektor. Akibatnya uang yang dipegang agent tidak tercatat di mana pun. Kolektor menanggung semuanya, dan kalau agent kurang setor ke kolektor, kekurangan itu tidak punya jejak.
2. **"Agent" yang ada sekarang bukan penagih.** Tabel `agents` (model `App\Models\Agent`, 2026-09-12) adalah master mitra **referral** Business Development. Datanya **tanpa akun login**, dan dipakai lewat `customers.agent_id` untuk mencatat siapa yang mereferensikan pelanggan. Menurut user, orangnya **sama**: agent referral itu juga yang menagih. Fungsi referral tetap berjalan sebagai daftar sortir ("agent mana yang mendapat referral"), sedangkan tugas utamanya kini menagih, dengan akun sendiri.
   → **Jebakan nama:** `customers.agent_id` sudah dipakai untuk referral. Kolom agent penagih **tidak boleh** memakai nama itu.
3. **Verifikasi setoran tidak bisa di-undo.** `CollectorDepositService::verify()` bersifat final. Kalau admin salah ketik `declared_amount` (misalnya Rp1.500.000 tertulis Rp150.000), hasilnya selisih palsu yang tidak bisa dihapus, kecuali lewat hapus buku. Yang sudah ada hanya **tolak pembayaran** sebelum setoran diverifikasi (`PaymentController::reject()`).

---

## 2. Tujuan, bukan tujuan, anti-tujuan

**Tujuan**
- Rantai uang menjadi empat tingkat: **Pelanggan → Agent → Kolektor → Admin → Setoran Kas**.
- Agent punya akun, mencatat pembayaran dan kunjungan, lalu setor seluruh saldonya ke kolektor induknya.
- Kolektor mengoreksi setoran agent: menghitung uang fisik, melihat daftar pelanggan, dan menentukan hasilnya (cocok, kurang setor, atau lebih setor).
- Kolektor tetap bisa menagih sendiri dan memantau agentnya.
- Admin, saat cross check setoran kolektor, melihat rincian per sumber sampai ke tingkat agent dan pelanggan.
- Setoran Kas bisa ditelusuri sampai Kolektor → Agent → Pelanggan → nominal.
- Salah input bisa di-undo di dua titik: tolak pembayaran, dan batalkan verifikasi setoran.

**Bukan tujuan**
- Mengubah alur Setoran Kas Admin → Owner, kecuali menambah tingkat agent pada rincian sumbernya.
- Undo verifikasi **Setoran Kas** (Admin → Owner). Belum diminta.
- Mengubah alur referral BD. Dropdown referral tetap membaca tabel `agents`.
- Komisi atau fee agent.

**Anti-tujuan** (fitur dianggap gagal walau secara teknis jalan)
- Ada uang yang bisa lolos tanpa jejak di antara agent dan kolektor.
- Kurang setor agent ikut membebani angka setoran kolektor ke admin, sehingga admin tidak bisa membedakan siapa yang nombok.
- Undo mengubah angka di tingkat atas secara diam-diam. Contohnya membatalkan verifikasi setoran agent padahal uangnya sudah diteruskan ke admin atau masuk Setoran Kas.
- Guard uang tersalin ganda di dua service, sehingga salah satunya tertinggal saat diperbaiki.

---

## 3. Keputusan user (percakapan 2026-12-07)

| # | Keputusan |
|---|---|
| U1 | Agent = orang yang sama dengan agent referral BD. Daftar `agents` tetap untuk sortir referral; agent sekarang **punya akun login**. **Digantikan 2026-12-12** oleh `rancangan-satu-master-agent.md`: akun agent jadi satu-satunya identitas, referral menunjuk akun itu, master `agents` dipensiunkan. |
| U2 | Agent mencatat pembayaran seperti kolektor. |
| U3 | Aturan setoran agent → kolektor ikut pola yang ada: setor wajib seluruh saldo, uang fisik dihitung penerima (kolektor), selisih wajib bercatatan. |
| U4 | **Kolektor memilih pelanggan untuk tiap agent.** Satu pelanggan dipegang satu agent; tiap agent memegang pelanggan yang berbeda. |
| U5 | Halaman assign agent untuk kolektor meniru Worksheet Admin. **Admin juga bisa** memasukkan pelanggan ke agent, untuk berjaga-jaga kalau kolektor kesulitan. |
| U6 | Kolektor **tetap bisa menagih sendiri** dan memantau agent. |
| U7 | Undo = **Opsi C**: (A) tolak pembayaran diperluas ke kolektor, dan (B) **batalkan verifikasi setoran**, dengan pengaman. Ini mencabut keputusan lama "verifikasi itu final" untuk kondisi tertentu (§7). |
| U8 | Setoran Kas menampilkan nominal, kolektor, agent, dan pelanggan. |

---

## 4. Pendekatan

| | Pendekatan | Untung | Rugi |
|---|---|---|---|
| **A (dipilih)** | **Pakai ulang `collector_deposits` untuk setoran agent.** Satu tabel setoran untuk dua tingkat, dibedakan oleh kolom penerima. Setoran agent yang sudah diverifikasi kolektor "diteruskan" ke dalam setoran kolektor berikutnya. | Status, selisih, pelunasan lintas setoran, hapus buku, idempotensi, nomor, audit, notifikasi, realtime, dan guard verifikator ≠ penyetor **dipakai apa adanya**. Satu salinan guard. | Query lama yang membaca `collector_deposits` harus ditinjau agar setoran agent tidak tercampur (lihat risiko §10). |
| B | Tabel baru `agent_deposits` + `AgentDepositService` yang menyalin `CollectorDepositService`. | Isolasi total, query lama aman. | Seluruh guard uang **tersalin dua kali**. Ini persis pola yang dilarang modul ini ("dua jalur tulis dengan dua salinan guard adalah cara tercepat salah satunya ketinggalan"). |
| C | Agent diperlakukan sebagai kolektor biasa yang setor langsung ke admin; kolektor hanya memantau. | Paling murah. | Bertentangan dengan U3: kolektor tidak lagi mengoreksi setoran agent. |

**A dipilih.** User menyerahkan keputusan teknis ke Claude, jadi pilihan ini adalah keputusan Claude, bukan keputusan user.

---

## 5. Model data

Semua kolom baru **nullable**, sehingga data lama tetap sah tanpa backfill.

### 5.1 Identitas & hirarki

| Perubahan | Isi | Alasan |
|---|---|---|
| Role baru `agent` (`RoleSeeder`, `is_system`) | Role global; batasnya lewat Region scope, **bukan** role per region | CLAUDE.md larangan keras #1 |
| `users.parent_collector_id` FK `users`, nullable, `restrictOnDelete` | Kolektor induk agent. Wajib diisi untuk user ber-role `agent` (divalidasi di form user) | U4: satu agent hanya punya satu induk. Kalau induknya dua, tidak jelas ke mana agent harus setor |
| `agents.user_id` FK `users`, nullable, **unique**, `nullOnDelete` | Menyambungkan master referral ke akun penagih | U1: satu orang, satu identitas. Agent referral yang tidak menagih tetap tanpa akun |

### 5.2 Pelanggan

| Perubahan | Isi |
|---|---|
| `customers.collecting_agent_id` FK `users`, nullable, `nullOnDelete`, index | Agent penagih pelanggan ini. **Bukan** `agent_id`, karena nama itu sudah dipakai referral |

Invariant ditegakkan di aplikasi, dari **satu** method assign (§8):
- `collecting_agent_id` hanya boleh terisi kalau `collector_id` terisi, dan agent tersebut adalah anak (`parent_collector_id`) dari `collector_id` itu.
- Region pelanggan harus masuk Region scope agent (`EffectiveAccessService`).
- `CustomerObserver::updating()`: kalau `collector_id` **atau** `pop_id` berubah → `collecting_agent_id` di-NULL-kan. Ini sejalan dengan aturan pindah region yang sekarang melepas kolektor tanpa syarat (ADHOC-107). Supaya tidak bergantung pada urutan kode, NULL tetap dipaksa juga saat kolektor dilepas.

### 5.3 Setoran (`collector_deposits`)

| Kolom baru | Isi |
|---|---|
| `recipient_id` FK `users`, nullable | **NULL = setoran ke admin** (semua baris lama). Terisi = setoran agent ke kolektor ber-id ini, yaitu kolektor induknya saat setor (snapshot) |
| `forwarded_deposit_id` FK self, nullable, `restrictOnDelete` | Setoran agent yang sudah diverifikasi kolektor, lalu ikut diserahkan kolektor dalam setoran **kolektor → admin** ini |

`collector_id` tetap berarti **penyetor**: untuk setoran agent, isinya user agent. `verified_by` untuk setoran agent berisi kolektor.

### 5.4 Pembayaran & kunjungan — tanpa kolom baru

- `payments.collected_by` = agent untuk pembayaran yang ditagih agent. Ini snapshot beku, seperti sekarang.
- `payments.collector_deposit_id` = setoran **agent** yang memuatnya.
- `collector_visits.collector_id` = **siapa yang datang** ke pintu (agent atau kolektor). Nama kolom tetap; artinya diperluas menjadi "penagih".

### 5.5 Rumus saldo (turunan, tanpa kolom)

```
saldo(agent)    = Σ payment VALID (collected_by = agent, collector_deposit_id NULL)       ← rumus lama, tak berubah

saldo(kolektor) = Σ payment VALID (collected_by = kolektor, collector_deposit_id NULL)    ← tagihan sendiri
                + Σ setoran agent { recipient_id = kolektor,
                                    status sudah diverifikasi (bukan menunggu),
                                    forwarded_deposit_id NULL }
                      → declared_amount − max(difference, 0)                             ← uang FISIK yang dia terima
```

Alasannya mengikuti `AdminCashBalanceService`: yang berpindah tangan adalah uang **fisik**. Kurang setor agent tercatat sebagai kewajiban agent kepada kolektor (`Kurang Setor` agent), **bukan** pengurang diam-diam di setoran kolektor ke admin. Kelebihan setor dikembalikan fisik ke agent.

### 5.6 Setoran kolektor → admin, dengan isi dua sumber

```
computedAmount(setoran kolektor) = Σ payment yang ditautkan langsung (tagihan sendiri)
                                 + Σ uang fisik setoran agent yang ditautkan (forwarded_deposit_id = ini)
```

`CollectorDepositService::submit()` untuk kolektor menautkan **keduanya** sekaligus, sehingga seluruh saldo tersetor. Rumus `difference`, pelunasan selisih, dan hapus buku tetap sama.

---

## 6. Halaman & alur

### 6.1 Agent — `/collector-worklist` (halaman yang sama dengan kolektor)

- Tagihan yang tampil: pelanggan dengan `collecting_agent_id = auth()->id()` + Region scope + periode berjalan (aturan §1 `business-logic.md`).
- Catat pembayaran, catat kunjungan, setor. Rute **tanpa** parameter user; pelakunya `auth()->user()`.
- Setor → `recipient_id` = `parent_collector_id` agent saat itu.
- Portal QR staf (`/customer-portal/kolektor/...`) juga terbuka untuk agent, dengan aturan batch yang sama.
- Agent **tidak** bisa mencetak kwitansi (`collector_worksheet.print` tidak diberikan).

### 6.2 Kolektor — Worklist (menagih sendiri) + halaman baru **Worksheet Agent**

- **Worklist kolektor:** hanya pelanggan `collector_id = saya` **dan `collecting_agent_id` NULL**. *(Keputusan Claude: pelanggan yang sudah dipegang agent tidak ikut tampil di worklist kolektor. Tujuannya mencegah dua orang mengetuk pintu yang sama dan memperjelas siapa yang bertanggung jawab. Kolektor tetap melihat pelanggan itu di Worksheet Agent.)*
- **Worksheet Agent** (`/agent-worksheet`, baru), meniru `/collector-worksheet`:
  - `index`: daftar agent milik kolektor (saldo belum disetor, kurang setor, jumlah pelanggan) + panel "pelanggan saya tanpa agent" untuk di-assign.
  - `show/{agent}`: 4 tab seperti Detail Kolektor —
    - **Pembayaran:** tunggakan pelanggan agent + riwayat pembayaran, termasuk tombol **Tolak** (§7.1).
    - **Setoran:** daftar setoran agent; verifikasi (hitung uang fisik, `note` wajib bila selisih, pelunasan selisih lama); **Batalkan verifikasi** (§7.2).
    - **Kunjungan:** laporan aging agent.
    - **Atur Pelanggan:** assign / lepas.
  - Gerbang: penonton = kolektor induk agent itu, **atau** admin dengan `collector_worksheet.view` + Region scope (all-or-nothing, seperti `CollectorWorksheetController::show()`).

### 6.3 Admin

- **Detail Kolektor** (`/collector-worksheet/{collector}`):
  - Tab **Atur Pelanggan** mendapat kolom/aksi "Agent" untuk assign ke agent kolektor tersebut (U5). Method dan guard-nya **sama** dengan jalur kolektor.
  - Tab **Setoran**: cross check menampilkan rincian per sumber: "Tagihan sendiri: X pelanggan, Rp…", "Setoran Agent A (SETOR-…): Y pelanggan, Rp… — kurang setor Rp…". Setiap baris bisa dibuka sampai daftar pelanggan.
  - Daftar agent milik kolektor + ringkasan saldonya, sebagai pemantauan.
- **Setoran Kas** (`/cash-deposits`): rincian sumber bertambah satu tingkat: Kolektor → *Agent* → Pelanggan → nominal.

### 6.4 Alur lengkap

```
1. Kolektor/Admin assign pelanggan ke agent               (customers.collecting_agent_id)
2. Agent tagih → payment(collected_by=agent)              saldo agent naik
3. Agent setor seluruh saldo → collector_deposits(recipient=kolektor, status=menunggu)
4. Kolektor hitung uang fisik → verify()                  terverifikasi / selisih / lebih_setor
                                                          saldo kolektor naik sebesar uang fisik
5. Kolektor setor seluruh saldo → collector_deposits(recipient=NULL)
       menautkan: payment tagihan sendiri + setoran agent terverifikasi (forwarded_deposit_id)
6. Admin hitung uang fisik → verify()                     (alur lama)
7. Admin setor kas → cash_deposits                        (alur lama)
```

---

## 7. Undo (U7 — Opsi C)

### 7.1 Tolak pembayaran — diperluas ke kolektor

| Siapa | Boleh menolak payment yang… |
|---|---|
| Admin (`payments.*` seperti sekarang) | setorannya belum diverifikasi (aturan lama, tidak berubah) |
| **Kolektor** (permission baru) | `collected_by` = agent anaknya **dan** setoran agent itu belum dia verifikasi |

Dipakai satu sumber aturan yang sama dengan `PaymentController::reject()` (`DepositStatus::isVerified()`), tidak ditulis ulang. Saldo agent turun sendiri karena saldo adalah angka turunan. Alasan penolakan wajib. Agent menerima notifikasi. Visit `bayar` yang menempel ikut diproses seperti penolakan sekarang.

### 7.2 Batalkan verifikasi setoran — baru

`CollectorDepositService::unverify(CollectorDeposit $deposit, User $actor, string $reason)`: status kembali ke `menunggu_verifikasi`, lalu `declared_amount`, `difference`, `note`, `verified_by`, dan `verified_at` dikosongkan. Setelah itu setoran bisa dihitung ulang. Berlaku untuk **dua tingkat** (agent→kolektor dan kolektor→admin) lewat method yang sama.

**Boleh dibatalkan hanya kalau SEMUA syarat ini terpenuhi**, diperiksa di bawah `lockForUpdate`:

| Syarat | Alasan |
|---|---|
| Status ∈ `terverifikasi`, `selisih`, `lebih_setor` | `selisih_lunas` artinya sudah dilunasi setoran lain. `dihapus_buku` artinya kerugian sudah diakui Owner. Keduanya harus dibuka dari tempat lain dulu |
| `settled_amount = 0` | Kalau sudah ada setoran lain yang mencicil selisihnya, setoran pelunas itu harus dibatalkan dulu |
| Setoran agent: `forwarded_deposit_id` NULL | Uangnya belum diteruskan kolektor ke admin. Kalau sudah diteruskan, batalkan dari atas dulu |
| Setoran kolektor: `cash_deposit_id` NULL | Uangnya belum masuk Setoran Kas |
| Pelaku = `verified_by`, **Owner**, atau **admin lain** pemegang `collector_worksheet.validate` (keputusan user 2026-12-07: admin lain boleh, untuk berjaga-jaga kalau verifikatornya tidak masuk). Untuk setoran agent: kolektor induk (verifikator), Owner, atau admin | Admin lain tetap wajib lolos guard Region all-or-nothing (`assertVerifierCanSeeAllPayments()`) |
| Pelaku ≠ **penyetor** setoran itu | Kolektor tidak boleh membatalkan verifikasi setorannya sendiri ke admin. Kalau bisa, dia bisa menghapus catatan kurang setor miliknya |
| Alasan wajib (`ReasonValidationRule`) | Undo uang tanpa alasan adalah celah |

Efek samping di **transaksi yang sama**:
- Kalau setoran ini membawa `settlement_amount` ke setoran lama (`settles_deposit_id`): `settled_amount` setoran lama dikurangi, dan kalau sebelumnya `selisih_lunas`, statusnya kembali ke `selisih`. *Kurang setor lama muncul lagi*; ini memang benar.
- Untuk setoran agent: saldo kolektor turun sendiri, karena setoran yang menunggu tidak dihitung (§5.5).
- `audit_logs` (module `kolektor`, action `verifikasi_dibatalkan`, nilai lama dan baru). Notifikasi ke penyetor. Realtime `CollectorDepositUpdated` aksi baru `verifikasi_dibatalkan`.

> **Mencabut keputusan lama.** `business-logic.md` §5 menyatakan setoran terverifikasi adalah dokumen serah-terima final. Itu tetap berlaku **begitu uangnya diteruskan ke tingkat atas**. Sebelum itu, uang masih di tangan verifikator, sehingga membetulkan salah ketik tidak menghapus jejak siapa pun. Bukti tetap ada di audit, notifikasi, dan riwayat. Bagian §5 dokumen itu wajib diperbarui saat fitur ini dikoding.

---

## 8. RBAC

| Permission (baru, dari `features × actions`) | Role default | Untuk |
|---|---|---|
| `kolektor.view` / `.pay` / `.deposit` / `.visit` (sudah ada) | kolektor, **agent** | Worklist |
| `agent_worksheet.view` | kolektor | Worksheet Agent miliknya |
| `agent_worksheet.assign` | kolektor | Assign / lepas pelanggan ke agent |
| `agent_worksheet.validate` | kolektor | Verifikasi + batal verifikasi setoran agent, tolak pembayaran agent |
| `collector_worksheet.assign` (sudah ada) | admin, pop_admin | Admin assign ke agent dari Detail Kolektor |
| `collector_worksheet.validate` (sudah ada) | admin, pop_admin | + batal verifikasi setoran kolektor |

Hapus buku selisih **agent**: permission baru `agent_worksheet.approve`, default **admin + Owner** (keputusan user 2026-12-07), dan **tidak** untuk kolektor. Kolektor yang menemukan selisih agent tidak boleh sekaligus menghapus bukunya. Admin boleh, karena admin bukan pihak yang memverifikasi setoran agent. Guard Region dan "bukan penyetor sendiri" tetap sama dengan `writeOff()`. Hapus buku selisih **kolektor** tetap `collector_worksheet.approve` (Owner saja, aturan lama).

Guard yang dipakai ulang, **bukan disalin**:
- Verifikator ≠ penyetor.
- Verifikator wajib bisa melihat seluruh payment di setoran.
- Agent/kolektor tidak bisa dinonaktifkan selama masih pegang saldo atau punya kurang setor (`UserController::update()`, diperluas ke role `agent`).
- **Kolektor tidak bisa dinonaktifkan selama masih punya agent aktif**, atau masih ada setoran agent yang belum diverifikasi / belum diteruskan.

> **Deploy:** `RolePermissionSeeder` memakai `sync()` dan akan **menimpa** matrix yang sudah diatur manual di prod. Tambahkan permission ke role tujuan dengan `syncWithoutDetaching`, lalu `EffectiveAccessService::clearCache()`.

---

## 9. Bertahap

| Fase | Isi | Bisa dipakai sendiri? |
|---|---|---|
| **1** | Role `agent`, `users.parent_collector_id`, `agents.user_id`, `customers.collecting_agent_id` + observer pelepas; form user (pilih induk, tautkan ke master agent); assign oleh kolektor (Worksheet Agent tab Atur Pelanggan) & admin; Worklist agent (bayar + kunjungan, **belum** setor) | Ya, agent sudah bisa menagih. Saldo agent menumpuk sampai Fase 2 |
| **2** | `recipient_id` + `forwarded_deposit_id`; setor agent → verifikasi kolektor; saldo kolektor gabungan; setoran kolektor dua sumber + rincian cross check admin; notifikasi & realtime | Rantai uang utuh |
| **3** | Undo: tolak oleh kolektor + `unverify()` dua tingkat | — |
| **4** | Setoran Kas rincian tingkat agent; laporan (`CollectorMonthlyReportService`, `CollectorPaymentReportService`) dikelompokkan per kolektor induk; dokumentasi modul diperbarui | — |

Fase 1 dan 2 sebaiknya rilis bersamaan ke prod. Agent yang sudah menagih tapi belum bisa setor membuat uang menggantung.

---

## 10. Risiko & titik rawan untuk builder

1. **Query lama yang membaca `collector_deposits` tanpa sadar tingkat.** Semua query harus diaudit dan diberi `whereNull('recipient_id')` atau `whereNotNull(...)` secara eksplisit:
   - `AdminCashBalanceService` sudah difilter `verified_by = admin`, sehingga setoran agent (diverifikasi kolektor) tidak masuk. Tetap tambahkan `recipient_id IS NULL`, karena admin yang merangkap kolektor bisa lolos.
   - `CollectorBalanceService::openShortfallDeposits()`, `outstandingShortfall()`, `popFootprint()`.
   - Notifikasi `notifyVerifiers()`: setoran agent harus memberi tahu **kolektor induk**, bukan admin/pop_admin.
   - Listing dan realtime Worksheet Admin.
   - Grep `collector_deposits` dan `CollectorDeposit::` sebelum mulai.
2. **Kwitansi.** Aturan sekarang menyebut kwitansi boleh dicetak setelah setorannya diperiksa **kantor** (`status != menunggu_verifikasi`). Untuk pembayaran agent, setoran yang ditautkan langsung adalah setoran agent, yang diperiksa **kolektor**, bukan kantor. Syaratnya harus menjadi: setoran agent sudah diteruskan (`forwarded_deposit_id`), **dan** setoran kolektor induknya sudah diverifikasi admin.
3. **Agent pindah induk.** Kalau `parent_collector_id` diubah sementara agent masih pegang saldo atau ada setoran menunggu, uangnya bisa mendarat di kolektor yang salah. Tolak perubahan induk selama saldo ≠ 0 atau ada setoran agent yang belum diteruskan. Pelanggan agent dilepas saat induk berganti.
4. **Visit Log pelanggan yang pindah agent.** Laporan aging per penagih membaca `collector_visits.collector_id`. Riwayat kunjungan agent lama tetap milik agent lama; ini memang benar.
5. **Payment ditolak di setoran yang sudah diteruskan.** Ini sudah tertutup oleh `isVerified()`: setoran agent yang diteruskan pasti sudah terverifikasi.
6. **Realtime ganda.** Kolektor menerima event dari dua peran (sebagai penyetor ke admin dan sebagai verifikator agent). Kanal `App.Models.User.{id}` sudah cukup; jangan buat kanal baru per kolektor.

## 11. Test minimum (wajib merah di kode lama)

Nama mengikuti gejala:
- `AgentHanyaMenagihPelangganMiliknyaTest`: agent B tidak bisa membayar pelanggan agent A; kolektor tidak melihat pelanggan agent di worklistnya.
- `AssignAgentWajibAnakKolektorPelangganTest`: assign ke agent milik kolektor lain ditolak, dari jalur kolektor **dan** admin.
- `PelangganPindahKolektorMelepasAgentTest`.
- `SetoranAgentMasukSaldoKolektorSebesarUangFisikTest`: kurang setor agent tidak mengurangi saldo kolektor diam-diam dan tercatat sebagai kurang setor agent.
- `SetoranKolektorMemuatSetoranAgentTest`: seluruh setoran agent terverifikasi ikut, dan rincian per sumber tampil di cross check admin.
- `SetoranAgentTidakMasukKasAdminTest`: AdminCashBalance tidak menghitung setoran agent.
- `BatalVerifikasiDitolakSetelahDiteruskanTest`: tiga syarat kunci di §7.2.
- `BatalVerifikasiMengembalikanPelunasanSelisihTest`.
- `KolektorMenolakPembayaranAgentSebelumVerifikasiTest`.
- `KwitansiPembayaranAgentMenungguVerifikasiAdminTest`.

## 12. Diserahkan ke builder

- Tampilan persis Worksheet Agent (ikuti `/collector-worksheet`, pola aksi CLAUDE.md: mutasi data → halaman/inline sesuai pola yang ada).
- Nama route dan controller (`AgentWorksheetController`), dengan urutan route static dulu.
- Apakah `unverify()` di Worksheet Admin memakai inline toggle (pola 3, halaman Detail), atau halaman tersendiri bila butuh validasi berbentuk form.
- Bentuk migrasi tabel `agents.user_id` untuk data lama: tidak ada backfill otomatis. Penautan dilakukan manual lewat form user.
