# Runbook Migrasi Foto Legacy

Panduan memindahkan foto pelanggan dari aplikasi lama (folder `proses/`) ke
sistem baru, dari komputer lokal sampai server production, per cabang.

Terkait: ADHOC-358 di `docs/TASKS.md`, command
`app/Console/Commands/OneOff/SyncLegacyPhotoFieldsCommand.php`, test
`tests/Feature/FotoLegacyMasukKolomAplikasiBaruTest.php`. Thumbnail tampilan foto: ADHOC-373, §6.

Placeholder yang dipakai di dokumen ini (ganti sesuai kondisi nyata):

| Placeholder | Arti | Cara tahu |
|---|---|---|
| `SERVER_PROD` | IP/host server production | — |
| `USER_SSH` | user SSH di server (mis. `whusnetapp`) | `ls /home` di server |
| `NAMA_CONTAINER_APP` | container app production (berakhiran tanggal deploy, mis. `app-…-20261207T090840`) | `docker ps` |
| `NAMA_VOLUME` / path bind | tempat `storage/` production | §3.4 |
| `CABANG` | nama cabang yang sedang dimigrasi (mis. `siman`) | — |

---

## 1. Migrasi foto legacy ke sistem baru (latar belakang)

### 1.1 Kondisi awal

- Kolom foto di DB berisi **nama file hash tanpa folder**, mis.
  `024c25ac12707efb3e9af463b056b1e3.jpg`.
- Aplikasi mencari foto lewat `foto_publik()` (`app/Helpers/helpers.php`) di
  **akar disk `public`** → `storage/app/public/<hash>.jpg`. Bukan di
  `storage/app/public/proses/<hash>.jpg`.
- Di Docker, `storage/` adalah **named volume `storage_data`**
  (`docker-compose.yml`), terpisah dari folder `storage/` di host. File yang
  ditaruh di folder host **tidak terlihat** oleh container.

Kesimpulan: foto hanya tampil kalau file-nya ada di **akar
`storage/app/public/` di dalam volume**, dan namanya tercatat di **kolom yang
dibaca halaman**.

### 1.2 Cakupan folder `proses/` (hasil cek dev 2026-12-08)

| | Jumlah |
|---|---|
| Nama foto unik dirujuk DB (16.473 rujukan) | 10.423 |
| File di `proses/` | 958 |
| Cocok dengan DB | 932 (±9%) |
| File `proses/` tanpa rujukan DB | 26 |

Foto rumah/survey (`FOTORUMAH`) **tidak ada satu pun** di `proses/` —
kemungkinan disimpan di folder lain di server aplikasi lama. Foto yang filenya
belum ada akan tampil "FILE TIDAK ADA" sampai filenya disalin.

### 1.3 Padanan kolom lama → baru

Diputuskan dari isi foto (contoh pelanggan Wiwin Widiyanti, I1X13ARQ000029):

| Kolom aplikasi lama | Isinya | Kolom aplikasi baru | Kartu di halaman |
|---|---|---|---|
| `FOTOFORMULIR` | Formulir pendaftaran yang sudah diisi & diteken | `customer_installations.contract_photo` | FOTO KONTRAK |
| `FOTOTTDFORMULIR` | Foto pelanggan sedang meneken | `customer_installations.signature_photo` | FOTO TTD PELANGGAN |
| `FOTORUMAH` | Foto rumah | `customer_surveys.house_photo` | Foto Rumah Pelanggan |
| `FOTOROOTER` | Foto router/pemasangan | `customer_installations.installation_photo` | FOTO PEMASANGAN LAPANGAN |
| `FOTOSPEED` | Speedtest | `customer_technical_details.speedtest_photo` | FOTO BUKTI SPEED TEST |

Sebelum ADHOC-358, `FOTOFORMULIR`/`FOTOTTDFORMULIR` hanya masuk
`customer_technical_details.form_photo/signed_form_photo` (tidak dibaca
halaman mana pun), dan `FOTORUMAH` masuk `customer_surveys.survey_photo`
(kartu "Foto ODP" — label salah). Salinan mentah di
`customer_technical_details` dan `customers.foto_rumah/foto_kontrak` tetap
ada.

