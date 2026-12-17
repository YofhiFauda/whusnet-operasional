import assert from 'node:assert/strict';
import test from 'node:test';

import { globalSearch, matchMenu, MIN_LENGTH } from '../resources/js/global-search.js';

const links = [
    { label: 'Daftar Pelanggan', url: '/customers' },
    { label: 'Tagihan Belum Lunas', url: '/invoices/belum-lunas' },
    { label: 'Tagihan', url: '/invoices' },
    { label: 'Pelanggan Putus', url: '/customers/terminated' },
    { label: 'Daftar Pelanggan', url: '/customers' },
];

test('menu cocok per kata, urutan bebas, huruf besar-kecil diabaikan', () => {
    assert.deepEqual(matchMenu(links, 'lunas TAGIHAN').map((l) => l.url), ['/invoices/belum-lunas']);
});

test('menu duplikat (URL sama) cuma tampil sekali', () => {
    assert.deepEqual(matchMenu(links, 'pelanggan').map((l) => l.url), ['/customers', '/customers/terminated']);
});

test('menu dibatasi jumlahnya', () => {
    assert.equal(matchMenu(links, 'a', 2).length, 2);
});

test('ketikan kosong tidak mencocokkan menu apa pun', () => {
    assert.deepEqual(matchMenu(links, '   '), []);
});

test('ketikan di bawah batas minimum tidak memicu request', async () => {
    const calls = [];
    globalThis.fetch = async (...args) => {
        calls.push(args);
        return { ok: true, status: 200, text: async () => '' };
    };
    globalThis.document = { getElementById: () => null };

    const component = globalSearch({ url: '/search/global' });
    component.query = 'a'.repeat(MIN_LENGTH - 1);
    component.onInput();
    await new Promise((resolve) => setTimeout(resolve, 400));

    assert.equal(calls.length, 0);
    assert.equal(component.open, false);
});

test('request lama dibatalkan saat ketikan baru dikirim, hanya hasil terakhir yang tampil', async () => {
    const signals = [];
    globalThis.fetch = (url, options) => {
        signals.push(options.signal);
        return new Promise((resolve, reject) => {
            options.signal.addEventListener('abort', () => reject(Object.assign(new Error('aborted'), { name: 'AbortError' })));
            setTimeout(() => resolve({ ok: true, status: 200, text: async () => `hasil:${url}` }), 50);
        });
    };

    const component = globalSearch({ url: '/search/global' });
    const pertama = component.fetchResults('budi');
    const kedua = component.fetchResults('budi santoso');
    await Promise.all([pertama, kedua]);

    assert.equal(signals[0].aborted, true);
    assert.equal(component.html, 'hasil:/search/global?q=budi%20santoso');
    assert.equal(component.loading, false);
});

test('throttle 429 menampilkan pesan, bukan halaman error', async () => {
    globalThis.fetch = async () => ({ ok: false, status: 429, text: async () => '' });

    const component = globalSearch({ url: '/search/global' });
    await component.fetchResults('budi');

    assert.equal(component.html, '');
    assert.match(component.message, /Terlalu banyak pencarian/);
});
