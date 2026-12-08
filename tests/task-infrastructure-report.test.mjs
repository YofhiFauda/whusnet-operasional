import test from 'node:test';
import assert from 'node:assert/strict';
import { infrastructureReport, GPS_WATCHDOG_MS } from '../resources/js/task-infrastructure-report.js';

function withNavigator(geolocation, fn) {
    const original = Object.getOwnPropertyDescriptor(globalThis, 'navigator');
    Object.defineProperty(globalThis, 'navigator', { value: { geolocation }, configurable: true });
    try {
        return fn();
    } finally {
        if (original) Object.defineProperty(globalThis, 'navigator', original);
        else delete globalThis.navigator;
    }
}

// L3 analisa skala 10k: halaman tidak lagi membawa JSON seluruh node/port/
// riwayat DEPLOY Cabang — port, node anak, dan SN terpasang datang dari
// endpoint aset per lokasi (`row.assets`).
const config = {
    rows: [],
    summary: '',
    materialAction: '',
    taskType: 'infr',
    serials: [{ id: 10, label: 'Modul · SN 10' }],
    items: [{ id: 20, label: 'Closure · sisa 2 pcs' }],
    rolls: [{ id: 30, label: 'Feeder · sisa 20 m' }],
};

const odcAssets = {
    direct: [{ id: 11, serial_number: '11', item: 'Modul' }],
    descendant_count: 0,
    breadcrumb: 'ODC Utama',
    ports: [{ id: 40, label: '1', used: false }, { id: 41, label: '2', used: true }],
    children: [{ id: 2, label: 'ODP Anak', type: 'odp', ports: [{ id: 42, label: '1', used: false }, { id: 43, label: '2', used: true }] }],
};

test('O-REQ dimulai tanpa perubahan aset dan INFR meminta tindakan', () => {
    assert.equal(infrastructureReport({ ...config, taskType: 'oreq' }).mode, 'none');
    const report = infrastructureReport(config);
    assert.equal(report.mode, 'actions');
    assert.match(report.validate(), /ringkasan pekerjaan/);
    report.summary = 'Port jaringan diperiksa.';
    assert.match(report.validate(), /Tambahkan tindakan/);
});

test('setiap baris divalidasi dan lokasi membatasi SN/port dari aset lokasi', () => {
    const report = infrastructureReport(config);
    report.summary = 'Perangkat lama diganti dan koneksi normal.';
    const row = report.addAction('replace');
    report.setLocationMode(row, 'legacy');
    assert.match(report.validate(), /pilih titik jaringan/);

    report.applyLocation(row, { id: 1, label: 'ODC Utama', type: 'odc', type_id: 3 });
    row.assets = odcAssets;
    assert.equal(row.network_node_id, '1');
    assert.match(report.validate(), /SN lama/);
    assert.deepEqual(report.serialsAt(row).map((serial) => serial.id), [11]);
    row.old_serial_id = '11';
    row.serial_id = '10';
    // L5: catatan hasil per tindakan opsional.
    assert.equal(report.validate(), '');
    assert.deepEqual(report.portsAt(row, 'port_connect').map((port) => port.id), [40]);
    assert.deepEqual(report.portsAt(row, 'port_release').map((port) => port.id), [41]);

    report.applyLocation(row, { id: 2, label: 'ODP Anak', type: 'odp', type_id: 4 });
    assert.equal(row.serial_id, '');
    assert.equal(row.old_serial_id, '');
});

test('pilihan SN mengikuti tipe node dan kartu OLT hanya menerima modul yang cocok', () => {
    const report = infrastructureReport({
        ...config,
        serials: [
            { id: 10, label: 'Modul cocok', item_node_type_id: 7 },
            { id: 12, label: 'Modul salah', item_node_type_id: 8 },
            { id: 13, label: 'Barang umum', item_node_type_id: null },
        ],
    });
    const row = { location_mode: 'legacy', network_node_id: '3', legacy_type: 'olt_card', legacy_type_id: '7' };
    assert.deepEqual(report.serialsFor(row).map((serial) => serial.id), [10]);
    assert.equal(report.isCard(row), true);
});

const hierarchyConfig = {
    ...config,
    scope: {
        depth: 1,
        breadcrumb: 'C1 → C1-M1',
        path: { pop: { id: 1, label: 'C1' }, mini_pop: { id: 5, label: 'C1-M1' } },
    },
    serials: [
        { id: 60, label: 'Rak · SN 60', location_kind: 'mini_pop' },
        { id: 61, label: 'Kartu · SN 61', location_kind: 'slot' },
        { id: 62, label: 'Chassis · SN 62', location_kind: null, item_node_type_code: 'olt_chassis' },
    ],
};

test('dropdown bertingkat mengunci akar scope dan menolak Belum dipilih', () => {
    const report = infrastructureReport(hierarchyConfig);
    report.summary = 'Pasang rak di Mini POP.';
    const row = report.addAction('install');
    assert.equal(row.location_mode, 'hierarchy');
    assert.equal(row.loc.pop, '1');
    assert.equal(row.loc.mini_pop, '5');
    assert.equal(report.levelLocked(row, 'mini_pop'), true);
    assert.equal(report.levelEnabled(row, 'device'), true);
    assert.equal(report.levelEnabled(row, 'slot'), false);
    row.serial_id = '60';
    assert.match(report.validate(), /OLT\/Switch belum dipilih/);

    row.inherit = false;
    row.loc.device = 'none';
    report.levelChanged(row, 'device');
    assert.equal(row.serial_id, '', 'Ganti lokasi mengosongkan SN pilihan lama.');
    row.serial_id = '60';
    assert.equal(report.validate(), '');
    assert.deepEqual(report.deepestLocation(row), { kind: 'mini_pop', id: '5' });
    assert.deepEqual(report.locationInputs(row), { loc_pop: '1', loc_mini_pop: '5', loc_device: 'none' });
    assert.deepEqual(report.serialsFor(row).map((serial) => serial.id), [60]);
});

