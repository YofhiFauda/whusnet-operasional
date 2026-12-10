import { test, expect, chromium } from '@playwright/test';
import { readFileSync } from 'node:fs';

// Upload latar foto (Lapis 2, docs/plan/kompress/rancangan-kompresi-foto-sisi-perangkat.md §4).
// Browser asli: kompres (Lapis 1) → XHR ke staging → token di form → IndexedDB
// → refresh memulihkan. Server Laravel diganti page.route di origin
// https://app.test supaya IndexedDB tersedia (about:blank tidak punya origin).

const MB = 1024 * 1024;
const ORIGIN = 'https://app.test';
const js = (name) => readFileSync(`resources/js/${name}`, 'utf8');

async function makeCameraJpeg(page, width, height) {
    const b64 = await page.evaluate(async ({ width, height }) => {
        const c = document.createElement('canvas');
        c.width = width;
        c.height = height;
        const ctx = c.getContext('2d');
        let seed = 11;
        const rnd = () => ((seed = (seed * 16807) % 2147483647) / 2147483647);
        for (let i = 0; i < 500; i++) {
            ctx.fillStyle = `hsl(${rnd() * 360},50%,${30 + rnd() * 40}%)`;
            ctx.fillRect(rnd() * width, rnd() * height, rnd() * 300, rnd() * 300);
        }
        const img = ctx.getImageData(0, 0, width, height);
        for (let i = 0; i < img.data.length; i += 4) {
            const n = (rnd() - 0.5) * 40;
            img.data[i] += n; img.data[i + 1] += n; img.data[i + 2] += n;
        }
        ctx.putImageData(img, 0, 0);
        const blob = await new Promise((r) => c.toBlob(r, 'image/jpeg', 0.95));
        const buf = new Uint8Array(await blob.arrayBuffer());
        let s = '';
        for (let i = 0; i < buf.length; i += 0x8000) s += String.fromCharCode(...buf.subarray(i, i + 0x8000));
        return btoa(s);
    }, { width, height });

    return Buffer.from(b64, 'base64');
}

/**
 * Pasang "server" palsu. `staging.fail` = jumlah percobaan pertama yang
 * dijawab 503 (sinyal putus), `staging.hold` = Promise yang ditunggu sebelum
 * menjawab (upload lambat). Semua body /simpan dicatat di `posts`.
 */
