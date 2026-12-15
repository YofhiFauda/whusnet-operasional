import { test, expect } from '@playwright/test';
import { loginAs, watchPageHealth } from '../helpers/gudang-helpers.mjs';

/**
 * Uji nyata ADHOC-382 (regresi ganti istilah ADHOC-377) di aplikasi yang
 * jalan + DB dev, lewat UI, tanpa menyentuh DB.
 *
 * Gejala bug: pemanggil `<x-ui.pop-filter :selected-region=…>` padahal prop
 * komponen `selectedCabang` → Region terpilih tidak sampai ke Alpine, chip
 * hilang, hidden `pop_id[]` tidak dirender, sehingga filter LAIN yang
 * di-submit sesudahnya diam-diam membuang filter Region.
 *
 * Env: E2E_OWNER_EMAIL/PASSWORD, E2E_REGION_ID + E2E_REGION_NAME (Region yang
 * punya pelanggan), E2E_PACKAGE_ID (paket yang dipakai Region itu DAN Region
 * lain — supaya filter Region yang hilang terlihat di angka total).
 */
test.use({
  ignoreHTTPSErrors: true,
  // Kalau browser bawaan Playwright belum diunduh, pakai Chrome sistem.
  launchOptions: process.env.E2E_CHROME_PATH ? { executablePath: process.env.E2E_CHROME_PATH } : {},
  video: 'off',
});

const regionId = process.env.E2E_REGION_ID || '2';
const regionName = process.env.E2E_REGION_NAME || 'Caruban';
const packageId = process.env.E2E_PACKAGE_ID || '2';

async function totalPelanggan(page) {
  const text = await page.locator('body').innerText();
  const match = text.match(/dari\s+([\d.]+)\s+pelanggan/);
  if (!match) {
    return text.includes('Tidak ada data') ? 0 : NaN;
  }
  return Number(match[1].replace(/\./g, ''));
}

// Prompt "Aktifkan Notifikasi Perangkat" (webpush-banner) muncul tertunda di akun
// baru dan menutupi halaman — anggap sudah pernah ditutup.
test.beforeEach(async ({ page }) => {
  await page.addInitScript(() => {
    const asli = Storage.prototype.getItem;
    Storage.prototype.getItem = function (key) {
      return String(key).startsWith('webpush_banner_dismissed_') ? '1' : asli.call(this, key);
    };
  });
});

test('Data Pelanggan: Region terpilih tetap terbawa saat filter Paket diganti', async ({ page }) => {
  const health = watchPageHealth(page);
  await loginAs(page, 'OWNER');

  // Angka pembanding dari server: Region+Paket vs Paket saja.
  await page.goto(`/customers?pop_id[]=${regionId}&package_id=${packageId}`, { waitUntil: 'networkidle' });
  const totalRegionDanPaket = await totalPelanggan(page);
  await page.goto(`/customers?package_id=${packageId}`, { waitUntil: 'networkidle' });
  const totalPaketSaja = await totalPelanggan(page);
  expect(totalRegionDanPaket).toBeGreaterThan(0);
  expect(totalPaketSaja).toBeGreaterThan(totalRegionDanPaket);

  // Alur user: buka list dengan filter Region…
  await page.goto(`/customers?pop_id[]=${regionId}`, { waitUntil: 'networkidle' });

  // …chip Region tampil di dropdown filter…
  const trigger = page.getByRole('button', { name: 'Filter Region atau POP' });
  await expect.soft(trigger).toContainText('1 Region dipilih');
  await trigger.click();
  // Panel diteleport ke <body>: chip terpilih = <li> bercentang berisi nama Region.
  await expect.soft(page.locator('li:has(input[type="checkbox"][checked]) span', { hasText: regionName }).first()).toBeVisible();
  await page.locator('h1').first().click();

  // …hidden pop_id[] ikut di form filter…
  await expect.soft(page.locator(`#filterForm input[type="hidden"][name="pop_id[]"][value="${regionId}"]`)).toHaveCount(1);

  // …lalu ganti filter Paket (select onchange = submit form).
  await Promise.all([
    page.waitForURL((url) => url.searchParams.get('package_id') === packageId),
    page.selectOption('#package_id', packageId),
  ]);
  await page.waitForLoadState('networkidle');

  const url = new URL(page.url());
  expect(url.searchParams.getAll('pop_id[]')).toEqual([regionId]);
  expect(await totalPelanggan(page)).toBe(totalRegionDanPaket);

  expect(health.pageErrors).toEqual([]);
  expect(health.serverErrors).toEqual([]);
});

test('Worksheet Kolektor: Region terpilih tetap terbawa saat cari pelanggan belum ber-kolektor', async ({ page }) => {
  const health = watchPageHealth(page);
  await loginAs(page, 'OWNER');

  await page.goto(`/collector-worksheet?pop_id[]=${regionId}`, { waitUntil: 'networkidle' });

  const form = page.locator('#unassignedFilterForm');
  await expect.soft(form.getByRole('button', { name: 'Filter Region atau POP' })).toContainText('1 Region dipilih');
  await expect.soft(form.locator(`input[type="hidden"][name="pop_id[]"][value="${regionId}"]`)).toHaveCount(1);

  await form.locator('input[name="search"]').fill('a');
  await Promise.all([
    page.waitForURL((url) => url.searchParams.get('search') === 'a'),
    form.locator('input[name="search"]').press('Enter'),
  ]);
  await page.waitForLoadState('networkidle');

  const url = new URL(page.url());
  expect(url.searchParams.getAll('pop_id[]')).toEqual([regionId]);
  await expect(page.locator('#unassignedFilterForm').getByRole('button', { name: 'Filter Region atau POP' })).toContainText('1 Region dipilih');

  expect(health.pageErrors).toEqual([]);
  expect(health.serverErrors).toEqual([]);
});