test('ganti induk menghapus anak, SN, dan port', () => {
    const report = infrastructureReport(hierarchyConfig);
    const row = report.addAction('install');
    row.inherit = false;
    row.loc.device = '9';
    row.levels.device.options = [{ id: 9, label: 'OLT-A', type: 'olt_chassis' }];
    report.levelChanged(row, 'device');
    row.loc.slot = '3';
    row.serial_id = '61';
    row.old_serial_id = '70';
    row.port_id = '4';
    report.levelChanged(row, 'slot');
    assert.equal(row.serial_id, '');

    row.serial_id = '61';
    row.loc.device = 'none';
    report.levelChanged(row, 'device');
    assert.equal(row.loc.slot, '');
    assert.equal(row.serial_id, '');
    assert.equal(row.old_serial_id, '');
    assert.equal(row.port_id, '');
    assert.equal(report.levelEnabled(row, 'slot'), false);
});

// ADHOC-326: kabel punya identitas sendiri — tindakan kabel tidak memakai
// dropdown lokasi/ujung sambungan; kabel yang dijadwalkan FOP terpilih awal.
test('tindakan kabel memakai kabel tugas, wajib roll saat pasang, tanpa ujung sambungan', () => {
    const report = infrastructureReport({
        ...config,
        scopeCableId: '7',
        cables: [{ id: 7, label: 'DC-8C · ODP-A → ODP-B' }],
    });
    report.summary = 'Tarik kabel ODP A ke ODP B.';
    const row = report.addAction('cable_install');
    assert.equal(row.infrastructure_cable_id, '7');
    assert.equal(row.end_from, undefined);
    assert.match(report.validate(), /pilih roll dan isi meter/);

    row.rolls = [{ roll_id: '30', meters: '250' }];
    assert.equal(report.validate(), '');
    assert.equal(report.locationLabel(row), 'Kabel DC-8C · ODP-A → ODP-B');
    assert.equal(report.assetSummary(row), 'DC-8C · ODP-A → ODP-B · 250 m dari Feeder · sisa 20 m');

    const dismantle = report.addAction('cable_dismantle');
    dismantle.infrastructure_cable_id = '';
    assert.match(report.validate(), /pilih kabel/);
});

test('SN baru mengikuti jenis lokasi akhir dan tipe perangkat', () => {
    const report = infrastructureReport(hierarchyConfig);
    const row = report.addAction('install');
    row.loc.device = '9';
    row.levels.device.options = [{ id: 9, label: 'OLT-A', type: 'olt_chassis' }];
    report.levelChanged(row, 'device');
    row.loc.slot = 'none';
    report.levelChanged(row, 'slot');
    assert.deepEqual(report.serialsFor(row).map((serial) => serial.id), [62]);

    row.loc.slot = '3';
    report.levelChanged(row, 'slot');
    row.loc.port = 'none';
    report.levelChanged(row, 'port');
    assert.deepEqual(report.serialsFor(row).map((serial) => serial.id), [61]);
});

// Keputusan user 2026-11-26 (ADHOC-331): "Semua node" = node mana pun termasuk
// OLT, Slot, PON — sama dengan aturan server, jadi tidak ada pilihan yang
// tampil lalu ditolak saat Kirim.
test('barang Semua node muncul di OLT, Slot, dan PON; barang khusus ODP tidak', () => {
    const report = infrastructureReport({
        ...hierarchyConfig,
        serials: [
            ...hierarchyConfig.serials,
            { id: 70, label: 'Router · SN 70', location_kind: null },
            { id: 71, label: 'Splitter · SN 71', location_kind: 'node', item_node_type_code: 'odp' },
        ],
    });
    const row = report.addAction('install');
    row.loc.device = '9';
    row.levels.device.options = [{ id: 9, label: 'OLT-A', type: 'olt_chassis' }];
    report.levelChanged(row, 'device');
    row.loc.slot = 'none';
    report.levelChanged(row, 'slot');
    assert.deepEqual(report.serialsFor(row).map((serial) => serial.id), [62, 70]);

    row.loc.slot = '3';
    report.levelChanged(row, 'slot');
    row.loc.port = 'none';
    report.levelChanged(row, 'port');
    assert.deepEqual(report.serialsFor(row).map((serial) => serial.id), [61, 70]);
});

test('SN baru dipilih lewat dua dropdown: Kategori lalu Barang di kategori itu', () => {
    const report = infrastructureReport({
        ...config,
        serials: [
            { id: 1, label: 'RB750 · SN 1', category: 'Router/Gateway' },
            { id: 2, label: 'Switch · SN 2', category: 'Switch Jaringan' },
            { id: 3, label: 'RB750 · SN 3', category: 'Router/Gateway' },
            { id: 4, label: 'Tanpa kategori · SN 4', category: null },
            { id: 5, label: 'Kartu · SN 5', category: 'OLT / OLT Module', item_node_type_id: 99 },
        ],
    });
    const row = report.addAction('install');
    row.location_mode = 'legacy';
    row.network_node_id = '1';
    row.legacy_type = 'odc';
    row.legacy_type_id = '7';

    // Kartu OLT (id 5) tersaring tipe node; tanpa kategori jatuh ke urutan terakhir.
    assert.deepEqual(report.serialCategoriesFor(row), ['Router/Gateway', 'Switch Jaringan', 'Tanpa Kategori']);
    // Belum pilih kategori → dropdown Barang kosong.
    assert.equal(report.serialCategoryOf(row), '');
    assert.deepEqual(report.serialsInCategory(row), []);

    report.serialCategoryChanged(row, 'Router/Gateway');
    assert.deepEqual(report.serialsInCategory(row).map((serial) => serial.id), [1, 3]);
    row.serial_id = '3';

    // Ganti kategori mengosongkan SN lama.
    report.serialCategoryChanged(row, 'Tanpa Kategori');
    assert.equal(row.serial_id, '');
    assert.deepEqual(report.serialsInCategory(row).map((serial) => serial.id), [4]);

    // Lokasi hilang → semua kosong.
    row.network_node_id = '';
    assert.deepEqual(report.serialCategoriesFor(row), []);
    assert.deepEqual(report.serialsInCategory(row), []);
});