async function fakeServer(page, { hasErrors = false, oldInput = true, routeOn = page } = {}) {
    const staging = { calls: 0, fail: 0, hold: null, sizes: [] };
    const posts = [];

    await routeOn.route(`${ORIGIN}/**`, async (route) => {
        const url = new URL(route.request().url());
        if (url.pathname === '/js/image-compress.js' || url.pathname === '/js/staged-upload.js') {
            return route.fulfill({ contentType: 'text/javascript', body: js(url.pathname.slice(4)) });
        }
        if (url.pathname === '/js/htmx.js') {
            return route.fulfill({ contentType: 'text/javascript', body: readFileSync('node_modules/htmx.org/dist/htmx.min.js', 'utf8') });
        }
        if (url.pathname === '/sw.js') {
            return route.fulfill({ contentType: 'text/javascript', body: readFileSync('public/sw.js', 'utf8') });
        }
        if (url.pathname === '/uploads/staging') {
            staging.calls++;
            staging.sizes.push(route.request().postDataBuffer()?.length ?? 0);
            if (staging.hold) {
                await staging.hold;
            }
            if (staging.fail > 0) {
                staging.fail--;
                return route.fulfill({ status: 503, body: '' });
            }
            return route.fulfill({ contentType: 'application/json', body: JSON.stringify({ token: `tok-${staging.calls}` }) });
        }
        if (url.pathname === '/simpan') {
            posts.push(route.request().postDataBuffer() ?? Buffer.alloc(0));
            return route.fulfill({ contentType: 'text/html', body: '<p id="tersimpan">ok</p>' });
        }
        // Kerangka meniru layouts/app.blade.php: script di <head> (tidak ikut
        // ditukar), <body hx-boost> (navigasi tautan = tukar isi tanpa page
        // load), penanda error validasi di #main-content, form hx-boost=false.
        const head = `<head>
                <meta name="photo-upload-max-kb" content="5120">
                <meta name="user-id" content="7">
                <meta name="csrf-token" content="csrf-uji">
                <script src="/js/htmx.js"></script>
                <script type="module" src="/js/image-compress.js"></script>
                <script type="module" src="/js/staged-upload.js"></script>
                </head>`;
        if (url.pathname === '/task-saya') {
            return route.fulfill({
                contentType: 'text/html',
                body: `<html>${head}<body hx-boost="true" hx-history="false">
                    <main id="main-content" data-form-has-errors="0"><a id="lapor-sekarang" href="${ORIGIN}/laporan">Lapor Sekarang</a></main>
                    </body></html>`,
            });
        }
        return route.fulfill({
            contentType: 'text/html',
            body: `<html>${head}<body hx-boost="true" hx-history="false">
                <main id="main-content" data-form-has-errors="${hasErrors ? '1' : '0'}" data-form-has-old-input="${hasErrors && oldInput ? '1' : '0'}">
                <form id="maintenance-form" hx-boost="false" action="${ORIGIN}/simpan" method="POST" enctype="multipart/form-data"
                      data-staged-upload data-staged-upload-url="${ORIGIN}/uploads/staging">
                    <input type="text" name="kendala_teknis" value="Redaman normal">
                    <select name="device_type"><option value="">-</option><option value="ont">ONT</option></select>
                    <input type="text" name="pppoe_password" value="">
                    <input type="file" id="opm" name="opm_photo" accept="image/*" required data-has-existing="false">
                    <button id="kirim" type="submit">Simpan</button>
                </form>
                </main>
                </body></html>`,
        });
    });

    return { staging, posts };
}

const status = (page) => page.locator('[data-photo-compress-status]');
const token = (page) => page.locator('input[type="hidden"][name="_staged[opm_photo]"]');

test('foto besar diperkecil lalu terkirim di latar; Simpan hanya membawa token tanpa file', async ({ page }) => {
    const { staging, posts } = await fakeServer(page);
    await page.goto(`${ORIGIN}/laporan`);
    const big = await makeCameraJpeg(page, 4000, 3000);
    expect(big.length).toBeGreaterThan(1 * MB);

    await page.locator('#opm').setInputFiles({ name: 'IMG_0001.jpg', mimeType: 'image/jpeg', buffer: big });

    await expect(status(page)).toContainText('Terkirim ✓', { timeout: 20000 });
    await expect(status(page)).toContainText('→'); // ringkasan ukuran Lapis 1 tetap tampil
    expect(staging.calls).toBe(1);
    expect(staging.sizes[0]).toBeLessThan(1.1 * MB); // yang lewat jaringan = hasil kompres
    await expect(token(page)).toHaveValue('tok-1');
    expect(await page.locator('#opm').evaluate((el) => [el.files.length, el.required, el.dataset.hasExisting])).toEqual([0, false, 'true']);

    await page.locator('#kirim').click();
    await expect(page.locator('#tersimpan')).toBeVisible();
    const body = posts[0].toString('latin1');
    expect(body).toContain('name="_staged[opm_photo]"');
    expect(body).toContain('tok-1');
    expect(body).not.toContain('filename="IMG_0001.jpg"');
    expect(posts[0].length).toBeLessThan(10 * 1024);
});

test('sinyal putus: upload diulang sendiri sampai terkirim, foto tidak dipilih ulang', async ({ page }) => {
    const { staging } = await fakeServer(page);
    staging.fail = 2;
    await page.goto(`${ORIGIN}/laporan`);

    await page.locator('#opm').setInputFiles({ name: 'kecil.jpg', mimeType: 'image/jpeg', buffer: await makeCameraJpeg(page, 800, 600) });

    await expect(status(page)).toContainText('Biarkan halaman ini terbuka', { timeout: 5000 });
    await expect(status(page)).toContainText('Terkirim ✓', { timeout: 20000 });
    expect(staging.calls).toBe(3);
    await expect(token(page)).toHaveValue('tok-3');
});

