import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import vm from 'node:vm';

// File-nya script klasik (disisipkan inline di roles/matrix.blade.php), bukan
// modul ES — dimuat lewat vm supaya teruji persis teks yang dikirim ke browser.
const source = readFileSync(new URL('../resources/js/role-matrix-dependencies.js', import.meta.url), 'utf8');
const sandbox = {};
sandbox.globalThis = sandbox;
vm.runInNewContext(source, sandbox);
const resolve = sandbox.resolveRoleMatrixDependencies;
const release = sandbox.releaseRoleMatrixHeldUnder;

function item(featureId, parentFeatureId, { isView = false, checked = false, held = false, independent = false } = {}) {
    return { featureId, parentFeatureId, isView, checked, held, independent, disabled: false };
}

// Pohon: customers(1) → customers.detail(2) → customers.detail.timeline(3)
function pohonPelanggan({ customersView = false, detailView = false, timelineUpdate = true } = {}) {
    return [
        item('1', '', { isView: true, checked: customersView, held: customersView }),
        item('2', '1', { isView: true, checked: detailView, held: detailView }),
        item('3', '2', { checked: timelineUpdate, held: timelineUpdate }),
    ];
}

test('izin yang sudah dipegang TIDAK di-uncheck saat halaman dibuka walau Lihat induk kosong', () => {
    const items = resolve(pohonPelanggan());

    assert.equal(items[2].checked, true, 'customers.detail.timeline.update harus tetap tercentang');
    assert.equal(items[2].disabled, false, 'harus tetap terkirim (checkbox disabled tidak ikut submit)');
    assert.equal(items[2].orphan, true, 'diberi tanda peringatan');
});

test('izin yang BELUM dipegang tetap terkunci sampai Lihat induk dicentang (perilaku lama)', () => {
    const items = resolve(pohonPelanggan({ timelineUpdate: false }));

    assert.equal(items[2].checked, false);
    assert.equal(items[2].disabled, true);
    assert.equal(items[2].orphan, false);
});

test('Lihat induk lengkap ⇒ anak normal tanpa tanda peringatan', () => {
    const items = resolve(pohonPelanggan({ customersView: true, detailView: true }));

    assert.equal(items[2].checked, true);
    assert.equal(items[2].disabled, false);
    assert.equal(items[2].orphan, false);
});

test('admin meng-uncheck Lihat induk ⇒ turunan yang dipegang ikut di-uncheck berantai', () => {
    const items = pohonPelanggan({ customersView: true, detailView: true });
    resolve(items);

    items[0].checked = false; // admin uncheck customers.view
    release(items, '1');
    resolve(items);

    assert.equal(items[1].checked, false, 'customers.detail.view ikut lepas');
    assert.equal(items[2].checked, false, 'customers.detail.timeline.update ikut lepas');
    assert.equal(items[2].disabled, true);
});

test('melepas Lihat fitur lain tidak menyentuh izin di cabang pohon berbeda', () => {
    const items = [
        ...pohonPelanggan(),
        item('10', '', { isView: true, checked: true, held: true }),
        item('11', '10', { checked: true, held: true }),
    ];

    items[3].checked = false;
    release(items, '10');
    resolve(items);

    assert.equal(items[2].checked, true, 'izin cabang pelanggan tetap dipegang');
    assert.equal(items[4].checked, false);
});

test('Hapus Semua (release null) melepas semua perlindungan', () => {
    const items = pohonPelanggan();
    items.forEach((i) => { i.checked = false; });
    release(items, null);
    resolve(items);

    assert.ok(items.every((i) => i.held === false));
    assert.equal(items[2].disabled, true);
});

test('channel QR independen tidak pernah dikunci rantai induk', () => {
    const items = resolve([
        item('20', '', { isView: true, checked: false }),
        item('21', '20', { independent: true, checked: false }),
    ]);

    assert.equal(items[1].disabled, false);
    assert.equal(items[1].orphan, false);
});
