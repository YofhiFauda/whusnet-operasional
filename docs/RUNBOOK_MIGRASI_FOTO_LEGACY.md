# Runbook Migrasi Foto Legacy

Panduan memindahkan foto pelanggan dari aplikasi lama ke sistem baru: dari
komputer lokal sampai tampil di aplikasi production, per region.

Terkait: ADHOC-358 (pemetaan kolom foto + `legacy:sync-photo-fields`) dan
ADHOC-373 (thumbnail, `photos:thumbnails`, §6) di `docs/TASKS.md`. Command
`app/Console/Commands/OneOff/SyncLegacyPhotoFieldsCommand.php`, test
`tests/Feature/FotoLegacyMasukKolomAplikasiBaruTest.php`.

---

## 0. Baca dulu

### 0.1 Tiga hal yang harus benar supaya foto tampil

| # | Syarat | Kalau tidak terpenuhi |
|---|---|---|
| 1 | **File** ada di akar disk `public` **di dalam volume Docker** (`/var/www/storage/app/public/<hash>.jpg`) | Kartu menampilkan "FILE TIDAK ADA" |
| 2 | **Nama file** tercatat di **kolom yang dibaca halaman** (§1.3) | Kartu kosong ("Belum diunggah") walau file ada |
| 3 | Kode yang memuat kartu tersebut sudah **ter-deploy** | Kartu FOTO KONTRAK tidak muncul sama sekali |

- Syarat 1 dipenuhi dengan **menyalin file** (§3).
- Syarat 2 dipenuhi oleh **`legacy:sync-photo-fields`** (§2) — sekali saja per
  lingkungan, butuh syarat 3.
- Syarat 3 dipenuhi dengan **deploy** kode ADHOC-358 (dan ADHOC-373 untuk
  thumbnail).

### 0.2 Folder `proses/` hanya tempat transit

Aplikasi **tidak pernah** mencari foto di folder `proses/`. DB menyimpan nama
tanpa folder (`517d6ddb…jpg`), dan `foto_publik()` mencarinya di
`/var/www/storage/app/public/517d6ddb…jpg`. Jadi yang disalin selalu **isi**
`proses/`, ke **akar** `storage/app/public`, bukan foldernya.

| Tempat | Folder | Peran |
|---|---|---|
| Lokal (WSL) | `~/whusnet/whusnet-operasional/storage/app/public/proses/` | Transit: kumpulkan foto satu region |
| Server (host) | `/home/whusnetapp/proses/` | Transit: hasil ekstrak arsip, dihapus setelah disalin |
| Volume Docker (dev & production) | `/var/www/storage/app/public/` (akar) | **Tujuan akhir** — tempat aplikasi membaca foto |

`storage/app/public/` di-ignore git (`.gitignore` berisi `*`), jadi foto
**tidak pernah** ikut `git push`. Kode lewat git, foto lewat `scp`/`rsync`.

### 0.3 Nilai production (dicek 2026-12-10)

| Item | Nilai | Catatan |
|---|---|---|
| User SSH | `whusnetapp` | Bukan `whusnetapppayment` (user itu tidak ada → `Permission denied`) |
| Host | `SERVER_PROD` | IP server dari catatan admin |
| Volume storage | `bcvl1fvvbqhs9xv1onrnntto_storage-data` → `/var/www/storage` | Cek ulang §3.5 kalau server dipindah/di-setup ulang |
| Container app | `app-bcvl1fvvbqhs9xv1onrnntto-<tanggal deploy>` | **Berubah setiap deploy** — selalu cek `docker ps` |
| Isi awal `storage/app/public` | hanya `surveys/` (upload aplikasi baru sejak 1 Des) | Folder ini **wajib tetap utuh** |

### 0.4 Status per 2026-12-11

| Langkah | Status |
|---|---|
| Kode ADHOC-358 (kolom foto, kartu FOTO KONTRAK, `legacy:sync-photo-fields`) | Dikoding di `dev`, **belum commit/deploy** |
| Kode ADHOC-373 (`photos:thumbnails`) | Dikoding di `dev`, **belum commit/deploy** |
| `legacy:sync-photo-fields` di dev | Sudah (2026-12-08) |
| File foto disalin ke volume production | `proses.tar.gz` (269 MB) + `proses-CABANG.tar.gz` (6,9 GB) disalin 2026-12-10 |
| `legacy:sync-photo-fields` di production | **Belum** — menunggu deploy |
| `photos:thumbnails` di production | **Belum** — menunggu deploy |

