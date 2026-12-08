// Tingkat dropdown lokasi bertingkat (rancangan hierarki §10.2). Nama input
// server: loc_{level}. Nilai: ID, 'none' (Dikosongkan), atau '' (Belum dipilih).
export const LOCATION_LEVELS = ['pop', 'mini_pop', 'device', 'slot', 'port', 'odp'];

const LEVEL_LABELS = { pop: 'POP', mini_pop: 'Mini POP', device: 'OLT/Switch', slot: 'Slot', port: 'PON/Port', odp: 'ODP' };
const LEVEL_KIND = { pop: 'pop', mini_pop: 'mini_pop', device: 'node', slot: 'slot', port: 'port', odp: 'node' };
// `serial_category` = pilihan dropdown Kategori SN (UI saja, tidak dikirim).
const DEPENDENT_FIELDS = ['serial_category', 'serial_id', 'old_serial_id', 'port_id', 'target_node_id', 'target_port_id'];
const SERIAL_CATEGORY_FALLBACK = 'Tanpa Kategori';
// Aksi ruas kabel (ADHOC-326): lokasinya ujung A kabel dari Master Kabel,
// bukan dropdown lokasi — "ujung sambungan" per laporan sudah dihapus.
export const CABLE_ACTIONS = ['cable_install', 'cable_repair', 'cable_dismantle'];
// CableStatus::isInstalled() — status kabel yang boleh diperbaiki.
const INSTALLED_CABLE_STATUSES = ['aktif', 'gangguan'];

// ADHOC-330 fase 2: tindakan yang selalu tampil di daftar "Pilih tindakan".
// Sisanya di balik "Tindakan lain" — dulu 9 tombol + keterangan tampil
// sekaligus (±1 layar HP) padahal satu task biasanya cuma butuh 1–2 jenis.
// Tindakan rencana FOP dan yang sudah ada di daftar baris ikut naik ke sini.
// Perbaikan kabel (bukan Sambung port) karena gangguan FO putus datang
// mendadak, sering tanpa rencana FOP; Sambung port hampir selalu bagian
// pembangunan yang sudah direncanakan (paket) sehingga tetap ikut naik.
// Belum berbasis data — hitung ulang per action_type setelah ±1 bulan produksi.
export const PRIMARY_ACTIONS = ['inspect', 'install', 'cable_install', 'cable_repair'];

// Batas tunggu total tombol GPS (dua percobaan @8 dtk + jeda) sebelum tombol
// dilepas lagi walau browser diam saja.
export const GPS_WATCHDOG_MS = 20000;

// Kode GeolocationPositionError: 1 izin ditolak, 2 posisi tak tersedia, 3 timeout.
export function gpsErrorMessage(error) {
    if (error?.code === 1) return 'Akses lokasi ditolak. Izinkan lokasi untuk situs ini di pengaturan browser, lalu tekan tombol lagi.';
    if (error?.code === 3) return 'GPS terlalu lama merespons. Coba di tempat terbuka atau isi koordinat manual.';
    return 'Lokasi tidak bisa dibaca. Pastikan GPS/lokasi perangkat menyala, atau isi koordinat manual.';
}
const SEARCH_MIN_LENGTH = 2;

function levelState(overrides = {}) {
    // `partial` = opsi hanya berisi pilihan hasil "Cari lokasi"; saudara-
    // saudaranya baru dimuat dari server saat dropdown itu disentuh.
    return { options: [], allow_none: true, disabled: false, loading: false, partial: false, ...overrides };
}

function emptyAssets() {
    return { direct: [], descendant_count: 0, breadcrumb: '', ports: [], children: [] };
}

function emptySearch() {
    return { q: '', results: [], loading: false, open: false, searched: false };
}

function clone(value) {
    return JSON.parse(JSON.stringify(value));
}

// Banyak roll per baris kabel (ADHOC-332 K5). Bentuk lama `roll_id`/`meters`
// (laporan gagal validasi sebelum fitur ini, rencana FOP) jadi entri pertama.
// Input lama PHP bisa datang sebagai objek berkunci indeks → Object.values.
function normalizeRolls(row) {
    const source = row.rolls && Object.values(row.rolls).length
        ? Object.values(row.rolls)
        : [{ roll_id: row.roll_id, meters: row.meters }];
    return source.map((entry) => ({
        roll_id: entry?.roll_id === undefined || entry?.roll_id === null ? '' : String(entry.roll_id),
        meters: entry?.meters === undefined || entry?.meters === null ? '' : String(entry.meters),
    }));
}

// Meter kembali saat bongkar kabel, berkunci id roll (bukan urutan) supaya
// tetap menempel ke rollnya. `returns` = input lama setelah validasi gagal.
function normalizeReturns(row) {
    return Object.fromEntries(Object.values(row.returns || {}).map((entry) => [entry.roll_id, entry.meters ?? '']));
}

function initLocation(row, scope) {
    const hasLoc = LOCATION_LEVELS.some((level) => row[`loc_${level}`] !== undefined && row[`loc_${level}`] !== '');
    row.location_mode = row.location_mode || (scope && (hasLoc || !row.network_node_id) ? 'hierarchy' : 'legacy');
    row.loc = {};
    row.levels = {};
    LOCATION_LEVELS.forEach((level, depth) => {
        const fixed = scope?.path?.[level];
        row.loc[level] = fixed ? String(fixed.id) : String(row[`loc_${level}`] ?? '');
        row.levels[level] = fixed && depth <= scope.depth
            ? levelState({ options: [{ id: fixed.id, label: fixed.label, type: fixed.type ?? null }], allow_none: false })
            : levelState();
    });
    row.assets = row.assets || emptyAssets();
    row.assets_loading = false;
    row.search = emptySearch();
    row.inherit = Boolean(row.inherit);
    row.legacy_label = row.legacy_label || '';
    row.legacy_type = row.legacy_type || '';
    row.legacy_type_id = row.legacy_type_id || '';
    row.infrastructure_cable_id = row.infrastructure_cable_id ? String(row.infrastructure_cable_id) : '';
    row.rolls = normalizeRolls(row);
    row.returnMeters = normalizeReturns(row);
    delete row.returns;
    delete row.roll_id;
    delete row.meters;
    // WAJIB boolean sejak awal: Alpine 3.16 memperlakukan `:disabled` bernilai
    // `undefined` sebagai disabled → tombol GPS mati & redup sejak dirender
    // (gejala user 2026-11-25, dibuktikan lewat Chromium headless).
    row.gps_loading = false;
    row.gps_error = '';
    // Catatan per baris disembunyikan di balik "+ Catatan" kecuali sudah berisi.
    row.note_open = Boolean(row.note_open || row.result_note);
    // T5 ADHOC-331: lokasi yang sudah final cukup satu baris "Lokasi: … ✓ ·
    // Ganti"; kotak cari terbuka saat Ganti/«Lokasi lain», dropdown bertingkat
    // hanya lewat «Pilih bertingkat». Boolean sejak awal (lihat gps_loading).
    row.location_editing = Boolean(row.location_editing);
    row.manual_open = Boolean(row.manual_open);
    DEPENDENT_FIELDS.forEach((field) => { row[field] = row[field] === undefined || row[field] === null ? '' : String(row[field]); });
    return row;
}

