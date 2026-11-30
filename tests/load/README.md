# Load Test Portal Pelanggan (k6)

3 skrip, 3 tujuan beda — jangan dicampur, jangan dijalankan bersamaan (semua
kena limiter global `customer-portal-total` / `customer-portal-login-total`
yang dibagi lintas request, hasil bakal kecampur).

| Skrip | Tujuan | Butuh akun real? |
|---|---|---|
| `portal-burst.k6.js` | Kapasitas server — banyak pelanggan sah login serentak | Tidak (opsional) |
| `portal-bruteforce.k6.js` | Limiter per-akun/IP + lockout akun | Ya, 1 akun |
| `portal-smoke.k6.js` | Kebenaran fungsional seluruh endpoint under load | Ya, 1+ akun |

## Prasyarat (wajib buat ketiganya)

1. **k6 terpasang** — paling gampang lewat Docker, gak perlu install native:
   ```bash
   docker pull grafana/k6
   ```
2. **Target STAGING, BUKAN produksi.** Ketiga skrip menolak jalan tanpa `BASE_URL` —
   tapi gak ada penjaga teknis yang mencegah diarahkan ke prod. Pelanggan
   sungguhan ada di prod; jangan pernah arahkan `BASE_URL` ke sana.
3. **`PORTAL_CLIENT_SECRET`** — ambil dari `.env` staging, variabel
   `PORTAL_CLIENT_SECRET` (dibaca `config('webhooks.portal_client_secret')`).
   Tanpa ini, request ditolak 401 oleh middleware `portal_client` sebelum
   nyentuh limiter sama sekali.
4. **Staging `APP_ENV` BUKAN `local`.** Semua `RateLimiter::for(...)` di
   `app/Providers/AppServiceProvider.php` dimatikan total
   (`Limit::none()`) kalau `app()->environment('local')`. Kalau staging
   masih `local`, limiter gak nyala — hasil k6 gak ngukur apa-apa yang nyata.
5. **Jalur network dari mesin k6 ke staging terbuka** — kalau staging ada di
   VPN/internal, jalankan k6 dari mesin yang bisa nembus situ (bisa dari
   dalam VPN, atau dari server staging sendiri).

### Dua pola Docker — jangan dicampur

**Pola A — mount seluruh repo (`-v $(pwd):/work -w /work`):**

```bash
docker run --rm -i \
  -v "$(pwd):/work" -w /work \
  -e BASE_URL=https://staging.contoh.id \
  -e PORTAL_CLIENT_SECRET=xxx \
  -e USERS_FILE=user-profile.json \
  grafana/k6 run tests/load/portal-smoke.k6.js
```

⚠️ **`open()` k6 resolve path RELATIF KE FOLDER SCRIPT, bukan `-w`/cwd.**
Script-nya `tests/load/portal-smoke.k6.js`, jadi `USERS_FILE` harus ditulis
relatif ke folder `tests/load/` — **cukup nama filenya** kalau file
sekamar sama script (`USERS_FILE=user-profile.json`), **BUKAN**
`USERS_FILE=tests/load/user-profile.json` (itu numpuk jadi
`tests/load/tests/load/user-profile.json` → `GoError: no such file or
directory`). Alternatif aman: pakai path absolut
`USERS_FILE=/work/tests/load/user-profile.json`.

**Pola B — mount file lewat stdin, mount cuma 1 file (dipakai contoh-contoh
di bawah):**

```bash
docker run --rm -i \
  -e BASE_URL=https://staging.contoh.id \
  -e PORTAL_CLIENT_SECRET=xxx \
  -e USERS_FILE=/data/users.json \
  -v "$(pwd)/tests/load/user-profile.json:/data/users.json" \
  grafana/k6 run - < tests/load/portal-smoke.k6.js
```

Di sini aman pakai path absolut `/data/users.json` karena file itu BUKAN
di folder script — `run -` baca script dari stdin, bukan dari file di
container, jadi `open()` gak punya folder script buat jadi acuan relatif;
k6 jatuh balik ke cwd (`/`), makanya path absolut wajib di pola ini.

### Laporan HTML (`K6_WEB_DASHBOARD_EXPORT`) gak muncul?

```bash
-e K6_WEB_DASHBOARD=true \
-e K6_WEB_DASHBOARD_EXPORT=laporan-k6.html
```