Akibatnya sekarang di production: foto **pemasangan** dan **speedtest** sudah
bisa tampil; **TTD** dan **kontrak** masih kosong sampai deploy + sync (§3.9).

---

## 1. Latar belakang

### 1.1 Kenapa foto lama tidak tampil

- Kolom foto di DB berisi **nama file hash tanpa folder**, mis.
  `024c25ac12707efb3e9af463b056b1e3.jpg`.
- Aplikasi mencari foto lewat `foto_publik()` (`app/Helpers/helpers.php`) di
  **akar disk `public`**.
- Di Docker, `/var/www/storage` adalah **named volume** (dev: `storage_data`,
  production: §0.3), terpisah dari folder `storage/` di host. File di folder
  host **tidak terlihat** oleh container.
- Importer lama menaruh sebagian foto di kolom yang tidak dibaca halaman (§1.3).

### 1.2 Cakupan foto (hasil cek dev)

Cek awal 2026-12-08 (isi `proses/` pertama):

| | Jumlah |
|---|---|
| Nama foto unik dirujuk DB (16.473 rujukan) | 10.423 |
| File di `proses/` | 958 |
| Cocok dengan DB | 932 (±9%) |
| File `proses/` tanpa rujukan DB | 26 |

Cek 2026-12-10 setelah `proses/` diisi foto Siman (6.203 file), Region Siman
(1.443 pelanggan):

| Foto | Nama tercatat di DB | File ada | File hilang |
|---|---|---|---|
| FOTO TTD PELANGGAN | 1.201 | 1.158 | 43 |
| FOTO KONTRAK | 1.202 | 1.164 | 38 |
| SPEED TEST | 1.217 | 1.184 | 33 |

File yang hilang (mis. TTD Agung Widodo D1X6ARQ000008,
`f72e08921dd689da13801904aedf0efd.jpg`) memang **tidak ada** di folder sumber
yang diambil dari aplikasi lama. Harus dicari lagi di server aplikasi lama
(§7).

Foto rumah (`FOTORUMAH`) di cek awal **tidak ada satu pun** di `proses/` —
kemungkinan disimpan di folder lain di aplikasi lama.

### 1.3 Padanan kolom lama → baru

Diputuskan dari isi foto (contoh Wiwin Widiyanti, I1X13ARQ000029):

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

### 1.4 Yang diperbaiki di kode (ADHOC-358)

- Importer (`MigrateLegacyDataCommand` + confirm import di
  `CustomerController`) langsung memetakan ke kolom §1.3. Region yang diimpor
  **setelah** kode ini di-deploy tidak perlu sinkronisasi.
- Kartu FOTO KONTRAK ditambah di Detail Pelanggan (`customers/show`) dan tab
  Pemasangan.
- Command `legacy:sync-photo-fields` untuk data yang telanjur diimpor (§2).

---

## 2. Sinkronisasi kolom foto (`legacy:sync-photo-fields`)

### 2.1 Kenapa perlu, padahal file sudah disalin

Menyalin file hanya memenuhi syarat 1 (§0.1). Command ini memenuhi syarat 2:
memindahkan **nama** foto di DB ke kolom yang dibaca halaman.

### 2.2 Apa yang dilakukan

- `customer_surveys.survey_photo` → `house_photo` (lalu `survey_photo`
  dikosongkan).
- `customer_technical_details.form_photo` → `contract_photo` pemasangan
  terakhir pelanggan.
- `customer_technical_details.signed_form_photo` → `signature_photo`
  pemasangan terakhir pelanggan.

Pengaman:

- Hanya nama file **tanpa folder** (ciri data legacy). Upload aplikasi baru
  selalu ada foldernya (`surveys/…`, `installations/…`), jadi foto hasil kerja
  teknisi tidak tersentuh.
- Kolom tujuan yang sudah terisi **tidak ditimpa**.
- Idempoten: dijalankan ulang hasilnya 0 perubahan.
- Tidak menulis audit log (koreksi letak kolom migrasi, bukan perubahan
  pengguna).
