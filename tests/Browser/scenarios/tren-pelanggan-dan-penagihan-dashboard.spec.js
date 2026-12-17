import { test, expect } from '@playwright/test';
import { loginAs, watchPageHealth } from '../helpers/gudang-helpers.mjs';

/**
 * Uji nyata (app jalan + DB dev, tanpa menyentuh DB): panel tren Rapor Region
 * dipecah jadi "Tren Pelanggan" & "Tren Penagihan" (keluhan user 2026-12-17:
 * panel lama terbaca tren pelanggan padahal separuhnya tagihan, dan persennya
 * tidak jelas hitungannya).
 *
 * Feature test cuma membuktikan HTML-nya ada. Yang dibuktikan di sini: JS
 * chart (inline di dashboard.blade.php) benar-benar memasang Chart.js di tiap
 * canvas — satu error JS di blok itu mematikan SEMUA chart tanpa pesan.
 *
 * Env: E2E_OWNER_EMAIL/PASSWORD.
 */
test.use({
  ignoreHTTPSErrors: true,
  launchOptions: process.env.E2E_CHROME_PATH ? { executablePath: process.env.E2E_CHROME_PATH } : {},
  video: 'off',
});

test.beforeEach(async ({ page }) => {
  await page.addInitScript(() => {
    try { localStorage.setItem('webpush-banner-dismissed', '1'); } catch (e) { /* abaikan */ }
  });
});

test('panel tren pelanggan & penagihan terpisah, chart terpasang, angka mentah tampil', async ({ page }) => {
  const health = watchPageHealth(page);
  await loginAs(page, 'OWNER');
  await page.goto('/', { waitUntil: 'networkidle' });

  await expect(page.getByText('Tren Pelanggan 6 Bulan per Region')).toBeVisible();
  await expect(page.getByText('Tren Penagihan 6 Bulan per Region')).toBeVisible();
  await expect(page.getByText('Tren 6 Bulan per Region', { exact: true })).toHaveCount(0);

  // Tiap canvas tren wajib punya instance Chart.js.
  const canvases = await page.evaluate(() => Array.from(document.querySelectorAll('canvas[data-branch-trend]')).map((c) => ({
    metric: c.dataset.metric,
    mounted: !!c._chartInstance,
  })));
  const growth = canvases.filter((c) => c.metric === 'growth_rate');
  expect(growth.length, 'DB dev punya region dengan pelanggan → minimal satu chart tumbuh').toBeGreaterThan(0);
  expect(canvases.filter((c) => !c.mounted), 'semua canvas tren terpasang Chart.js').toEqual([]);

  // Tooltip memuat angka mentah, bukan cuma persen.
  const tooltip = await page.evaluate(() => {
    const canvas = document.querySelector('canvas[data-metric="churn_rate"]');
    const chart = canvas._chartInstance;
    const ctx = { dataset: chart.data.datasets[0], datasetIndex: 0, dataIndex: 5, raw: chart.data.datasets[0].data[5] };
    return chart.options.plugins.tooltip.callbacks.label(ctx);
  });
  expect(tooltip).toMatch(/putus dari [\d.]+\)$/);

  // Kartu: persen + "(X dari Y)".
  await expect(page.locator('text=/\\([\\d.]+ dari [\\d.]+\\)/').first()).toBeVisible();

  // Tabel "Lihat angka" panel pelanggan.
  await page.getByText('Lihat angka & cara hitung').first().click();
  await expect(page.getByRole('cell', { name: 'Awal bulan' }).first()).toBeVisible();
  await expect(page.getByRole('cell', { name: 'Akhir bulan' }).first()).toBeVisible();

  expect(health.pageErrors).toEqual([]);
  expect(health.serverErrors).toEqual([]);
});
