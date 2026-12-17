/* Global Search topbar (ADHOC-395, docs/plan/rancangan-global-search.md).

   Batasan klien dari kontrak performa §4 — jangan dilonggarkan:
   - < 3 karakter: TIDAK ada request sama sekali.
   - debounce 300 ms, dan request yang masih jalan DIBATALKAN (AbortController)
     begitu user mengetik lagi — tanpa ini ketikan cepat menumpuk request ke
     server dan hasil lama bisa menimpa hasil baru.
   - URL endpoint datang dari server (`data-url`, hasil `route()`); klien cuma
     menambah `?q=`. URL tiap hasil juga dirender server di partial.

   Grup "Menu" disusun di sini dari tautan sidebar yang SUDAH dirender server
   sesuai izin user — nol query DB, dan otomatis tidak menampilkan menu yang
   tidak boleh dibuka. */

export const MIN_LENGTH = 3;
export const DEBOUNCE_MS = 300;
export const MENU_LIMIT = 5;

function normalize(text) {
    return String(text ?? '').toLowerCase().replace(/\s+/g, ' ').trim();
}

/** Setiap kata ketikan wajib ada (AND) di label menu. Duplikat URL dibuang. */
export function matchMenu(links, query, limit = MENU_LIMIT) {
    const tokens = normalize(query).split(' ').filter(Boolean);
    if (tokens.length === 0) {
        return [];
    }

    const seen = new Set();
    const result = [];
    for (const link of links) {
        const label = normalize(link.label);
        if (!label || seen.has(link.url) || !tokens.every((token) => label.includes(token))) {
            continue;
        }
        seen.add(link.url);
        result.push(link);
        if (result.length >= limit) {
            break;
        }
    }

    return result;
}

/** Tautan sidebar → {label, url}. Angka badge di ujung label dibuang. */
function sidebarLinks() {
    const sidebar = document.getElementById('sidebar');
    if (!sidebar) {
        return [];
    }

    return [...sidebar.querySelectorAll('a[href]')]
        .filter((a) => a.getAttribute('href') && !a.getAttribute('href').startsWith('#') && !a.getAttribute('href').startsWith('javascript:'))
        .map((a) => ({
            label: (a.getAttribute('aria-label') || a.textContent || '').replace(/\s+/g, ' ').replace(/\s*\d+\+?$/, '').trim(),
            url: a.href,
        }));
}

export function globalSearch(config = {}) {
    return {
        url: config.url,
        query: '',
        open: false,
        loading: false,
        html: '',
        message: '',
        menu: [],
        active: -1,
        timer: null,
        controller: null,

        onInput() {
            clearTimeout(this.timer);
            const q = this.query.trim();

            if (q.length < MIN_LENGTH) {
                this.abort();
                this.reset();
                return;
            }

            this.menu = matchMenu(sidebarLinks(), q);
            this.timer = setTimeout(() => this.fetchResults(q), DEBOUNCE_MS);
        },

        abort() {
            if (this.controller) {
                this.controller.abort();
                this.controller = null;
            }
            this.loading = false;
        },

        reset() {
            this.open = false;
            this.html = '';
            this.message = '';
            this.menu = [];
            this.active = -1;
        },

        async fetchResults(q) {
            this.abort();
            const controller = new AbortController();
            this.controller = controller;
            this.loading = true;
            this.open = true;

            try {
                const separator = this.url.includes('?') ? '&' : '?';
                const response = await fetch(`${this.url}${separator}q=${encodeURIComponent(q)}`, {
                    headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                    signal: controller.signal,
                });

                if (response.status === 429) {
                    this.html = '';
                    this.message = 'Terlalu banyak pencarian. Tunggu sebentar lalu coba lagi.';
                } else if (!response.ok) {
                    this.html = '';
                    this.message = 'Pencarian gagal. Coba lagi.';
                } else {
                    this.html = await response.text();
                    this.message = '';
                }
                this.active = -1;
            } catch (error) {
                if (error.name === 'AbortError') {
                    return;
                }
                this.html = '';
                this.message = 'Pencarian gagal. Periksa koneksi.';
            } finally {
                if (this.controller === controller) {
                    this.controller = null;
                    this.loading = false;
                }
            }
        },

        items() {
            return this.$refs.panel ? [...this.$refs.panel.querySelectorAll('[data-global-search-item]')] : [];
        },

        move(delta) {
            const items = this.items();
            if (!this.open || items.length === 0) {
                return;
            }
            this.active = (this.active + delta + items.length) % items.length;
            items.forEach((el, index) => el.toggleAttribute('data-active', index === this.active));
            items[this.active].scrollIntoView({ block: 'nearest' });
        },

        choose() {
            const items = this.items();
            const target = items[this.active] ?? items[0];
            if (target) {
                target.click();
                this.close();
            }
        },

        close() {
            this.open = false;
            this.active = -1;
        },

        escape(event) {
            if (this.open) {
                this.close();
            } else {
                event.target.blur();
            }
        },
    };
}