- **Tidak bergantung pada file foto** — boleh sebelum atau sesudah file
  disalin.

### 2.3 Kapan dijalankan

| Lingkungan | Kapan |
|---|---|
| Dev | **Sudah** (2026-12-08): 1.888 foto rumah, 2.143 foto kontrak, 2.140 foto TTD. Tidak perlu lagi, termasuk setelah volume dikosongkan (DB tidak ikut terhapus). |
| Production | **Sekali**, setelah kode ADHOC-358 ter-deploy (§3.9). Memperbaiki semua region yang sudah diimpor sekaligus. |
| Region yang diimpor setelah deploy | Tidak perlu — importer sudah benar. |
| Tiap kali menambah foto region | Tidak perlu — cukup salin file. |

### 2.4 Cara menjalankan

```bash
# dev (WSL, di root repo)
docker compose exec -u www-data app php artisan legacy:sync-photo-fields --dry-run
docker compose exec -u www-data app php artisan legacy:sync-photo-fields

# production (server, root) — lihat §3.9
```

`--dry-run` hanya menghitung baris yang akan diubah. Jalankan yang tanpa
`--dry-run` kalau angkanya masuk akal (ribuan untuk data migrasi; 0 kalau sudah
pernah dijalankan).

---

## 3. Mengirim foto dari lokal ke production

Langkah 3.2–3.3 di komputer lokal (WSL), 3.4–3.10 di server.

### 3.1 Sebelum mulai

- Pastikan tahu **region mana** yang ada di `proses/` (beri nama arsip
  `proses-<cabang>.tar`, mis. `proses-siman.tar`). Di bawah ditulis
  `proses-CABANG.tar` — ganti `REGION`.
- Siapkan ruang disk server ±**2× ukuran folder** (arsip + hasil ekstrak),
  ditambah ruang volume untuk salinannya. Contoh 6,9 GB foto ⇒ ±21 GB sesaat.
- Kalau ingin foto langsung tampil lengkap, deploy kode dulu (§3.9). Tidak
  wajib — file boleh disalin duluan; TTD & kontrak menyusul tampil setelah
  deploy + sync.

### 3.2 Lokal: rapikan & pack folder

Jalankan sebagai **user biasa** (`yopi`), bukan root. Prompt yang diakhiri `#`
berarti root — keluar dulu (`exit` / `su - yopi`, cek `whoami`).

```bash
cd /home/yopi/whusnet/whusnet-operasional/storage/app/public

# buang file metadata Windows (muncul kalau foto dicopy dari Explorer)
rm -f proses/*:Zone.Identifier

# catat jumlah file — dipakai untuk verifikasi di server (§3.8)
ls proses | wc -l

# pack TANPA kompresi: foto jpg/png sudah terkompresi, gzip cuma bikin lama
tar -cf /home/yopi/proses-CABANG.tar proses
ls -lh /home/yopi/proses-CABANG.tar
```

Arsip `.tar.gz` lama juga tetap bisa dipakai — bedanya hanya di perintah
ekstrak (§3.7).

**Simpan salinan arsip ini** di drive eksternal / Google Drive sebelum menghapus
apa pun. Folder ini tidak ada di git; arsip ini satu-satunya cadangan selain
volume production.

### 3.3 Lokal: kirim ke server

Arsip ukuran GB — pakai `rsync` supaya bisa dilanjutkan kalau koneksi putus:

```bash
rsync -P /home/yopi/proses-CABANG.tar whusnetapp@SERVER_PROD:/home/whusnetapp/
```

Kalau `rsync` tidak tersedia, `scp` juga bisa (tapi mengulang dari nol kalau
putus):

```bash
scp /home/yopi/proses-CABANG.tar whusnetapp@SERVER_PROD:/home/whusnetapp/
```

#### Kalau `Permission denied (publickey,password)`