test('kategori SN terisi sendiri saat cuma satu atau dari SN lama (gagal validasi)', () => {
    const serials = [
        { id: 1, label: 'RB750 · SN 1', category: 'Router/Gateway' },
        { id: 2, label: 'Switch · SN 2', category: 'Switch Jaringan' },
    ];
    const legacyRow = { location_mode: 'legacy', network_node_id: '1', legacy_type: 'odc', legacy_type_id: '7' };

    const single = infrastructureReport({ ...config, serials: [serials[0]] });
    const singleRow = Object.assign(single.addAction('install'), legacyRow);
    assert.equal(single.serialCategoryOf(singleRow), 'Router/Gateway');
    assert.deepEqual(single.serialsInCategory(singleRow).map((serial) => serial.id), [1]);

    // old('infra_actions') cuma bawa serial_id — kategori diturunkan darinya.
    const restored = infrastructureReport({ ...config, serials });
    const restoredRow = Object.assign(restored.addAction('install'), legacyRow, { serial_id: '2' });
    assert.equal(restored.serialCategoryOf(restoredRow), 'Switch Jaringan');
    assert.deepEqual(restored.serialsInCategory(restoredRow).map((serial) => serial.id), [2]);
});

test('jalur Switch berhenti di Port tanpa memaksa ODP', () => {
    const report = infrastructureReport(hierarchyConfig);
    report.summary = 'Cek port switch.';
    const row = report.addAction('inspect');
    row.loc.device = '8';
    row.levels.device.options = [{ id: 8, label: 'SW-B', type: 'switch_mini_pop' }];
    report.levelChanged(row, 'device');
    row.loc.slot = '2';
    report.levelChanged(row, 'slot');
    row.loc.port = '4';
    row.levels.odp.disabled = true;
    report.levelChanged(row, 'port');
    row.levels.odp.disabled = true;
    assert.equal(report.levelEnabled(row, 'odp'), false);
    assert.equal(report.validate(), '');
    assert.deepEqual(report.deepestLocation(row), { kind: 'port', id: '4' });
});

test('koreksi material memerlukan asal dan alasan tanpa baris pemasangan', () => {
    const report = infrastructureReport(config);
    report.summary = 'Jumlah fisik berbeda dari catatan.';
    report.setMode('correction');
    report.correction.action = 'correct';
    report.correction.source = '50';
    report.correction.qty = '2';
    assert.match(report.validate(), /lokasi pencatatan/);
    report.applyCorrectionNode({ id: 1, label: 'C1 → ODC Utama' });
    assert.equal(report.correction.node, '1');
    assert.equal(report.correction.node_label, 'C1 → ODC Utama');
    report.correction.reason = 'Jumlah awal salah.';
    assert.equal(report.validate(), '');
});

test('sambung port menawarkan node anak dan port kosong dari aset lokasi terdalam', () => {
    // Regresi ADHOC-302: dulu daftar "Node tujuan" kosong permanen di mode hierarki.
    const report = infrastructureReport(hierarchyConfig);
    report.summary = 'Sambung ODC ke ODP.';
    const row = report.addAction('port_connect');
    assert.equal(row.network_node_id, '');
    assert.deepEqual(report.targetNodes(row), [], 'Belum pilih node → belum ada tujuan.');

    row.loc.device = '1';
    row.levels.device.options = [{ id: 1, label: 'ODC Utama', type: 'odc' }];
    report.levelChanged(row, 'device');
    row.assets = odcAssets;
    assert.equal(report.portNodeId(row), '1');
    assert.deepEqual(report.targetNodes(row).map((node) => node.id), [2]);
    row.target_node_id = '2';
    assert.deepEqual(report.targetPorts(row).map((port) => port.id), [42]);
});

test('sambung port menjelaskan kenapa node tujuan kosong', () => {
    // Temuan user 2026-11-24 (TASK-20261124-000327): scope PON, dua ODP
    // bersaudara → dropdown kosong tanpa penjelasan.
    const report = infrastructureReport(hierarchyConfig);
    const row = report.addAction('port_connect');
    assert.match(report.portConnectHint(row), /Pilih lokasi sampai node/, 'Lokasi baru sampai Mini POP (akar scope).');

    row.loc.device = '9';
    row.levels.device.options = [{ id: 9, label: 'OLT-A', type: 'olt_chassis' }];
    report.levelChanged(row, 'device');
    row.loc.slot = '3';
    report.levelChanged(row, 'slot');
    row.loc.port = '5';
    report.levelChanged(row, 'port');
    assert.match(report.portConnectHint(row), /pilih ODP asal kabel/);

    row.loc.port = 'none';
    row.loc.slot = 'none';
    report.levelChanged(row, 'slot');
    row.assets = { ...odcAssets, ports: [{ id: 40, label: '1', used: false }], children: [] };
    assert.match(report.portConnectHint(row), /belum punya anak, dan tidak ada ODP lain/);

    row.assets = { ...odcAssets, ports: [] };
    assert.match(report.portConnectHint(row), /tidak punya port terdaftar/);

    row.assets = { ...odcAssets, ports: [{ id: 41, label: '2', used: true }] };
    assert.match(report.portConnectHint(row), /sudah terpakai/);

    row.assets = { ...odcAssets, children: [{ id: 2, label: 'ODP Penuh', type: 'odp', ports: [{ id: 43, label: '2', used: true }] }] };
    assert.match(report.portConnectHint(row), /node tujuan tidak punya port kosong/);

    row.assets = odcAssets;
    assert.equal(report.portConnectHint(row), '', 'Ada tujuan → tidak ada pesan.');
    row.assets_loading = true;
    row.assets = { ...odcAssets, children: [] };
    assert.equal(report.portConnectHint(row), '', 'Selama memuat → pesan tidak berkedip.');
});

