import { test, expect } from '@playwright/test';
import fs from 'fs';
import path from 'path';

/**
 * Penjaga submit global (resources/js/submit-guard.js) — perilaku di browser
 * sungguhan, bukan cek string. Rancangan: docs/plan/rancangan-penjaga-submit-global.md.
 *
 * Halaman uji disajikan lewat page.route() di origin palsu: modul ASLI dari
 * resources/js dimuat apa adanya, dan "server" menjawab setiap POST
 * (lambat 150 ms, lalu 204 agar halaman tidak berganti) sambil MENGHITUNG request yang benar-benar
 * keluar dari browser. Itu ukuran utamanya: kirim dobel = request kedua.
 *
 * Bukti merah: `GUARD_OFF=1 npx playwright test penjaga-submit-global` menyajikan
 * modul kosong (kode lama = tanpa penjaga) — skenario kirim dobel harus gagal.
 *
 * Batas: halaman ini bukan layout asli. Sambungan dengan dialog konfirmasi
 * global & build Vite dibuktikan di penjaga-submit-global-app.spec.js.
 */

test.use({
    video: 'off',
    launchOptions: process.env.E2E_CHROME_PATH ? { executablePath: process.env.E2E_CHROME_PATH } : {},
});

const ORIGIN = 'http://guard.test';
const moduleSource = process.env.GUARD_OFF
    ? 'export function installSubmitGuard() {}'
    : fs.readFileSync(path.resolve('resources/js/submit-guard.js'), 'utf8');

const PAGE = `<!DOCTYPE html><html><head><meta charset="utf-8">
<style>.is-submit-locked{pointer-events:none}</style></head><body>
<form id="f-post" method="POST" action="/save/post">
  <input id="f-post-text" name="nama" value="a">
  <button id="f-post-btn" type="submit">Simpan</button>
</form>

<form id="f-multi" method="POST" action="/save/multi">
  <button id="f-multi-approve" type="submit" name="aksi" value="setujui">Setujui</button>
  <button id="f-multi-reject" type="submit" name="aksi" value="tolak" data-loading-text="Menolak…">Tolak</button>
</form>

<form id="f-prog" method="post" action="/save/prog">
  <input name="submit" value="field-bernama-submit">
  <input name="method" value="field-bernama-method">
  <input name="elements" value="field-bernama-elements">
  <button id="f-prog-btn" type="submit">Kirim</button>
</form>

<form id="f-get" method="GET" action="/save/get"><button id="f-get-btn">Filter</button></form>
<form id="f-blank" method="POST" action="/save/blank" target="_blank"><button id="f-blank-btn">Cetak</button></form>
<form id="f-formtarget" method="POST" action="/save/formtarget">
  <button id="f-formtarget-btn" formtarget="_blank">Cetak</button>
</form>
<form id="f-noguard" method="POST" action="/save/noguard" data-no-guard><button id="f-noguard-btn">Kirim</button></form>

<form id="f-fetch" method="POST" action="/save/fetch"><button id="f-fetch-btn">Kirim via fetch</button></form>

<form id="f-confirm" method="POST" action="/save/confirm"><button id="f-confirm-btn">Simpan</button></form>

<form id="f-hold" method="POST" action="/save/hold"><button id="f-hold-btn">Simpan</button></form>

<form id="f-hidden" method="POST" action="/save/hidden"><button id="f-hidden-btn" style="display:none">X</button></form>

<form id="f-input" method="POST" action="/save/input"><input id="f-input-btn" type="submit" value="Simpan"></form>

<script type="module">
  import { installSubmitGuard } from '/submit-guard.js';
  window.locks = 0;
  installSubmitGuard({ onLock: () => { window.locks++; } });

  // Pola halaman yang kirim lewat fetch: submit dibatalkan sendiri.
  document.getElementById('f-fetch').addEventListener('submit', (e) => e.preventDefault());

  // Pola dialog konfirmasi global layouts/app: batalkan event, lalu (setelah
  // "Ya") kirim lewat prototype.submit — jalur yang tidak memicu event submit.
  document.getElementById('f-confirm').addEventListener('submit', (e) => {
    e.preventDefault();
    window.confirmYes = () => HTMLFormElement.prototype.submit.call(e.target);
  });

  // Pola kompres foto/upload latar: tahan submit pertama, kirim ulang nanti.
  let held = false;
  document.addEventListener('submit', (e) => {
    if (e.target.id !== 'f-hold' || held) return;
    held = true;
    e.preventDefault();
    e.stopImmediatePropagation();
    const submitter = e.submitter;
    window.releaseHold = () => e.target.requestSubmit(submitter);
  }, true);
  window.ready = true;
</script></body></html>`;