1. **Cek username** — harus `whusnetapp`. Di server: `ls /home`.
2. **Lupa password?** Password tidak bisa dilihat (Linux hanya menyimpan
   hash). Dari akses root server (konsol provider / sesi yang masih terbuka):
   - Reset: `passwd whusnetapp`, atau
   - Pasang SSH key (disarankan, tanpa password lagi):

     Lokal (user biasa):

     ```bash
     ls ~/.ssh/id_ed25519.pub || ssh-keygen -t ed25519
     cat ~/.ssh/id_ed25519.pub        # salin satu baris "ssh-ed25519 ..."
     ```

     Server (root):

     ```bash
     mkdir -p /home/whusnetapp/.ssh
     echo 'TEMPEL_BARIS_SSH_ED25519' >> /home/whusnetapp/.ssh/authorized_keys
     chown -R whusnetapp:whusnetapp /home/whusnetapp/.ssh
     chmod 700 /home/whusnetapp/.ssh
     chmod 600 /home/whusnetapp/.ssh/authorized_keys
     ```

   Yang ditempel hanya file **`.pub`**. File `id_ed25519` (tanpa `.pub`) adalah
   private key — jangan dikirim ke mana pun. Jangan tempel password ke chat.

| Perintah | Dijalankan sebagai |
|---|---|
| `ssh-keygen`, `cat ~/.ssh/…`, `rsync`/`scp` | user biasa di **lokal** |
| `passwd`, isi `authorized_keys` | **root** di server |
| semua perintah `docker` di server | **root** di server |

### 3.4 Server: login & jadi root

```bash
ssh whusnetapp@SERVER_PROD
sudo -i                      # jadi root; prompt berubah jadi root@whusnetapp:~#
cd /home/whusnetapp
ls -lh                       # arsip proses-CABANG.tar harus ada di sini
```

### 3.5 Server: cek disk, container, dan mount

```bash
df -h /                                   # sisa ruang cukup? (§3.1)

docker ps --format '{{.Names}}' | grep '^app-'
# contoh: app-bcvl1fvvbqhs9xv1onrnntto-20261207T090840
```

Selanjutnya `NAMA_CONTAINER_APP` = nama yang muncul di atas.

```bash
docker inspect NAMA_CONTAINER_APP \
  --format '{{range .Mounts}}{{.Type}} | {{.Name}} -> {{.Destination}}{{"\n"}}{{end}}' | grep storage
```

Output yang benar (2026-12-10):

```
volume | bcvl1fvvbqhs9xv1onrnntto_storage-data -> /var/www/storage
```

Artinya di dalam volume, `app/public/` = `/var/www/storage/app/public/` di
container. Perintah §3.7 memakai susunan ini. Kalau tujuan mount-nya berbeda
(mis. langsung `/var/www/storage/app/public`), **berhenti** — path tujuan §3.7
harus disesuaikan dulu.

### 3.6 Server: backup volume (disarankan)

```bash
docker run --rm \
  -v bcvl1fvvbqhs9xv1onrnntto_storage-data:/data:ro \
  -v /home/whusnetapp:/backup \
  alpine tar -cf /backup/storage-backup-$(date +%F).tar -C /data .
```

Butuh ruang sebesar isi volume. Hapus setelah yakin tidak perlu rollback.

### 3.7 Server: ekstrak & salin ke akar `storage/app/public`

```bash
cd /home/whusnetapp

# hapus sisa ekstrak region sebelumnya supaya tidak tercampur
rm -rf proses

# ekstrak → membuat folder /home/whusnetapp/proses
tar -xf proses-CABANG.tar          # arsip .tar.gz: tar -xzf proses-CABANG.tar.gz
ls proses | wc -l                  # harus sama dengan hitungan di lokal (§3.2)

# salin ISI proses ke akar storage/app/public di dalam volume
docker run --rm \
  -v bcvl1fvvbqhs9xv1onrnntto_storage-data:/data \
  -v /home/whusnetapp/proses:/src:ro \
  alpine sh -c 'mkdir -p /data/app/public && find /src -maxdepth 1 -type f -exec cp -n {} /data/app/public/ + && chown -R 33:33 /data/app/public'
```

Penjelasan perintah terakhir:

- Container `alpine` sementara memasang **volume** di `/data` dan folder
  `proses` di `/src` (read-only). Container app tidak perlu dimatikan.
- `find /src -maxdepth 1 -type f -exec cp -n {} … +` menyalin **isi**
  `proses/` (file-nya, bukan foldernya) dan `-n` **tidak menimpa** file yang
  sudah ada — aman diulang, dan foto antar region aman digabung (nama file
  hash).