test('sambung ke ODP satu PON ditandai dan memberi tahu induk ikut pindah (ADHOC-325)', () => {
    const report = infrastructureReport(hierarchyConfig);
    const row = report.addAction('port_connect');
    row.assets = {
        ...odcAssets,
        ports: [{ id: 40, label: '1', used: false }],
        children: [{ id: 77, label: 'ODP-B · ODP B', type: 'odp', moves: true, ports: [{ id: 90, label: '1', used: false }] }],
    };
    row.loc.device = '9';
    row.levels.device.options = [{ id: 9, label: 'ODP-A', type: 'odp' }];
    report.levelChanged(row, 'device');
    row.assets = {
        ...odcAssets,
        ports: [{ id: 40, label: '1', used: false }],
        children: [{ id: 77, label: 'ODP-B · ODP B', type: 'odp', moves: true, ports: [{ id: 90, label: '1', used: false }] }],
    };

    assert.equal(report.targetNodeLabel(row.assets.children[0]), 'ODP-B · ODP B (ODP satu PON)');
    assert.equal(report.targetMoveNotice(row), '', 'Belum memilih tujuan → tidak ada pemberitahuan.');
    row.target_node_id = '77';
    assert.match(report.targetMoveNotice(row), /ODP-B tercatat disuplai dari ODP lokasi ini/);
    assert.deepEqual(report.targetPorts(row).map((port) => port.id), [90]);
});

test('lokasi kerja diisi sekali dan diwarisi tindakan baru (L1)', () => {
    const report = infrastructureReport(hierarchyConfig);
    report.summary = 'Pasang dan sambung di ODP.';
    report.work.loc.device = '9';
    report.work.levels.device.options = [{ id: 9, label: 'OLT-A', type: 'olt_chassis' }];
    report.levelChanged(report.work, 'device');

    const first = report.addAction('inspect');
    const second = report.addAction('install');
    assert.equal(first.inherit, true);
    assert.equal(first.loc.device, '9');
    assert.equal(second.loc.device, '9');
    assert.deepEqual(report.locationInputs(second), { loc_pop: '1', loc_mini_pop: '5', loc_device: '9' });

    // Ubah lokasi kerja → yang mewarisi ikut; yang dilepas tetap.
    report.detachLocation(second);
    report.work.loc.device = 'none';
    report.levelChanged(report.work, 'device');
    assert.equal(first.loc.device, 'none');
    assert.equal(second.loc.device, '9');

    // Salinan, bukan referensi bersama.
    first.loc.device = '7';
    assert.equal(report.work.loc.device, 'none');
});

test('hasil Cari lokasi mengisi seluruh tingkat dropdown sekaligus (L2)', () => {
    const report = infrastructureReport(hierarchyConfig);
    const row = report.addAction('inspect');
    row.inherit = false;
    row.serial_id = '60';
    report.applyLocation(row, {
        id: 77,
        label: 'C1 → C1-M1 → OLT-A → Slot 1 → PON 3 → ODP 7',
        path: {
            pop: { id: 1, label: 'C1' },
            mini_pop: { id: 5, label: 'C1-M1' },
            device: { id: 9, label: 'OLT-A', type: 'olt_chassis' },
            slot: { id: 21, label: 'Slot 1', type: 'olt_slot' },
            port: { id: 33, label: 'PON 3', type: 'olt_pon' },
            odp: { id: 77, label: 'ODP 7', type: 'odp' },
        },
    });
    assert.deepEqual(report.locationInputs(row), {
        loc_pop: '1', loc_mini_pop: '5', loc_device: '9', loc_slot: '21', loc_port: '33', loc_odp: '77',
    });
    assert.deepEqual(report.deepestLocation(row), { kind: 'node', id: '77' });
    assert.equal(report.deepestType(row), 'odp');
    assert.equal(row.serial_id, '', 'Pindah lokasi lewat pencarian mengosongkan pilihan lama.');
    assert.equal(row.levels.device.partial, true, 'Saudara tingkat dimuat saat dropdown disentuh.');
    assert.equal(report.locationLabel(row), 'C1 → C1-M1 → OLT-A → Slot 1 → PON 3 → ODP 7');

    // Hasil tanpa jalur hierarki lengkap tidak mengubah apa pun.
    report.applyLocation(row, { id: 88, label: 'OLT lama', path: null });
    assert.equal(row.loc.odp, '77');
});

// Dulu pesan gagal GPS masuk `formError` di bawah form → dari posisi tombol
// GPS tampak "tombol tidak berfungsi". Kini pesan & alasan ada di baris itu.
test('tombol GPS mengisi koordinat; gagal menampilkan alasan di baris, bukan formError', () => {
    const report = infrastructureReport(config);
    const row = report.addAction('cable_install');
    // `undefined` di `:disabled` = tombol mati di Alpine 3.16 → harus boolean.
    assert.equal(row.gps_loading, false);

    withNavigator({ getCurrentPosition: (ok) => ok({ coords: { latitude: -7.87123456, longitude: 111.46123456 } }) }, () => report.useMyPosition(row));
    assert.equal(row.work_latitude, '-7.8712346');
    assert.equal(row.work_longitude, '111.4612346');
    assert.equal(row.gps_loading, false);

    withNavigator({ getCurrentPosition: (ok, fail) => fail({ code: 1 }) }, () => report.useMyPosition(row));
    assert.match(row.gps_error, /ditolak/);
    assert.equal(report.formError, '');

    // Timeout akurasi tinggi → dicoba ulang dengan lokasi jaringan.
    const calls = [];
    withNavigator({
        getCurrentPosition: (ok, fail, options) => {
            calls.push(options.enableHighAccuracy);
            if (options.enableHighAccuracy) fail({ code: 3 });
            else ok({ coords: { latitude: -7.5, longitude: 111.5 } });
        },
    }, () => report.useMyPosition(row));
    assert.deepEqual(calls, [true, false]);
    assert.equal(row.work_latitude, '-7.5000000');
    assert.equal(row.gps_error, '');

    withNavigator(undefined, () => report.useMyPosition(row));
    assert.match(row.gps_error, /tidak mendukung GPS/);
});

