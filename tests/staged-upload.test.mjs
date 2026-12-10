// Logika murni upload latar foto (Lapis 2). Jalankan: node --test tests/staged-upload.test.mjs
import test from 'node:test';
import assert from 'node:assert/strict';
import { MAX_AGE_MS, SUBMITTED_GRACE_MS, diffFields, draftDecision, isDraftable, recordKey, restoreDecision, stagedFieldName } from '../resources/js/staged-upload.js';

test('nama field token mengikuti nama input, termasuk bersarang', () => {
    assert.equal(stagedFieldName('opm_photo'), '_staged[opm_photo]');
    assert.equal(stagedFieldName('cable_crossings[0][foto]'), '_staged[cable_crossings][0][foto]');
});

test('kunci simpanan memuat user, halaman, form, field', () => {
    assert.equal(recordKey('7', '/tasks/5/maintenance-report', 'maintenance-form', 'opm_photo'), '7|/tasks/5/maintenance-report|maintenance-form|opm_photo');
});

const now = 1_000_000_000_000;
const ctx = { user: '7', page: '/laporan', hasErrors: false, now };
const rec = (over = {}) => ({ user: '7', page: '/laporan', createdAt: now - 1000, submittedAt: null, ...over });

test('foto belum dikirim bersama form dipulihkan di halaman yang sama', () => {
    assert.equal(restoreDecision(rec(), ctx), 'restore');
    assert.equal(restoreDecision(rec({ page: '/lain' }), ctx), 'skip');
});

test('form sudah dikirim: gagal validasi → pulihkan, berhasil → buang', () => {
    const sent = rec({ submittedAt: now - 500 });
    assert.equal(restoreDecision(sent, { ...ctx, hasErrors: true }), 'restore');
    assert.equal(restoreDecision(sent, ctx), 'delete');
});

test('sudah dikirim, dibuka di halaman lain: dibiarkan sebentar lalu dibuang', () => {
    assert.equal(restoreDecision(rec({ page: '/lain', submittedAt: now - 1000 }), ctx), 'skip');
    assert.equal(restoreDecision(rec({ page: '/lain', submittedAt: now - SUBMITTED_GRACE_MS - 1 }), ctx), 'delete');
});

test('milik user lain tidak pernah dipulihkan; kedaluwarsa dibuang', () => {
    assert.equal(restoreDecision(rec({ user: '8' }), ctx), 'skip');
    assert.equal(restoreDecision(rec({ createdAt: now - MAX_AGE_MS - 1 }), ctx), 'delete');
});

// ---- Lapis 3: draft teks

test('draft hanya menyimpan kolom yang diubah teknisi', () => {
    const initial = { 'v:kendala_teknis': '', 'v:odp_port': '3', 'c:work_tools_ids[]:1': '0' };
    const current = { 'v:kendala_teknis': 'Konektor kotor', 'v:odp_port': '3', 'c:work_tools_ids[]:1': '1' };
    assert.deepEqual(diffFields(initial, current), { 'v:kendala_teknis': 'Konektor kotor', 'c:work_tools_ids[]:1': '1' });
    assert.deepEqual(diffFields(current, current), {});
});

test('kata sandi, token form, file & hidden tidak pernah disimpan di HP', () => {
    assert.equal(isDraftable('kendala_teknis', 'textarea'), true);
    assert.equal(isDraftable('device_type', 'select-one'), true);
    assert.equal(isDraftable('pppoe_password', 'text'), false);
    assert.equal(isDraftable('wifi_password', 'text'), false);
    assert.equal(isDraftable('_token', 'hidden'), false);
    assert.equal(isDraftable('_staged[opm_photo]', 'hidden'), false);
    assert.equal(isDraftable('opm_photo', 'file'), false);
    assert.equal(isDraftable('selected_inventory_serial_id', 'hidden'), false);
});

test('halaman dengan error validasi: draft tidak dipasang di atas old(), tapi disimpan', () => {
    const errOld = { ...ctx, hasErrors: true, hasOldInput: true };
    assert.equal(draftDecision(rec(), errOld), 'keep');
    assert.equal(draftDecision(rec({ submittedAt: now - 500 }), errOld), 'keep');
    assert.equal(draftDecision(rec(), ctx), 'restore');
    assert.equal(draftDecision(rec({ submittedAt: now - 500 }), ctx), 'delete');
});

test('simpan gagal tanpa old() (catch controller "Terjadi kesalahan"): draft dipasang, bukan cuma disimpan', () => {
    const errNoOld = { ...ctx, hasErrors: true, hasOldInput: false };
    assert.equal(draftDecision(rec({ submittedAt: now - 500 }), errNoOld), 'restore');
    assert.equal(draftDecision(rec(), errNoOld), 'restore');
});
