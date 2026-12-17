/* ── Penjaga submit global (microinteraksi + anti kirim dobel) ─────────────
   Rancangan: docs/plan/rancangan-penjaga-submit-global.md.

   Masalahnya: form POST dikirim sebagai muat-ulang halaman biasa (form
   sengaja tidak di-boost htmx, lihat app.js), jadi selama server memproses
   tidak ada tanda apa pun — tombol tetap aktif, NProgress tidak menyala
   (dialog konfirmasi global di layouts/app memanggil submit() tanpa
   NProgress). Pengguna mengira kliknya hilang, klik lagi → dialog muncul
   lagi → request kedua terkirim.

   Kiriman nyata terjadi lewat DUA jalur, dan keduanya wajib dijaga:
   1. event `submit` yang tidak dibatalkan (tombol, Enter, requestSubmit()).
   2. HTMLFormElement.prototype.submit() — dipakai dialog konfirmasi global,
      confirmAction/confirmDelete dan ±15 halaman. Jalur ini TIDAK memicu
      event `submit`, makanya prototype-nya dibungkus.

   Keputusan yang jangan diubah tanpa alasan baru:
   - Tombol TIDAK diberi atribut `disabled`. Tombol disabled tidak ikut
     terkirim name/value-nya → form dengan beberapa tombol submit
     (approve/reject) bisa salah aksi. Penguncian = flag `data-submitting`
     di form + listener capture yang membuang submit berikutnya;
     tombol cuma diberi `aria-disabled` + class visual.
   - Kunci dipasang SETELAH dispatch selesai (setTimeout 0), bukan di
     listener: listener lain (kompres foto, upload latar, dialog konfirmasi,
     validasi halaman) boleh membatalkan submit, dan baru setelah dispatch
     selesai `defaultPrevented` pasti. Submit yang dibatalkan TIDAK
     mengunci — halaman yang mengirim ulang lewat requestSubmit() tetap jalan.
   - Celah antara dispatch selesai dan setTimeout ditutup lewat event
     sebelumnya: kalau event submit terakhir form ini tidak dibatalkan,
     navigasi sudah berjalan → submit kedua dibuang.
   - Hanya POST yang tampil di jendela ini. GET (filter, onchange submit)
     boleh dikirim berulang — yang terakhir menang. `target` selain _self
     (cetak kwitansi di tab baru) tidak mengunci karena halaman ini tidak
     pernah berganti, jadi kunci tak akan pernah terbuka.
   - Kunci dibuka di `pageshow`: halaman yang dipulihkan dari bfcache
     (tombol Back) membawa DOM terakhir, termasuk tombol yang terkunci.
   - Tidak ada buka-kunci otomatis berbasis waktu: unggah foto di Slow 4G
     bisa lebih dari 30 detik, dan buka-kunci di tengahnya membuka lagi
     celah kirim dobel. Kalau navigasi dibatalkan pengguna (Stop/Esc),
     muat ulang halaman membuka kunci.

   Keluar dari penjaga: `data-no-guard` di <form> (form yang mengelola
   status kirimnya sendiri). Teks tombol saat memproses: `data-loading-text`
   di tombol submit (bawaan "Memproses…"). */

const LOCK_ATTR = 'data-submitting';
const LOCKED_CLASS = 'is-submit-locked';
const BUSY_CLASS = 'is-submit-busy';
const DEFAULT_LOADING_TEXT = 'Memproses…';

// Baca lewat getter prototype, bukan properti elemen: field bernama
// `elements`/`method`/`submit` di dalam form menimpa properti itu dengan
// ELEMEN-nya (bug nyata DialogKonfirmasiFormBerFieldActionTest).
const elementsOf = (form) => Object.getOwnPropertyDescriptor(HTMLFormElement.prototype, 'elements').get.call(form);

const lastEvent = new WeakMap();
const lastSubmitter = new WeakMap();
const original = new WeakMap();

function attr(el, name) {
    return el ? (el.getAttribute(name) || '').trim().toLowerCase() : '';
}

/** Form + tombol pengirim ini menghasilkan navigasi POST di tab ini? */
export function isGuarded(form, submitter = null) {
    if (!(form instanceof HTMLFormElement) || form.hasAttribute('data-no-guard')) {
        return false;
    }
    const method = attr(submitter, 'formmethod') || attr(form, 'method') || 'get';
    if (method !== 'post') {
        return false;
    }
    const target = attr(submitter, 'formtarget') || attr(form, 'target');

    return target === '' || target === '_self';
}

function submitButtons(form) {
    return [...elementsOf(form)].filter((el) => (el instanceof HTMLButtonElement && el.type === 'submit')
        || (el instanceof HTMLInputElement && (el.type === 'submit' || el.type === 'image')));
}

function spinner() {
    const ns = 'http://www.w3.org/2000/svg';
    const svg = document.createElementNS(ns, 'svg');
    svg.setAttribute('class', 'submit-guard-spinner');
    svg.setAttribute('viewBox', '0 0 24 24');
    svg.setAttribute('fill', 'none');
    svg.setAttribute('aria-hidden', 'true');
    svg.innerHTML = '<circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" opacity=".25"/>'
        + '<path fill="currentColor" opacity=".75" d="M4 12a8 8 0 0 1 8-8v4a4 4 0 0 0-4 4H4z"/>';

    return svg;
}

