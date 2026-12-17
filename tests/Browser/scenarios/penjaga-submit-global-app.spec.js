import { test, expect } from '@playwright/test';

/**
 * Penjaga submit global di APLIKASI YANG JALAN (build Vite asli + layout asli +
 * dialog konfirmasi global asli + server & DB dev). Pasangan dari
 * penjaga-submit-global.spec.js (halaman uji, kasus tepi).
 *
 * Skenario utama = gejala aslinya: jaringan lambat, pengguna klik "Simpan",
 * konfirmasi "Ya", lalu karena tidak ada tanda apa pun klik "Simpan" lagi dan
 * konfirmasi lagi. Ukurannya jumlah POST yang benar-benar keluar dari browser.
 *
 * Cara memperlambat & mengklik (dua-duanya sengaja, jangan "dirapikan"):
 * - Latensi jaringan diemulasikan lewat CDP (seperti HP sinyal lemah), BUKAN
 *   page.route(): request yang ditahan page.route() membuat page.evaluate()
 *   ikut tertahan sampai navigasi selesai.
 * - Klik lewat page.mouse, tap lewat CDP Input.dispatchTouchEvent (input level
 *   rendah), BUKAN
 *   locator.click(): aksi tingkat tinggi Playwright menunggu navigasi yang
 *   dipicunya selesai, jadi "klik kedua saat server lambat" tak pernah terjadi.
 *
 * Bukti merah (2026-12-17, build lama): 2 POST keluar; POST kedua ditolak
 * validasi unik dan pengguna dilempar balik ke form, padahal data sudah
 * tersimpan oleh POST pertama.
 *
 * Data uji: kategori paket "UJI GUARD …" di DB dev — dihapus sesudah uji oleh
 * skrip yang juga membuat akun Owner sementara.
 *
 * Env: E2E_OWNER_EMAIL, E2E_OWNER_PASSWORD, E2E_OWNER_ID (dismiss banner
 * notifikasi), E2E_BASE_URL/APP_URL, E2E_CHROME_PATH.
 */
test.use({
    video: 'off',
    ignoreHTTPSErrors: true,
    // Service worker aplikasi (upload latar, webpush) bisa mengambil alih
    // request — uji ini mengukur request dari halaman.
    serviceWorkers: 'block',
    launchOptions: process.env.E2E_CHROME_PATH ? { executablePath: process.env.E2E_CHROME_PATH } : {},
});

const STORE_PATH = '/master/package-categories';
const CREATE_PATH = '/master/package-categories/create';
const LATENCY_MS = 1500;

async function login(page) {
    const email = process.env.E2E_OWNER_EMAIL;
    const password = process.env.E2E_OWNER_PASSWORD;
    if (!email || !password) {
        throw new Error('Env E2E_OWNER_EMAIL / E2E_OWNER_PASSWORD belum diisi');
    }
    await page.goto('/login', { waitUntil: 'domcontentloaded' });
    await page.fill('input[name="email"]', email);
    await page.fill('input[name="password"]', password);
    await page.click('button[type="submit"]');
    await page.waitForURL((url) => !url.pathname.includes('/login'), { timeout: 20000 });
    await page.evaluate((id) => localStorage.setItem(`webpush_banner_dismissed_${id}`, '1'), process.env.E2E_OWNER_ID || '');
}

/** Jaringan lambat + catat setiap POST simpan yang keluar dari browser. */
async function slowNetwork(page) {
    const posts = [];
    page.on('request', (req) => {
        if (req.method() === 'POST' && new URL(req.url()).pathname === STORE_PATH) {
            posts.push(req.postData() || '');
        }
    });
    const cdp = await page.context().newCDPSession(page);
    await cdp.send('Network.enable');
    await cdp.send('Network.emulateNetworkConditions', {
        offline: false, latency: LATENCY_MS, downloadThroughput: -1, uploadThroughput: -1,
    });

    return posts;
}

function watchErrors(page) {
    const errors = [];
    page.on('pageerror', (e) => errors.push(e.message));

    return errors;
}

const simpan = (page) => page.locator('form[action$="/master/package-categories"] button[type="submit"]');
const yaDialog = (page) => page.getByRole('button', { name: 'Ya, Lanjutkan' });

