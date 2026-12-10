import { test, expect } from '@playwright/test';

// Kompresi foto di HP (Lapis 1, docs/plan/kompress/rancangan-kompresi-foto-sisi-perangkat.md).
// Jalan di browser asli: decode <img>, canvas, toBlob JPEG — bukan mock.
// Tidak butuh server Laravel: halaman dirakit lewat setContent.

const MB = 1024 * 1024;

/** Foto "kamera" sintetis: gradien + kotak + noise ringan + tulisan, JPEG q 0,95. */
async function makeCameraJpeg(page, width, height) {
    const b64 = await page.evaluate(async ({ width, height }) => {
        const c = document.createElement('canvas');
        c.width = width;
        c.height = height;
        const ctx = c.getContext('2d');
        const g = ctx.createLinearGradient(0, 0, width, height);
        g.addColorStop(0, '#8aa'); g.addColorStop(1, '#c96');
        ctx.fillStyle = g;
        ctx.fillRect(0, 0, width, height);
        let seed = 7;
        const rnd = () => ((seed = (seed * 16807) % 2147483647) / 2147483647);
        for (let i = 0; i < 400; i++) {
            ctx.fillStyle = `hsl(${rnd() * 360},50%,${30 + rnd() * 40}%)`;
            ctx.fillRect(rnd() * width, rnd() * height, rnd() * 300, rnd() * 300);
        }
        const img = ctx.getImageData(0, 0, width, height);
        for (let i = 0; i < img.data.length; i += 4) {
            const n = (rnd() - 0.5) * 40;
            img.data[i] += n; img.data[i + 1] += n; img.data[i + 2] += n;
        }
        ctx.putImageData(img, 0, 0);
        ctx.fillStyle = '#111';
        ctx.font = '60px Arial';
        ctx.fillText('SN: ZTEGC8A1B2C3  OPM -18.52 dBm', 80, 200);
        const blob = await new Promise((r) => c.toBlob(r, 'image/jpeg', 0.95));
        const buf = new Uint8Array(await blob.arrayBuffer());
        let s = '';
        for (let i = 0; i < buf.length; i += 0x8000) s += String.fromCharCode(...buf.subarray(i, i + 0x8000));
        return btoa(s);
    }, { width, height });

    return Buffer.from(b64, 'base64');
}

/** Sisipkan segmen EXIF Orientation=6 (putar 90°) tepat setelah SOI — seperti foto HP yang disimpan "miring". */
function withExifOrientation6(jpeg) {
    const tiff = Buffer.from([
        0x49, 0x49, 0x2a, 0x00, 0x08, 0x00, 0x00, 0x00, // header II, offset IFD0 = 8
        0x01, 0x00, // 1 entri
        0x12, 0x01, 0x03, 0x00, 0x01, 0x00, 0x00, 0x00, 0x06, 0x00, 0x00, 0x00, // Orientation SHORT = 6
        0x00, 0x00, 0x00, 0x00, // next IFD
    ]);
    const payload = Buffer.concat([Buffer.from('Exif\0\0', 'binary'), tiff]);
    const len = Buffer.alloc(2);
    len.writeUInt16BE(payload.length + 2);

    return Buffer.concat([jpeg.subarray(0, 2), Buffer.from([0xff, 0xe1]), len, payload, jpeg.subarray(2)]);
}

async function mountForm(page, inner) {
    await page.setContent(`
        <html><head><meta name="photo-upload-max-kb" content="5120"></head><body>
        <form id="f" action="https://app.test/simpan" method="POST" enctype="multipart/form-data">
            ${inner}
            <button id="kirim" type="submit">Simpan</button>
        </form></body></html>`);
    await page.addScriptTag({ path: 'resources/js/image-compress.js', type: 'module' });
}

test('foto kamera besar diperkecil jadi JPEG ≤ 1 MB dan konsumen change melihat file kecil tepat sekali', async ({ page }) => {
    await mountForm(page, `<input type="file" id="opm" name="opm_photo" accept="image/*"
        onchange="(window.seen ||= []).push({ size: this.files[0].size, type: this.files[0].type, name: this.files[0].name })">`);
    const big = await makeCameraJpeg(page, 4000, 3000);
    expect(big.length).toBeGreaterThan(1 * MB);

    await page.locator('#opm').setInputFiles({ name: 'IMG_0001.jpg', mimeType: 'image/jpeg', buffer: big });

    const status = page.locator('[data-photo-compress-status]');
    await expect(status).toHaveAttribute('data-tone', 'ok', { timeout: 15000 });
    await expect(status).toContainText('→');

    const seen = await page.evaluate(() => window.seen);
    expect(seen).toHaveLength(1);
    expect(seen[0].type).toBe('image/jpeg');
    expect(seen[0].name).toBe('IMG_0001.jpg');
    expect(seen[0].size).toBeLessThanOrEqual(1 * MB);

    const dims = await page.evaluate(async () => {
        const bmp = await createImageBitmap(document.querySelector('#opm').files[0]);
        return [bmp.width, bmp.height];
    });
    expect(dims).toEqual([2048, 1536]);
});

test('Simpan ditekan selagi foto diperkecil: form menunggu lalu terkirim membawa foto kecil', async ({ page }) => {
    let body = null;
    await page.route('https://app.test/simpan', async (route) => {
        body = route.request().postDataBuffer();
        await route.fulfill({ status: 200, contentType: 'text/html', body: 'ok' });
    });
    await mountForm(page, '<input type="file" id="opm" name="opm_photo" accept="image/*">');
    const big = await makeCameraJpeg(page, 4000, 3000);

    await page.locator('#opm').setInputFiles({ name: 'opm.jpg', mimeType: 'image/jpeg', buffer: big });
    await page.locator('#kirim').click(); // langsung, tanpa menunggu kompresi

    await expect.poll(() => body, { timeout: 15000 }).not.toBeNull();
    expect(body.length).toBeLessThan(1.1 * MB);
    expect(body.toString('latin1')).toContain('filename="opm.jpg"');
});

