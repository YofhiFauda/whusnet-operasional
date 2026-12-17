{{--
    Saran Kata (algoritma bantu gel. 4 §5). Bungkus SATU textarea:

        <x-phrase-suggest field="keluhan"> <textarea ...></textarea> </x-phrase-suggest>

    Saran hanya MENYISIPKAN teks yang terlihat & bisa diedit di textarea itu
    sendiri (lewat event `input`, jadi x-model induk ikut ter-update). Tidak
    menyentuh field lain. Kamus diunduh sekali per sesi; saran dihitung di
    browser tanpa request per ketikan. Kamus kosong/gagal dimuat → diam.
--}}
@props(['field'])

<div x-data="phraseSuggest(@js(route('phrase-suggestions.show', $field)))"
     data-phrase-suggest="{{ $field }}"
     @input="update($event.target)"
     @keydown.tab="accept($event)"
     @keydown.escape="suggestion = ''"
     @focusout="suggestion = ''">
    {{ $slot }}
    <p x-show="suggestion" x-cloak class="mt-1 text-[11px] text-text-muted">
        <button type="button" @mousedown.prevent="accept($event)" class="text-left hover:text-text-main">
            …<span x-text="suggestion"></span>
        </button>
        <span class="hidden sm:inline">· Tab untuk pakai</span>
    </p>
</div>

@once
    @push('scripts')
        <script>
            window.phraseSuggest = function (url) {
                const WORD = /^[a-z]+(-[a-z]+)?$/;

                return {
                    phrases: [],
                    suggestion: '',
                    target: null,

                    init() {
                        const key = 'phrase-suggest:' + url;
                        try {
                            const cached = sessionStorage.getItem(key);
                            if (cached) {
                                this.prepare(JSON.parse(cached));
                                return;
                            }
                        } catch (e) { /* sessionStorage tidak tersedia → ambil dari server */ }

                        fetch(url, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
                            .then(r => r.ok ? r.json() : { phrases: [] })
                            .then(data => {
                                const list = Array.isArray(data.phrases) ? data.phrases : [];
                                try { sessionStorage.setItem(key, JSON.stringify(list)); } catch (e) { }
                                this.prepare(list);
                            })
                            .catch(() => { this.phrases = []; });
                    },

                    prepare(list) {
                        this.phrases = list.map(([phrase, count]) => ({ words: phrase.split(' '), count }));
                    },

                    update(el) {
                        if (!el || el.tagName !== 'TEXTAREA') return;
                        this.target = el;
                        this.suggestion = el.selectionStart === el.value.length ? this.compute(el.value) : '';
                    },

                    // Konteks = 1–3 kata utuh terakhir (+ kata yang sedang diketik).
                    // Konteks terpanjang yang punya lanjutan menang; seri → frasa terbanyak dipakai.
                    compute(value) {
                        if (!this.phrases.length) return '';
                        const segment = value.slice(-120).toLowerCase().split(/[.,;:!?\n\r()\/]/).pop();
                        const words = segment.trim().split(/\s+/).filter(Boolean);
                        const partial = /\s$/.test(segment) ? '' : (words.pop() ?? '');
                        if (partial && !/^[a-z-]+$/.test(partial)) return '';

                        for (let k = Math.min(3, words.length); k >= 1; k--) {
                            const context = words.slice(words.length - k);
                            if (!context.every(w => WORD.test(w))) continue;

                            let best = null;
                            for (const p of this.phrases) {
                                if (p.words.length <= k || !p.words[k].startsWith(partial)) continue;
                                if (!context.every((w, i) => p.words[i] === w)) continue;
                                if (!best || p.count > best.count || (p.count === best.count && p.words.length > best.words.length)) best = p;
                            }

                            if (best) {
                                const rest = best.words.slice(k).join(' ').slice(partial.length);
                                if (rest.trim() !== '') return rest;
                            }
                        }

                        return '';
                    },

                    accept(event) {
                        if (!this.suggestion || !this.target) return;
                        event.preventDefault();
                        this.target.value += this.suggestion + ' ';
                        this.suggestion = '';
                        this.target.dispatchEvent(new Event('input', { bubbles: true }));
                        this.target.focus();
                    },
                };
            };
        </script>
    @endpush
@endonce
