# Analisa Dashboard Utama — Rapor & Insight Region (Fase 3)

> Task: ADHOC-343. Permintaan user 2026-11-30: "informasi masih terlalu umum,
> tidak ada ringkasan yang jadi insight, temuan anomali, kurang transparan,
> tidak tahu kelemahan di region mana". Kelanjutan
> `analisa-dashboard-owner-statistik.md` (Fase 1) & `analisa-dashboard-owner-fase-2.md` (Fase 2).

## 1. Kondisi Sekarang (Diagnosa)

Cakupan metrik `GET /` sudah lebar: keuangan, aging piutang, kas/kolektor,
funnel, churn, tiket & SLA, delivery FOP, gudang, dan kartu modul ADHOC-313.

### Akar masalah
Bukan kurang metrik, tapi **kurang lapisan analisis**:
1. **Semua angka absolut untuk SATU filter** (satu region atau gabungan).
   Satu-satunya perbandingan antar region = chart jumlah pelanggan per Region.
   Untuk tahu region mana yang lemah, owner harus ganti filter satu per satu
   dan mencatat angka sendiri.
2. **Tidak ada pembanding periode lalu** — angka 82% tidak bilang apakah itu
   naik atau anjlok.
3. **Tidak ada ambang tertulis** — "Kondisi Usaha" (operational pulse)
   memberi label tapi owner tidak bisa melihat aturan penilaiannya.
4. **Tidak ada kalimat kesimpulan** — owner harus menyimpulkan sendiri dari ±40 angka.

## 2. Solusi (dikoding)

`App\Services\DashboardBranchInsightService` — dipanggil dari
`DashboardController::index()` (ikut cache 60 dtk, output array skalar).
Partial `resources/views/dashboard/partials/branch-insight.blade.php`, tab baru
**Rapor Region** (juga tampil di tab Semua, tepat di bawah kartu metrik).

1. **Rapor Region** — tabel semua region dalam scope user × 9 metrik, warna
   status per sel, panah perubahan vs periode lalu, kolom "Kelemahan", baris
   total "Seluruh Region". Diurutkan dari skor terendah.
2. **Skor** = rata-rata status metrik yang punya data (hijau 100 / kuning 50 /
   merah 0). Sengaja tanpa bobot tersembunyi — owner bisa menghitung ulang.
3. **Ambang transparan** — `DashboardBranchInsightService::METRICS` satu-satunya
   sumber; panel "Cara membaca & ambang penilaian" merender langsung dari situ.
4. **Anomali** — perubahan tajam vs periode lalu atau jauh dari rata-rata jaringan:
   tertagih turun ≥10 poin (≥20 = kritis); tertagih ≥15 poin di bawah jaringan;
   putus langganan ≥2× periode lalu (min 3); aktif baru ≤½ periode lalu (min 4);
   tiket ≥1,5× periode lalu (min 5); tiket/100 pelanggan ≥2× jaringan;
   calon pelanggan menumpuk (≥10 atau ≥10% pelanggan aktif).
5. **Ringkasan Temuan** — kalimat yang dibangkitkan dari angka rapor yang sama
   (tertagih jaringan + delta, pertumbuhan & region menyusut, rapor terbaik/terendah
   + kelemahannya, piutang terberat, gangguan terbanyak, pemasangan terlambat).

### Metrik & ambang awal (keputusan Claude — silakan disetel)

| Metrik | Definisi | Hijau | Kuning |
|---|---|---|---|
| Tertagih | pembayaran valid ATAS tagihan periode itu, masuk s/d akhir periode ÷ tagihan periode (bukan rumus kartu Uang Masuk) | ≥90% | ≥75% |
| Piutang | piutang (Invoice::scopePiutang) ÷ tagihan per bulan | ≤0,5× | ≤1× |
| Tumbuh/bln | (aktif baru − putus) ÷ bulan ÷ aktif | ≥0,5% | ≥0% |
| Churn/bln | putus ÷ bulan ÷ aktif | ≤1,5% | ≤3% |
| Terisolir | suspended ÷ (aktif+suspended) | ≤5% | ≤10% |
| Gangguan/100 | tiket baru tanpa yang dibatalkan ÷ bulan ÷ aktif × 100 | ≤5 | ≤10 |
| SLA Tiket | tiket periode yang tidak breach | ≥90% | ≥75% |
| Lama Pasang | rata-rata hari task PSB dibuat → selesai | ≤3 | ≤7 |
| Antrean Telat | survey >1 hari + PSB >3 hari belum selesai | 0 | ≤3 |

### Aturan yang dijaga
- Semua query lewat `applyUserScope()`; rapor tidak pernah memuat region di luar scope.
- POP digulung ke region induk **hanya jika induknya dalam scope user**.
- Rapor **mengabaikan filter Region** (gunanya membandingkan); region terpilih di-highlight.
- Metrik gangguan ikut gerbang `tickets.history.view`, metrik lapangan ikut
  `task.view.all` — sama dengan blok Fase 1. Tanpa permission baru.
- Rasio dihitung dari jumlah mentah setelah digulung (bukan rata-rata rasio).
- Region tanpa pelanggan aktif & tanpa tagihan disembunyikan (belum beroperasi).

## 2b. Revisi setelah audit (2026-12-01)

Audit atas permintaan user ("benar-benar sesuai atau kosmetik?") dengan
menjalankan service ke dev DB. Cacat yang ditemukan & perbaikannya (masing-masing
punya test yang gagal di kode lama, `DashboardRaporCabangInsightTest`):