test('PDF dan input data-no-compress tidak disentuh, change tidak ditahan', async ({ page }) => {
    await mountForm(page, `
        <input type="file" id="bukti" name="proof" accept="image/*,application/pdf" onchange="window.pdfChange = (window.pdfChange || 0) + 1">
        <input type="file" id="kw" name="files[]" accept="image/*" data-no-compress onchange="window.kwSize = this.files[0].size">`);
    const big = await makeCameraJpeg(page, 4000, 3000);

    await page.locator('#bukti').setInputFiles({ name: 'bukti.pdf', mimeType: 'application/pdf', buffer: Buffer.alloc(2 * MB, 1) });
    expect(await page.evaluate(() => window.pdfChange)).toBe(1);
    expect(await page.evaluate(() => document.querySelector('#bukti').files[0].size)).toBe(2 * MB);

    await page.locator('#kw').setInputFiles({ name: 'kwitansi.jpg', mimeType: 'image/jpeg', buffer: big });
    expect(await page.evaluate(() => window.kwSize)).toBe(big.length);
    await expect(page.locator('[data-photo-compress-status]')).toHaveCount(0);
});

test('foto tak terbaca: ≤ batas dikirim apa adanya, > batas ditolak di HP sebelum upload', async ({ page }) => {
    await mountForm(page, `
        <input type="file" id="kecil" name="a" accept="image/*">
        <input type="file" id="besar" name="b" accept="image/*" required>`);

    await page.locator('#kecil').setInputFiles({ name: 'rusak.jpg', mimeType: 'image/jpeg', buffer: Buffer.alloc(2 * MB, 7) });
    const kecilStatus = page.locator('#kecil + [data-photo-compress-status]');
    await expect(kecilStatus).toContainText('dikirim apa adanya', { timeout: 15000 });
    expect(await page.evaluate(() => document.querySelector('#kecil').files[0].size)).toBe(2 * MB);

    await page.locator('#besar').setInputFiles({ name: 'rusak-besar.jpg', mimeType: 'image/jpeg', buffer: Buffer.alloc(6 * MB, 7) });
    const besarStatus = page.locator('#besar + [data-photo-compress-status]');
    await expect(besarStatus).toHaveAttribute('data-tone', 'error', { timeout: 15000 });
    await expect(besarStatus).toContainText('melebihi batas 5 MB');
    expect(await page.evaluate(() => document.querySelector('#besar').files.length)).toBe(0);
});

test('orientasi EXIF HP ikut: foto landscape bertanda Orientation=6 keluar tegak (portrait)', async ({ page }) => {
    await mountForm(page, '<input type="file" id="opm" name="opm_photo" accept="image/*">');
    const rotated = withExifOrientation6(await makeCameraJpeg(page, 4000, 3000));

    await page.locator('#opm').setInputFiles({ name: 'miring.jpg', mimeType: 'image/jpeg', buffer: rotated });
    await expect(page.locator('[data-photo-compress-status]')).toHaveAttribute('data-tone', 'ok', { timeout: 15000 });

    const dims = await page.evaluate(async () => {
        const bmp = await createImageBitmap(document.querySelector('#opm').files[0]);
        return [bmp.width, bmp.height];
    });
    expect(dims).toEqual([1536, 2048]);
});

test('PNG transparan (screenshot) keluar JPEG berlatar putih, bukan hitam', async ({ page }) => {
    await mountForm(page, '<input type="file" id="ss" name="speedtest_photo" accept="image/*">');
    const png = Buffer.from(await page.evaluate(async () => {
        const c = document.createElement('canvas');
        c.width = 2000;
        c.height = 2000;
        const ctx = c.getContext('2d');
        // Tepi 200 px transparan; tengah noise supaya PNG > 1 MB.
        const img = ctx.createImageData(1600, 1600);
        let seed = 3;
        for (let i = 0; i < img.data.length; i++) {
            seed = (seed * 16807) % 2147483647;
            img.data[i] = (i % 4 === 3) ? 255 : seed % 256;
        }
        ctx.putImageData(img, 200, 200);
        const blob = await new Promise((r) => c.toBlob(r, 'image/png'));
        const buf = new Uint8Array(await blob.arrayBuffer());
        let s = '';
        for (let i = 0; i < buf.length; i += 0x8000) s += String.fromCharCode(...buf.subarray(i, i + 0x8000));
        return btoa(s);
    }), 'base64');
    expect(png.length).toBeGreaterThan(1 * MB);

    await page.locator('#ss').setInputFiles({ name: 'speedtest.png', mimeType: 'image/png', buffer: png });
    await expect(page.locator('[data-photo-compress-status]')).toHaveAttribute('data-tone', 'ok', { timeout: 15000 });

    const out = await page.evaluate(async () => {
        const f = document.querySelector('#ss').files[0];
        const bmp = await createImageBitmap(f);
        const c = new OffscreenCanvas(bmp.width, bmp.height);
        const ctx = c.getContext('2d');
        ctx.drawImage(bmp, 0, 0);
        return { type: f.type, name: f.name, corner: Array.from(ctx.getImageData(10, 10, 1, 1).data) };
    });
    expect(out.type).toBe('image/jpeg');
    expect(out.name).toBe('speedtest.jpg');
    expect(out.corner.slice(0, 3).every((v) => v > 240)).toBe(true);
});