test('Simpan ditekan saat foto masih mengunggah: ditahan lalu terkirim sendiri dengan token', async ({ page }) => {
    const { staging, posts } = await fakeServer(page);
    let release;
    staging.hold = new Promise((r) => { release = r; });
    await page.goto(`${ORIGIN}/laporan`);

    await page.locator('#opm').setInputFiles({ name: 'kecil.jpg', mimeType: 'image/jpeg', buffer: await makeCameraJpeg(page, 800, 600) });
    await expect(status(page)).toContainText('Mengunggah', { timeout: 5000 });

    // Chromium menggabungkan dua submit beruntun jadi satu navigasi, jadi
    // jumlah POST tidak membuktikan apa-apa — hitung requestSubmit-nya.
    await page.evaluate(() => {
        // Kirim ke iframe supaya halaman tetap hidup dan hitungan bisa dibaca.
        const sink = document.createElement('iframe');
        sink.name = 'sink';
        document.body.append(sink);
        document.getElementById('maintenance-form').target = 'sink';
        const original = HTMLFormElement.prototype.requestSubmit;
        window.requestSubmitCalls = 0;
        HTMLFormElement.prototype.requestSubmit = function (...args) {
            window.requestSubmitCalls++;
            return original.apply(this, args);
        };
    });
    await page.locator('#kirim').click();
    await expect(status(page)).toContainText('Menunggu foto terkirim');
    await page.locator('#kirim').click(); // klik ganda teknisi yang tidak sabar
    await page.waitForTimeout(500);
    expect(posts).toHaveLength(0);

    release();
    await expect.poll(() => posts.length, { timeout: 10000 }).toBeGreaterThan(0);
    await page.waitForTimeout(1500);
    expect(await page.evaluate(() => window.requestSubmitCalls)).toBe(1);
    expect(posts).toHaveLength(1);
    expect(posts[0].toString('latin1')).toContain('tok-1');
});

test('halaman ditutup/refresh: foto dipulihkan dari HP, yang sudah bertoken tidak diupload ulang', async ({ page }) => {
    const { staging } = await fakeServer(page);
    await page.goto(`${ORIGIN}/laporan`);
    await page.locator('#opm').setInputFiles({ name: 'kecil.jpg', mimeType: 'image/jpeg', buffer: await makeCameraJpeg(page, 800, 600) });
    await expect(status(page)).toContainText('Terkirim ✓', { timeout: 10000 });

    await page.reload();

    await expect(status(page)).toContainText('dipulihkan', { timeout: 5000 });
    await expect(token(page)).toHaveValue('tok-1');
    expect(staging.calls).toBe(1);
});

test('halaman ditutup sebelum terkirim: dibuka lagi → upload dilanjutkan', async ({ page }) => {
    const { staging } = await fakeServer(page);
    staging.hold = new Promise(() => {}); // tidak pernah dijawab: sinyal mati
    await page.goto(`${ORIGIN}/laporan`);
    await page.locator('#opm').setInputFiles({ name: 'kecil.jpg', mimeType: 'image/jpeg', buffer: await makeCameraJpeg(page, 800, 600) });
    await expect(status(page)).toContainText('Mengunggah', { timeout: 5000 });
    // Tunggu simpanan IndexedDB selesai ditulis sebelum halaman "ditutup".
    await page.waitForTimeout(300);

    staging.hold = null;
    page.on('dialog', (d) => d.accept()); // peringatan beforeunload
    await page.reload();

    await expect(status(page)).toContainText('Terkirim ✓', { timeout: 10000 });
    await expect(token(page)).toHaveValue(/tok-\d+/);
});