1. **Anomali palsu tiap awal bulan** — bulan berjalan dibanding bulan lalu penuh.
   → Periode yang memuat hari ini dipotong s/d sekarang; pembanding dipotong di
   hari yang sama (dikunci ke akhir bulan pendek).
2. **"Tidak ada data" dinilai hijau** (dev DB: skor 90 tanpa data apa pun).
   → Gangguan/SLA kosong bila region belum pernah punya tiket; Antrean Telat
   kosong bila belum pernah punya task Survey/PSB; Tumbuh kosong bila region
   belum punya riwayat status (impor legacy). Metrik kosong tidak ikut skor.
3. **Tertagih tergelembung bayar tunggakan** → rumus diganti (lihat tabel).
   Kartu "Uang Masuk" sengaja tidak diubah; keterangan metrik menyebut bedanya.
4. **Tumbuh mutlak** → persen dari pelanggan aktif per bulan.
5. **Tiket batal ikut dihitung** → dikeluarkan (bucket DIBATALKAN).
6. **Ekstrapolasi bulan berjalan** (dev DB: churn 1.145%/bln dari impor pagi hari)
   → rasio per bulan dibagi bulan kalender, tanpa proyeksi.
7. **Tertagih 0% merah tiap tanggal 1** → selama periode berjalan Tertagih
   ditampilkan tanpa warna & tidak ikut skor; dinilai lewat delta/anomali.

Temuan data (di luar scope, tidak diubah): impor Caruban & Siman 2026-12-01
mengisi `terminated_at` = **waktu impor** (129 pelanggan, 7 menit setelah dibuat),
bukan tanggal putus asli. Rapor jadi menampilkan "lonjakan putus" Desember yang
sebenarnya artefak impor. Jalurnya diperbaiki di ADHOC-347
(`--terminated-at`/`--rekap-date` di `app:customer-package-reconcile-excel`);
129 baris dev DB yang sudah terlanjur belum dikoreksi.

## 2c. Tren 6 bulan per region (2026-12-01)

Permintaan user: "kenapa tidak ada chart untuk mendukung data?". Akar: rapor
cuma membandingkan SATU periode lalu (satu panah) — tidak membedakan region
yang turun pelan berbulan-bulan dari yang sekali jelek lalu pulih.

- `DashboardBranchInsightService::trend()` → key `trend` di output `build()`:
  `TREND_MONTHS` (6) bulan **tutup** terakhir s/d `period_to`; bulan berjalan
  dikeluarkan (angkanya belum final → ujung garis selalu anjlok palsu).
- Hanya **Tertagih** (definisi sama dengan rapor) dan **Churn/bln**. Metrik
  posisi (terisolir, piutang, antrean) tidak punya riwayat bulanan.
- Penyebut churn bulan M = aktif sekarang + yang putus sejak awal M (mereka
  masih aktif waktu itu). Aktivasi sesudah M tidak dikurangkan (riwayat
  aktivasi impor kosong) → sedikit kebesaran di region yang tumbuh.
- View: small multiples (satu kartu per region, 2 chart: Tertagih & Churn —
  bukan dua sumbu Y), skala Y sama di semua kartu, garis region (primary) +
  seluruh region (abu putus-putus) + target (abu bertitik), tooltip, tabel
  "Lihat angka tren". Abu `#929292`/`#8A8A8A` dipilih lewat validator dataviz
  (token text-disabled kontras < 3:1, text-muted terlalu mirip primary).
- Biaya di dev DB: build total 131 ms, +8 query (1 per bulan untuk Tertagih).

### 2d. Revisi 2026-12-17 (ADHOC-396): panel dipisah + angka mentah

Keluhan user: panel terbaca tren pertumbuhan pelanggan (ada Churn) padahal
isinya Tertagih (tagihan); persennya tidak jelas asalnya.

- Dua panel: **Tren Pelanggan** (tumbuh bersih + churn) & **Tren Penagihan**
  (tertagih). Judul menyebut isinya.
- Pelanggan per bulan direkonstruksi dari `customer_services.activation_date`
  + `customers.terminated_at`: Awal (aktivasi < tgl 1 & belum putus), Baru,
  Putus, Akhir = Awal + Baru − Putus. `customer_status_logs` tidak dipakai —
  di dev baru tercatat sejak 2026-12, 6 bulan tutup jadi "0 baru" palsu.
  Poin penyebut churn di §2c (aktif sekarang + putus sesudahnya) **diganti**.
- Hanya status pernah-aktif; calon pelanggan punya activation_date sementara.
  terminated_at pelanggan yang kembali aktif diabaikan.
- Tiap persen disertai angka mentah: kartu "(X dari Y)", tooltip, tabel
  "Lihat angka & cara hitung". Sumbu tumbuh/churn dibatasi ±15%.
- Belum: kolom Tumbuh/bln tabel Rapor masih dari log status.

## 3. Batasan / Lanjutan

- Pembanding periode lalu untuk rasio ber-penyebut snapshot (churn, gangguan/100)
  memakai jumlah aktif saat ini — cukup untuk arah, bukan laporan resmi.
  Butuh snapshot bulanan bila ingin presisi.
- Ambang masih konstanta kode; kalau owner sering menyetel, pindahkan ke tabel setting.
- Ide lanjutan: tren skor region 6 bulan, rapor per kolektor/teknisi, notifikasi
  anomali kritis ke owner (Telegram), P4 kesehatan sistem (belum di-acc).