- Kenapa bukan `cp -n /src/*` atau `cp -rn /src/. …` (diuji di alpine
  2026-12-11):
  - `cp -n /src/*` benar untuk ribuan file (dipakai untuk Siman 6.203 file),
    tapi pada ±60.000 file gagal `Argument list too long` dan **tidak menyalin
    satu file pun**.
  - `cp -rn /src/. …` **diam-diam tidak menyalin apa pun** di BusyBox (folder
    tujuan sudah ada → dilewati karena `-n`). Jangan dipakai.
- `chown -R 33:33` = pemilik `www-data` (UID/GID 33 di image php-fpm). Cek
  kalau ragu: `docker exec NAMA_CONTAINER_APP id www-data`.
- Perintah selesai **tanpa output** kalau berhasil.

Jangan menyalin ke folder host seperti `storage/app/public/`,
`/var/www/storage/...`, atau `/home/whusnet/...` di server — folder itu tidak
ada di host (`cp: target ... No such file or directory`) dan memang tidak
dipakai: storage production hidup di dalam volume.

### 3.8 Server: verifikasi

```bash
docker exec NAMA_CONTAINER_APP sh -c '
  cd /var/www/storage/app/public &&
  echo "file di akar: $(find . -maxdepth 1 -type f | wc -l)" &&
  ls -d */ &&
  ls -la NAMA_SALAH_SATU_FOTO.jpg'
```

Ganti `NAMA_SALAH_SATU_FOTO.jpg` dengan satu nama file dari `proses/`.

Yang benar:

- `file di akar` bertambah ±jumlah file `proses/`.
- Daftar folder masih memuat `surveys/`, dan **tidak ada** folder `app/` atau
  `proses/` di dalam `public`.
- File contoh ada, pemiliknya `www-data`.

Lalu buka 1–2 pelanggan region itu di aplikasi production:

| Kartu | Sebelum deploy + sync | Sesudah |
|---|---|---|
| FOTO PEMASANGAN LAPANGAN | Tampil | Tampil |
| FOTO BUKTI SPEED TEST | Tampil | Tampil |
| FOTO TTD PELANGGAN | Kosong | Tampil |
| FOTO KONTRAK | Kartu belum ada | Tampil |

### 3.9 Server: setelah kode ADHOC-358 & ADHOC-373 ter-deploy

Pastikan command-nya sudah ada (kalau tidak muncul, deploy belum masuk —
jangan lanjut):

```bash
docker exec -u www-data NAMA_CONTAINER_APP php artisan list | grep -E 'legacy:sync-photo-fields|photos:thumbnails'
```

Jalankan (nama container ambil ulang dari `docker ps` — berubah setelah
deploy):

```bash
# sekali saja seumur production
docker exec -u www-data NAMA_CONTAINER_APP php artisan legacy:sync-photo-fields --dry-run
docker exec -u www-data NAMA_CONTAINER_APP php artisan legacy:sync-photo-fields

# setiap selesai menyalin foto region (detail §6)
docker exec -it -u www-data NAMA_CONTAINER_APP php artisan photos:thumbnails
```

Wajib `-u www-data` supaya file yang dibuat bukan milik root.

### 3.10 Server: bersihkan file transit

Setelah §3.8 terbukti benar **dan** arsip sudah dicadangkan di luar server:

```bash
rm -rf /home/whusnetapp/proses /home/whusnetapp/proses-CABANG.tar
df -h /
```

---

## 4. Region berikutnya

`proses/` lokal boleh dipakai ulang untuk region lain. Setelah foto satu
region tersalin dan terbukti tampil di production, isi lokalnya boleh dihapus
— production menyimpan salinan sendiri.

Urutan per region:

1. Kosongkan `proses/` lokal (§5.3). Kalau foto region sebelumnya juga pernah
   disalin ke volume **dev**, hapus dulu dari volume dev (§5.1) **sebelum**
   mengosongkan `proses/` (atau pakai cara `find` di §5.1).
2. Isi `proses/` dengan foto region berikutnya.
3. §3.2 (pack) → §3.3 (kirim) → §3.4–3.8 (server: salin & verifikasi).
4. `photos:thumbnails` (§3.9 bagian kedua) — kalau sudah ter-deploy.
5. Cadangkan arsip di luar komputer & server.
6. Bersihkan server (§3.10) dan lokal (§5.3).