test('setelah simpan berhasil, simpanan HP dibuang (tidak dipulihkan lagi)', async ({ page }) => {
    await fakeServer(page);
    await page.goto(`${ORIGIN}/laporan`);
    await page.locator('#opm').setInputFiles({ name: 'kecil.jpg', mimeType: 'image/jpeg', buffer: await makeCameraJpeg(page, 800, 600) });
    await expect(status(page)).toContainText('Terkirim ✓', { timeout: 10000 });
    await page.locator('#kirim').click();
    await expect(page.locator('#tersimpan')).toBeVisible();

    await page.goto(`${ORIGIN}/laporan`); // redirect PRG kembali ke form tanpa error
    await page.waitForTimeout(500);
    await expect(status(page)).toHaveCount(0);
    await expect(token(page)).toHaveCount(0);
});

test('gagal validasi setelah simpan: foto dipulihkan dengan token yang sama', async ({ page }) => {
    await fakeServer(page);
    await page.goto(`${ORIGIN}/laporan`);
    await page.locator('#opm').setInputFiles({ name: 'kecil.jpg', mimeType: 'image/jpeg', buffer: await makeCameraJpeg(page, 800, 600) });
    await expect(status(page)).toContainText('Terkirim ✓', { timeout: 10000 });
    await page.locator('#kirim').click();
    await expect(page.locator('#tersimpan')).toBeVisible();

    await page.unrouteAll({ behavior: 'ignoreErrors' });
    await fakeServer(page, { hasErrors: true });
    await page.goto(`${ORIGIN}/laporan`);

    await expect(status(page)).toContainText('dipulihkan', { timeout: 5000 });
    await expect(token(page)).toHaveValue('tok-1');
});

test('server menolak foto (422): foto dikembalikan ke input dan ikut tombol Simpan', async ({ page }) => {
    await fakeServer(page);
    // Route yang didaftarkan belakangan menang di Playwright.
    await page.route(`${ORIGIN}/uploads/staging`, (route) => route.fulfill({
        status: 422, contentType: 'application/json',
        body: JSON.stringify({ message: 'x', errors: { file: ['File harus berupa gambar.'] } }),
    }));
    await page.goto(`${ORIGIN}/laporan`);
    await page.locator('#opm').setInputFiles({ name: 'kecil.jpg', mimeType: 'image/jpeg', buffer: await makeCameraJpeg(page, 800, 600) });

    await expect(status(page)).toContainText('File harus berupa gambar.', { timeout: 10000 });
    await expect(token(page)).toHaveCount(0);
    expect(await page.locator('#opm').evaluate((el) => el.files.length)).toBe(1);
});

// Regresi uji app asli 2026-12-09: upload yang sedang jalan tidak pernah
// diputus saat HP kehilangan jaringan → status menggantung di "Mengunggah"
// tanpa retry. Event `offline` kini memutus upload & masuk jalur retry.
test('mode pesawat di tengah upload: upload diputus, status jujur, lanjut sendiri saat sinyal kembali', async ({ page, context }) => {
    const { staging } = await fakeServer(page);
    staging.hold = new Promise(() => {}); // server belum menjawab: upload "sedang jalan"
    await page.goto(`${ORIGIN}/laporan`);
    await page.locator('#opm').setInputFiles({ name: 'kecil.jpg', mimeType: 'image/jpeg', buffer: await makeCameraJpeg(page, 800, 600) });
    await expect(status(page)).toContainText('Mengunggah', { timeout: 5000 });

    await context.setOffline(true);
    await expect(status(page)).toContainText('Belum terkirim', { timeout: 3000 });

    staging.hold = null;
    await context.setOffline(false);
    await expect(status(page)).toContainText('Terkirim ✓', { timeout: 10000 });
    await expect(token(page)).toHaveValue(/tok-\d+/);
});