// Gejala user: tombol GPS tetap disabled — browser tidak pernah memanggil
// callback (dialog izin belum dijawab / lokasi OS mati).
test('tombol GPS tidak nyangkut disabled bila browser tak pernah menjawab', (t) => {
    t.mock.timers.enable({ apis: ['setTimeout'] });
    const report = infrastructureReport(config);
    const row = report.addAction('cable_install');

    withNavigator({ getCurrentPosition: () => {} }, () => report.useMyPosition(row));
    assert.equal(row.gps_loading, true);
    t.mock.timers.tick(GPS_WATCHDOG_MS);
    assert.equal(row.gps_loading, false);
    assert.match(row.gps_error, /izin lokasi/);
});

// ADHOC-330 rencana kerja FOP: laporan dibuka dengan baris sesuai rencana
// (sekali, saat pertama dibuka) — tidak saat kembali dari validasi gagal,
// dan rencana tindakan yang tidak dikenal diabaikan.
test('rencana FOP mengisi baris saat laporan dibuka, sekali saja', () => {
    const single = infrastructureReport({ ...config, planApplicable: true, plan: { mode: 'single_action', action_type: 'cable_repair', label: 'Perbaikan kabel' } });
    single.init();
    assert.deepEqual(single.rows.map((row) => row.action_type), ['cable_repair']);
    assert.match(single.planNotice, /Tindakan dari FOP: Perbaikan kabel/);
    assert.equal(single.autoFilling, false);

    // Kembali dari validasi gagal: baris teknisi tidak ditimpa/ditambah.
    const again = infrastructureReport({ ...config, planApplicable: false, plan: { mode: 'single_action', action_type: 'install', label: 'Pasang barang jaringan' } });
    again.init();
    assert.equal(again.rows.length, 0);
    assert.equal(again.planNotice, '');

    // Tindakan asing (data lama/rusak) → diabaikan, laporan tetap kosong.
    const unknown = infrastructureReport({ ...config, planApplicable: true, plan: { mode: 'single_action', action_type: 'hapus_semua', label: null } });
    unknown.init();
    assert.equal(unknown.rows.length, 0);

    // Task lama tanpa tindakan dari FOP: tidak ada baris yang diminta.
    const none = infrastructureReport({ ...config, planApplicable: true, plan: null });
    none.init();
    assert.equal(none.rows.length, 0);
    assert.equal(none.planNotice, '');
    assert.equal(none.mode, 'none');
});

// Keputusan user 2026-12-08: tindakan milik FOP; teknisi boleh menandai
// "tidak dikerjakan" beralasan, dan membatalkan centangnya tanpa kehilangan isian.
test('tindakan tidak dikerjakan wajib beralasan dan bisa dibatalkan', () => {
    const report = infrastructureReport({ ...config, planApplicable: true, plan: { mode: 'single_action', action_type: 'cable_repair', label: 'Perbaikan kabel' } });
    report.init();
    report.notDone = true;
    report.toggleNotDone();
    assert.equal(report.mode, 'none');
    assert.match(report.validate(), /alasan/);

    report.notDone = false;
    report.toggleNotDone();
    assert.equal(report.mode, 'actions');
    assert.deepEqual(report.rows.map((row) => row.action_type), ['cable_repair']);

    // Kembali dari validasi server dalam keadaan tidak dikerjakan.
    const back = infrastructureReport({ ...config, planApplicable: false, notDoneReason: 'Hujan', plan: { mode: 'single_action', action_type: 'install', label: 'Pasang barang jaringan' } });
    back.init();
    assert.equal(back.mode, 'none');
    back.notDone = false;
    back.toggleNotDone();
    assert.deepEqual(back.rows.map((row) => row.action_type), ['install']);
});

// ADHOC-330 fase 2: daftar tindakan dipersingkat, baris jadi akordeon,
// ringkasan disusun otomatis dari tindakan bila dikosongkan.
test('tindakan utama dulu, sisanya di Tindakan lain; rencana & baris ikut naik', () => {
    // Tanpa rencana: Periksa, Pasang barang, Pasang kabel, Perbaikan kabel.
    assert.deepEqual(infrastructureReport({ ...config }).primaryActionTypes(), ['inspect', 'install', 'cable_install', 'cable_repair']);

    const report = infrastructureReport({ ...config, plan: { mode: 'single_action', action_type: 'port_connect', label: 'Sambung port antar node' } });
    assert.deepEqual(report.primaryActionTypes(), ['inspect', 'install', 'port_connect', 'cable_install', 'cable_repair']);
    assert.ok(report.otherActionTypes().includes('retrieve'));
    report.addAction('port_release');
    assert.ok(report.primaryActionTypes().includes('port_release'));
    assert.equal(report.primaryActionTypes().length + report.otherActionTypes().length, 9);
});