### 1.4 Yang sudah diperbaiki di kode (ADHOC-358)

- Importer (`MigrateLegacyDataCommand` + confirm import di
  `CustomerController`) langsung memetakan ke kolom pada tabel 1.3. Cabang yang
  diimpor **setelah** kode ini di-deploy tidak perlu sinkronisasi.
- Kartu FOTO KONTRAK ditambah di Detail Pelanggan (`customers/show`) dan tab
  Pemasangan.
- Command `legacy:sync-photo-fields` untuk data yang sudah telanjur diimpor
  (§2).

---

## 2. Sinkronisasi foto (`legacy:sync-photo-fields`)

### 2.1 Kenapa perlu, padahal file sudah disalin

Dua masalah berbeda, dua langkah:

| Langkah | Memperbaiki | Kalau dilewati |
|---|---|---|
| Salin file ke volume (§3) | File foto ada di server | DB menunjuk file yang tidak ada → "FILE TIDAK ADA" |
| `legacy:sync-photo-fields` | DB: nama foto pindah ke kolom yang dibaca halaman | File ada, tapi halaman tidak mencarinya → kartu kosong |

### 2.2 Apa yang dilakukan

- `customer_surveys.survey_photo` → `house_photo` (lalu `survey_photo`
  dikosongkan).
- `customer_technical_details.form_photo` → `contract_photo` pemasangan
  terakhir pelanggan.
- `customer_technical_details.signed_form_photo` → `signature_photo`
  pemasangan terakhir pelanggan.

Aturan pengaman:

- Hanya nama file **tanpa folder** (ciri data legacy). Upload aplikasi baru
  selalu ada foldernya (`surveys/…`, `installations/…`), jadi foto hasil kerja
  teknisi tidak tersentuh.
- Kolom tujuan yang sudah terisi **tidak ditimpa**.
- Idempoten: dijalankan ulang hasilnya 0 perubahan.
- Tidak menulis audit log (koreksi letak kolom migrasi, bukan perubahan
  pengguna).

### 2.3 Cara menjalankan

```bash
# lihat angka dulu, tanpa mengubah data
php artisan legacy:sync-photo-fields --dry-run
# kalau angkanya wajar, jalankan
php artisan legacy:sync-photo-fields
```

Di container:

```bash
# dev
docker compose exec -u www-data app php artisan legacy:sync-photo-fields --dry-run
# production
docker exec -u www-data NAMA_CONTAINER_APP php artisan legacy:sync-photo-fields --dry-run
```

### 2.4 Kapan dijalankan

| Lingkungan | Kapan |
|---|---|
| Dev | **Sudah** (2026-12-08): 1.888 foto rumah, 2.143 foto kontrak, 2.140 foto TTD. Tidak perlu lagi. |
| Production | **Sekali**, setelah kode ADHOC-358 ter-deploy. Memperbaiki semua cabang yang sudah diimpor sekaligus (Siman, Caruban, dst). |
| Cabang yang diimpor setelah deploy | Tidak perlu — importer sudah benar. |

Command ini **tidak bergantung** pada file foto. Boleh dijalankan sebelum atau
sesudah file disalin; begitu file masuk volume, kartu langsung terisi.

Cek command sudah ada di production (tanda deploy sudah masuk):

```bash
docker exec -u www-data NAMA_CONTAINER_APP php artisan list | grep legacy:sync-photo-fields
```

---

## 3. Mengirim foto dari lokal ke server production

Kode dan foto lewat **jalur berbeda**:

- Kode → git (commit, push, deploy).
- Foto → `scp`. Folder `storage/app/public/` di-ignore git
  (`storage/app/public/.gitignore` berisi `*`), jadi `proses/` **tidak pernah
  ikut push**.

### 3.1 Lokal: pack folder