async function center(locator) {
    const box = await locator.boundingBox();

    return [box.x + box.width / 2, box.y + box.height / 2];
}

/** Buka form, isi nama, klik Simpan → Ya. Kembalikan titik tombol untuk klik ulang. */
async function simpanDanKonfirmasi(page, name, { touch = false } = {}) {
    await page.goto(CREATE_PATH, { waitUntil: 'networkidle' });
    await page.fill('input[name="name"]', name);
    // Sentuhan dikirim lewat CDP: page.touchscreen.tap() ikut menunggu
    // navigasi selesai (terbukti: tap kedua baru terjadi di halaman tujuan).
    const cdp = touch ? await page.context().newCDPSession(page) : null;
    const tap = async ([x, y]) => {
        await cdp.send('Input.dispatchTouchEvent', { type: 'touchStart', touchPoints: [{ x, y }] });
        await cdp.send('Input.dispatchTouchEvent', { type: 'touchEnd', touchPoints: [] });
    };
    const press = (xy) => (touch ? tap(xy) : page.mouse.click(...xy));
    const titikSimpan = await center(simpan(page));
    await press(titikSimpan);
    await expect(yaDialog(page)).toBeVisible();
    const titikYa = await center(yaDialog(page));
    await press(titikYa);

    return { press, titikSimpan, titikYa };
}