// Pemasangan & Speedtest mengirim lewat form.submit() (tidak memicu event
// submit, jadi penjaga submit tidak melihatnya). Blade-nya memanggil
// submitAfterPhotos() → window.photoUploads.ready(form).then(form.submit).
test('jalur form.submit() (Pemasangan/Speedtest): menunggu kompres + upload latar, lalu terkirim dengan token', async ({ page }) => {
    const { staging, posts } = await fakeServer(page);
    let release;
    staging.hold = new Promise((r) => { release = r; });
    await page.goto(`${ORIGIN}/laporan`);

    // Foto besar: Simpan dipanggil SAAT masih dikompres (Lapis 1) dan sebelum upload latar mulai.
    await page.locator('#opm').setInputFiles({ name: 'IMG_0002.jpg', mimeType: 'image/jpeg', buffer: await makeCameraJpeg(page, 4000, 3000) });
    await page.evaluate(() => {
        const form = document.getElementById('maintenance-form');
        window.photoUploads.ready(form).then(() => form.submit());
    });

    await expect(status(page)).toContainText('Menunggu foto terkirim', { timeout: 20000 });
    await page.waitForTimeout(500);
    expect(posts).toHaveLength(0);

    release();
    await expect(page.locator('#tersimpan')).toBeVisible({ timeout: 10000 });
    const body = posts[0].toString('latin1');
    expect(body).toContain('name="_staged[opm_photo]"');
    expect(body).not.toContain('filename="IMG_0002.jpg"');
    expect(staging.sizes[0]).toBeLessThan(1.1 * MB);
});

// ---- Lapis 3: draft isian teks -------------------------------------------

test('dibuka lewat tautan Task Saya (hx-boost, tanpa page load): foto & isian tetap dipulihkan', async ({ page }) => {
    // Regresi uji end-user 2026-12-09: Task Saya → Isi Laporan → Lapor Sekarang
    // menukar isi halaman lewat htmx; pemulihan yang cuma menunggu
    // DOMContentLoaded/load tidak pernah jalan → foto & ketikan "hilang".
    const { staging } = await fakeServer(page);
    await page.goto(`${ORIGIN}/laporan`);
    await page.waitForLoadState('load');
    await page.locator('#opm').setInputFiles({ name: 'kecil.jpg', mimeType: 'image/jpeg', buffer: await makeCameraJpeg(page, 800, 600) });
    await expect(status(page)).toContainText('Terkirim ✓', { timeout: 10000 });
    await page.fill('input[name="kendala_teknis"]', 'Konektor kotor, dibersihkan');
    await page.waitForTimeout(700); // debounce simpan draft

    await page.goto(`${ORIGIN}/task-saya`);
    await page.waitForLoadState('load');
    await page.click('#lapor-sekarang');
    await expect(page).toHaveURL(`${ORIGIN}/laporan`);

    await expect(page.locator('[data-form-draft-banner]')).toContainText('dipulihkan dari HP (1 kolom)', { timeout: 5000 });
    await expect(page.locator('input[name="kendala_teknis"]')).toHaveValue('Konektor kotor, dibersihkan');
    await expect(status(page)).toContainText('dipulihkan');
    await expect(token(page)).toHaveValue('tok-1');
    expect(staging.calls).toBe(1);
});

test('isian teks yang belum disimpan dipulihkan setelah refresh; kata sandi tidak ikut', async ({ page }) => {
    await fakeServer(page);
    await page.goto(`${ORIGIN}/laporan`);
    await page.waitForLoadState('load');
    await page.fill('input[name="kendala_teknis"]', 'Konektor kotor, dibersihkan');
    await page.selectOption('select[name="device_type"]', 'ont');
    await page.fill('input[name="pppoe_password"]', 'rahasia123');
    await page.waitForTimeout(700); // debounce simpan draft

    await page.reload();
    await page.waitForLoadState('load');

    await expect(page.locator('[data-form-draft-banner]')).toContainText('dipulihkan dari HP (2 kolom)');
    await expect(page.locator('input[name="kendala_teknis"]')).toHaveValue('Konektor kotor, dibersihkan');
    await expect(page.locator('select[name="device_type"]')).toHaveValue('ont');
    await expect(page.locator('input[name="pppoe_password"]')).toHaveValue('');
});

