import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { after, before, test } from 'node:test';
import { chromium } from 'playwright';

// Laporan user 2026-12-01 (I1X13ARQ000001, TAG-20261201-001461): bayar
// 22.262.903,23 ditolak 422 "amount tidak lebih dari 99999999.99". Masking
// [data-rupiah] di layouts/app.blade.php membaca SEMUA titik sebagai ribuan,
// jadi desimal dari tombol "." numpad / tempelan bentuk mesin / nominal float
// berekor (potong saldo) membengkak ratusan s.d. miliaran kali lipat.
//
// Script masking-nya inline di layout (bukan resources/js), jadi diuji persis
// teks yang dikirim ke browser: blok <script> itu diambil dari Blade lalu
// dijalankan di Chromium sungguhan — event keyboard/paste asli, bukan tiruan.
const layout = readFileSync(new URL('../resources/views/layouts/app.blade.php', import.meta.url), 'utf8');
const awal = layout.indexOf('<script>', layout.indexOf('Masking nominal rupiah') - 200);
const akhir = layout.indexOf('</script>', awal);
const scriptMasking = layout.slice(awal + '<script>'.length, akhir);
assert.ok(scriptMasking.includes('window.Rupiah = {'), 'blok script masking tidak ketemu di layout');

let browser;
let page;

before(async () => {
    browser = await chromium.launch();
    page = await browser.newPage();
    await page.setContent(`<!doctype html><html><body>
        <input type="text" inputmode="decimal" data-rupiah id="nominal">
        <script>window.onPageReady = (fn) => fn();</script>
        <script>${scriptMasking}</script>
    </body></html>`);
});

after(async () => {
    await browser?.close();
});

async function kosongkan() {
    await page.fill('#nominal', '');
    await page.focus('#nominal');
}

const nilai = () => page.inputValue('#nominal');
const polos = () => page.evaluate(() => window.Rupiah.polos(document.getElementById('nominal').value));

test('mengetik angka biasa tetap diberi titik ribuan (perilaku lama)', async () => {
    await kosongkan();
    await page.keyboard.type('150000');
    assert.equal(await nilai(), '150.000');
    assert.equal(await polos(), '150000');
});

test('titik dari keyboard utama TETAP dibaca ribuan — "150.000" bukan Rp 150', async () => {
    await kosongkan();
    await page.keyboard.type('150.000');
    assert.equal(await polos(), '150000');
});

test('tombol "." numpad = koma desimal', async () => {
    await kosongkan();
    await page.keyboard.type('22262903');
    await page.keyboard.press('NumpadDecimal');
    await page.keyboard.type('23');
    assert.equal(await nilai(), '22.262.903,23');
    assert.equal(await polos(), '22262903.23');
});

test('menempel bentuk mesin "22262903.23" dibaca desimal', async () => {
    await kosongkan();
    await page.evaluate(() => {
        const data = new DataTransfer();
        data.setData('text/plain', '22262903.23');
        document.getElementById('nominal').dispatchEvent(new ClipboardEvent('paste', { clipboardData: data, bubbles: true, cancelable: true }));
    });
    assert.equal(await nilai(), '22.262.903,23');
    assert.equal(await polos(), '22262903.23');
});

test('menempel "150.000" (ribuan) tetap seratus lima puluh ribu', async () => {
    await kosongkan();
    await page.evaluate(() => {
        const data = new DataTransfer();
        data.setData('text/plain', '150.000');
        document.getElementById('nominal').dispatchEvent(new ClipboardEvent('paste', { clipboardData: data, bubbles: true, cancelable: true }));
    });
    assert.equal(await polos(), '150000');
});

test('nominal float berekor (sisa − saldo) dibulatkan 2 desimal, tidak membengkak', async () => {
    const hasil = await page.evaluate(() => [
        window.Rupiah.formatDariServer(String(22262903.23 - 1.49)),
        window.Rupiah.formatDariServer('22262903.23'),
        window.Rupiah.formatDariServer('150000.00'),
        window.Rupiah.formatDariServer('150.000'),
    ]);
    assert.deepEqual(hasil, ['22.262.901,74', '22.262.903,23', '150.000,00', '150.000']);
});