test('baris tindakan akordeon: baris baru terbuka, baris bermasalah dibuka saat validasi', () => {
    const report = infrastructureReport({ ...config, summary: 'Selesai' });
    const first = report.addAction('install');
    assert.ok(report.isOpen(first));
    const second = report.addAction('inspect');
    assert.ok(report.isOpen(second) && !report.isOpen(first));
    assert.ok(report.rowError(first));
    assert.equal(report.rowError(first), report.rowError(first).trim());
    assert.match(report.validate(), /^Tindakan 1: /);
    assert.ok(report.isOpen(first), 'baris yang salah dibuka otomatis');
    report.toggleRow(first);
    assert.equal(report.openKey, '');
    report.removeAction(0);
    assert.equal(report.rows.length, 1);
    assert.equal(report.rows[0].note_open, false);
});

// Keputusan user 2026-11-28: ringkasan wajib diketik teknisi walau sudah ada
// tindakan — tidak lagi disusun otomatis dari baris saat Tinjau.
test('ringkasan pekerjaan wajib diisi walau ada tindakan; Tinjau tidak mengisinya otomatis', () => {
    const report = infrastructureReport({ ...config, rolls: [{ id: 30, item_id: 3, label: 'Drop core · sisa 200 m' }], cables: [{ id: 7, label: 'DC-8C · ODP-A → ODP-B' }] });
    report.$nextTick = () => {};
    report.$refs = {};
    const row = report.addAction('cable_install');
    Object.assign(row, { infrastructure_cable_id: '7', rolls: [{ roll_id: '30', meters: '40' }], result_note: 'tarik lewat tiang' });
    report.review();
    assert.equal(report.summary, '');
    assert.equal(report.formError, 'Isi ringkasan pekerjaan terlebih dahulu.');
    assert.equal(report.reviewing, false);

    report.summary = '   ';
    report.review();
    assert.equal(report.formError, 'Isi ringkasan pekerjaan terlebih dahulu.', 'spasi saja tidak dihitung');

    report.summary = 'Kabel ditarik, redaman normal.';
    report.review();
    assert.equal(report.formError, '');
    assert.equal(report.summary, 'Kabel ditarik, redaman normal.');
    assert.ok(report.reviewing);
});

// Uji alur FO putus (ADHOC-330): perbaikan kabel yang belum terpasang dulu
// tampil ✓ lalu ditolak server setelah Kirim — sekarang ditandai sebelumnya.
test('perbaikan kabel hanya untuk kabel terpasang; ringkasan kabel tidak ganda', () => {
    const cables = [
        { id: 7, label: 'DC-1 · A → B · Rencana', name: 'DC-1 · A → B', status: 'rencana' },
        { id: 8, label: 'DC-2 · A → C · Gangguan', name: 'DC-2 · A → C', status: 'gangguan' },
    ];
    const report = infrastructureReport({ ...config, cables });
    const row = report.addAction('cable_repair');
    row.infrastructure_cable_id = '7';
    assert.match(report.rowError(row), /belum terpasang/);
    row.infrastructure_cable_id = '8';
    assert.equal(report.rowError(row), '');
    assert.equal(report.rowSummary(row), 'Kabel DC-2 · A → C');
    // Pasang kabel pada kabel Rencana tetap boleh.
    const install = report.addAction('cable_install');
    Object.assign(install, { infrastructure_cable_id: '7', rolls: [{ roll_id: '30', meters: '10' }] });
    assert.equal(report.rowError(install), '');
});

// Perampingan ADHOC-330: pemilih jalur dilipat begitu sudah ada baris
// tindakan. Textarea ringkasan tidak lagi dilipat (wajib diketik, 2026-11-28).
test('pemilih jalur dilipat begitu ada tindakan', () => {
    const report = infrastructureReport({ ...config });
    assert.equal(report.modeChooserVisible(), true);

    report.addAction('inspect');
    assert.equal(report.modeChooserVisible(), false);

    report.showModes = true;
    assert.equal(report.modeChooserVisible(), true, '«Ganti jalur» membuka pemilih');
    report.showModes = false;
    report.showAdvanced = true;
    assert.equal(report.modeChooserVisible(), true);
});

// ADHOC-332 K5: satu tarikan kabel bisa menghabiskan lebih dari satu roll.
// Tiap roll tetap entri sendiri (transaksi sendiri di server).
test('satu baris kabel bisa banyak roll: total, ringkasan, dan penjaga sisa', () => {
    const rolls = [
        { id: 30, label: 'Feeder · DC-12C-20261107 · sisa 200 m', code: 'DC-12C-20261107', remaining: 200 },
        { id: 31, label: 'Feeder · DC-12C-20261110 · sisa 100 m', code: 'DC-12C-20261110', remaining: 100 },
    ];
    const report = infrastructureReport({ ...config, rolls, cables: [{ id: 7, label: 'DC-12C · ODP-A → ODP-B', name: 'DC-12C · ODP-A → ODP-B', status: 'rencana' }] });
    const row = report.addAction('cable_install');
    row.infrastructure_cable_id = '7';
    assert.equal(row.rolls.length, 1, 'baris baru membawa satu entri roll kosong');

    row.rolls[0] = { roll_id: '30', meters: '150' };
    report.addRoll(row);
    row.rolls[1] = { roll_id: '31', meters: '80' };
    assert.equal(report.rowError(row), '');
    assert.equal(report.rollMeters(row), 230);
    assert.equal(report.rowSummary(row), 'Kabel DC-12C · ODP-A → ODP-B · 230 m (DC-12C-20261107 150 m, DC-12C-20261110 80 m)');

    row.rolls[1].roll_id = '30';
    assert.match(report.rowError(row), /dipilih dua kali/);
    row.rolls[1] = { roll_id: '31', meters: '' };
    assert.match(report.rowError(row), /pilih roll dan isi meter/);
    row.rolls[1].meters = '120';
    assert.match(report.rowError(row), /DC-12C-20261110 melebihi sisanya/);

    report.removeRoll(row, 1);
    assert.equal(row.rolls.length, 1);
    assert.equal(report.rowError(row), '');
    report.removeRoll(row, 0);
    assert.deepEqual(row.rolls, [{ roll_id: '', meters: '' }], 'baris kabel selalu punya satu entri');

    // Sisa roll dihitung gabungan seluruh baris laporan.
    row.rolls = [{ roll_id: '30', meters: '150' }];
    const repair = report.addAction('cable_repair');
    repair.infrastructure_cable_id = '7';
    repair.rolls = [{ roll_id: '30', meters: '60' }];
    assert.match(report.rowError(repair), /DC-12C-20261107 melebihi sisanya/);
});