export function infrastructureReport(config) {
    const scope = config.scope || null;
    const rowUi = config.rowUi || {};
    const rows = (config.rows || []).map((row) => initLocation({
        ...(rowUi[row.action_key] || {}),
        ...row,
        action_type: row.action_type || 'inspect',
        network_node_id: String(row.network_node_id || ''),
        material_kind: row.item_id ? 'quantity' : 'serial',
    }, scope));

    return {
        ...config,
        scope,
        levelNames: LEVEL_LABELS,
        locationLevels: LOCATION_LEVELS,
        rows,
        // L1 analisa skala 10k: lokasi kerja diisi SEKALI di atas; tindakan
        // baru mewarisinya dan hanya diubah bila memang berbeda. Baris tetap
        // mengirim `loc_*` sendiri — server tidak tahu soal pewarisan ini.
        work: initLocation({ action_key: 'work', is_work: true, network_node_id: '' }, scope),

        init() {
            this.bootLocation(this.work);
            this.rows.forEach((row) => this.bootLocation(row));
            if (this.plan?.action_type === 'material_correction' && !this.notDone) this.mode = 'correction';
            if (this.mode === 'correction') this.searchSources();
            // Tidak dikerjakan, atau task lama tanpa tindakan dari FOP: tidak
            // ada baris yang dikirim (fieldset tindakan ikut disabled).
            if (this.notDone || (this.taskType === 'infr' && !this.plan && !this.rows.length && this.mode === 'actions')) this.mode = 'none';
            this.applyPlan();
            // Kembali dari validasi server: buka baris pertama yang belum lengkap.
            if (!this.openKey) this.openFirstIncomplete(this.rows);
        },

        // ── Tampilan ringkas (ADHOC-330 fase 2) ──────────────────────────
        // Dulu satu baris tindakan ±850px (≈1 layar HP) dan semuanya terbuka.
        // Sekarang akordeon: cuma satu baris terbuka, sisanya satu ringkasan.
        // Isian baris tertutup tetap ada di DOM (x-show, bukan x-if), jadi
        // tetap terkirim ke server — menutup baris tidak membuang data.
        isOpen(row) {
            return this.openKey === row.action_key;
        },

        toggleRow(row) {
            this.openKey = this.isOpen(row) ? '' : row.action_key;
        },

        openFirstIncomplete(rows) {
            const row = rows.find((item) => this.rowError(item));
            this.openKey = row ? row.action_key : '';
        },

        rowSummary(row) {
            // Barang dulu — teks dipotong di layar HP, jadi bagian terpenting di depan.
            // Kabel: lokasinya ya kabel itu sendiri, jadi tidak ditulis dua kali.
            if (this.isCableAction(row)) {
                const cable = this.cableOf(row.infrastructure_cable_id);
                const name = cable ? `Kabel ${cable.name || cable.label}` : 'Kabel belum dipilih';
                const rolls = row.action_type === 'cable_dismantle' ? this.returnsSummary(row) : this.rollsSummary(row);
                return rolls ? `${name} · ${rolls}` : name;
            }
            // Lokasi warisan = lokasi kerja yang sudah tampil di atas: cukup
            // titik terakhirnya (breadcrumb lengkap membungkus 3 baris di HP).
            const location = row.inherit ? this.locationLabel(row).split(' → ').pop() : this.locationLabel(row);
            const asset = this.assetSummary(row);
            return asset === 'Tanpa perubahan stok' ? location : `${asset} · ${location}`;
        },

        primaryActionTypes() {
            const wanted = new Set(PRIMARY_ACTIONS);
            if (this.plan?.action_type) wanted.add(this.plan.action_type);
            this.rows.forEach((row) => wanted.add(row.action_type));
            return Object.keys(this.actionNames).filter((type) => wanted.has(type));
        },

        otherActionTypes() {
            const primary = this.primaryActionTypes();
            return Object.keys(this.actionNames).filter((type) => !primary.includes(type));
        },

        // Ringkasan pekerjaan WAJIB diketik teknisi (keputusan user
        // 2026-11-28) — tidak lagi disusun otomatis dari baris tindakan saat
        // Tinjau (ADHOC-330 fase 2): salinan baris tidak memuat temuan & hasil.
        modeChooserVisible() {
            return this.showModes || this.showAdvanced || this.mode !== 'actions' || this.rows.length === 0;
        },

        // Rencana kerja FOP (ADHOC-330): laporan dibuka dengan baris tindakan
        // sesuai rencana, supaya teknisi tinggal melengkapi SN/meter/GPS —
        // bukan menyusun ulang dari 9 jenis tindakan. Hanya SEKALI, saat
        // laporan pertama dibuka: form yang kembali dari validasi gagal sudah
        // membawa baris teknisi sendiri dan tidak boleh ditimpa. Baris hasil
        // rencana sama persis dengan baris manual — bebas diubah/dihapus.
        applyPlan() {
            const plan = this.plan;
            if (!plan || !this.planApplicable || this.rows.length || this.mode !== 'actions') return [];
            let added = [];
            this.autoFilling = true;
            try {
                if (plan.mode === 'single_action' && this.actionNames[plan.action_type]) {
                    added = [this.addAction(plan.action_type)];
                    this.openFirstIncomplete(added);
                }
            } finally {
                this.autoFilling = false;
            }
            if (added.length) {
                this.planNotice = `Tindakan dari FOP: ${plan.label}. Lengkapi detailnya.`;
            }
            return added;
        },

        // "Tindakan ini tidak dikerjakan": baris tetap disimpan di layar supaya
        // isian tidak hilang bila centangnya dibatalkan.
        toggleNotDone() {
            this.formError = '';
            this.reviewing = false;
            const correction = this.plan?.action_type === 'material_correction';
            this.mode = this.notDone ? 'none' : correction ? 'correction' : 'actions';
            if (correction) {
                if (!this.notDone) this.searchSources();
                return;
            }
            if (!this.notDone && !this.rows.length) {
                this.planApplicable = true;
                this.applyPlan();
            }
        },

        rootDepth() {
            return this.scope ? this.scope.depth : -1;
        },

        levelLocked(row, level) {
            return LOCATION_LEVELS.indexOf(level) <= this.rootDepth();
        },

        // Tingkat bisa dipilih bila semua induknya sudah berisi ID (bukan
        // Dikosongkan/Belum dipilih) dan server tidak menonaktifkannya.
        levelEnabled(row, level) {
            const depth = LOCATION_LEVELS.indexOf(level);
            if (row.location_mode !== 'hierarchy' || depth <= this.rootDepth()) return false;
            for (let index = 0; index < depth; index++) {
                const value = row.loc[LOCATION_LEVELS[index]];
                if (value === '' || value === 'none') return false;
            }
            return !row.levels[level].disabled;
        },

        clearDependents(row) {
            DEPENDENT_FIELDS.forEach((field) => { row[field] = ''; });
            row.assets = emptyAssets();
        },

        levelChanged(row, level) {
            const depth = LOCATION_LEVELS.indexOf(level);
            LOCATION_LEVELS.slice(depth + 1).forEach((child) => {
                row.loc[child] = '';
                row.levels[child] = levelState();
            });
            row.levels[level].partial = false;
            this.clearDependents(row);
            this.reviewing = false;
            const value = row.loc[level];
            const loads = [];
            if (value !== '' && value !== 'none' && depth < LOCATION_LEVELS.length - 1) {
                loads.push(this.loadLevel(row, LOCATION_LEVELS[depth + 1], value));
            }
            loads.push(this.loadAssets(row));
            return this.afterLocationChange(row, loads);
        },

        // Lokasi kerja berubah → semua tindakan yang mewarisinya ikut,
        // sekali sekarang (kosongkan pilihan lama) dan sekali lagi setelah
        // opsi/aset dari server tiba.
        afterLocationChange(row, loads) {
            const done = Promise.all(loads);
            if (row.is_work) {
                this.syncInherited();
                return done.then(() => this.syncInherited());
            }
            return done;
        },

        syncInherited() {
            this.rows.filter((row) => row.inherit).forEach((row) => this.copyLocation(this.work, row));
        },

        copyLocation(from, to) {
            to.location_mode = from.location_mode;
            to.loc = { ...from.loc };
            to.levels = clone(from.levels);
            to.assets = clone(from.assets);
            to.network_node_id = from.network_node_id;
            to.legacy_label = from.legacy_label;
            to.legacy_type = from.legacy_type;
            to.legacy_type_id = from.legacy_type_id;
            DEPENDENT_FIELDS.forEach((field) => { to[field] = ''; });
        },

        hasWorkLocation() {
            return this.work.location_mode === 'legacy' ? Boolean(this.work.network_node_id) : Boolean(this.deepestLocation(this.work));
        },

        detachLocation(row) {
            row.inherit = false;
            // Teknisi sengaja memilih lokasi lain → kotak cari langsung terbuka,
            // bukan baris ringkas berisi salinan lokasi kerja.
            row.location_editing = true;
            this.reviewing = false;
        },

        // ── T5 ADHOC-331: lokasi dari FOP tidak terasa "salah" ───────────
        // Gejala uji TASK-000327: area FOP di PON 1 → setiap baris ⚠ "ODP
        // belum dipilih. Pilih lokasi atau «Dikosongkan»", teknisi harus
        // menekan «Lokasi lain» lalu berhadapan dengan 6 dropdown. Sekarang
        // baris menyebut tingkat yang kurang dengan dua jalan pintas: cari
        // titiknya, atau «Di PON 1 saja» (= 'none' pada tingkat berikut).

        // Tingkat berikut yang masih wajib dipilih; null = lokasi sudah final.
        pendingLevel(row) {
            if (row.location_mode !== 'hierarchy') return null;
            for (let depth = this.rootDepth() + 1; depth < LOCATION_LEVELS.length; depth++) {
                const level = LOCATION_LEVELS[depth];
                const value = row.loc[level];
                if (value === 'none') return null;
                if (value === '') return this.levelEnabled(row, level) ? level : null;
            }
            return null;
        },

        pendingLevelName(row) {
            const level = this.pendingLevel(row);
            return level ? LEVEL_LABELS[level] : '';
        },

        // Nama titik terdalam yang sudah terpilih, mis. "PON 1".
        locationHere(row) {
            return this.locationLabel(row).split(' → ').pop();
        },

        locationComplete(row) {
            if (row.location_mode === 'legacy') return Boolean(row.network_node_id);
            return Boolean(this.deepestLocation(row)) && !this.pendingLevel(row);
        },

        // Lokasi kerja (`is_work`) punya ringkasan sendiri (`workEditing`).
        locationCompact(row) {
            return !row.is_work && !row.inherit && !row.location_editing && this.locationComplete(row);
        },

        editLocation(row) {
            row.location_editing = true;
            this.reviewing = false;
        },

        // «Cari ODP» dari baris yang mewarisi lokasi kerja.
        searchDeeper(row) {
            if (row.inherit) this.detachLocation(row);
            row.location_editing = true;
        },

        // POP Cabang bukan tempat kerja yang wajar (Qty ditolak, SN jarang) —
        // dari tingkat Cabang teknisi cukup diarahkan mencari titiknya.
        canStopHere(row) {
            return Boolean(this.pendingLevel(row)) && this.deepestLocation(row)?.kind !== 'pop';
        },

        // «Di PON 1 saja»: barang memang di titik ini, bukan di anaknya.
        stopHere(row) {
            const level = this.pendingLevel(row);
            if (!level || !this.canStopHere(row)) return Promise.resolve();
            if (!row.is_work) row.inherit = false;
            row.loc[level] = 'none';
            row.location_editing = false;
            row.manual_open = false;
            return this.levelChanged(row, level);
        },

        bootLocation(row) {
            if (row.location_mode === 'legacy') return this.loadAssets(row);
            if (!this.scope) return Promise.resolve();
            const next = LOCATION_LEVELS[this.rootDepth() + 1];
            const parent = row.loc[LOCATION_LEVELS[this.rootDepth()]];
            const loads = [this.loadAssets(row)];
            if (next) loads.push(this.loadLevel(row, next, parent));
            return Promise.all(loads);
        },

        async loadLevel(row, level, parent) {
            if (!this.locationOptionsUrl || typeof fetch === 'undefined') return;
            const state = row.levels[level];
            state.loading = true;
            try {
                const url = new URL(this.locationOptionsUrl, window.location.origin);
                url.searchParams.set('level', level);
                if (parent !== undefined && parent !== '') url.searchParams.set('parent', parent);
                const response = await fetch(url, { headers: { Accept: 'application/json' } });
                const data = response.ok ? await response.json() : { options: [], allow_none: false, disabled: true };
                Object.assign(state, { options: data.options, allow_none: data.allow_none, disabled: data.disabled, partial: false });
            } finally {
                state.loading = false;
            }
        },

        // Saudara pilihan hasil pencarian dimuat saat dropdown disentuh.
        ensureOptions(row, level) {
            const state = row.levels[level];
            if (!state.partial || this.levelLocked(row, level)) return;
            const depth = LOCATION_LEVELS.indexOf(level);
            this.loadLevel(row, level, depth > 0 ? row.loc[LOCATION_LEVELS[depth - 1]] : '');
        },

        assetLocation(row) {
            if (row.location_mode === 'legacy') return row.network_node_id ? { kind: 'node', id: row.network_node_id } : null;
            return this.deepestLocation(row);
        },

        async loadAssets(row) {
            const location = this.assetLocation(row);
            if (!location || !this.locationAssetsUrl || typeof fetch === 'undefined') return;
            const url = new URL(this.locationAssetsUrl, window.location.origin);
            url.searchParams.set('kind', location.kind);
            url.searchParams.set('id', location.id);
            // Penanda muat: tanpa ini pesan "belum punya node anak" sempat
            // berkedip selama fetch berjalan (children masih kosong).
            row.assets_loading = true;
            try {
                const response = await fetch(url, { headers: { Accept: 'application/json' } });
                if (response.ok) row.assets = { ...emptyAssets(), ...(await response.json()) };
            } finally {
                row.assets_loading = false;
            }
        },

        // "Cari lokasi" (L2): satu kotak ketik pengganti klik 4–6 dropdown.
        // Server membatasi ke scope task dan maksimal 20 hasil.
        async searchLocation(row) {
            const term = String(row.search.q || '').trim();
            if (term.length < SEARCH_MIN_LENGTH || !this.locationSearchUrl || typeof fetch === 'undefined') {
                row.search.results = [];
                row.search.searched = false;
                return;
            }
            row.search.loading = true;
            try {
                const url = new URL(this.locationSearchUrl, window.location.origin);
                url.searchParams.set('q', term);
                if (row.location_mode === 'legacy') url.searchParams.set('any', '1');
                const response = await fetch(url, { headers: { Accept: 'application/json' } });
                if (String(row.search.q || '').trim() !== term) return; // ketikan sudah berubah
                row.search.results = response.ok ? (await response.json()).options : [];
                row.search.searched = true;
                row.search.open = true;
            } finally {
                row.search.loading = false;
            }
        },

        applyLocation(row, option) {
            row.search = emptySearch();
            row.location_editing = false;
            row.manual_open = false;
            this.reviewing = false;
            if (row.location_mode === 'legacy') {
                row.network_node_id = String(option.id);
                row.legacy_label = option.label;
                row.legacy_type = option.type || '';
                row.legacy_type_id = option.type_id ? String(option.type_id) : '';
                this.nodeChanged(row);
                row.assets = emptyAssets();
                return this.afterLocationChange(row, [this.loadAssets(row)]);
            }
            if (!option.path) return Promise.resolve();

            let deepest = -1;
            LOCATION_LEVELS.forEach((level, depth) => { if (option.path[level]) deepest = depth; });
            LOCATION_LEVELS.forEach((level, depth) => {
                if (depth <= this.rootDepth()) return;
                const picked = option.path[level];
                if (depth <= deepest && picked) {
                    row.loc[level] = String(picked.id);
                    row.levels[level] = levelState({ options: [{ id: picked.id, label: picked.label, type: picked.type ?? null }], partial: true });
                } else {
                    row.loc[level] = '';
                    row.levels[level] = levelState();
                }
            });
            this.clearDependents(row);
            const loads = [this.loadAssets(row)];
            if (deepest >= 0 && deepest < LOCATION_LEVELS.length - 1) {
                loads.push(this.loadLevel(row, LOCATION_LEVELS[deepest + 1], row.loc[LOCATION_LEVELS[deepest]]));
            }
            return this.afterLocationChange(row, loads);
        },

        // L5: koordinat titik kerja dari GPS perangkat, bukan diketik.
        // Pesan gagal ditaruh di baris itu sendiri (`row.gps_error`), BUKAN
        // `formError`: kotak formError ada di bawah form dekat tombol Kirim,
        // jadi dari posisi tombol GPS kegagalan tampak "tombol tidak bekerja".
        useMyPosition(row) {
            row.gps_error = '';
            // Browser menolak geolocation di halaman non-HTTPS (mis. buka
            // lewat http://IP-LAN) tanpa pernah menampilkan dialog izin.
            if (typeof window !== 'undefined' && window.isSecureContext === false) {
                row.gps_error = 'GPS hanya bisa dipakai bila halaman dibuka lewat HTTPS. Buka aplikasi dari alamat https:// atau isi koordinat manual.';
                return;
            }
            const geolocation = typeof navigator !== 'undefined' ? navigator.geolocation : null;
            if (!geolocation) {
                row.gps_error = 'Perangkat/browser ini tidak mendukung GPS. Isi koordinat manual.';
                return;
            }
            row.gps_loading = true;
            // Watchdog sendiri: `timeout` bawaan browser baru berjalan SETELAH
            // izin diberikan. Dialog izin yang belum dijawab/tersembunyi, atau
            // lokasi OS mati, membuat callback tidak pernah dipanggil → tombol
            // nyangkut disabled "Membaca GPS…" selamanya.
            let settled = false;
            const watchdog = setTimeout(() => {
                if (settled) return;
                settled = true;
                row.gps_loading = false;
                row.gps_error = 'Browser belum memberi lokasi. Jawab dialog izin lokasi (biasanya di address bar), pastikan lokasi perangkat menyala, lalu tekan tombol lagi.';
            }, GPS_WATCHDOG_MS);
            const done = (position) => {
                if (settled) return;
                settled = true;
                clearTimeout(watchdog);
                row.work_latitude = position.coords.latitude.toFixed(7);
                row.work_longitude = position.coords.longitude.toFixed(7);
                row.gps_loading = false;
            };
            const fail = (error) => {
                if (settled) return;
                settled = true;
                clearTimeout(watchdog);
                row.gps_loading = false;
                row.gps_error = gpsErrorMessage(error);
            };
            // Akurasi tinggi butuh satelit — di dalam ruangan/laptop sering
            // timeout. Gagal selain "izin ditolak" dicoba sekali lagi dengan
            // lokasi jaringan (WiFi/seluler) yang lebih cepat.
            geolocation.getCurrentPosition(done, (error) => {
                if (settled) return;
                if (error?.code === 1) {
                    fail(error);
                    return;
                }
                geolocation.getCurrentPosition(done, fail, { enableHighAccuracy: false, timeout: 8000, maximumAge: 60000 });
            }, { enableHighAccuracy: true, timeout: 8000, maximumAge: 0 });
        },

        deepestLocation(row) {
            if (row.location_mode !== 'hierarchy') return null;
            let found = null;
            for (const level of LOCATION_LEVELS) {
                const value = row.loc[level];
                if (value === '' || value === 'none') break;
                found = { kind: LEVEL_KIND[level], id: value };
            }
            return found;
        },

        deepestType(row) {
            let type = null;
            for (const level of LOCATION_LEVELS) {
                const value = row.loc[level];
                if (value === '' || value === 'none') break;
                type = row.levels[level].options.find((option) => String(option.id) === String(value))?.type ?? null;
            }
            return type;
        },

        locationLabel(row) {
            if (this.isCableAction(row)) return `Kabel ${this.cableLabel(row.infrastructure_cable_id)}`;
            if (row.location_mode !== 'hierarchy') return row.legacy_label || 'Lokasi belum dipilih';
            const parts = [];
            for (const level of LOCATION_LEVELS) {
                const value = row.loc[level];
                if (value === '' || value === 'none') break;
                parts.push(row.levels[level].options.find((option) => String(option.id) === String(value))?.label || value);
            }
            return parts.join(' → ') || 'Lokasi belum dipilih';
        },

        // Nilai yang dikirim server: hanya tingkat yang terisi (ID atau none).
        locationInputs(row) {
            const inputs = {};
            if (row.location_mode !== 'hierarchy') return inputs;
            for (const level of LOCATION_LEVELS) {
                const value = row.loc[level];
                if (value === '') break;
                inputs[`loc_${level}`] = value;
                if (value === 'none') break;
            }
            return inputs;
        },

        locationError(row) {
            if (row.location_mode !== 'hierarchy') return '';
            for (let depth = this.rootDepth() + 1; depth < LOCATION_LEVELS.length; depth++) {
                const level = LOCATION_LEVELS[depth];
                const value = row.loc[level];
                if (value === 'none') return '';
                if (value === '') {
                    if (!this.levelEnabled(row, level)) return '';
                    return this.deepestLocation(row)?.kind === 'pop'
                        ? `${LEVEL_LABELS[level]} belum dipilih — cari lokasinya.`
                        : `${LEVEL_LABELS[level]} belum dipilih — cari ${LEVEL_LABELS[level]}-nya, atau pilih «Di ${this.locationHere(row)} saja».`;
                }
            }
            return '';
        },

        isCableAction(row) {
            return CABLE_ACTIONS.includes(row.action_type);
        },

        cableOf(id) {
            return (this.cables || []).find((cable) => String(cable.id) === String(id)) || null;
        },

        cableLabel(id) {
            return this.cableOf(id)?.label || 'Kabel belum dipilih';
        },
        mode: config.materialAction ? 'correction' : rows.length ? 'actions' : config.taskType === 'oreq' ? 'none' : 'actions',
        summary: config.summary || '',
        customerModemChoice: config.customerModemChoice || 'tidak_ganti',
        customerRoll: String(config.customerRoll || ''),
        correction: {
            action: config.materialAction || '',
            source: String(config.materialSource || ''),
            qty: config.materialQty || '',
            reason: config.materialReason || '',
            node: String(config.materialNode || ''),
            node_label: config.materialNodeLabel || '',
            roll: String(config.materialRoll || ''),
        },
        // Sumber koreksi & lokasi target koreksi dicari di server (L3), bukan
        // seluruh riwayat DEPLOY Cabang yang ditanam di halaman.
        sources: config.materialSource && config.materialSourceLabel
            ? [{ id: config.materialSource, label: config.materialSourceLabel }]
            : [],
        sourceSearch: '',
        correctionNodeSearch: initLocation({ action_key: 'correction-node', location_mode: 'legacy', network_node_id: '' }, null),
        reviewing: false,
        submitting: false,
        formError: '',
        planNotice: '',
        notDone: Boolean(config.notDoneReason),
        notDoneReason: config.notDoneReason || '',
        autoFilling: false,
        openKey: '',
        showAllActions: false,
        // Lokasi kerja yang dikunci FOP ke titik tertentu (lebih dalam dari
        // Cabang) cukup ditampilkan satu baris; scope sebatas Cabang tetap
        // membuka pemilih karena teknisi memang harus memilih titiknya.
        workEditing: !(scope && scope.depth > 0),
        // Koreksi material & "Titik jaringan lama" jarang dipakai → di balik
        // "Opsi lanjutan", kecuali form kembali dalam salah satu mode itu.
        showAdvanced: Boolean(config.materialAction) || rows.some((row) => row.location_mode === 'legacy'),
        showModes: false,

        actionNames: {
            inspect: 'Periksa lokasi',
            install: 'Pasang barang jaringan',
            retrieve: 'Cabut perangkat ber-SN',
            replace: 'Ganti perangkat ber-SN',
            port_connect: 'Sambung port antar node',
            port_release: 'Lepas sambungan port',
            cable_install: 'Pasang kabel',
            cable_repair: 'Perbaikan kabel',
            cable_dismantle: 'Bongkar kabel',
        },

        actionHints: {
            inspect: 'Catat kondisi node atau port. Stok tidak berubah.',
            install: 'Pilih satu barang dari Gudang yang ditinggal di titik jaringan.',
            retrieve: 'SN lama kembali ke custody teknisi.',
            replace: 'Cabut SN lama dan pasang SN baru pada lokasi yang sama.',
            port_connect: 'Hubungkan port asal dengan port pada node anak.',
            port_release: 'Putuskan sambungan port yang sedang dipakai.',
            cable_install: 'Tarik kabel dari ujung A ke ujung B (Master Kabel) dan catat meter roll yang dipakai.',
            cable_repair: 'Perbaiki kabel yang gangguan; meter tambahan opsional.',
            cable_dismantle: 'Kabel dilepas dari lapangan; status kabel menjadi dibongkar.',
        },

        stockEffects: {
            inspect: 'Stok tidak berubah.',
            install: 'Barang keluar dari custody tim dan tercatat di lokasi ini.',
            retrieve: 'SN dicabut dan menunggu pemeriksaan Gudang.',
            replace: 'SN lama dicabut; SN baru keluar dari custody tim.',
            port_connect: 'Stok tidak berubah; port menjadi terhubung.',
            port_release: 'Stok tidak berubah; port dibebaskan.',
            cable_install: 'Meter keluar dari roll tim dan tercatat milik kabel; kabel menjadi aktif.',
            cable_repair: 'Kabel kembali aktif; meter tambahan (bila ada) tercatat milik kabel.',
            cable_dismantle: 'Kabel berstatus dibongkar.',
        },

        newKey() {
            if (globalThis.crypto?.randomUUID) return globalThis.crypto.randomUUID();
            return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (char) => {
                const value = Math.floor(Math.random() * 16);
                return (char === 'x' ? value : (value & 3) | 8).toString(16);
            });
        },

        setMode(mode) {
            this.mode = mode;
            this.reviewing = false;
            this.formError = '';
            if (mode === 'correction' && this.sources.length <= 1) this.searchSources();
        },

        addAction(type) {
            this.mode = 'actions';
            const row = initLocation({
                action_key: this.newKey(),
                action_type: type,
                network_node_id: '',
                material_kind: 'serial',
                result_note: '',
                // Kabel yang dijadwalkan FOP jadi pilihan awal.
                infrastructure_cable_id: CABLE_ACTIONS.includes(type) ? (this.scopeCableId || '') : '',
            }, this.scope);
            this.rows.push(row);
            const added = this.rows[this.rows.length - 1];
            if (this.hasWorkLocation()) {
                added.inherit = true;
                this.copyLocation(this.work, added);
            } else {
                this.bootLocation(added);
            }
            this.reviewing = false;
            // Isian otomatis dari rencana FOP tidak menggulung halaman saat dibuka.
            if (!this.autoFilling) {
                this.openKey = added.action_key;
                this.$nextTick?.(() => this.$refs.actionList?.lastElementChild?.scrollIntoView({ behavior: 'smooth', block: 'center' }));
            }
            return added;
        },

        setLocationMode(row, mode) {
            row.location_mode = mode;
            row.network_node_id = '';
            row.legacy_label = '';
            row.search = emptySearch();
            this.clearDependents(row);
            this.reviewing = false;
            if (mode === 'hierarchy') return this.afterLocationChange(row, [this.bootLocation(row)]);
            return this.afterLocationChange(row, []);
        },

        // Minimal satu baris berjenis tindakan FOP harus tetap ada.
        canRemove(row) {
            if (this.rows.length < 2) return false;
            const planned = this.plan?.action_type;
            return row.action_type !== planned || this.rows.filter((item) => item.action_type === planned).length > 1;
        },

        removeAction(index) {
            const [removed] = this.rows.splice(index, 1);
            if (removed && this.isOpen(removed)) this.openKey = '';
            this.reviewing = false;
        },

        isCard(row) {
            return row.location_mode === 'legacy' && row.legacy_type === 'olt_card';
        },

        nodeChanged(row) {
            row.old_serial_id = '';
            row.serial_id = '';
            row.port_id = '';
            row.target_node_id = '';
            row.target_port_id = '';
            if (this.isCard(row)) row.material_kind = 'serial';
            this.reviewing = false;
        },

        serialsFor(row) {
            if (row.location_mode === 'hierarchy') {
                // Barang baru hanya yang cocok dengan lokasi akhir menurut
                // "Dipasang di" Master Barang — aturan sama dengan
                // InventoryService::assertSerialItemFitsLocation():
                // "Semua node" (posisi Node/kosong tanpa tipe) = node mana pun
                // termasuk OLT, Slot, dan PON (keputusan user 2026-11-26).
                const location = this.deepestLocation(row);
                if (!location || location.kind === 'pop') return [];
                const type = this.deepestType(row);
                const anyNode = (serial) => (!serial.location_kind || serial.location_kind === 'node') && !serial.item_node_type_code;
                return this.serials.filter((serial) => {
                    if (anyNode(serial) && ['node', 'slot', 'port'].includes(location.kind)) return true;
                    if (location.kind === 'node') return (serial.location_kind || 'node') === 'node' && serial.item_node_type_code === type;
                    return serial.location_kind === location.kind;
                });
            }
            if (!row.network_node_id) return [];
            return this.serials.filter((serial) => row.legacy_type === 'olt_card'
                ? String(serial.item_node_type_id) === String(row.legacy_type_id)
                : !serial.item_node_type_id || String(serial.item_node_type_id) === String(row.legacy_type_id));
        },

        // SN baru dipilih dua langkah: Kategori → Barang di kategori itu
        // (permintaan user 2026-11-25). Tim bisa bawa puluhan SN; satu daftar
        // panjang Router/SFP/Switch campur bikin salah pilih. Saringan lokasi
        // tetap dari `serialsFor()` — kategori cuma penyempit tampilan, TIDAK
        // dikirim ke server (server tetap memvalidasi `serial_id` saja).
        serialCategoryLabel(serial) {
            return serial.category || SERIAL_CATEGORY_FALLBACK;
        },

        serialCategoriesFor(row) {
            const labels = [...new Set(this.serialsFor(row).map((serial) => this.serialCategoryLabel(serial)))];
            return labels.sort((a, b) => (a === SERIAL_CATEGORY_FALLBACK) - (b === SERIAL_CATEGORY_FALLBACK) || a.localeCompare(b, 'id'));
        },

        // Kategori efektif: pilihan user bila masih tersedia di lokasi ini;
        // kalau belum dipilih, turunkan dari SN terpilih (balik dari gagal
        // validasi, old() cuma bawa serial_id) atau otomatis bila cuma satu.
        serialCategoryOf(row) {
            const categories = this.serialCategoriesFor(row);
            if (row.serial_category && categories.includes(row.serial_category)) return row.serial_category;
            const selected = this.serials.find((serial) => String(serial.id) === String(row.serial_id));
            if (selected && categories.includes(this.serialCategoryLabel(selected))) return this.serialCategoryLabel(selected);
            return categories.length === 1 ? categories[0] : '';
        },

        serialsInCategory(row) {
            const category = this.serialCategoryOf(row);
            if (!category) return [];
            return this.serialsFor(row).filter((serial) => this.serialCategoryLabel(serial) === category);
        },

        serialCategoryChanged(row, category) {
            row.serial_category = category;
            row.serial_id = '';
        },

        // SN yang terpasang TEPAT di lokasi terpilih (kedua mode) — dari
        // endpoint aset lokasi, bukan daftar SN se-Cabang.
        serialsAt(row) {
            return (row.assets?.direct || []).map((serial) => ({ id: serial.id, label: `${serial.item || 'Aset'} · SN ${serial.serial_number}` }));
        },

        // Port node lama (network_node_ports) — node terdalam di mode
        // hierarki (mis. ODP di bawah PON) atau titik lama yang dipilih.
        portNodeId(row) {
            const location = this.assetLocation(row);
            return location?.kind === 'node' ? location.id : '';
        },

        filterPorts(ports, type) {
            return (ports || []).filter((port) => (type === 'port_connect' ? !port.used : type === 'port_release' ? port.used : true));
        },

        portsAt(row, type) {
            return this.portNodeId(row) ? this.filterPorts(row.assets?.ports, type) : [];
        },

        // Node tujuan = anak langsung node ASAL (`portNodeId`) — server yang
        // mengirim daftar anak lokasi itu, jadi tidak bergantung pada kolom
        // `network_node_id` yang di mode hierarki selalu kosong (bug
        // ADHOC-302).
        targetNodes(row) {
            return this.portNodeId(row) ? (row.assets?.children || []) : [];
        },

        targetPorts(row) {
            const target = this.targetNodes(row).find((node) => String(node.id) === String(row.target_node_id));
            return this.filterPorts(target?.ports, 'port_connect');
        },

        // `moves` = ODP lain satu PON (ODP bertingkat, ADHOC-325): menyambung
        // ke sini memindah induknya ke ODP asal. Ditandai di opsi supaya
        // teknisi tahu bedanya dengan anak yang sudah ada.
        targetNodeLabel(node) {
            return node.moves ? `${node.label} (ODP satu PON)` : node.label;
        },

        targetMoveNotice(row) {
            const target = this.targetNodes(row).find((node) => String(node.id) === String(row.target_node_id));
            if (!target?.moves) return '';
            return `Setelah disimpan, ${target.label.split(' · ')[0]} tercatat disuplai dari ODP lokasi ini — induknya di Master Node ikut pindah ke sini.`;
        },

        // Kenapa dropdown "Sambung kabel antar node" kosong — dulu teknisi
        // cuma melihat dropdown kosong tanpa alasan (temuan user 2026-11-24,
        // TASK-20261124-000327). Sejak ADHOC-325 ODP lain satu PON ikut jadi
        // calon tujuan (ODP bertingkat), jadi kosong di ODP = memang tidak
        // ada ODP lain yang bisa disuplai.
        portConnectHint(row) {
            if (row.action_type !== 'port_connect' || row.assets_loading) return '';
            const location = this.assetLocation(row);
            if (!location) return '';
            if (location.kind === 'port' || location.kind === 'slot') {
                return 'Sambungan PON ke ODP sudah tercatat otomatis, tidak perlu disambung manual. Untuk kabel ODP ke ODP, pilih ODP asal kabel sebagai lokasi.';
            }
            if (location.kind !== 'node') {
                return 'Sambung kabel hanya dari node yang punya port (mis. ODC/ODP). Pilih lokasi sampai node tersebut.';
            }
            const ports = row.assets?.ports || [];
            if (!ports.length) return 'Node ini tidak punya port terdaftar. Tambahkan port di Master Node dulu.';
            if (!this.filterPorts(ports, 'port_connect').length) return 'Semua port node ini sudah terpakai.';
            const children = row.assets?.children || [];
            if (!children.length) {
                return 'Tidak ada node tujuan: node ini belum punya anak, dan tidak ada ODP lain di PON yang sama yang belum disuplai kabel lain.';
            }
            if (!children.some((node) => this.filterPorts(node.ports, 'port_connect').length)) {
                return 'Semua node tujuan tidak punya port kosong.';
            }
            return '';
        },

        optionName(options, id) {
            return (options || []).find((option) => String(option.id) === String(id))?.label || 'Belum dipilih';
        },

        // Roll yang terisi di baris kabel (entri kosong diabaikan).
        rollEntries(row) {
            return (row.rolls || []).filter((entry) => entry.roll_id || Number(entry.meters) > 0);
        },

        rollMeters(row) {
            return this.rollEntries(row).reduce((total, entry) => total + (Number(entry.meters) || 0), 0);
        },

        // Kode roll saja (bukan label dropdown "… · sisa 1.000 m") — sisa stok
        // bukan bagian dari yang dikerjakan (T2 ADHOC-331).
        rollCode(rollId) {
            const roll = (this.rolls || []).find((option) => String(option.id) === String(rollId));
            return roll ? (roll.code || roll.label) : 'roll belum dipilih';
        },

        // "230 m (DC-12C-20261107 150 m, DC-12C-20261110 80 m)" — satu roll
        // cukup "150 m dari DC-12C-20261107".
        rollsSummary(row) {
            const entries = this.rollEntries(row);
            if (!entries.length) return '';
            const meters = (value) => `${Number(value) || 0} m`;
            if (entries.length === 1) return `${meters(entries[0].meters)} dari ${this.rollCode(entries[0].roll_id)}`;
            return `${meters(this.rollMeters(row))} (${entries.map((entry) => `${this.rollCode(entry.roll_id)} ${meters(entry.meters)}`).join(', ')})`;
        },

        addRoll(row) {
            row.rolls.push({ roll_id: '', meters: '' });
            this.reviewing = false;
        },

        removeRoll(row, index) {
            row.rolls.splice(index, 1);
            if (!row.rolls.length) row.rolls.push({ roll_id: '', meters: '' });
            this.reviewing = false;
        },

        // Meter roll dipakai seluruh baris laporan — satu roll bisa terbagi
        // ke beberapa kabel, jadi sisa dicek gabungan, bukan per baris.
        rollUsage(rollId) {
            return this.rows.filter((row) => this.isCableAction(row))
                .flatMap((row) => this.rollEntries(row))
                .filter((entry) => String(entry.roll_id) === String(rollId))
                .reduce((total, entry) => total + (Number(entry.meters) || 0), 0);
        },

        // Batas input meter satu entri = sisa roll (roll baru = panjang roll,
        // mis. 1.000 m) dikurangi meter roll yang sama di entri lain laporan
        // ini. '' bila roll belum dipilih / sisa tidak diketahui → tanpa batas.
        // Penjaga akhir tetap server: InventoryService::consumeInfrastructureRoll().
        rollMaxMeters(entry) {
            const roll = (this.rolls || []).find((option) => String(option.id) === String(entry.roll_id));
            if (!entry.roll_id || roll?.remaining === undefined) return '';
            const others = this.rollUsage(entry.roll_id) - (Number(entry.meters) || 0);
            return Math.max(0, Math.round((Number(roll.remaining) - others) * 100) / 100);
        },

        cableRollError(row) {
            const entries = this.rollEntries(row);
            if (row.action_type === 'cable_install' && !entries.length) return 'pilih roll dan isi meter kabel yang dipasang.';
            if (entries.some((entry) => !entry.roll_id || Number(entry.meters) <= 0)) {
                return row.action_type === 'cable_install'
                    ? 'pilih roll dan isi meter kabel yang dipasang.'
                    : 'roll dan meter tambahan diisi berpasangan.';
            }
            const ids = entries.map((entry) => String(entry.roll_id));
            if (new Set(ids).size !== ids.length) return 'roll yang sama dipilih dua kali — gabungkan meternya.';
            for (const id of ids) {
                const roll = (this.rolls || []).find((option) => String(option.id) === id);
                if (roll?.remaining !== undefined && this.rollUsage(id) > Number(roll.remaining) + 0.005) {
                    return `meter roll ${this.rollCode(id)} melebihi sisanya (${roll.remaining} m).`;
                }
            }
            return '';
        },

        installedRolls(row) {
            return this.cableOf(row.infrastructure_cable_id)?.installed || [];
        },

        returnsSummary(row) {
            const parts = this.installedRolls(row)
                .filter((stock) => Number(row.returnMeters[stock.roll_id]) > 0)
                .map((stock) => `${Number(row.returnMeters[stock.roll_id])} m dari ${stock.code}`);
            return parts.length ? `kembali ${parts.join(', ')}` : '';
        },

        // Layar Tinjau. Baris kabel: lokasinya ya kabel itu sendiri, jadi
        // "lokasi · barang" menulis namanya dua kali — pakai bentuk ringkas
        // (nama tanpa status, lalu roll & meter).
        reviewDetail(row) {
            return this.isCableAction(row) ? this.rowSummary(row) : `${this.locationLabel(row)} · ${this.assetSummary(row)}`;
        },

        assetSummary(row) {
            if (this.isCableAction(row)) {
                const cable = this.cableLabel(row.infrastructure_cable_id);
                const rolls = this.rollsSummary(row);
                return rolls ? `${cable} · ${rolls}` : cable;
            }
            if (row.action_type === 'install') {
                if (row.material_kind === 'quantity') return `${this.optionName(this.items, row.item_id)} · ${row.qty || 0} unit`;
                return this.optionName(this.serials, row.serial_id);
            }
            if (row.action_type === 'retrieve') return this.optionName(this.serialsAt(row), row.old_serial_id);
            if (row.action_type === 'replace') {
                return `${this.optionName(this.serialsAt(row), row.old_serial_id)} → ${this.optionName(this.serials, row.serial_id)}`;
            }
            if (row.action_type === 'port_connect') {
                return `Port ${this.optionName(row.assets?.ports, row.port_id)} → ${this.optionName(this.targetNodes(row), row.target_node_id)}, port ${this.optionName(this.targetPorts(row).concat(this.targetNodes(row).flatMap((node) => node.ports || [])), row.target_port_id)}`;
            }
            if (row.action_type === 'port_release' || row.port_id) return `Port ${this.optionName(row.assets?.ports, row.port_id)}`;
            return 'Tanpa perubahan stok';
        },

        async searchSources() {
            if (!this.materialSourcesUrl || typeof fetch === 'undefined') return;
            const url = new URL(this.materialSourcesUrl, window.location.origin);
            const term = String(this.sourceSearch || '').trim();
            if (term) url.searchParams.set('q', term);
            const response = await fetch(url, { headers: { Accept: 'application/json' } });
            if (String(this.sourceSearch || '').trim() !== term) return;
            const options = response.ok ? (await response.json()).options : [];
            // Pilihan yang sudah dipilih tetap ada di daftar walau tidak cocok kata kunci baru.
            const picked = this.sources.find((source) => String(source.id) === String(this.correction.source));
            this.sources = picked && !options.some((source) => String(source.id) === String(picked.id)) ? [picked, ...options] : options;
        },

        applyCorrectionNode(option) {
            this.correction.node = String(option.id);
            this.correction.node_label = option.label;
            this.correctionNodeSearch.search = emptySearch();
            this.reviewing = false;
        },

        validate() {
            if (this.notDone && !this.notDoneReason.trim()) return 'Isi alasan tindakan tidak dikerjakan.';
            if (!this.summary.trim()) return 'Isi ringkasan pekerjaan terlebih dahulu.';
            if (this.mode === 'actions' && this.rows.length === 0) {
                return 'Tambahkan tindakan yang dilakukan, atau pilih Tanpa tindakan jaringan.';
            }
            if (this.mode === 'correction') {
                if (!this.correction.action || !this.correction.source) return 'Pilih jenis koreksi dan transaksi asal.';
                if (this.correction.qty === '' || Number(this.correction.qty) < (this.correction.action === 'retrieve' ? 0.01 : 0)) {
                    return 'Isi jumlah material yang benar.';
                }
                if (this.correction.action === 'correct' && !this.correction.node) return 'Pilih lokasi pencatatan yang benar.';
                if (!this.correction.reason.trim()) return 'Jelaskan alasan koreksi atau pencabutan.';
            }
            if (this.mode !== 'actions') return '';
            for (let index = 0; index < this.rows.length; index++) {
                const error = this.rowError(this.rows[index]);
                if (error) {
                    // Baris bermasalah dibuka supaya isiannya langsung terlihat.
                    this.openKey = this.rows[index].action_key;
                    return `Tindakan ${index + 1}: ${error}`;
                }
            }
            return '';
        },

        // Pesan kesalahan satu baris tindakan, tanpa awalan "Tindakan N".
        // Dipakai validate() dan penanda ✓/⚠ di ringkasan baris tertutup.
        rowError(row) {
            if (this.isCableAction(row)) {
                if (!row.infrastructure_cable_id) return 'pilih kabel yang dikerjakan.';
                if (row.action_type !== 'cable_dismantle') {
                    const rollError = this.cableRollError(row);
                    if (rollError) return rollError;
                } else {
                    const over = this.installedRolls(row).find((stock) => Number(row.returnMeters[stock.roll_id]) > stock.meters);
                    if (over) return `meter kembali ${over.code} melebihi yang tercatat (${over.meters} m).`;
                }
                // Sama dengan InfrastructureCableService::repair(): perbaikan hanya
                // untuk kabel terpasang. Dulu baris tampil ✓ lalu ditolak server
                // setelah Kirim (ditemukan saat uji alur FO putus, ADHOC-330).
                const cable = this.cableOf(row.infrastructure_cable_id);
                if (row.action_type === 'cable_repair' && cable?.status && !INSTALLED_CABLE_STATUSES.includes(cable.status)) {
                    return 'kabel ini belum terpasang — catat lewat «Pasang kabel», bukan perbaikan.';
                }
                return '';
            }
            const needsLocation = this.taskType === 'infr' || row.action_type !== 'inspect';
            if (row.location_mode === 'hierarchy') {
                const error = this.locationError(row);
                if (error && (needsLocation || this.deepestLocation(row))) return error;
                if (row.action_type === 'install' && row.material_kind === 'serial' && this.deepestLocation(row)?.kind === 'pop') {
                    return 'aset ber-SN tidak dipasang langsung di POP Cabang — pilih Mini POP atau perangkat.';
                }
                // ADHOC-332 K4 — sama dengan InventoryService::deployQuantityAt().
                if (row.action_type === 'install' && row.material_kind === 'quantity' && ['pop', 'mini_pop'].includes(this.deepestLocation(row)?.kind)) {
                    return 'barang qty tidak dipasang langsung di POP — pilih node/perangkat tempat barang dipasang.';
                }
            } else if ((!row.network_node_id && needsLocation)
                || (row.port_id && !row.network_node_id)) return 'pilih titik jaringan.';
            if (row.action_type === 'install') {
                if (this.isCard(row) && row.material_kind !== 'serial') return 'kartu OLT harus memakai SN.';
                if (row.material_kind === 'serial' && !row.serial_id) return 'pilih SN barang yang dipasang.';
                if (row.material_kind === 'quantity' && (!row.item_id || Number(row.qty) <= 0)) return 'pilih barang dan isi jumlahnya.';
            }
            if (['retrieve', 'replace'].includes(row.action_type) && !row.old_serial_id) return 'pilih SN lama pada lokasi ini.';
            if (row.action_type === 'replace' && !row.serial_id) return 'pilih SN pengganti.';
            if (['port_connect', 'port_release'].includes(row.action_type) && !row.port_id) return 'pilih port asal.';
            if (row.action_type === 'port_connect' && (!row.target_node_id || !row.target_port_id)) {
                return 'pilih node dan port tujuan.';
            }
            // L5: catatan hasil per tindakan opsional — ringkasan laporan
            // di atas sudah wajib (server juga menerima kosong).
            return '';
        },

        review() {
            this.formError = this.validate();
            if (this.formError) {
                this.$nextTick(() => this.$refs.formError?.scrollIntoView({ behavior: 'smooth', block: 'center' }));
                return;
            }
            this.reviewing = true;
            this.$nextTick(() => this.$refs.review?.scrollIntoView({ behavior: 'smooth', block: 'start' }));
        },

        submit() {
            if (this.submitting) return;
            if (!this.reviewing) {
                this.review();
                return;
            }
            this.formError = this.validate();
            if (this.formError) {
                this.reviewing = false;
                return;
            }
            this.submitting = true;
            this.$refs.form.submit();
        },
    };
}