```bash
cd /home/yopi/whusnet/whusnet-operasional/storage/app/public
rm -f proses/*:Zone.Identifier          # sampah metadata Windows
ls proses | wc -l                       # catat jumlah file
tar -czf /home/yopi/proses-CABANG.tar.gz proses
```

### 3.2 Kirim ke server

```bash
scp /home/yopi/proses-CABANG.tar.gz USER_SSH@SERVER_PROD:/home/whusnetapp/
```

Jalankan `scp` sebagai user biasa di lokal (bukan root), user yang sama dengan
pemilik SSH key.

#### Lupa password SSH

Password tidak bisa dilihat (Linux hanya menyimpan hash). Pastikan dulu
username-nya benar (`ls /home` di server). Lalu, dari akses root di server
(konsol provider / sesi yang masih terbuka):

**Opsi A — reset password:**

```bash
passwd USER_SSH
```

**Opsi B — SSH key (disarankan, tanpa password):**

Lokal (sebagai user biasa):

```bash
ls ~/.ssh/id_ed25519.pub || ssh-keygen -t ed25519
cat ~/.ssh/id_ed25519.pub               # salin baris "ssh-ed25519 ..."
```

Server (sebagai root):

```bash
mkdir -p /home/USER_SSH/.ssh
echo 'TEMPEL_PUBLIC_KEY' >> /home/USER_SSH/.ssh/authorized_keys
chown -R USER_SSH:USER_SSH /home/USER_SSH/.ssh
chmod 700 /home/USER_SSH/.ssh
chmod 600 /home/USER_SSH/.ssh/authorized_keys
```

Yang ditempel ke server hanya file **`.pub`**. File `id_ed25519` (tanpa
`.pub`) adalah private key — jangan dikirim ke mana pun.

| Perintah | Dijalankan sebagai |
|---|---|
| `passwd`, `mkdir/chown/chmod` `.ssh` di server | root (server) |
| `ssh-keygen`, `cat`, `scp` di lokal | user biasa (lokal) |

### 3.3 Server: backup dulu

```bash
# kalau volume
docker run --rm -v NAMA_VOLUME:/data -v /home/whusnetapp:/backup alpine \
  tar -czf /backup/storage-backup-$(date +%F).tar.gz -C /data .
# kalau bind mount: tar folder Source dari §3.4
```

### 3.4 Server: cek jenis mount `storage`

```bash
docker inspect NAMA_CONTAINER_APP \
  --format '{{range .Mounts}}{{.Type}} | {{.Name}} | {{.Source}} -> {{.Destination}}{{"\n"}}{{end}}'
```

Cari baris dengan tujuan `/var/www/storage` (atau `/var/www/storage/app/public`).

- `volume` → pakai `Name` sebagai `NAMA_VOLUME`.
- `bind` → pakai `Source` sebagai folder host.

Kondisi production 2026-12-08: `storage/app/public` hanya berisi `surveys/`
(upload aplikasi baru sejak 1 Des). Folder itu **wajib tetap utuh**.

### 3.5 Server: salin ke akar disk `public`

```bash
cd /home/whusnetapp
rm -rf proses && tar -xzf proses-CABANG.tar.gz
```

Kalau **volume** (volume dipasang ke `/var/www/storage`, jadi tujuannya
`/data/app/public`):

```bash
docker run --rm \
  -v NAMA_VOLUME:/data \
  -v /home/whusnetapp/proses:/src:ro \
  alpine sh -c 'mkdir -p /data/app/public && cp -n /src/* /data/app/public/ && chown -R 33:33 /data/app/public'
```

Kalau **bind mount**:

```bash
cp -n /home/whusnetapp/proses/* FOLDER_SOURCE/app/public/
chown -R 33:33 FOLDER_SOURCE/app/public
```

Catatan:

- `cp -n` tidak menimpa file yang sudah ada.
- `33:33` = `www-data` di image php-fpm. Kalau beda, cek:
  `docker exec NAMA_CONTAINER_APP id www-data`.