`legacy:sync-photo-fields` **tidak** perlu diulang per region (§2.3).

### 4.1 Melihat foto di dev (opsional)

Menaruh file di `proses/` lokal **tidak** membuat foto tampil di dev (container
tidak melihat folder host). Kalau ingin mengecek di dev:

```bash
cd /home/yopi/whusnet/whusnet-operasional
rm -f storage/app/public/proses/*:Zone.Identifier
docker compose cp storage/app/public/proses/. app:/var/www/storage/app/public/
docker compose exec app chown -R www-data:www-data /var/www/storage/app/public
docker compose exec -u www-data app php artisan photos:thumbnails
```

Titik di `proses/.` = salin **isinya**, bukan foldernya.

Kalau tujuannya hanya mengirim ke production, **lewati** langkah ini — paling
hemat disk.

---

## 5. Pembersihan lokal (dev) supaya disk tetap lega

Tempat yang memakan ruang:

| Tempat | Isi | Bersihkan dengan |
|---|---|---|
| `storage/app/public/proses/` (host WSL) | Foto transit | §5.3 |
| `/home/yopi/proses-*.tar*` | Arsip kiriman | §5.3 |
| Volume Docker dev `storage_data` | Foto legacy yang disalin ke dev + `thumbs/` | §5.1 atau §5.2 |
| File `.vhdx` Windows | Tidak mengecil sendiri | §5.4 |

**Hapus hanya setelah foto region itu terbukti tampil di production dan
arsipnya sudah dicadangkan.**

### 5.1 Hapus foto legacy saja dari volume dev (disarankan)

Foto legacy = file yang langsung di akar `storage/app/public` (tanpa folder).
Upload aplikasi baru selalu di dalam folder (`surveys/`, `installations/`, …)
dan **tidak** ikut terhapus. DB juga tidak berubah.

```bash
cd /home/yopi/whusnet/whusnet-operasional

# 1. lihat dulu
docker compose exec app sh -c \
  'find /var/www/storage/app/public -maxdepth 1 -type f ! -name .gitignore | wc -l'
docker compose exec app sh -c \
  'find /var/www/storage/app/public/thumbs -maxdepth 1 -type f | wc -l'
docker compose exec app ls /var/www/storage/app/public

# 2. hapus foto legacy di akar + thumbnail-nya (thumbs/<nama>.jpg di akar thumbs/)
docker compose exec app sh -c \
  'find /var/www/storage/app/public -maxdepth 1 -type f ! -name .gitignore -delete'
docker compose exec app sh -c \
  'find /var/www/storage/app/public/thumbs -maxdepth 1 -type f -delete'

# 3. cek — harus 0
docker compose exec app sh -c \
  'find /var/www/storage/app/public -maxdepth 1 -type f ! -name .gitignore | wc -l'
```

`-maxdepth 1` membatasi penghapusan ke akar saja; isi folder dan thumbnail
upload baru (`thumbs/surveys/…`) tidak tersentuh.

Setelah ini foto pelanggan legacy di dev tampil "FILE TIDAK ADA" — wajar.

### 5.2 Hapus seluruh volume `storage_data` (reset total dev)

**Tidak bisa dibatalkan.** Seluruh isi `/var/www/storage` di dev hilang: foto
legacy, upload dev (`surveys/`, `installations/`), lampiran tiket (disk
privat), log, session (semua user dev ter-logout), cache. DB **tidak** ikut
terhapus.

```bash
cd /home/yopi/whusnet/whusnet-operasional

# (opsional) backup
docker compose exec app tar -cf - -C /var/www storage > /home/yopi/storage-backup.tar

# 1. matikan semua service (volume dipakai bersama app/queue/horizon/dll)
docker compose down
#    JANGAN `docker compose down -v` — itu menghapus SEMUA volume, termasuk database

# 2. cari nama persis volume, lalu hapus
docker volume ls | grep storage_data        # mis. whusnet-operasional_storage_data
docker volume rm whusnet-operasional_storage_data

# 3. nyalakan lagi — Docker membuat volume baru yang kosong
docker compose up -d

# 4. buat ulang struktur storage (tanpa ini Laravel error: view/session/log gagal ditulis)
docker compose exec app sh -c '
  mkdir -p storage/app/public storage/app/private \
           storage/framework/cache/data storage/framework/sessions \
           storage/framework/testing storage/framework/views \
           storage/logs &&
  chown -R www-data:www-data storage &&
  chmod -R ug+rwX storage'
docker compose exec -u www-data app php artisan optimize:clear
```