test('"Buang isian ini" mengembalikan nilai awal halaman dan menghapus draft', async ({ page }) => {
    await fakeServer(page);
    await page.goto(`${ORIGIN}/laporan`);
    await page.waitForLoadState('load');
    await page.fill('input[name="kendala_teknis"]', 'Ketikan lama');
    await page.waitForTimeout(700);
    await page.reload();
    await page.waitForLoadState('load');

    await page.getByRole('button', { name: 'Buang isian ini' }).click();
    await expect(page.locator('input[name="kendala_teknis"]')).toHaveValue('Redaman normal');
    await page.waitForTimeout(300);
    await page.reload();
    await page.waitForLoadState('load');
    await page.waitForTimeout(300);
    await expect(page.locator('[data-form-draft-banner]')).toHaveCount(0);
});

test('simpan berhasil: draft dibuang; gagal validasi: draft tidak menimpa old()', async ({ page }) => {
    await fakeServer(page);
    await page.goto(`${ORIGIN}/laporan`);
    await page.waitForLoadState('load');
    await page.locator('#opm').evaluate((el) => { el.required = false; }); // uji teks saja, tanpa foto
    await page.fill('input[name="kendala_teknis"]', 'Isi yang dikirim');
    await page.waitForTimeout(700);
    await page.locator('#kirim').click();
    await expect(page.locator('#tersimpan')).toBeVisible();

    // Halaman error: server merender old() (di sini: nilai bawaan) — banner tidak muncul.
    await page.unrouteAll({ behavior: 'ignoreErrors' });
    await fakeServer(page, { hasErrors: true });
    await page.goto(`${ORIGIN}/laporan`);
    await page.waitForLoadState('load');
    await page.waitForTimeout(300);
    await expect(page.locator('[data-form-draft-banner]')).toHaveCount(0);

    // Lalu simpan sukses (PRG ke form tanpa error): draft hilang.
    await page.unrouteAll({ behavior: 'ignoreErrors' });
    await fakeServer(page);
    await page.locator('#opm').evaluate((el) => { el.required = false; });
    await page.locator('#kirim').click();
    await expect(page.locator('#tersimpan')).toBeVisible();
    await page.goto(`${ORIGIN}/laporan`);
    await page.waitForLoadState('load');
    await page.waitForTimeout(300);
    await expect(page.locator('[data-form-draft-banner]')).toHaveCount(0);
    await expect(page.locator('input[name="kendala_teknis"]')).toHaveValue('Redaman normal');
});

test('simpan gagal karena error server (flash "Terjadi kesalahan", tanpa old()): foto DAN isian dipulihkan', async ({ page }) => {
    // Regresi uji end-user 2026-12-09: Aktivasi Pemasangan gagal di catch
    // controller → halaman tampil kosong, foto & ketikan dulu ikut dibuang.
    await fakeServer(page);
    await page.goto(`${ORIGIN}/laporan`);
    await page.waitForLoadState('load');
    await page.locator('#opm').setInputFiles({ name: 'kecil.jpg', mimeType: 'image/jpeg', buffer: await makeCameraJpeg(page, 800, 600) });
    await expect(status(page)).toContainText('Terkirim ✓', { timeout: 10000 });
    await page.fill('input[name="kendala_teknis"]', 'Redaman -19,5 dBm');
    await page.waitForTimeout(700);
    await page.locator('#kirim').click();
    await expect(page.locator('#tersimpan')).toBeVisible();

    await page.unrouteAll({ behavior: 'ignoreErrors' });
    await fakeServer(page, { hasErrors: true, oldInput: false });
    await page.goto(`${ORIGIN}/laporan`);
    await page.waitForLoadState('load');

    await expect(page.locator('[data-form-draft-banner]')).toContainText('dipulihkan dari HP (1 kolom)', { timeout: 5000 });
    await expect(page.locator('input[name="kendala_teknis"]')).toHaveValue('Redaman -19,5 dBm');
    await expect(token(page)).toHaveValue('tok-1');
});