- Kalau `Destination`-nya langsung `/var/www/storage/app/public`, hilangkan
  `app/public` dari path tujuan.

### 3.6 Server: thumbnail & verifikasi

```bash
docker exec -u www-data NAMA_CONTAINER_APP php artisan photos:thumbnails
docker exec NAMA_CONTAINER_APP sh -c \
  'ls /var/www/storage/app/public | wc -l; ls /var/www/storage/app/public/surveys | head -3'
```

- Jumlah file di akar bertambah ±jumlah file `proses/`.
- `surveys/` masih ada.
- `photos:thumbnails` tidak wajib (tanpa thumbnail halaman memakai foto asli,
  hanya lebih berat), tapi disarankan. Detail cara jalan, membaca hasil, dan
  menangani `Gagal:` ada di **§6**.

Lalu buka 1–2 pelanggan cabang itu di aplikasi: foto kontrak, TTD, speedtest
harus tampil.

### 3.7 Urutan lengkap pertama kali

1. Lokal: commit **hanya** perubahan ADHOC-358 (banyak file lain di `dev`
   berisi pekerjaan lain yang belum commit — jangan `git add -A`; pakai
   `git add -p` untuk file campuran: `CustomerController.php`,
   `show.blade.php`, `_installation.blade.php`, `MigrateLegacyDataCommand.php`,
   `TASKS.md`).
2. `php artisan test --compact tests/Feature/FotoLegacyMasukKolomAplikasiBaruTest.php`
3. `npm run build` (kelas Tailwind baru `lg:grid-cols-4`).
4. Push → deploy production (sesuai alur deploy biasa).
5. §3.1–3.6 untuk cabang pertama.
6. §2.3 di production (sekali saja).

---

## 4. Menambahkan foto cabang lain ke `proses/`

Bisa. Folder `proses/` di lokal hanya **tempat transit**. Setelah foto satu
cabang tersalin ke production dan sudah dicek tampil, isi lokalnya boleh
dihapus — production menyimpan salinan sendiri.

### 4.1 Alur per cabang

1. Kosongkan `proses/` (§5.1).
2. Isi `proses/` dengan foto cabang berikutnya.
3. §3.1 → §3.2 → §3.5 → §3.6 (backup §3.3 bila perlu).
4. Cek tampil di aplikasi production.
5. Simpan arsip `proses-CABANG.tar.gz` di drive eksternal / Google Drive
   (folder ini tidak ada di git — satu-satunya cadangan selain production).
6. Bersihkan lokal & server (§5).

`legacy:sync-photo-fields` **tidak** perlu diulang per cabang (§2.4).

### 4.2 Hal yang perlu diingat

- Foto antar cabang aman digabung di akar disk `public` production: nama file
  hash, dan `cp -n` tidak menimpa.
- Menaruh file di `proses/` lokal **tidak** membuat foto tampil di dev. Untuk
  melihat di dev, salin ke volume dev:

  ```bash
  cd /home/yopi/whusnet/whusnet-operasional
  rm -f storage/app/public/proses/*:Zone.Identifier
  docker compose cp storage/app/public/proses/. app:/var/www/storage/app/public/
  docker compose exec app chown -R www-data:www-data /var/www/storage/app/public
  docker compose exec -u www-data app php artisan photos:thumbnails
  ```

  Kalau tujuannya hanya mengirim ke production, **lewati langkah ini** — paling
  hemat disk.

---

## 5. Pembersihan supaya disk tetap lega

Ada empat tempat yang memakan ruang:

| Tempat | Isi |
|---|---|
| Lokal host `storage/app/public/proses/` | Foto transit |
| Lokal `/home/yopi/proses-CABANG.tar.gz` | Arsip kiriman |
| Volume Docker dev `storage_data` | Foto yang disalin ke dev (§4.2) + `thumbs/` |
| Server `/home/whusnetapp/proses*` | Hasil ekstrak & arsip |