async function openHarness(page) {
    const requests = [];
    await page.route(`${ORIGIN}/**`, async (route) => {
        const url = new URL(route.request().url());
        if (url.pathname === '/') {
            return route.fulfill({ contentType: 'text/html', body: PAGE });
        }
        if (url.pathname === '/submit-guard.js') {
            return route.fulfill({ contentType: 'text/javascript', body: moduleSource });
        }
        requests.push({ path: url.pathname, method: route.request().method(), body: route.request().postData() || '' });
        // Server lambat lalu 204 No Content: browser TETAP di halaman ini
        // (tidak ada navigasi yang menggantung), jadi kunci & request kedua
        // bisa diamati. Tanpa penjaga, klik berikutnya = request baru.
        await new Promise((r) => setTimeout(r, 150));
        return route.fulfill({ status: 204, body: "" });
    });
    await page.goto(`${ORIGIN}/`);
    await page.waitForFunction(() => window.ready === true);

    return { requests, to: (p) => requests.filter((r) => r.path === p) };
}

test.describe('penjaga submit global — halaman uji', () => {
    test('klik ulang (mouse & Enter) saat server lambat tetap 1 request', async ({ page }) => {
        const h = await openHarness(page);
        await page.click('#f-post-btn');
        await page.locator('#f-post-btn').click({ force: true });
        await page.focus('#f-post-text');
        await page.keyboard.press('Enter');
        await page.waitForTimeout(400);
        await page.keyboard.press('Enter');
        await page.waitForTimeout(400);
        expect(h.to('/save/post')).toHaveLength(1);
        expect(await page.evaluate(() => window.locks)).toBe(1);
    });

    test('tombol yang mengirim menampilkan spinner + Memproses…, tanpa atribut disabled', async ({ page }) => {
        await openHarness(page);
        await page.click('#f-post-btn');
        const btn = page.locator('#f-post-btn');
        await expect(btn).toHaveText('Memproses…', { useInnerText: true });
        await expect(btn).toHaveAttribute('aria-disabled', 'true');
        await expect(btn).toHaveClass(/is-submit-busy/);
        await expect(page.locator('#f-post')).toHaveAttribute('aria-busy', 'true');
        await expect(btn.locator('svg.submit-guard-spinner')).toHaveCount(1);
        // Tombol tetap tidak `disabled` (name/value harus ikut terkirim).
        expect(await btn.evaluate((b) => b.disabled)).toBe(false);
    });

    test('name/value tombol pengirim ikut terkirim; tombol lain terkunci tanpa spinner', async ({ page }) => {
        const h = await openHarness(page);
        await page.click('#f-multi-reject');
        await expect.poll(() => h.to('/save/multi').length).toBe(1);
        await page.waitForTimeout(300);
        await page.locator('#f-multi-approve').click({ force: true });
        await page.waitForTimeout(400);
        expect(h.to('/save/multi')).toHaveLength(1);
        expect(h.to('/save/multi')[0].body).toBe('aksi=tolak');

        await expect(page.locator('#f-multi-reject')).toHaveText('Menolak…', { useInnerText: true });
        await expect(page.locator('#f-multi-approve')).toHaveText('Setujui', { useInnerText: true });
        await expect(page.locator('#f-multi-approve')).toHaveAttribute('aria-disabled', 'true');
    });

    test('submit() programatik berulang = 1 request; field bernama submit/method/elements tidak merusak', async ({ page }) => {
        const errors = [];
        page.on('pageerror', (e) => errors.push(e.message));
        const h = await openHarness(page);
        const kirim = () => page.evaluate(() => HTMLFormElement.prototype.submit.call(document.getElementById('f-prog')));
        await kirim();
        await page.waitForTimeout(400);
        await kirim();
        await page.waitForTimeout(400);
        expect(h.to('/save/prog')).toHaveLength(1);
        expect(h.to('/save/prog')[0].body).toContain('submit=field-bernama-submit');
        await expect(page.locator('#f-prog-btn')).toHaveText('Memproses…', { useInnerText: true });
        expect(errors).toEqual([]);
    });

    test('jalur dialog konfirmasi: event dibatalkan lalu submit(); klik + "Ya" ulang dibuang', async ({ page }) => {
        const h = await openHarness(page);
        await page.click('#f-confirm-btn');
        await page.waitForTimeout(100);
        // Dialog masih terbuka: belum ada kiriman, tombol belum terkunci.
        expect(h.to('/save/confirm')).toHaveLength(0);
        await expect(page.locator('#f-confirm-btn')).not.toHaveAttribute('aria-disabled', 'true');

        await page.evaluate(() => window.confirmYes());
        await page.waitForTimeout(400);
        // Pengguna mengira kliknya hilang → klik lagi, lalu "Ya" lagi.
        await page.locator('#f-confirm-btn').click({ force: true });
        await page.evaluate(() => window.confirmYes());
        await page.waitForTimeout(400);
        expect(h.to('/save/confirm')).toHaveLength(1);
        await expect(page.locator('#f-confirm-btn')).toHaveText('Memproses…', { useInnerText: true });
    });

    test('submit yang ditahan lalu requestSubmit() ulang (kompres foto) tetap terkirim sekali', async ({ page }) => {
        const h = await openHarness(page);
        await page.click('#f-hold-btn');
        await page.waitForTimeout(100);
        expect(h.to('/save/hold')).toHaveLength(0);
        await expect(page.locator('#f-hold-btn')).toHaveText('Simpan', { useInnerText: true });

        await page.evaluate(() => window.releaseHold());
        await expect.poll(() => h.to('/save/hold').length).toBe(1);
        await page.locator('#f-hold-btn').click({ force: true });
        await page.waitForTimeout(300);
        expect(h.to('/save/hold')).toHaveLength(1);
    });

    test('submit yang dibatalkan halaman (fetch) tidak mengunci tombol', async ({ page }) => {
        const h = await openHarness(page);
        await page.click('#f-fetch-btn');
        await page.click('#f-fetch-btn');
        await page.waitForTimeout(100);
        const btn = page.locator('#f-fetch-btn');
        await expect(btn).toHaveText('Kirim via fetch', { useInnerText: true });
        await expect(btn).not.toHaveAttribute('aria-disabled', 'true');
        expect(h.to('/save/fetch')).toHaveLength(0);
    });

    test('GET, target _blank, formtarget _blank, data-no-guard tidak dikunci', async ({ page, context }) => {
        const h = await openHarness(page);
        await page.evaluate(() => {
            for (const id of ['f-noguard-btn', 'f-noguard-btn']) {
                document.getElementById(id).click();
            }
        });
        await expect.poll(() => h.to('/save/noguard').length).toBeGreaterThanOrEqual(1);
        await expect(page.locator('#f-noguard-btn')).not.toHaveAttribute('aria-disabled', 'true');

        // target/formtarget _blank membuka tab baru; halaman ini tetap.
        await context.route(`${ORIGIN}/**`, (route) => route.fulfill({ contentType: 'text/html', body: 'ok' }));
        for (const id of ['#f-blank-btn', '#f-formtarget-btn']) {
            const [popup] = await Promise.all([page.waitForEvent('popup'), page.click(id)]);
            await popup.close();
            await page.waitForTimeout(50);
            await expect(page.locator(id)).not.toHaveAttribute('aria-disabled', 'true');
            await expect(page.locator(id)).toHaveText('Cetak', { useInnerText: true });
        }

        await page.evaluate(() => {
            const b = document.getElementById('f-get-btn');
            b.click();
            b.click();
        });
        await page.waitForTimeout(50);
        expect(await page.evaluate(() => document.getElementById('f-get')?.hasAttribute('data-submitting') ?? false)).toBe(false);
    });

    test('tombol tersembunyi tidak dimunculkan; input type=submit ikut berubah', async ({ page }) => {
        await openHarness(page);
        await page.evaluate(() => HTMLFormElement.prototype.submit.call(document.getElementById('f-hidden')));
        await page.waitForTimeout(50);
        await expect(page.locator('#f-hidden-btn')).toBeHidden();

        await page.click('#f-input-btn');
        await expect(page.locator('#f-input-btn')).toHaveValue('Memproses…');
    });

    test('kembali dari bfcache (pageshow) membuka kunci & memulihkan isi tombol', async ({ page }) => {
        const h = await openHarness(page);
        await page.click('#f-multi-approve');
        await expect(page.locator('#f-multi-approve')).toHaveText('Memproses…', { useInnerText: true });
        await page.click('#f-input-btn', { force: true });
        await page.evaluate(() => HTMLFormElement.prototype.submit.call(document.getElementById('f-input')));
        await expect(page.locator('#f-input-btn')).toHaveValue('Memproses…');

        await page.evaluate(() => window.dispatchEvent(new PageTransitionEvent('pageshow', { persisted: true })));
        for (const id of ['#f-multi-approve', '#f-multi-reject']) {
            await expect(page.locator(id)).not.toHaveAttribute('aria-disabled', 'true');
        }
        await expect(page.locator('#f-multi-approve')).toHaveText('Setujui', { useInnerText: true });
        await expect(page.locator('#f-input-btn')).toHaveValue('Simpan');
        expect(await page.locator('#f-multi-approve').getAttribute('style')).not.toContain('min-width: 1');
        expect(await page.evaluate(() => document.getElementById('f-multi').hasAttribute('data-submitting'))).toBe(false);

        // Setelah dibuka, form bisa dikirim lagi (sekali).
        const before = h.to('/save/multi').length;
        await page.evaluate(() => {
            const b = document.getElementById('f-multi-approve');
            b.click();
            b.click();
        });
        await expect.poll(() => h.to('/save/multi').length).toBe(before + 1);
    });
});