Exporter cuma jalan kalau k6 **selesai run sampai akhir**. Kalau skrip
`throw new Error(...)` atau `open()` gagal (contoh di atas) di fase init,
k6 exit duluan dengan `GoError`/`script exception` — dashboard gak pernah
sempat ditulis, bukan bug exporter. Cek: command exit code harus 0, bukan
error di awal log.

Kalau pakai Pola A (`-v $(pwd):/work -w /work`), `laporan-k6.html` muncul di
**root repo di host** (karena `/work` = `$(pwd)` ter-mount) — bukan di dalam
`tests/load/`. Kalau pakai Pola B, file export gak ke-mount balik ke host
sama sekali (cuma script yang masuk lewat stdin) — kalau mau laporan HTML
ikut keluar ke host, WAJIB pakai Pola A atau tambah mount output eksplisit
(`-v "$(pwd)/laporan-k6.html:/laporan-k6.html"` dst, tergantung cwd
container).

---

## 1. `portal-burst.k6.js` — kapasitas server

**Tambahan kebutuhan:** tidak ada akun wajib. `login_id` dummy sengaja
dipakai → 401 yang DIHARAPKAN, tetap menguji limiter + biaya bcrypt. Opsional
`USERS_FILE` kalau mau sekalian menguji `/me/*` dengan akun beneran.

### Cara jalan

```bash
docker run --rm -i \
  -e BASE_URL=https://staging.contoh.id \
  -e PORTAL_CLIENT_SECRET=xxx \
  -e MODE=spike \
  -e VUS=5000 \
  grafana/k6 run - < tests/load/portal-burst.k6.js
```

| Env | Wajib | Default | Keterangan |
|---|---|---|---|
| `BASE_URL` | ya | — | Tanpa slash akhir |
| `PORTAL_CLIENT_SECRET` | ya | — | |
| `MODE` | tidak | `spike` | `spike` = semua VU mulai bersamaan, 1x login. `ramp` = naik bertahap |
| `VUS` | tidak | `5000` | Jumlah pelanggan virtual |
| `RAMP_MINUTES` | tidak (hanya `MODE=ramp`) | `10` | Durasi naik bertahap ke `VUS` |
| `USERS_FILE` | tidak | — | JSON `[{"login_id":"...","password":"..."}]`, buat ngetes `/me/*` beneran |

### Skenario

1. `MODE=spike`: 5000 VU nembak `/auth/login` bersamaan, 1 iterasi tiap VU.
   Tiap VU pura-pura IP pelanggan beda (header `X-Portal-Client-IP`, rentang
   198.18.0.0/15) — simulasi 5000 pelanggan sungguhan lewat 1 server Portal,
   persis pola produksi.
2. `MODE=ramp`: naik bertahap ke `VUS` selama `RAMP_MINUTES` menit, lalu turun
   ke 0 dalam 1 menit — lebih realistis simulasi jam sibuk (notifikasi tagihan
   massal).
3. Login sukses (200) lanjut buka `/me`, `/me/invoices`, `/me/balance` —
   simulasi sesi pelanggan nyata.

### Kriteria lolos

- `login_server_error_5xx == 0` — server TIDAK BOLEH 5xx berapa pun bebannya.
- `p(95) login_duration_ms < 10000` — pelanggan yang lolos limiter nunggu
  maksimal 10 detik.
- 401 (kredensial salah) dan 429 (kena limiter) itu **jawaban SAH**, bukan
  kegagalan — justru itu yang sedang diukur.

---

## 2. `portal-bruteforce.k6.js` — limiter akun/IP + lockout

**Tambahan kebutuhan:** **1 akun staging SUNGGUHAN** yang boleh terkunci 15
menit setiap kali skrip ini jalan. **Jangan pakai akun yang lagi dipakai tes
lain** (`portal-smoke.k6.js` misalnya) — bakal ketabrak lockout.

### Cara jalan

```bash
docker run --rm -i \
  -e BASE_URL=https://staging.contoh.id \
  -e PORTAL_CLIENT_SECRET=xxx \
  -e LOGIN_ID=PNG-RQ000631 \
  -e ATTEMPTS=10 \
  grafana/k6 run - < tests/load/portal-bruteforce.k6.js
```