function showBusy(button) {
    // Tombol tak terlihat (x-show/hidden, submit programatik) tidak diubah:
    // class tampilan sibuk memakai display:inline-flex dan bisa memunculkannya.
    const width = button.getBoundingClientRect().width;
    if (width === 0) {
        return;
    }
    const text = button.getAttribute('data-loading-text') || DEFAULT_LOADING_TEXT;
    // Isi asli DIPINDAH ke wadah tersembunyi, bukan disalin sebagai HTML:
    // node yang sama dikembalikan saat buka kunci, jadi binding Alpine di
    // dalam tombol (x-show/x-text) tetap hidup setelah kembali dari bfcache.
    const kept = document.createElement('span');
    kept.hidden = true;
    original.set(button, { kept, value: button.value, minWidth: button.style.minWidth });
    // Lebar dikunci supaya tombol tidak menyusut/melebar saat teksnya diganti.
    button.style.minWidth = `${width}px`;
    button.classList.add(BUSY_CLASS);
    if (button instanceof HTMLInputElement) {
        button.value = text;

        return;
    }
    kept.append(...button.childNodes);
    const label = document.createElement('span');
    label.textContent = text;
    button.replaceChildren(spinner(), label, kept);
}

/** Pasang kunci + tampilan "memproses" di form yang sedang dikirim. */
export function lock(form, submitter = null, onLock = null) {
    if (form.hasAttribute(LOCK_ATTR)) {
        return;
    }
    form.setAttribute(LOCK_ATTR, '');
    form.setAttribute('aria-busy', 'true');

    const buttons = submitButtons(form);
    buttons.forEach((button) => {
        button.setAttribute('aria-disabled', 'true');
        button.classList.add(LOCKED_CLASS);
    });
    // Tanpa submitter (submit() programatik) spinner cuma dipasang kalau
    // tombolnya tidak ambigu — menebak salah satu dari Setujui/Tolak lebih
    // membingungkan daripada tidak ada spinner di tombol (NProgress tetap jalan).
    const busy = submitter && buttons.includes(submitter) ? submitter : (buttons.length === 1 ? buttons[0] : null);
    if (busy) {
        showBusy(busy);
    }
    if (typeof onLock === 'function') {
        onLock(form);
    }
}

/** Kembalikan form ke keadaan semula (bfcache). */
export function unlock(form) {
    form.removeAttribute(LOCK_ATTR);
    form.removeAttribute('aria-busy');
    lastEvent.delete(form);
    submitButtons(form).forEach((button) => {
        button.removeAttribute('aria-disabled');
        button.classList.remove(LOCKED_CLASS, BUSY_CLASS);
        const saved = original.get(button);
        if (!saved) {
            return;
        }
        if (button instanceof HTMLInputElement) {
            button.value = saved.value;
        } else {
            button.replaceChildren(...saved.kept.childNodes);
        }
        button.style.minWidth = saved.minWidth;
        original.delete(button);
    });
}

export function installSubmitGuard({ onLock = null, onUnlock = null } = {}) {
    if (window.__submitGuardInstalled) {
        return;
    }
    window.__submitGuardInstalled = true;

    // Capture di window = listener submit PALING AWAL, di depan capture
    // document milik image-compress/staged-upload/Rupiah — submit dobel
    // dibuang sebelum ada yang sempat menahan lalu requestSubmit() ulang.
    window.addEventListener('submit', (event) => {
        const form = event.target;
        const submitter = event.submitter || null;
        if (!isGuarded(form, submitter)) {
            return;
        }
        const previous = lastEvent.get(form);
        if (form.hasAttribute(LOCK_ATTR) || (previous && previous !== event && !previous.defaultPrevented)) {
            event.preventDefault();
            event.stopImmediatePropagation();

            return;
        }
        lastEvent.set(form, event);
        // Diingat untuk jalur dialog: listener konfirmasi membatalkan event
        // ini lalu memanggil submit() — di situ submitter sudah tidak ada.
        lastSubmitter.set(form, submitter);
        setTimeout(() => {
            if (!event.defaultPrevented) {
                lock(form, submitter, onLock);
            }
        }, 0);
    }, true);

    const nativeSubmit = HTMLFormElement.prototype.submit;
    HTMLFormElement.prototype.submit = function submit() {
        if (!isGuarded(this)) {
            return nativeSubmit.call(this);
        }
        if (this.hasAttribute(LOCK_ATTR)) {
            return undefined;
        }
        // Kirim dulu, baru kunci: data form dibangun sinkron di dalam
        // submit(), jadi urutan ini tidak mengubah apa yang terkirim.
        nativeSubmit.call(this);
        lock(this, lastSubmitter.get(this) || null, onLock);

        return undefined;
    };

    window.addEventListener('pageshow', () => {
        const locked = document.querySelectorAll(`form[${LOCK_ATTR}]`);
        locked.forEach(unlock);
        if (locked.length > 0 && typeof onUnlock === 'function') {
            onUnlock();
        }
    });
}
