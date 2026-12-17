# Rancangan: Penjaga Submit Global (ADHOC-399)

Status: **dikoding 2026-12-17** (Opsi A disetujui user). Kode: `resources/js/submit-guard.js`, dipasang di `resources/js/app.js`, CSS di `resources/css/app.css`.

## 1. Diagnosa awal

### Kondisi sekarang
- Audit microinteraksi (2026-12-17): state hover/focus/transition, toast, dan NProgress untuk navigasi sudah banyak. Yang kurang: **tanda "sedang memproses" setelah form dikirim**. Dari 138 file Blade yang punya form POST, cuma 39 yang punya spinner/kunci tombol sendiri (`isSubmitting`, `:disabled`, "Menyimpan…").
- Form sengaja **tidak** di-boost htmx (`app.js`, listener `htmx:beforeProcessNode` memasang `hx-boost="false"` di tiap form). Alasannya: boost form pernah membuat dialog konfirmasi tidak tampil. Akibatnya POST jalan sebagai muat ulang halaman biasa, dan progress bar NProgress untuk boost tidak ikut menyala.
- Hampir semua form POST melewati **dialog konfirmasi global** (`layouts/app.blade.php`, `pageListen(document, 'submit', …)`). Dialog ini membatalkan event pertama, menampilkan Dialog, lalu saat "Ya" diklik memanggil `HTMLFormElement.prototype.submit.call(form)`. `confirmAction()`/`confirmDelete()` dan ±15 halaman lain juga mengirim lewat `form.submit()`.

### Akar masalah
1. Setelah "Ya, Simpan", halaman diam sampai server menjawab: tombol tidak berubah, dan dialog global tidak menyalakan NProgress.
2. Pengguna mengira kliknya hilang lalu menekan Simpan lagi. Dialog muncul lagi, "Ya" lagi, dan **POST kedua terkirim**.
3. Bukti nyata (Playwright, build lama, jaringan diperlambat 1,5 dtk): 2 POST keluar. POST pertama menyimpan data, POST kedua ditolak validasi unik, lalu pengguna **dilempar balik ke form dengan error "sudah ada"**, padahal datanya sudah tersimpan. Di form tanpa validasi unik, ini berarti data dobel.
4. `form.submit()` tidak memicu event `submit`, jadi penjaga yang hanya mendengar event itu akan melewatkan semua kiriman lewat dialog.

## 2. Pendekatan

| Opsi | Isi | Keputusan |
|---|---|---|
| **A** | Satu penjaga global di JS, mencakup event `submit` + `HTMLFormElement.prototype.submit` | **Dipilih user** — diff kecil, menutup semua form POST sekaligus termasuk jalur dialog |
| B | Komponen `<x-ui.submit-button>` lalu dimigrasikan ke 138 file | Ditolak: diff besar, form yang terlewat tetap bolong, jalur dialog tidak tertangani |
| C | Boost htmx untuk form + `hx-disabled-elt` | Ditolak: pernah merusak dialog konfirmasi (catatan di `app.js`) |

## 3. Perilaku

- **Cakupan:** form `method=POST` (termasuk `_method` PUT/PATCH/DELETE) yang targetnya tab ini.
- **Tidak dikunci:** GET (filter/onchange, kiriman terakhir yang dipakai), `target`/`formtarget` selain `_self` (cetak kwitansi di tab baru, karena halaman tidak berganti sehingga kunci tak akan terbuka), form dengan `data-no-guard`, dan submit yang dibatalkan listener lain (fetch, validasi, dialog yang belum dijawab, kompres foto yang menahan submit).
- **Tampilan saat mengirim:** tombol pengirim berisi spinner + "Memproses…" (bisa diganti lewat `data-loading-text`), lebarnya dikunci. Semua tombol submit form diberi `aria-disabled="true"`, class `is-submit-locked` (pointer-events none, opacity), form diberi `aria-busy="true"`, dan NProgress menyala.
- **Kirim ulang dibuang:** klik, tap, Enter, `requestSubmit()`, maupun `submit()` berikutnya pada form yang sama.
- **Buka kunci:** event `pageshow` (kembali lewat tombol Back / bfcache) memulihkan isi tombol asli (node yang sama, jadi binding Alpine tetap hidup) dan mematikan NProgress.

## 4. Keputusan teknis (jangan diubah tanpa alasan baru)

1. **Tidak memakai atribut `disabled`.** Tombol disabled tidak ikut mengirim `name`/`value`, sehingga form dengan beberapa tombol submit bisa salah aksi.
2. **Kunci dipasang setelah dispatch selesai (`setTimeout 0`).** Baru di titik itu `defaultPrevented` pasti. Celah klik dalam jeda itu ditutup dengan memeriksa event submit sebelumnya: kalau event itu tidak dibatalkan, navigasi sudah berjalan.
3. **Listener capture di `window`**, supaya jalan paling awal dan mendahului listener capture `document` milik kompres foto, upload latar, dan Rupiah.
4. **`HTMLFormElement.prototype.submit` dibungkus.** Ini satu-satunya cara menangkap jalur dialog dan `form.submit()` programatik.
5. **Tidak ada buka kunci otomatis berbasis waktu.** Unggah foto di Slow 4G bisa lebih dari 30 detik, dan membuka kunci di tengah jalan membuka lagi celah kirim dobel.
6. Properti form dibaca lewat `getAttribute` atau getter prototype, karena field bernama `method`/`elements`/`submit` menimpa properti elemen form (lihat `DialogKonfirmasiFormBerFieldActionTest`).

## 5. Batasan yang diketahui

- Kalau pengguna menekan Stop/Esc di browser saat request berjalan, tombol tetap terkunci sampai halaman dimuat ulang.
- Form yang sudah punya penjaga sendiri (`isSubmitting`) tetap berjalan seperti biasa. Teks "Memproses…" milik halaman ikut tersembunyi di balik teks penjaga selama mengirim.
- Aksi lewat fetch/AJAX (bukan form) tidak tercakup. Itu tanggung jawab komponen masing-masing.

## 6. Pengujian

- `tests/Browser/scenarios/penjaga-submit-global.spec.js`: halaman uji yang memuat modul asli, dengan "server" palsu yang menghitung request. Ada 10 skenario: klik ulang + Enter, tampilan tombol, name/value tombol pengirim, `submit()` programatik + field bernama `submit`/`method`/`elements`, jalur dialog, tahan lalu `requestSubmit()`, submit dibatalkan, GET/_blank/formtarget/no-guard, tombol tersembunyi + `input type=submit`, dan bfcache. Bukti merah: `GUARD_OFF=1` menghasilkan 8 gagal, termasuk 5 kirim dobel.
- `tests/Browser/scenarios/penjaga-submit-global-app.spec.js`: aplikasi asli (login, dialog global, build Vite, DB dev), dengan latensi jaringan 1,5 dtk lewat CDP. Ada 7 skenario: dobel desktop, dobel layar sentuh (HP), tampilan saat mengirim, Back, Batal di dialog, validasi HTML5, dan penjaga terpasang tanpa error JS. Merah di build lama (2 POST di desktop dan HP), hijau 7/7 di build baru.
- WebKit (proyek `tablet`/`mobile` di Playwright) belum terpasang di mesin dev. Sentuhan diuji di Chromium dengan `hasTouch`.