**Hapus hanya setelah foto cabang itu terbukti tampil di production.**

### 5.1 Hapus foto legacy dari volume dev

Jalankan **sebelum** `proses/` dikosongkan — daftar namanya diambil dari
`proses/`. Hanya file bernama sama yang dihapus; folder upload aplikasi baru
(`surveys/`, `installations/`, …) tidak tersentuh.

```bash
cd /home/yopi/whusnet/whusnet-operasional/storage/app/public/proses

# foto asli di akar volume
ls | docker compose -f /home/yopi/whusnet/whusnet-operasional/docker-compose.yml exec -T app \
  sh -c 'cd /var/www/storage/app/public && xargs -r rm -f --'

# thumbnail-nya (format: thumbs/<nama>.jpg)
ls | sed 's/$/.jpg/' | docker compose -f /home/yopi/whusnet/whusnet-operasional/docker-compose.yml exec -T app \
  sh -c 'cd /var/www/storage/app/public/thumbs && xargs -r rm -f --'
```

Setelah ini foto pelanggan legacy di dev tampil "FILE TIDAK ADA" — wajar.

### 5.2 Kosongkan folder transit & arsip lokal

```bash
rm -f /home/yopi/whusnet/whusnet-operasional/storage/app/public/proses/*
rm -f /home/yopi/proses-CABANG.tar.gz      # setelah dicadangkan (§4.1 langkah 5)
```

### 5.3 Bersihkan server

```bash
rm -rf /home/whusnetapp/proses /home/whusnetapp/proses-CABANG.tar.gz
# backup storage (§3.3) boleh dihapus setelah yakin tidak perlu rollback
```

### 5.4 Kembalikan ruang disk Windows

Docker Desktop dan WSL menyimpan data di file virtual disk (`.vhdx`) yang
**membesar saat terisi tapi tidak mengecil sendiri** saat file dihapus.

Windows Home (tanpa `Optimize-VHD`) → `diskpart`, PowerShell sebagai
Administrator:

```powershell
wsl --shutdown
diskpart
```

Di dalam `diskpart`:

```
select vdisk file="C:\Users\yopip\AppData\Local\Docker\wsl\disk\docker_data.vhdx"
attach vdisk readonly
compact vdisk
detach vdisk
exit
```

- Path `.vhdx` bisa berbeda per versi Docker Desktop — pastikan filenya ada
  dulu.
- Ulangi untuk disk distro Ubuntu kalau folder `proses/` di host ikut besar
  (lokasinya biasanya di
  `C:\Users\yopip\AppData\Local\Packages\CanonicalGroupLimited.*\LocalState\ext4.vhdx`).

---

## 6. Thumbnail tampilan foto (`photos:thumbnails`)

### 6.1 Kenapa perlu

Halaman Verifikasi, Detail Pelanggan, Detail Task, Gudang, dll. menampilkan
foto dalam kotak kecil (112–192 px). Tanpa thumbnail, kotak itu memuat **foto
asli** (foto legacy 1–9 MB, foto HP baru ±1 MB) — 2 foto saja 1,8 MB / 9 detik di
sinyal lemah. Dengan thumbnail (480 px, ±15–50 KB) halaman jauh lebih ringan.
Klik foto tetap membuka foto asli.

- Foto yang diupload **lewat aplikasi** otomatis dibuatkan thumbnail saat simpan.
- Foto yang **disalin langsung ke disk** (foto legacy §3.5) dan foto lama
  sebelum ADHOC-373 **tidak** — itu tugas perintah ini.

Rancangan: `docs/plan/kompress/rancangan-thumbnail-tampilan-foto.md` (ADHOC-373).

### 6.2 Apa yang dilakukan

| Disk | Yang diproses | Lokasi thumbnail |
|---|---|---|
| `public` (`storage/app/public`) | semua gambar (`jpg jpeg png webp gif`), termasuk foto legacy hash di akar; **kecuali** `thumbs/` dan `device-retrieval/` | `storage/app/public/thumbs/<path asli>.jpg` |
| `local` (`storage/app/private`) | hanya `device-retrieval/` (foto penarikan alat, privat) | `storage/app/private/thumbs/device-retrieval/<nama>.jpg` |