// ---- Lapis 3: Background Sync --------------------------------------------

test('halaman ditutup saat foto belum terkirim: service worker mengirimnya, form dibuka lagi → "Terkirim di latar"', async () => {
    // chromium-headless-shell bawaan Playwright TIDAK punya Background Sync
    // ("Background Sync is disabled"); Chromium penuh (new headless) punya,
    // sama seperti Chrome Android. Browser lain (headless-shell, Safari)
    // jatuh ke perilaku Lapis 2 — lihat test berikutnya.
    const browser = await chromium.launch({ channel: 'chromium' });
    const context = await browser.newContext();
    const page = await context.newPage();
    const { staging } = await fakeServer(page, { routeOn: context });
    staging.fail = 1000; // sinyal mati
    await page.goto(`${ORIGIN}/laporan`);
    await page.locator('#opm').setInputFiles({ name: 'kecil.jpg', mimeType: 'image/jpeg', buffer: await makeCameraJpeg(page, 800, 600) });

    await expect(status(page)).toContainText('walau halaman ditutup', { timeout: 15000 });
    const callsBefore = staging.calls;
    await page.close({ runBeforeUnload: true });

    // Sinyal kembali; tidak ada tab Whusnet terbuka. Browser membangunkan SW
    // (di sini dipicu lewat CDP — sama dengan event sync dari OS).
    staging.fail = 0;
    const helper = await context.newPage();
    await helper.goto(`${ORIGIN}/kosong-tanpa-form`);
    // Halaman benar-benar menitipkan pekerjaan ke browser (bukan cuma teks status).
    expect(await helper.evaluate(async () => (await navigator.serviceWorker.ready).sync.getTags())).toContain('whusnet-staged-upload');
    const cdp = await context.newCDPSession(helper);
    const registrationId = await new Promise((resolve) => {
        cdp.on('ServiceWorker.workerRegistrationUpdated', ({ registrations }) => {
            const reg = registrations.find((r) => r.scopeURL.startsWith(ORIGIN) && !r.isDeleted);
            if (reg) resolve(reg.registrationId);
        });
        cdp.send('ServiceWorker.enable');
    });
    await helper.close();
    const cdp2 = await context.newCDPSession(await context.newPage());
    await cdp2.send('ServiceWorker.enable');
    await cdp2.send('ServiceWorker.dispatchSyncEvent', { origin: ORIGIN, registrationId, tag: 'whusnet-staged-upload', lastChance: false });
    await expect.poll(() => staging.calls, { timeout: 15000 }).toBeGreaterThan(callsBefore);

    const again = await context.newPage();
    const pageCalls = staging.calls;
    await again.goto(`${ORIGIN}/laporan`);
    await expect(status(again)).toContainText('Terkirim di latar ✓', { timeout: 10000 });
    await expect(token(again)).toHaveValue(/tok-\d+/);
    await again.waitForTimeout(500);
    expect(staging.calls).toBe(pageCalls); // halaman tidak upload ulang
    await browser.close();
});

test('browser tanpa Background Sync (iPhone/Safari, izin dimatikan): teks jujur "biarkan halaman ini terbuka"', async ({ page }) => {
    const { staging } = await fakeServer(page);
    staging.fail = 1000;
    await page.goto(`${ORIGIN}/laporan`);
    await page.locator('#opm').setInputFiles({ name: 'kecil.jpg', mimeType: 'image/jpeg', buffer: await makeCameraJpeg(page, 800, 600) });
    await expect(status(page)).toContainText('Biarkan halaman ini terbuka', { timeout: 15000 });
    await expect(status(page)).not.toContainText('walau halaman ditutup');
});
