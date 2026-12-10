import test from 'node:test';
import assert from 'node:assert/strict';
import {
    attemptPlan,
    compressedName,
    fitWithin,
    formatSize,
    isCompressible,
    PROFILES,
    TARGET_BYTES,
} from '../resources/js/image-compress.js';

const MB = 1024 * 1024;
const file = (name, type, size) => ({ name, type, size });

test('hanya foto raster di atas 1 MB yang dikompres', () => {
    assert.equal(isCompressible(file('a.jpg', 'image/jpeg', 8 * MB)), true);
    assert.equal(isCompressible(file('a.png', 'image/png', 2 * MB)), true);
    assert.equal(isCompressible(file('a.webp', 'image/webp', 3 * MB)), true);
    // Foto yang sudah ≤ 1 MB dibiarkan — tidak ada kompres ulang.
    assert.equal(isCompressible(file('a.jpg', 'image/jpeg', TARGET_BYTES)), false);
    // PDF, GIF (animasi), SVG tidak boleh disentuh.
    assert.equal(isCompressible(file('a.pdf', 'application/pdf', 4 * MB)), false);
    assert.equal(isCompressible(file('a.gif', 'image/gif', 4 * MB)), false);
    assert.equal(isCompressible(file('a.svg', 'image/svg+xml', 4 * MB)), false);
    assert.equal(isCompressible(null), false);
});

test('HEIC tanpa MIME dikenali dari ekstensi', () => {
    assert.equal(isCompressible(file('IMG_0001.HEIC', '', 4 * MB)), true);
    assert.equal(isCompressible(file('catatan.txt', '', 4 * MB)), false);
});

test('fitWithin memperkecil sisi terpanjang dan tidak pernah memperbesar', () => {
    assert.deepEqual(fitWithin(4000, 3000, 2048), { width: 2048, height: 1536 });
    assert.deepEqual(fitWithin(3000, 4000, 2048), { width: 1536, height: 2048 });
    assert.deepEqual(fitWithin(1200, 800, 2048), { width: 1200, height: 800 });
});

test('rencana percobaan profil teks berhenti di lantai keterbacaan 1600 px / q 0,75', () => {
    assert.deepEqual(attemptPlan(PROFILES.teks), [
        { side: 2048, quality: 0.85 },
        { side: 2048, quality: 0.8 },
        { side: 2048, quality: 0.75 },
        { side: 1600, quality: 0.85 },
        { side: 1600, quality: 0.8 },
        { side: 1600, quality: 0.75 },
    ]);
    const umum = attemptPlan(PROFILES.umum);
    assert.deepEqual(umum.at(0), { side: 1600, quality: 0.8 });
    assert.deepEqual(umum.at(-1), { side: 1280, quality: 0.65 });
});

test('nama file hasil selalu .jpg', () => {
    assert.equal(compressedName('IMG_2024.PNG'), 'IMG_2024.jpg');
    assert.equal(compressedName('foto.opm.heic'), 'foto.opm.jpg');
    assert.equal(compressedName(''), 'foto.jpg');
});

test('ukuran ditulis gaya Indonesia', () => {
    assert.equal(formatSize(8.1 * MB), '8,1 MB');
    assert.equal(formatSize(620 * 1024), '620 KB');
    assert.equal(formatSize(10), '1 KB');
});