test('bentuk lama roll_id/meters dan input lama berkunci indeks tetap terbaca', () => {
    const report = infrastructureReport({
        ...config,
        rows: [
            { action_key: 'a', action_type: 'cable_install', infrastructure_cable_id: 7, roll_id: 30, meters: 25 },
            { action_key: 'b', action_type: 'cable_install', infrastructure_cable_id: 7, rolls: { 0: { roll_id: '30', meters: '5' }, 1: { roll_id: '31', meters: '6' } } },
        ],
    });
    assert.deepEqual(report.rows[0].rolls, [{ roll_id: '30', meters: '25' }]);
    assert.equal(report.rows[0].roll_id, undefined);
    assert.deepEqual(report.rows[1].rolls, [{ roll_id: '30', meters: '5' }, { roll_id: '31', meters: '6' }]);
});

// ADHOC-332 K4: skala POP hanya SN dan kabel.
test('barang qty tidak bisa dipasang langsung di POP', () => {
    const report = infrastructureReport(hierarchyConfig);
    const row = report.addAction('install');
    row.inherit = false;
    row.loc.device = 'none';
    report.levelChanged(row, 'device');
    Object.assign(row, { material_kind: 'quantity', item_id: '20', qty: '2' });
    assert.match(report.rowError(row), /barang qty tidak dipasang langsung di POP/);
});

// Permintaan user 2026-11-28: input meter dibatasi aturan roll — roll baru
// 1.000 m → maks 1.000; roll sama di baris lain mengurangi batasnya.
test('batas meter input = sisa roll dikurangi pemakaian roll itu di entri lain', () => {
    const rolls = [{ id: 30, item_id: 3, code: 'DC-12C-20261107', label: 'DC-12C-20261107 · sisa 1.000 m', remaining: 1000 }];
    const report = infrastructureReport({ ...config, rolls, cables: [{ id: 7, label: 'DC-8C · A → B' }, { id: 8, label: 'DC-8C · B → C' }] });
    const first = report.addAction('cable_install');
    assert.equal(report.rollMaxMeters(first.rolls[0]), '', 'roll belum dipilih → tanpa batas');

    Object.assign(first, { infrastructure_cable_id: '7', rolls: [{ roll_id: '30', meters: '' }] });
    assert.equal(report.rollMaxMeters(first.rolls[0]), 1000);
    first.rolls[0].meters = '400';
    assert.equal(report.rollMaxMeters(first.rolls[0]), 1000, 'isian sendiri tidak mengurangi batasnya');

    const second = report.addAction('cable_install');
    Object.assign(second, { infrastructure_cable_id: '8', rolls: [{ roll_id: '30', meters: '700' }] });
    assert.equal(report.rollMaxMeters(second.rolls[0]), 600);
    assert.equal(report.rollMaxMeters(first.rolls[0]), 300);
    assert.match(report.rowError(second), /melebihi sisanya \(1000 m\)/);
});

// T5 ADHOC-331 (disetujui user 2026-11-28): area FOP di PON yang punya ODP
// dulu membuat tiap baris ⚠ "ODP belum dipilih. Pilih lokasi atau
// «Dikosongkan»" dan teknisi harus membuka 6 dropdown. Sekarang ada dua
// jalan pintas, dan lokasi final tampil satu baris "Lokasi: … ✓ · Ganti".
const ponPath = {
    pop: { id: 1, label: 'C1' },
    mini_pop: { id: 5, label: 'M1' },
    device: { id: 9, label: 'OLT-A', type: 'olt_chassis' },
    slot: { id: 11, label: 'Slot 1', type: 'olt_slot' },
    port: { id: 12, label: 'PON 1', type: 'olt_pon' },
};
const ponConfig = { ...config, scope: { depth: 4, breadcrumb: 'C1 → M1 → OLT-A → Slot 1 → PON 1', path: ponPath } };

test('T5: lokasi warisan PON ber-ODP → «Di PON 1 saja» atau cari, lalu tampil ringkas', async () => {
    const report = infrastructureReport(ponConfig);
    const row = report.addAction('install');
    assert.equal(row.inherit, true);
    assert.equal(report.pendingLevel(row), 'odp');
    assert.equal(report.locationHere(row), 'PON 1');
    assert.equal(report.canStopHere(row), true);
    assert.equal(report.locationError(row), 'ODP belum dipilih — cari ODP-nya, atau pilih «Di PON 1 saja».');

    await report.stopHere(row);
    assert.equal(row.inherit, false);
    assert.equal(report.pendingLevel(row), null);
    assert.equal(report.locationError(row), '');
    assert.equal(report.locationCompact(row), true, 'lokasi final = satu baris');
    assert.deepEqual(report.locationInputs(row), {
        loc_pop: '1', loc_mini_pop: '5', loc_device: '9', loc_slot: '11', loc_port: '12', loc_odp: 'none',
    });

    // «Ganti» membuka kotak cari lagi; hasil cari menutupnya kembali,
    // termasuk dropdown bertingkat yang sempat dibuka.
    report.editLocation(row);
    assert.equal(report.locationCompact(row), false);
    row.manual_open = true;
    await report.applyLocation(row, {
        id: 77,
        label: 'C1 → M1 → OLT-A → Slot 1 → PON 1 → ODP 7',
        path: { ...ponPath, odp: { id: 77, label: 'ODP 7', type: 'odp' } },
    });
    assert.equal(report.locationCompact(row), true);
    assert.equal(row.manual_open, false);
    assert.equal(report.locationInputs(row).loc_odp, '77');
    assert.equal(report.locationHere(row), 'ODP 7');

    // «Cari lokasinya» dari baris warisan → kotak cari terbuka, bukan ringkas.
    const second = report.addAction('inspect');
    assert.equal(second.inherit, true);
    report.searchDeeper(second);
    assert.equal(second.inherit, false);
    assert.equal(report.locationCompact(second), false);
    assert.equal(report.locationCompact(report.work), false, 'lokasi kerja punya ringkasan sendiri');
});

