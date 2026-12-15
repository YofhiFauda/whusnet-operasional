import test from 'node:test';
import assert from 'node:assert/strict';
import { filterOptions, groupOptions, normalize } from '../resources/js/select-search.js';

const options = [
    { value: '1', label: 'Net138 · 35 Mbps · Rp 138.000/bln', group: 'Home Broadband' },
    { value: '2', label: 'Net198 · 200 Mbps · Rp 198.000/bln', group: 'Home Broadband' },
    { value: '3', label: 'NetSo100 · 100 Mbps · Rp 700.000/bln', group: 'Bisnis Broadband' },
    { value: '4', label: 'Dedicated1G · 1 Gbps · Rp 23.000.000/bln', group: 'Bisnis Dedicated' },
];

const values = (list) => list.map((option) => option.value);

test('ketikan kosong menampilkan semua opsi (mode dropdown biasa)', () => {
    assert.deepEqual(values(filterOptions(options, '')), ['1', '2', '3', '4']);
    assert.deepEqual(values(filterOptions(options, '   ')), ['1', '2', '3', '4']);
});

test('cari kode paket tanpa peduli huruf besar', () => {
    assert.deepEqual(values(filterOptions(options, 'net1')), ['1', '2']);
    assert.deepEqual(values(filterOptions(options, 'NET13')), ['1']);
    assert.deepEqual(values(filterOptions(options, 'DEDICATED')), ['4']);
});

test('cari kecepatan', () => {
    assert.deepEqual(values(filterOptions(options, '100 mbps')), ['3']);
    assert.deepEqual(values(filterOptions(options, 'gbps')), ['4']);
});

test('harga cocok dengan atau tanpa titik ribuan', () => {
    assert.deepEqual(values(filterOptions(options, '138000')), ['1']);
    assert.deepEqual(values(filterOptions(options, '138.000')), ['1']);
    assert.deepEqual(values(filterOptions(options, '23000000')), ['4']);
});

test('semua kata wajib cocok, termasuk nama kelompok', () => {
    assert.deepEqual(values(filterOptions(options, 'bisnis 100')), ['3']);
    assert.deepEqual(values(filterOptions(options, 'home 700')), []);
});

test('normalisasi tidak merusak angka desimal kecepatan', () => {
    assert.equal(normalize('1,5 Gbps · Rp 1.350.000'), '1,5 gbps · rp 1350000');
});

test('opsi dikelompokkan berurutan per grup', () => {
    const groups = groupOptions(filterOptions(options, 'mbps'));

    assert.deepEqual(groups.map((group) => group.group), ['Home Broadband', 'Bisnis Broadband']);
    assert.deepEqual(values(groups[0].options), ['1', '2']);
});