Buka aplikasi dev di browser, pastikan tampil, lalu login ulang. Untuk mengisi
foto lagi: §4.1. `legacy:sync-photo-fields` tidak perlu diulang.

### 5.3 Kosongkan folder transit & arsip lokal

```bash
rm -f /home/yopi/whusnet/whusnet-operasional/storage/app/public/proses/*
rm -f /home/yopi/proses-*.tar /home/yopi/proses-*.tar.gz     # setelah dicadangkan
```

### 5.4 Kembalikan ruang disk Windows

Docker Desktop dan WSL menyimpan data di file virtual disk (`.vhdx`) yang
**membesar saat terisi tapi tidak mengecil sendiri** saat file dihapus.

Windows Home (tidak punya `Optimize-VHD`) → `diskpart`. PowerShell **sebagai
Administrator**:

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
  dulu (cari `*.vhdx` di `C:\Users\yopip\AppData\Local\Docker\`).
- Ulangi untuk disk distro Ubuntu kalau `proses/` di host ikut besar
  (biasanya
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
- Foto yang **disalin langsung ke disk** (foto legacy §3.7) dan foto lama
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
docker exec -it -u www-data NAMA_CONTAINER_APP php artisan photos:thumbnails --dry-run
docker exec -it -u www-data NAMA_CONTAINER_APP php artisan photos:thumbnails
```

Wajib `-u www-data`: tanpa itu thumbnail jadi milik root dan php-fpm
(`www-data`) tidak bisa menimpanya nanti.

Pakai `-it` di production: tanpa `-t` tidak ada terminal (TTY), jadi progress
bar diganti baris ringkas tiap 5% (§6.4). Prosesnya sama saja, cuma
tampilannya. `docker compose exec` (dev) sudah otomatis ber-TTY.

Untuk ribuan foto prosesnya bisa makan beberapa menit sampai puluhan menit.
Jalankan di `tmux`/`screen` supaya tidak putus kalau SSH terputus, dan
sebaiknya di luar jam sibuk (memakai CPU & disk).

Opsi:

| Opsi | Guna |
|---|---|
| `--dry-run` | Hanya menghitung yang akan dibuat |
| `--force` | Buat ulang **semua** thumbnail walau sudah ada (mis. setelah ukuran/kualitas thumbnail diubah di kode) |

### 6.4 Membaca hasil

Dengan terminal (`docker exec -it`, `docker compose exec`): **satu baris**
yang diperbarui di tempat:

```
 2140/6210 [▓▓▓▓▓▓▓░░░░░░░░░░░░░]  34% · 4 mins · sisa ±8 mins · dibuat 2135, ada 0, gagal 5
```

Tanpa terminal (`docker exec` tanpa `-t`, `docker compose exec -T`, atau output
dialihkan ke file log): satu baris baru tiap 5% atau tiap 30 detik:

```
Memproses 6210 foto…
311/6210 (5%) · 1 mnt 20 dtk berjalan · sisa ±25 mnt 10 dtk · dibuat 311, ada 0, gagal 0
622/6210 (10%) · 2 mnt 41 dtk berjalan · sisa ±24 mnt 5 dtk · dibuat 622, ada 0, gagal 0
```

- Angka `x/y` naik terus = proses jalan, bukan macet. Satu foto besar
  (48 MP) bisa menahan 1–2 detik.
- `sisa ±…` = perkiraan dari kecepatan sejauh ini.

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
- Setiap selesai menyalin foto legacy region baru (§3.9).
- Setelah memulihkan `storage` dari backup.
- Tidak perlu dijadwalkan rutin: upload lewat aplikasi sudah membuat
  thumbnail sendiri.

### 6.8 Mundur (rollback)

Thumbnail hanya salinan kecil — aman dihapus kapan saja; halaman otomatis kembali
memakai foto asli.

```bash
docker compose exec app sh -c 'rm -rf /var/www/storage/app/public/thumbs /var/www/storage/app/private/thumbs'
```

Hapus foto legacy tertentu (§5.1)? Hapus juga thumbnail-nya (perintah `find …
thumbs` di §5.1). Thumbnail yang tertinggal tidak pernah ditampilkan, hanya
memakan disk.

---

## 7. Masalah yang pernah terjadi

| Gejala | Penyebab | Solusi |
|---|---|---|
| `scp`: `Permission denied (publickey,password)` | Username salah (`whusnetapppayment`) atau lupa password | Pakai `whusnetapp`; reset password / pasang SSH key (§3.3) |
| `cp: target 'storage/app/public/': No such file or directory` (juga `FOLDER_SOURCE/...`, `/var/www/...`) | Menyalin ke folder **host** di server; storage production ada di **volume** | Pakai perintah `docker run … alpine` di §3.7 |
| `cp: warning: behavior of -n is non-portable` | Peringatan GNU `cp` di host | Abaikan; perintah §3.7 memakai `cp` di dalam alpine |
| `cp: Argument list too long` | `cp -n /src/*` dengan puluhan ribu file — tidak ada yang tersalin | Pakai versi `find … -exec cp -n {} … +` di §3.7 |
| Kartu "FILE TIDAK ADA" | Nama tercatat di DB, file tidak ada di volume | Salin file-nya (§3.7). Kalau file memang tidak ada di folder sumber (mis. 43 TTD Siman), cari di server aplikasi lama |
| Kartu TTD kosong di **semua** pelanggan production | Kode ADHOC-358 belum di-deploy / sync belum jalan | Deploy → §3.9 |
| Kartu FOTO KONTRAK tidak ada | Kode ADHOC-358 belum di-deploy | Deploy |
| `There are no commands defined` / command tidak ditemukan | Kode belum di-deploy, atau nama container lama | Deploy; ambil nama container dari `docker ps` |
| Foto ditaruh di `storage/app/public/proses/` tapi tidak tampil | Aplikasi mencari di akar `storage/app/public` (§0.2) | Salin **isi** `proses/` ke akar |
| Foto di `proses/` lokal tidak tampil di dev | Container tidak melihat folder host | §4.1 |
| Disk Windows tidak lega setelah hapus | `.vhdx` tidak mengecil sendiri | §5.4 |

---

## Ringkasan cepat (region berikutnya)

```bash
# ===== LOKAL (WSL, user biasa) =====
cd /home/yopi/whusnet/whusnet-operasional/storage/app/public
rm -f proses/*:Zone.Identifier
ls proses | wc -l                                   # catat
tar -cf /home/yopi/proses-CABANG.tar proses
rsync -P /home/yopi/proses-CABANG.tar whusnetapp@SERVER_PROD:/home/whusnetapp/
# → cadangkan proses-CABANG.tar ke drive eksternal

# ===== SERVER =====
ssh whusnetapp@SERVER_PROD
sudo -i
cd /home/whusnetapp
df -h /
rm -rf proses && tar -xf proses-CABANG.tar && ls proses | wc -l   # sama dengan lokal
docker run --rm \
  -v bcvl1fvvbqhs9xv1onrnntto_storage-data:/data \
  -v /home/whusnetapp/proses:/src:ro \
  alpine sh -c 'mkdir -p /data/app/public && find /src -maxdepth 1 -type f -exec cp -n {} /data/app/public/ + && chown -R 33:33 /data/app/public'
docker ps --format '{{.Names}}' | grep '^app-'                    # = NAMA_CONTAINER_APP
docker exec NAMA_CONTAINER_APP sh -c \
  'cd /var/www/storage/app/public && find . -maxdepth 1 -type f | wc -l && ls -d */'
# kalau sudah deploy ADHOC-373:
docker exec -it -u www-data NAMA_CONTAINER_APP php artisan photos:thumbnails
# → cek 1–2 pelanggan di aplikasi, lalu:
rm -rf /home/whusnetapp/proses /home/whusnetapp/proses-CABANG.tar

# ===== LOKAL (setelah arsip dicadangkan) =====
rm -f /home/yopi/whusnet/whusnet-operasional/storage/app/public/proses/*
rm -f /home/yopi/proses-CABANG.tar
```

`legacy:sync-photo-fields` tidak ada di ringkasan ini karena cukup **sekali**
setelah deploy (§3.9).
