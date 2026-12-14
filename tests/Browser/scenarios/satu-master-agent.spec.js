import { test, expect } from '@playwright/test';
import { loginAs, watchPageHealth } from '../helpers/gudang-helpers.mjs';

/**
 * Uji nyata ADHOC-378 Satu Master Agent (rancangan-satu-master-agent.md) di
 * aplikasi yang jalan + DB dev: semua langkah lewat UI, tanpa sentuh DB.
 *
 * Alur: Owner buat Kolektor → buat Agent (form Users tanpa dropdown referral)
 * → pilih Agent di Edit pelanggan asli → Detail + Riwayat Perubahan →
 * Daftar Agent (hitungan referral) → form Daftar menawarkan agent → rute tulis
 * lama hilang → kembalikan referral pelanggan seperti semula.
 *
 * Env: E2E_OWNER_EMAIL/PASSWORD, E2E_CUSTOMER_ID (pelanggan asli), E2E_POP_ID
 * (Region pelanggan itu), E2E_SHOT_DIR (folder screenshot).
 */
test.use({ ignoreHTTPSErrors: true });
test.describe.configure({ mode: 'serial' });

const stamp = Date.now().toString().slice(-6);
const kolektorName = `Kolektor Uji E2E ${stamp}`;
const agentName = `Agent Uji E2E ${stamp}`;
const customerId = process.env.E2E_CUSTOMER_ID || '1';
const popId = process.env.E2E_POP_ID || '2';
const shotDir = process.env.E2E_SHOT_DIR || 'docs/audits/reports';
const password = 'UjiE2e#2026x';

async function shot(page, name) {
  await page.screenshot({ path: `${shotDir}/${name}.png`, fullPage: true });
}

async function createUser(page, { name, email, roleLabel, collector }) {
  await page.goto('/users/create', { waitUntil: 'networkidle' });
  await page.fill('#name', name);
  await page.fill('#email', email);
  await page.fill('#phone', `0899${stamp}`);
  await page.selectOption('#role_id', { label: roleLabel });
  await page.selectOption('#scope_type', 'selected_pop');
  await page.locator(`input[name="pop_ids[]"][value="${popId}"]`).check({ force: true });
  if (collector) {
    await expect(page.locator('#agent_fields_container')).toBeVisible();
    // Inti ADHOC-378: tautan master referral sudah tidak ada di form Users.
    await expect(page.locator('[name="referral_agent_id"]')).toHaveCount(0);
    await page.selectOption('#parent_collector_id', { label: collector });
  }
  await page.fill('#password', password);
  await page.fill('#password_confirmation', password);
  await shot(page, `${roleLabel.toLowerCase()}-01-form`);
  // Simpan user = Review Access → modal ringkasan akses → Konfirmasi & Simpan.
  await page.click('#btnReviewAccess');
  await page.getByRole('button', { name: /Konfirmasi & Simpan/ }).click();
  await page.waitForURL((url) => !url.pathname.endsWith('/create'), { timeout: 20000 });
  await page.waitForLoadState('networkidle');
  await expect(page.locator('body')).not.toContainText('wajib');
  await shot(page, `${roleLabel.toLowerCase()}-02-tersimpan`);
}

async function setReferralAgent(page, optionLabel) {
  page.on('dialog', (dialog) => dialog.accept());
  await page.goto(`/customers/${customerId}/edit`, { waitUntil: 'networkidle' });
  await page.click('#step-nav-6');
  const select = page.locator('select[name="referral_agent_user_id"]');
  await expect(select).toBeVisible();
  if (optionLabel === null) {
    await select.selectOption('');
  } else {
    await select.selectOption({ label: optionLabel });
  }
  await shot(page, `edit-06-agent-${optionLabel === null ? 'kosong' : 'dipilih'}`);
  await page.click('#step-nav-7');
  await page.click('#btn-submit');
  await page.getByRole('button', { name: 'Ya, Ubah' }).click();
  await page.waitForURL((url) => !url.pathname.endsWith('/edit'), { timeout: 20000 });
  await page.waitForLoadState('networkidle');
}

test('ADHOC-378 alur nyata satu master agent', async ({ page }) => {
  test.setTimeout(180000);
  const health = watchPageHealth(page);
  await loginAs(page, 'OWNER');

  // 1–2. Owner membuat Kolektor lalu Agent lewat menu Users.
  await createUser(page, { name: kolektorName, email: `kolektor.e2e${stamp}@whusnet.test`, roleLabel: 'Kolektor' });
  await createUser(page, { name: agentName, email: `agent.e2e${stamp}@whusnet.test`, roleLabel: 'Agent', collector: kolektorName });

  // 3. Edit pelanggan asli → pilih agent baru di field Agent (langkah 6).
  const optionLabel = `${agentName} — Kolektor: ${kolektorName}`;
  await setReferralAgent(page, optionLabel);
  await expect(page).toHaveURL(new RegExp(`/customers/${customerId}$`));

  // 4. Detail: kartu Agent (tab Identitas, dirender saat tab dibuka) + Riwayat.
  await page.locator('#tab-btn-identitas').click();
  await expect(page.locator('#tab-content-identitas')).toContainText(agentName);
  await shot(page, 'detail-01-agent');
  await page.locator('#tab-btn-riwayat-perubahan').click();
  const history = page.locator('#tab-content-riwayat-perubahan');
  await expect(history).toContainText(agentName);
  await expect(history).toContainText('Agent (Referral)');
  await expect(history).not.toContainText('Referral Agent User Id');
  await shot(page, 'detail-02-riwayat');

  // 5. Daftar Agent: agent tampil dengan kolektor induk & 1 pelanggan referral.
  await page.goto(`/business-development/agents?search=${encodeURIComponent(agentName)}`, { waitUntil: 'networkidle' });
  const row = page.locator('tr', { hasText: agentName });
  await expect(row).toContainText(kolektorName);
  await expect(row.locator('[data-referral-count]')).toHaveAttribute('data-referral-count', '1');
  await expect(page.locator('body')).not.toContainText('Tambah Agent');
  await shot(page, 'daftar-agent');

  // 6. Form Daftar Pelanggan menawarkan agent yang sama.
  await page.goto('/customers/create', { waitUntil: 'networkidle' });
  await expect(page.locator('select[name="referral_agent_user_id"] option', { hasText: agentName })).toHaveCount(1);

  // 7. Rute tulis Master Agent lama sudah hilang.
  const oldCreate = await page.goto('/business-development/agents/create');
  expect(oldCreate.status()).toBe(404);

  // 8. Kembalikan pelanggan asli seperti semula (tanpa agent).
  await setReferralAgent(page, null);
  await page.locator('#tab-btn-identitas').click();
  await expect(page.locator('#tab-content-identitas')).not.toContainText(agentName);

  expect(health.serverErrors, 'tidak boleh ada respons 5xx').toEqual([]);
  expect(health.pageErrors, 'tidak boleh ada JS error').toEqual([]);
});