- Nama thumbnail = path asli + `.jpg` (mis. `abc123.jpeg` →
  `thumbs/abc123.jpeg.jpg`).
- **Idempoten:** foto yang thumbnail-nya sudah ada dan tidak lebih tua dari
  aslinya dilewati. Aman diulang kapan saja, termasuk setelah terhenti di tengah.
- Foto asli tidak pernah diubah. Kolom database tidak disentuh.
- PDF dan file non-gambar dilewati diam-diam (tidak dihitung).

### 6.3 Cara menjalankan

**Dev (lokal):**

```bash
cd /home/yopi/whusnet/whusnet-operasional

# 1. hitung dulu, tanpa membuat apa pun
docker compose exec -u www-data app php artisan photos:thumbnails --dry-run

# 2. jalankan
docker compose exec -u www-data app php artisan photos:thumbnails
```

**Production (server, root):**

```bash
docker exec -u www-data NAMA_CONTAINER_APP php artisan photos:thumbnails --dry-run
docker exec -u www-data NAMA_CONTAINER_APP php artisan photos:thumbnails
```

Wajib `-u www-data`: tanpa itu thumbnail jadi milik root dan php-fpm
(`www-data`) tidak bisa menimpanya nanti.

Untuk ribuan foto prosesnya bisa makan beberapa menit sampai puluhan menit.
Jalankan di `tmux`/`screen` supaya tidak putus kalau SSH terputus, dan
sebaiknya di luar jam sibuk (memakai CPU & disk).

Opsi:

| Opsi | Guna |
|---|---|
| `--dry-run` | Hanya menghitung yang akan dibuat |
| `--force` | Buat ulang **semua** thumbnail walau sudah ada (mis. setelah ukuran/kualitas thumbnail diubah di kode) |

### 6.4 Membaca hasil

Selama berjalan tampil progress bar yang diperbarui per foto:

```
 2140/6289 [▓▓▓▓▓▓▓▓▓░░░░░░░░░░░░░░░░░░░]  34% · 4 mins berjalan · sisa ±8 mins
 Dibuat 2135 · sudah ada 0 · gagal 5
```

- Angka `x/y` naik terus = proses jalan, bukan macet. Satu foto besar
  (48 MP) bisa menahan bar 1–2 detik.
- `sisa ±…` = perkiraan dari kecepatan sejauh ini.
- Bar hanya bergerak halus di terminal interaktif. Kalau dijalankan dengan
  `-T` atau output dialihkan ke file, yang tercetak hanya beberapa baris
  awal/akhir — prosesnya tetap jalan.

Di akhir, daftar `Gagal:` (kalau ada) lalu ringkasan:

```
Gagal: [public] 0e9d59561672736493ed71f8b78a68ae.jpg
Dibuat: 6284 · sudah ada: 0 · gagal: 5
```

- **Dibuat** — thumbnail baru.
- **sudah ada** — dilewati karena sudah lengkap. Saat diulang, angka
  `Dibuat` turun dan `sudah ada` naik — normal.
- **gagal** — tiap file dicetak sebagai `Gagal: [disk] path` **setelah** bar
  selesai (bukan di tengah jalan). Halaman tetap
  aman: foto tanpa thumbnail ditampilkan dari foto aslinya.

### 6.5 Kalau ada `Gagal:`

Cari alasannya di log:

```bash
# dev
docker compose exec app sh -c 'grep -h "Thumbnail foto" /var/www/storage/logs/*.log | tail -20'
# production
docker exec NAMA_CONTAINER_APP sh -c 'grep -h "Thumbnail foto" /var/www/storage/logs/*.log | tail -20'
```