test.describe('penjaga submit global — aplikasi asli', () => {
    test('desktop: Simpan → Ya → (lambat) Simpan → Ya lagi = 1 POST, tanpa error "sudah ada"', async ({ page }) => {
        const errors = watchErrors(page);
        await login(page);
        const posts = await slowNetwork(page);
        const name = `UJI GUARD ${Date.now()}`;

        const { press, titikSimpan, titikYa } = await simpanDanKonfirmasi(page, name);
        await page.waitForTimeout(400);
        // Pengguna mengira kliknya hilang: klik Simpan lagi, lalu "Ya" lagi.
        await press(titikSimpan);
        await page.waitForTimeout(300);
        await press(titikYa);

        // Tunggu semua kiriman (yang dobel juga) tuntas, baru hitung.
        await page.waitForTimeout(LATENCY_MS * 5);
        await page.waitForLoadState('networkidle');
        expect(posts).toHaveLength(1);
        expect(new URL(page.url()).pathname).toBe(STORE_PATH);
        // Toast sukses sudah hilang sendiri; bukti tersimpan = baris di tabel daftar.
        await expect(page.locator('table')).toContainText(name);
        await expect(page.locator('body')).not.toContainText('sudah ada');
        expect(errors).toEqual([]);
    });

    test('setelah "Ya": tombol berubah spinner + Memproses…, NProgress menyala', async ({ page }) => {
        // Selama navigasi POST tertunda, locator/evaluate Playwright ikut
        // menunggu navigasi — keadaan tombol dicatat dari DALAM halaman ke
        // sessionStorage (bertahan lintas navigasi), dibaca setelah pindah.
        await page.addInitScript(() => {
            document.addEventListener('DOMContentLoaded', () => {
                const btn = document.querySelector('form[action$="/master/package-categories"] button[type="submit"]');
                if (!btn) {
                    return;
                }
                new MutationObserver(() => {
                    sessionStorage.setItem('guardSnapshot', JSON.stringify({
                        text: btn.innerText.trim(),
                        ariaDisabled: btn.getAttribute('aria-disabled'),
                        disabled: btn.disabled,
                        busy: btn.classList.contains('is-submit-busy'),
                        spinnerVisible: !!btn.querySelector('svg.submit-guard-spinner')?.getBoundingClientRect().width,
                        formBusy: btn.form.getAttribute('aria-busy'),
                        nprogress: !!document.getElementById('nprogress'),
                    }));
                }).observe(btn, { childList: true, attributes: true, subtree: true });
            });
        });
        await login(page);
        await slowNetwork(page);
        await simpanDanKonfirmasi(page, `UJI GUARD ${Date.now()}`);
        await page.waitForURL((url) => url.pathname === STORE_PATH, { timeout: 20000 });

        const snap = JSON.parse(await page.evaluate(() => sessionStorage.getItem('guardSnapshot')) || 'null');
        expect(snap).toEqual({
            text: 'Memproses…',
            ariaDisabled: 'true',
            disabled: false,
            busy: true,
            spinnerVisible: true,
            formBusy: 'true',
            nprogress: true,
        });
    });

    test('Back ke form setelah simpan: tombol tidak tertinggal terkunci', async ({ page }) => {
        await login(page);
        await simpanDanKonfirmasi(page, `UJI GUARD ${Date.now()}`);
        await page.waitForURL((url) => url.pathname === STORE_PATH, { timeout: 20000 });
        await page.goBack({ waitUntil: 'networkidle' });
        expect(new URL(page.url()).pathname).toBe(CREATE_PATH);
        await expect(simpan(page)).toHaveText('Simpan', { useInnerText: true });
        await expect(simpan(page)).not.toHaveAttribute('aria-disabled', 'true');
        expect(await page.locator('form[data-submitting]').count()).toBe(0);
    });

    test('Batal di dialog tidak mengunci; Simpan berikutnya tetap jalan sekali', async ({ page }) => {
        const errors = watchErrors(page);
        await login(page);
        const posts = await slowNetwork(page);

        await page.goto(CREATE_PATH, { waitUntil: 'networkidle' });
        await page.fill('input[name="name"]', `UJI GUARD ${Date.now()}`);
        await simpan(page).click();
        await page.getByRole('button', { name: 'Batal' }).last().click();
        await page.waitForTimeout(300);
        await expect(simpan(page)).toHaveText('Simpan', { useInnerText: true });
        await expect(simpan(page)).not.toHaveAttribute('aria-disabled', 'true');
        expect(posts).toHaveLength(0);

        await page.mouse.click(...(await center(simpan(page))));
        await expect(yaDialog(page)).toBeVisible();
        await page.mouse.click(...(await center(yaDialog(page))));
        await page.waitForURL((url) => url.pathname === STORE_PATH, { timeout: 20000 });
        expect(posts).toHaveLength(1);
        expect(errors).toEqual([]);
    });

    test('validasi HTML5 gagal (nama kosong) tidak mengunci tombol', async ({ page }) => {
        await login(page);
        const posts = await slowNetwork(page);
        await page.goto(CREATE_PATH, { waitUntil: 'networkidle' });
        await simpan(page).click();
        await page.waitForTimeout(300);
        await expect(simpan(page)).not.toHaveAttribute('aria-disabled', 'true');
        await expect(simpan(page)).toHaveText('Simpan', { useInnerText: true });
        expect(posts).toHaveLength(0);
    });

    test('penjaga terpasang & halaman inti tanpa error JS', async ({ page }) => {
        const errors = watchErrors(page);
        await login(page);
        for (const path of ['/', '/customers', CREATE_PATH]) {
            await page.goto(path, { waitUntil: 'networkidle' });
            expect(await page.evaluate(() => window.__submitGuardInstalled === true), `penjaga terpasang di ${path}`).toBe(true);
        }
        expect(errors).toEqual([]);
    });
});

test.describe('penjaga submit global — layar sentuh (HP)', () => {
    test.use({ viewport: { width: 390, height: 844 }, hasTouch: true, isMobile: true });

    test('tap Simpan → Ya → tap lagi saat lambat = 1 POST', async ({ page }) => {
        const errors = watchErrors(page);
        await login(page);
        const posts = await slowNetwork(page);
        const name = `UJI GUARD HP ${Date.now()}`;

        const { press, titikSimpan, titikYa } = await simpanDanKonfirmasi(page, name, { touch: true });
        await page.waitForTimeout(400);
        await press(titikSimpan);
        await page.waitForTimeout(300);
        await press(titikYa);

        // Tunggu semua kiriman (yang dobel juga) tuntas, baru hitung.
        await page.waitForTimeout(LATENCY_MS * 5);
        await page.waitForLoadState('networkidle');
        expect(posts).toHaveLength(1);
        expect(new URL(page.url()).pathname).toBe(STORE_PATH);
        // Toast sukses sudah hilang sendiri; bukti tersimpan = baris di tabel daftar.
        await expect(page.locator('table')).toContainText(name);
        expect(errors).toEqual([]);
    });
});
