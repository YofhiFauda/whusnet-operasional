/*
 * Rantai dependensi checkbox Role Matrix (resources/views/roles/matrix.blade.php).
 *
 * File ini SENGAJA script klasik (bukan modul ES, tanpa import/export) dan
 * disisipkan inline ke halaman matrix lewat file_get_contents — bukan entry
 * Vite. Alasannya: handler matrix dipanggil dari `onclick=`/`onchange=` dan
 * `window.onPageReady`, yang harus sudah punya fungsi ini saat halaman (atau
 * body hasil hx-boost) dieksekusi; modul Vite dimuat deferred dan urutannya
 * tidak terjamin. Logikanya murni (tanpa DOM) supaya bisa dites lewat
 * `node --test tests/role-matrix-dependencies.test.mjs`.
 *
 * BUG YANG DIPERBAIKI (2026-11-30): dulu begitu halaman dibuka, semua izin
 * anak yang `.view` fitur induknya tidak dicentang langsung di-uncheck +
 * disabled tanpa pesan. Checkbox disabled tidak ikut terkirim, lalu
 * RoleManagementService::syncPermissions() memakai sync() ⇒ izin yang sudah
 * dipegang role (dari seeder, mis. CustomerTimelineFeatureSeeder, atau
 * pengaturan lama) HILANG cukup dengan membuka matrix lalu menekan Simpan —
 * padahal di server izin itu berlaku tanpa `.view` induk
 * (EffectiveAccessService tidak mensyaratkannya).
 *
 * Aturan sekarang:
 * - Izin yang SUDAH dipegang saat halaman dibuka (`held`) tidak pernah dibuang
 *   diam-diam: tetap tercentang & terkirim, cuma ditandai `orphan` (peringatan
 *   "Lihat induk belum dicentang") supaya admin sadar.
 * - Pengunci "wajib centang Lihat induk dulu" tetap berlaku untuk izin yang
 *   BELUM dipegang — perilaku UI lama tidak berubah untuk pemberian baru.
 * - Uncheck berantai cuma terjadi atas tindakan admin sendiri: meng-uncheck
 *   `.view` induk (atau "Hapus Semua") melepas status `held` turunannya lewat
 *   releaseHeldUnder(), baru setelah itu ikut di-uncheck.
 */
(function (root) {
    'use strict';

    /**
     * @typedef {Object} MatrixItem
     * @property {string} featureId
     * @property {string} parentFeatureId  '' kalau fitur akar
     * @property {boolean} isView
     * @property {boolean} independent     channel QR/Portal — lepas dari rantai
     * @property {boolean} checked
     * @property {boolean} held            dipegang saat halaman dibuka & belum dilepas admin
     * @property {boolean} [disabled]
     * @property {boolean} [orphan]
     */

    function buildIndex(items) {
        const viewByFeature = new Map();
        const parentByFeature = new Map();
        items.forEach((item) => {
            if (item.isView && !viewByFeature.has(item.featureId)) {
                viewByFeature.set(item.featureId, item);
            }
            parentByFeature.set(item.featureId, item.parentFeatureId || '');
        });

        return { viewByFeature, parentByFeature };
    }

    // Sama dengan isFeatureViewChecked() lama: fitur tanpa checkbox `.view`
    // dianggap terbuka dan rantai berhenti di situ.
    function isFeatureViewActive(featureId, index) {
        if (!featureId) {
            return true;
        }
        const viewItem = index.viewByFeature.get(featureId);
        if (!viewItem) {
            return true;
        }
        if (!viewItem.checked || viewItem.disabled) {
            return false;
        }

        return isFeatureViewActive(viewItem.parentFeatureId, index);
    }

    /**
     * Hitung checked/disabled/orphan tiap item. Item diubah di tempat dan
     * juga dikembalikan.
     *
     * Urutan pemrosesan mengikuti array (= urutan DOM: induk dirender sebelum
     * anak), sama seperti implementasi lama.
     *
     * @param {MatrixItem[]} items
     * @returns {MatrixItem[]}
     */
    function resolveRoleMatrixDependencies(items) {
        const index = buildIndex(items);

        items.forEach((item) => {
            item.orphan = false;

            if (item.independent || !item.parentFeatureId) {
                item.disabled = false;
                return;
            }

            if (isFeatureViewActive(item.parentFeatureId, index)) {
                item.disabled = false;
                return;
            }

            if (item.held && item.checked) {
                // Sudah dipegang role — jangan dibuang, cukup diberi tanda.
                item.disabled = false;
                item.orphan = true;
                return;
            }

            item.checked = false;
            item.disabled = true;
        });

        return items;
    }

    /**
     * Admin meng-uncheck `.view` fitur `featureId` ⇒ seluruh izin turunannya
     * kehilangan perlindungan `held`, sehingga resolve berikutnya ikut
     * meng-uncheck-nya (perilaku berantai lama, kini hanya atas tindakan admin).
     *
     * @param {MatrixItem[]} items
     * @param {string|null} featureId  null = lepas semua (mis. "Hapus Semua")
     */
    function releaseHeldUnder(items, featureId) {
        if (featureId === null) {
            items.forEach((item) => { item.held = false; });
            return items;
        }

        const index = buildIndex(items);
        const target = String(featureId);
        items.forEach((item) => {
            let current = item.parentFeatureId || '';
            const seen = new Set();
            while (current && !seen.has(current)) {
                if (current === target) {
                    item.held = false;
                    return;
                }
                seen.add(current);
                current = index.parentByFeature.get(current) || '';
            }
        });

        return items;
    }

    root.resolveRoleMatrixDependencies = resolveRoleMatrixDependencies;
    root.releaseRoleMatrixHeldUnder = releaseHeldUnder;
})(typeof window !== 'undefined' ? window : globalThis);