test('T5: area FOP sampai ODP langsung final; dari tingkat Cabang tidak ada «Di Cabang saja»', () => {
    const odpScope = {
        depth: 5,
        breadcrumb: 'C1 → M1 → OLT-A → Slot 1 → PON 1 → ODP 7',
        path: { ...ponPath, odp: { id: 77, label: 'ODP 7', type: 'odp' } },
    };
    const atOdp = infrastructureReport({ ...config, scope: odpScope });
    const row = atOdp.addAction('install');
    assert.equal(atOdp.pendingLevel(row), null);
    assert.equal(atOdp.locationError(row), '');
    assert.equal(atOdp.locationHere(row), 'ODP 7');

    const atCabang = infrastructureReport({ ...config, scope: { depth: 0, breadcrumb: 'C1', path: { pop: { id: 1, label: 'C1' } } } });
    const cabangRow = atCabang.addAction('install');
    assert.equal(atCabang.pendingLevel(cabangRow), 'mini_pop');
    assert.equal(atCabang.canStopHere(cabangRow), false);
    assert.equal(atCabang.locationError(cabangRow), 'Mini POP belum dipilih — cari lokasinya.');
});

// Tindakan FOP "Koreksi / cabut material": form koreksi, bukan baris tindakan.
test('rencana koreksi material membuka form koreksi, termasuk setelah batal tidak dikerjakan', () => {
    const report = infrastructureReport({ ...config, planApplicable: true, plan: { mode: 'single_action', action_type: 'material_correction', label: 'Koreksi / cabut material' } });
    report.init();
    assert.equal(report.mode, 'correction');
    assert.equal(report.rows.length, 0);

    report.notDone = true;
    report.toggleNotDone();
    assert.equal(report.mode, 'none');
    report.notDone = false;
    report.toggleNotDone();
    assert.equal(report.mode, 'correction');
});

// Baris tindakan dari FOP tidak boleh habis; kabel tambahan bebas dihapus.
test('baris tindakan FOP terakhir tidak bisa dihapus', () => {
    const report = infrastructureReport({ ...config, planApplicable: true, plan: { mode: 'single_action', action_type: 'install', label: 'Pasang barang jaringan' } });
    report.init();
    report.addAction('cable_install');
    assert.equal(report.canRemove(report.rows[0]), false);
    assert.equal(report.canRemove(report.rows[1]), true);
    report.addAction('install');
    assert.equal(report.canRemove(report.rows[0]), true);
});

// User 2026-12-08: layar Tinjau menulis nama kabel dua kali berikut statusnya
// ("KBL · A → B · Rencana · KBL · A → B · Rencana · 20 m").
test('tinjauan baris kabel: nama sekali tanpa status; baris barang tetap lokasi + barang', () => {
    const report = infrastructureReport({
        ...config,
        cables: [{ id: 9, label: 'KBL · ODP-A → ODP-B · Rencana', name: 'KBL · ODP-A → ODP-B', status: 'rencana' }],
        rolls: [{ id: 1, code: 'ROLL-A', label: 'Drop · ROLL-A', remaining: 100 }],
    });
    const row = report.addAction('cable_install');
    row.infrastructure_cable_id = '9';
    row.rolls = [{ roll_id: '1', meters: '20' }];
    assert.equal(report.reviewDetail(row), 'Kabel KBL · ODP-A → ODP-B · 20 m dari ROLL-A');

    row.rolls = [{ roll_id: '', meters: '' }];
    assert.equal(report.reviewDetail(row), 'Kabel KBL · ODP-A → ODP-B');

    const item = report.addAction('inspect');
    assert.equal(report.reviewDetail(item), `${report.locationLabel(item)} · ${report.assetSummary(item)}`);
});

// User 2026-12-08 (opsi B): "meter kembali" diisi di baris Bongkar kabel.
test('bongkar kabel: meter kembali tampil di tinjauan dan tidak boleh melebihi catatan', () => {
    const report = infrastructureReport({
        ...config,
        cables: [{ id: 9, label: 'KBL · A → B · Aktif', name: 'KBL · A → B', status: 'aktif', installed: [{ roll_id: 1, code: 'ROLL-A', meters: 35 }] }],
    });
    const row = report.addAction('cable_dismantle');
    row.infrastructure_cable_id = '9';
    assert.equal(report.rowError(row), '');
    assert.equal(report.reviewDetail(row), 'Kabel KBL · A → B');

    row.returnMeters[1] = '36';
    assert.match(report.rowError(row), /melebihi/);
    row.returnMeters[1] = '18';
    assert.equal(report.rowError(row), '');
    assert.equal(report.reviewDetail(row), 'Kabel KBL · A → B · kembali 18 m dari ROLL-A');
});

test('bongkar kabel: isian meter kembali pulih setelah validasi server gagal', () => {
    const report = infrastructureReport({
        ...config,
        rows: [{ action_type: 'cable_dismantle', infrastructure_cable_id: '9', returns: [{ roll_id: '1', meters: '18' }] }],
    });
    assert.equal(report.rows[0].returnMeters[1], '18');
});