| Pesan log | Arti | Tindakan |
|---|---|---|
| `dilewati: bukan gambar` | File berekstensi gambar tapi isinya bukan gambar (rusak/terpotong saat salin) | Cek file aslinya; salin ulang dari sumber legacy kalau perlu |
| `dilewati: tidak muat di memory_limit` (ada `dimensi` & `memory_limit`) | Foto terlalu besar untuk memori PHP saat itu | Jalankan ulang dengan batas memori lebih besar: `php -d memory_limit=1G artisan photos:thumbnails` (ganti bagian `php artisan …` di perintah §6.3) |
| `gagal: GD tidak bisa membaca file` | Format tak didukung GD / file rusak | Sama seperti baris pertama |
| `gagal dibuat` (ada `error`) | Lainnya (izin tulis, disk penuh) | Baca `error`-nya; cek `df -h` dan pemilik folder `thumbs/` |

Kasus nyata 2026-12-10 (staging): foto HP 6000×8000 (48 MP) sempat gagal
karena batas tetap 40 MP di versi awal kode. Sudah diperbaiki — batas sekarang
mengikuti `memory_limit` sebenarnya. Foto 48 MP butuh ±250 MB, muat di
`memory_limit` 512 MB. Setelah kode diperbarui, cukup **jalankan ulang perintah
yang sama**; hanya yang belum punya thumbnail yang diproses.

### 6.6 Verifikasi

```bash
# jumlah thumbnail (dev; production: ganti dengan docker exec NAMA_CONTAINER_APP)
docker compose exec app sh -c 'find /var/www/storage/app/public/thumbs -type f | wc -l'
```

Lalu buka Verifikasi / Detail Pelanggan tab Dokumen & Berkas, DevTools → Network
→ filter `thumbs`: gambar kecil harus dari `/storage/thumbs/…jpg?v=…` (puluhan
KB). Klik foto → lightbox memuat file asli.

### 6.7 Kapan dijalankan

- Setelah deploy pertama ADHOC-373 (sekali, untuk semua foto lama).
- Setiap selesai menyalin foto legacy cabang baru (§3.6).
- Setelah memulihkan `storage` dari backup.
- Tidak perlu dijadwalkan rutin: upload lewat aplikasi sudah membuat
  thumbnail sendiri.

### 6.8 Mundur (rollback)

Thumbnail hanya salinan kecil — aman dihapus kapan saja; halaman otomatis kembali
memakai foto asli.

```bash
docker compose exec app sh -c 'rm -rf /var/www/storage/app/public/thumbs /var/www/storage/app/private/thumbs'
```

Hapus foto legacy tertentu (§5.1)? Hapus juga thumbnail-nya (perintah kedua di
§5.1). Thumbnail yang tertinggal tidak pernah ditampilkan, hanya memakan disk.

---

## Ringkasan cepat (cabang kedua dan seterusnya)

```bash
# LOKAL
cd /home/yopi/whusnet/whusnet-operasional/storage/app/public
rm -f proses/*:Zone.Identifier
tar -czf /home/yopi/proses-CABANG.tar.gz proses
scp /home/yopi/proses-CABANG.tar.gz USER_SSH@SERVER_PROD:/home/whusnetapp/

# SERVER (root)
cd /home/whusnetapp && rm -rf proses && tar -xzf proses-CABANG.tar.gz
docker run --rm -v NAMA_VOLUME:/data -v /home/whusnetapp/proses:/src:ro alpine \
  sh -c 'cp -n /src/* /data/app/public/ && chown -R 33:33 /data/app/public'
docker exec -u www-data NAMA_CONTAINER_APP php artisan photos:thumbnails
# ada baris "Gagal:"? → §6.5
# → cek di aplikasi, lalu:
rm -rf /home/whusnetapp/proses /home/whusnetapp/proses-CABANG.tar.gz

# LOKAL (setelah cadangkan arsip)
rm -f /home/yopi/whusnet/whusnet-operasional/storage/app/public/proses/*
rm -f /home/yopi/proses-CABANG.tar.gz
```