| Env | Wajib | Default | Keterangan |
|---|---|---|---|
| `BASE_URL` | ya | — | |
| `PORTAL_CLIENT_SECRET` | ya | — | |
| `LOGIN_ID` | ya | — | Akun staging sungguhan, akan terkunci 15 menit |
| `ATTEMPTS` | tidak | `10` | Jumlah percobaan password salah (> ambang 5, biar kelihatan yang terjadi SETELAH limiter/lockout trigger) |

### Skenario

1 VU, 1 IP tetap (`203.0.113.7`), login_id sama, password salah diulang
`ATTEMPTS` kali. Ngetest dua mekanisme beda yang sama-sama berambang 5:

- Limiter `customer-portal-auth` (5 percobaan/15 menit per IP+login_id) → 429
- Lockout akun (5x gagal berturut-turut → kunci 15 menit,
  `PortalAuthController`) → 423

### Kriteria lolos

- `login_unexpected_ok_200 == 0` — password salah **TIDAK BOLEH PERNAH**
  lolos jadi 200. Kalau ini > 0, ada bug otentikasi serius.
- Tidak ada 5xx.
- 423 atau 429 muncul (salah satu, keduanya berambang 5 jadi lomba siapa
  kena duluan) — bukti limiter/lockout jalan.

---

## 3. `portal-smoke.k6.js` — kebenaran fungsional full journey

**Tambahan kebutuhan:**
- `USERS_FILE` **wajib** — file JSON akun staging sungguhan:
  ```json
  [{"login_id": "PNG-RQ000631", "password": "..."}]
  ```
  Dummy tidak bisa dipakai: `/me/invoices`, `/me/payments`, `/me/tickets`
  butuh data nyata buat divalidasi responsnya.
- `QR_CODE` opsional — kode QR aktif di staging buat ngetes `/qr/resolve`.
  Tanpa ini, step QR dilewati (bukan gagal) karena kode QR biasanya sekali
  pakai/kadaluarsa.

### Cara jalan

```bash
docker run --rm -i \
  -e BASE_URL=https://staging.contoh.id \
  -e PORTAL_CLIENT_SECRET=xxx \
  -e USERS_FILE=/data/users.json \
  -e VUS=20 \
  -e QR_CODE=ABC123 \
  -v /path/lokal/ke/users.json:/data/users.json \
  grafana/k6 run - < tests/load/portal-smoke.k6.js
```

| Env | Wajib | Default | Keterangan |
|---|---|---|---|
| `BASE_URL` | ya | — | |
| `PORTAL_CLIENT_SECRET` | ya | — | |
| `USERS_FILE` | ya | — | Akun staging sungguhan, mount ke path yang sama dengan nilai env ini |
| `VUS` | tidak | `20` | Load moderat, bukan spike |
| `QR_CODE` | tidak | — | Kalau kosong, step QR dilewati |

### Skenario (per VU, journey lengkap)

```
/ping → login akun sah → /me → /me/invoices → /me/payments → /me/balance
→ /me/tickets → /auth/refresh → /me (pakai token baru, validasi rotasi)
→ /qr/resolve (kalau QR_CODE diisi) → /auth/logout (beres-beres sesi)
```

### Kriteria lolos

- `checks` rate > 95%.
- `http_req_failed` rate == 0 (di skrip ini artinya 5xx saja, 4xx dianggap
  status valid lewat `setResponseCallback`).

---

## Urutan jalan yang disarankan

Jalankan satu per satu, bukan bersamaan:

1. `portal-smoke.k6.js` dulu — pastikan semua endpoint FUNGSIONAL bener
   sebelum menggedor dengan beban.
2. `portal-bruteforce.k6.js` — pastikan limiter/lockout akun jalan benar.
3. `portal-burst.k6.js` — terakhir, karena paling berat dan paling lama
   recovery-nya (limiter global 15 menit per window).

## Setelah tiap run

- Limiter berbasis window 15 menit (`customer-portal-auth`,
  `customer-portal-auth-ip`) — tunggu minimal 15 menit sebelum run ulang kalau
  mau hasil bersih, atau pakai akun/IP beda.
- `portal-bruteforce.k6.js` mengunci akun yang dipakai — jangan jalankan
  skrip lain yang butuh akun itu sampai lockout habis (15 menit).
