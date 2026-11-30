// Uji beban API Portal Pelanggan — k6 (https://k6.io). JANGAN dijalankan ke
// produksi yang melayani pelanggan sungguhan: jalankan ke STAGING.
//
//   docker run --rm -i -e BASE_URL=https://staging.contoh.id \
//     -e PORTAL_CLIENT_SECRET=... -e MODE=spike -e VUS=5000 \
//     grafana/k6 run - < tests/load/portal-burst.k6.js
//
// Env:
//   BASE_URL              wajib. Tanpa slash akhir (mis. https://staging.contoh.id)
//   PORTAL_CLIENT_SECRET  wajib. Sama dengan PORTAL_CLIENT_SECRET di Laravel staging.
//   MODE                  spike (default) = semua VUS mulai bersamaan, 1 iterasi
//                         ramp            = naik bertahap ke VUS dalam RAMP_MINUTES menit
//   VUS                   jumlah pelanggan virtual (default 5000)
//   RAMP_MINUTES          untuk MODE=ramp (default 10)
//   USERS_FILE            opsional, JSON [{"login_id":"...","password":"..."}].
//                         Tanpa ini: login_id palsu → 401 yang DIHARAPKAN; tetap
//                         menguji limiter + biaya bcrypt, tapi tidak /me/*.
//
// Tiap pelanggan virtual mengirim X-Portal-Client-IP berbeda (rentang
// 198.18.0.0/15, khusus benchmark) seolah dari 5.000 pelanggan sungguhan lewat
// SATU server portal — persis pola produksi.

import http from 'k6/http';
import { check, sleep } from 'k6';
import { Counter, Trend } from 'k6/metrics';
import { SharedArray } from 'k6/data';
import { randomIntBetween } from 'https://jslib.k6.io/k6-utils/1.2.0/index.js';
import { htmlReport } from "https://raw.githubusercontent.com/benc-uk/k6-reporter/main/dist/bundle.js";
import { textSummary } from "https://jslib.k6.io/k6-summary/0.0.1/index.js";


const BASE = __ENV.BASE_URL;
const SECRET = __ENV.PORTAL_CLIENT_SECRET;
const VUS = Number(__ENV.VUS || 5000);
const MODE = __ENV.MODE || 'spike';
const RAMP_MINUTES = Number(__ENV.RAMP_MINUTES || 10);

if (!BASE || !SECRET) {
  throw new Error('BASE_URL dan PORTAL_CLIENT_SECRET wajib diisi.');
}

const users = new SharedArray('users', () => (__ENV.USERS_FILE ? JSON.parse(open(__ENV.USERS_FILE)) : []));

// Hanya 5xx yang dihitung gagal. 401 (kredensial palsu) dan 429 (kena limiter)
// adalah jawaban SAH yang justru sedang kita ukur.
http.setResponseCallback(http.expectedStatuses({ min: 200, max: 499 }));

const loginOk = new Counter('login_ok_200');
const loginRejected = new Counter('login_rejected_401');
const loginLocked = new Counter('login_locked_423'); // lockout akun (5x gagal beruntun), beda dari limiter 429
const loginLimited = new Counter('login_limited_429');
const loginServerError = new Counter('login_server_error_5xx');
const loginDuration = new Trend('login_duration_ms', true);


// Membuat 5 tahap fluktuasi VUs acak dari durasi RAMP_MINUTES
const randomStages = Array.from({ length: 5 }, () => ({
  duration: `${Math.max(1, Math.round((RAMP_MINUTES * 60) / 5))}s`,
  target: randomIntBetween(Math.ceil(VUS * 0.2), VUS), // Target acak antara 20% - 100% VUS
}));

export const options = {
  scenarios:
    MODE === 'ramp'
      ? {
          portal: {
            executor: 'ramping-vus',
            startVUs: 0,
            stages: [
              ...randomStages,
              { duration: '1m', target: 0 }, // Ramp-down
              // { duration: `${RAMP_MINUTES}m`, target: VUS },
              // { duration: '1m', target: 0 },
            ],
          },
        }
      : {
          portal: { executor: 'per-vu-iterations', vus: VUS, iterations: 1, maxDuration: '5m' },
        },
  thresholds: {
    // Server TIDAK boleh error: 429 boleh banyak (itu limiter bekerja), 5xx tidak.
    login_server_error_5xx: ['count==0'],
    // Pelanggan yang lolos limiter tidak boleh menunggu lebih dari 10 detik.
    login_duration_ms: ['p(95)<10000'],
  },
};

function clientIpFor(vu) {
  const n = vu % 130000; // 198.18.0.0 – 198.19.255.255
  return `198.${18 + Math.floor(n / 65536)}.${Math.floor((n % 65536) / 256)}.${n % 256}`;
}

function portalHeaders(vu, token) {
  const headers = {
    'Content-Type': 'application/json',
    Accept: 'application/json',
    'X-Portal-Client': SECRET,
    'X-Portal-Client-IP': clientIpFor(vu),
  };
  if (token) headers.Authorization = `Bearer ${token}`;
  return headers;
}

export default function () {
  const vu = __VU;
  const account = users.length ? users[(vu - 1) % users.length] : null;
  const payload = JSON.stringify({
    login_id: account ? account.login_id : `LOADTEST-${vu}`,
    password: account ? account.password : 'password-palsu-loadtest',
  });

  const res = http.post(`${BASE}/api/customer-portal/auth/login`, payload, {
    headers: portalHeaders(vu),
    tags: { name: 'auth/login' },
    timeout: '15s', // jangan ngelilin tanpa batas kalau tunnel/koneksi putus
  });
  loginDuration.add(res.timings.duration);

  if (res.status === 200) loginOk.add(1);
  else if (res.status === 401) loginRejected.add(1);
  else if (res.status === 423) loginLocked.add(1); // akun terkunci, bukan limiter — lihat PortalAuthController
  else if (res.status === 429) loginLimited.add(1);
  else if (res.status >= 500) loginServerError.add(1);

  check(res, { 'bukan 5xx': (r) => r.status < 500 });

  // Pelanggan yang berhasil login membuka dashboard seperti sesi nyata.
  if (res.status === 200) {
    const token = res.json('access_token');
    const hasToken = check(res, { 'ada access_token': () => !!token });

    if (hasToken) {
      http.get(`${BASE}/api/customer-portal/me`, { headers: portalHeaders(vu, token), tags: { name: 'me' }, timeout: '15s' });
      sleep(1);
      http.get(`${BASE}/api/customer-portal/me/invoices`, { headers: portalHeaders(vu, token), tags: { name: 'me/invoices' }, timeout: '15s' });
      http.get(`${BASE}/api/customer-portal/me/balance`, { headers: portalHeaders(vu, token), tags: { name: 'me/balance' }, timeout: '15s' });
    }
  }

  

  // Jeda antar iterasi: MODE=spike cuma 1 iterasi/VU jadi gak kepake, tapi
  // MODE=ramp mengulang default() tanpa batas selama stage durasi — tanpa
  // jeda ini VU yang gagal login (401/423/429) langsung loop lagi secepat
  // mungkin, jadi stress test murni bukan simulasi pelanggan nyata.
  sleep(1);
  
}

export function handleSummary(data) {
  return {
    "laporan-k6.html": htmlReport(data),
    stdout: textSummary(data, { indent: " ", enableColors: true }),
  };
}
