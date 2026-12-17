/* Dropdown yang bisa diklik DAN dicari, dipasang DI ATAS <select> asli
   (komponen Blade `x-select-search`). Dipakai dropdown Paket Internet dan
   Kategori Issue (form Buat Tiket).

   Kenapa membungkus <select>, bukan menggantinya dengan input hidden seperti
   `x-combobox`: banyak skrip halaman yang sudah membaca <select> paket
   langsung — `data-price` untuk rincian harga (Registrasi/Edit/Survey),
   toggle FAB, `openPackageChangeModal()`/`loadPackagePreview()`, kartu
   `x-package-summary`. Select tetap jadi sumber nilai form; komponen ini
   cuma menulis `select.value` lalu memicu `change` (bubbles), jadi semua
   listener lama jalan tanpa diubah. Tanpa JS, select bawaan tetap tampil. */

/** Normalisasi untuk pencarian: huruf kecil, titik ribuan dibuang
 *  ("138.000" cocok dengan ketikan "138000" maupun "138"). */
export function normalize(text) {
    return String(text ?? '').toLowerCase().replace(/(\d)\.(?=\d{3}\b)/g, '$1');
}

/** Setiap kata ketikan wajib ada (AND) di label atau nama grup opsi. */
export function filterOptions(options, query) {
    const tokens = normalize(query).trim().split(/\s+/).filter(Boolean);

    if (tokens.length === 0) {
        return options;
    }

    return options.filter((option) => {
        const haystack = normalize(`${option.label} ${option.group ?? ''}`);

        return tokens.every((token) => haystack.includes(token));
    });
}

/** Kelompokkan opsi (urutan asli dipertahankan) untuk header <optgroup>. */
export function groupOptions(options) {
    const groups = [];

    for (const option of options) {
        const last = groups[groups.length - 1];

        if (last && last.group === option.group) {
            last.options.push(option);
        } else {
            groups.push({ group: option.group, options: [option] });
        }
    }

    return groups;
}

/** Opsi yang bisa dipilih dari <select>: placeholder (value kosong) dan
 *  opsi disabled dilewati. */
export function readSelectOptions(select) {
    return Array.from(select.options)
        .filter((option) => option.value !== '' && !option.disabled)
        .map((option) => ({
            value: option.value,
            label: option.textContent.trim(),
            group: option.parentElement?.tagName === 'OPTGROUP' ? option.parentElement.label : '',
        }));
}

export function selectSearch(config = {}) {
    return {
        open: false,
        query: '',
        active: 0,
        options: [],
        selectedLabel: '',
        inputClass: '',
        // Saat terbuka: petunjuk cari. Saat tertutup & kosong: teks opsi
        // placeholder milik select ("Pilih Paket Internet", dst.).
        searchHint: config.searchHint ?? 'Ketik untuk mencari…',
        emptyLabel: '',
        uid: `select-search-${Math.random().toString(36).slice(2, 9)}`,

        init() {
            const select = this.select();

            if (!select) {
                return;
            }

            // Salin gaya select (ukuran, border, border merah @error) supaya
            // tiap halaman tetap terlihat seperti sebelumnya.
            this.inputClass = `${select.className} pr-8`;
            this.options = readSelectOptions(select);
            this.emptyLabel = Array.from(select.options).find((option) => option.value === '')?.textContent.trim() || 'Pilih…';
            this.syncFromSelect();
            // `x-model` di select diproses SETELAH init komponen ini (anak
            // di-walk belakangan) dan mengisi value tanpa event `change` —
            // mis. Detail Pelanggan: opsi @selected paket sekarang, lalu
            // x-model="selectedId" ('') mengosongkannya. Baca ulang setelahnya.
            this.$nextTick(() => this.syncFromSelect());

            select.classList.add('sr-only');
            select.tabIndex = -1;
            // <label for="..."> & validasi `required` bawaan memfokus select
            // yang tersembunyi — alihkan ke kotak cari.
            select.addEventListener('focus', () => this.$refs.input?.focus());
            select.addEventListener('change', () => this.syncFromSelect());
            // Diset program tanpa `change` (mis. buka modal Ganti Paket).
            select.addEventListener('package:sync', () => this.syncFromSelect());
        },

        select() {
            return this.$root.querySelector('select');
        },

        syncFromSelect() {
            const select = this.select();
            const option = select && select.value !== '' ? select.options[select.selectedIndex] : null;
            this.selectedLabel = option ? option.textContent.trim() : '';
        },

        get matches() {
            return filterOptions(this.options, this.query);
        },

        get groups() {
            return groupOptions(this.matches);
        },

        indexOf(option) {
            return this.matches.indexOf(option);
        },

        openList() {
            if (this.open) {
                return;
            }

            // Baca ulang opsi tiap dibuka: opsi yang dirender Alpine `x-for`
            // (Kategori Issue di Buat Tiket) belum ada saat init() — anak
            // di-walk setelah komponen ini — dan bisa berubah belakangan.
            const select = this.select();

            if (select) {
                this.options = readSelectOptions(select);
            }

            this.open = true;
            this.query = '';
            const current = this.matches.findIndex((option) => option.value === this.select()?.value);
            this.active = Math.max(0, current);
            this.$nextTick(() => this.scrollToActive());
        },

        toggle() {
            if (this.open) {
                this.close();
            } else {
                this.$refs.input.focus();
                this.openList();
            }
        },

        onType(event) {
            this.query = event.target.value;
            this.open = true;
            this.active = 0;
        },

        close() {
            this.open = false;
            this.query = '';
        },

        move(step) {
            if (!this.open) {
                this.openList();

                return;
            }

            if (this.matches.length === 0) {
                return;
            }

            this.active = (this.active + step + this.matches.length) % this.matches.length;
            this.$nextTick(() => this.scrollToActive());
        },

        scrollToActive() {
            this.$refs.list?.querySelector('[data-active="true"]')?.scrollIntoView({ block: 'nearest' });
        },

        pickActive() {
            if (this.open && this.matches[this.active]) {
                this.choose(this.matches[this.active]);
            }
        },

        choose(option) {
            const select = this.select();
            const changed = select.value !== option.value;

            select.value = option.value;
            this.close();
            this.syncFromSelect();

            if (changed) {
                select.dispatchEvent(new Event('change', { bubbles: true }));
            }
        },
    };
}
