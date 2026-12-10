/*
 * Upload latar foto — Lapis 2 rancangan
 * docs/plan/kompress/rancangan-kompresi-foto-sisi-perangkat.md §4.3.
 *
 * Lapis 1 (image-compress.js) mengecilkan foto; modul ini mengirimnya
 * SENDIRI ke /uploads/staging begitu siap, selagi teknisi masih mengisi
 * form. Form lalu hanya membawa token `_staged[field]`, yang dipasang
 * kembali jadi file oleh middleware ResolveStagedUploads — controller tidak
 * berubah. Hasilnya: tombol Simpan tidak menunggu upload foto, dan foto
 * yang sudah terkirim tidak diulang saat sinyal putus / gagal validasi.
 *
 * Opt-in per form: `data-staged-upload` + `data-staged-upload-url` (URL
 * dirender `route()` di server — klien tidak merakit URL aksi).
 *
 * Lapis 3 (§5 rancangan yang sama) menambah dua hal di modul ini:
 * - Draft isian teks form di IndexedDB — refresh / halaman tertutup tidak
 *   lagi membuang ketikan teknisi. Simpan tetap ditekan teknisi sendiri.
 * - Background Sync: foto yang belum terkirim diserahkan ke service worker
 *   (`public/sw.js`, tag `whusnet-staged-upload`) supaya tetap terkirim
 *   walau halaman sudah ditutup. Hanya browser yang punya SyncManager
 *   (Chrome Android); iPhone/Safari tetap perilaku Lapis 2 — dikirim saat
 *   form dibuka lagi. Status hanya menjanjikan "terkirim otomatis walau
 *   halaman ditutup" bila pendaftaran sync BERHASIL di HP itu.
 *
 * Skema IndexedDB (nama DB, versi, store, bentuk record foto) DIPAKAI JUGA
 * oleh public/sw.js — ubah keduanya bersamaan.
 */

import { compressionSettled, formatSize, showStatus } from './image-compress.js';

export const MAX_AGE_MS = 3 * 24 * 60 * 60 * 1000;
/** Entri yang sudah dikirim bersama form dibuang setelah selang ini walau form-nya tidak dibuka lagi. */
export const SUBMITTED_GRACE_MS = 10 * 60 * 1000;
export const RETRY_DELAYS_MS = [2000, 5000, 15000, 30000];
/**
 * Upload dianggap macet bila selama ini tidak ada byte yang maju. Sinyal
 * hilang di daerah blank spot sering TIDAK memutus koneksi (tidak ada RST),
 * sehingga XHR tanpa batas waktu menggantung di "Mengunggah 72%" selamanya
 * dan retry tidak pernah jalan. Ditemukan saat uji di app asli 2026-12-09.
 */
export const STALL_MS = 20000;
/** Setelah body terkirim penuh, server diberi waktu lebih lama (simpan file). */
export const RESPONSE_WAIT_MS = 60000;

/** `opm_photo` → `_staged[opm_photo]`; `cable_crossings[0][foto]` → `_staged[cable_crossings][0][foto]`. */
export function stagedFieldName(name) {
    return '_staged' + name.replace(/^([^[]+)/, '[$1]');
}

export function recordKey(user, page, formId, field) {
    return [user, page, formId, field].join('|');
}

/**
 * Apa yang dilakukan pada entri IndexedDB saat halaman dibuka.
 * - `restore`: pasang lagi ke input (belum dikirim bersama form, atau form
 *   yang sama tampil lagi dengan error validasi = simpan gagal).
 * - `delete`: kedaluwarsa, atau sudah ikut tersimpan.
 * - `skip`: milik user/halaman lain, biarkan.
 */
export function restoreDecision(rec, { user, page, hasErrors, now }) {
    if (now - rec.createdAt > MAX_AGE_MS) {
        return 'delete';
    }
    if (rec.user !== user) {
        return 'skip';
    }
    if (rec.submittedAt) {
        if (rec.page === page) {
            return hasErrors ? 'restore' : 'delete';
        }

        return now - rec.submittedAt > SUBMITTED_GRACE_MS ? 'delete' : 'skip';
    }

    return rec.page === page ? 'restore' : 'skip';
}

/**
 * Kolom yang berubah dibanding nilai awal halaman. Hanya ini yang disimpan
 * sebagai draft: nilai yang dirender server (data tersimpan, old()) tidak
 * pernah ditimpa oleh salinan lama dari HP.
 */
export function diffFields(initial, current) {
    const changed = {};
    for (const [key, value] of Object.entries(current)) {
        if (initial[key] !== value) {
            changed[key] = value;
        }
    }

    return changed;
}

/**
 * Seperti restoreDecision, tapi untuk draft teks. Halaman yang tampil
 * dengan error validasi sudah diisi ulang server lewat old() — draft tidak
 * dipasang di atasnya (`keep`), cukup disimpan sampai simpan berhasil.
 *
 * Mengalah HANYA kalau server benar-benar mengembalikan old input. Catch
 * controller (`->with('error', 'Terjadi kesalahan: …')`) tidak memanggil
 * withInput(): form tampil kosong, dan draft yang cuma "disimpan" berarti
 * seluruh ketikan teknisi hilang (uji end-user Aktivasi Pemasangan 2026-12-09).
 */
export function draftDecision(rec, ctx) {
    const decision = restoreDecision(rec, ctx);
    if (decision === 'restore' && ctx.hasErrors && ctx.hasOldInput) {
        return 'keep';
    }

    return decision;
}

/** Kolom yang tidak pernah disimpan di HP: token/metadata form & kata sandi (PPPoE, WiFi). */
export function isDraftable(name, type) {
    if (!name || name.startsWith('_') || /password/i.test(name)) {
        return false;
    }

    return !['file', 'hidden', 'submit', 'button', 'reset', 'image', 'password'].includes(type);
}

export const SYNC_TAG = 'whusnet-staged-upload';

// ---------------------------------------------------------------- IndexedDB

const DB_NAME = 'whusnet-staged-uploads';
const DB_VERSION = 2; // v2 (Lapis 3): + store `drafts`. Sama dengan public/sw.js.
const STORE = 'photos';
const DRAFTS = 'drafts';
let dbPromise = null;

function openDb() {
    if (!dbPromise) {
        dbPromise = new Promise((resolve, reject) => {
            const req = indexedDB.open(DB_NAME, DB_VERSION);
            req.onupgradeneeded = () => {
                for (const name of [STORE, DRAFTS]) {
                    if (!req.result.objectStoreNames.contains(name)) {
                        req.result.createObjectStore(name, { keyPath: 'key' });
                    }
                }
            };
            req.onsuccess = () => resolve(req.result);
            req.onerror = () => reject(req.error);
        }).catch(() => null); // private browsing / kuota: jalan tanpa simpanan HP
    }

    return dbPromise;
}

async function idb(mode, fn, storeName = STORE) {
    const db = await openDb();
    if (!db) {
        return null;
    }

    return new Promise((resolve) => {
        try {
            const tx = db.transaction(storeName, mode);
            const req = fn(tx.objectStore(storeName));
            tx.oncomplete = () => resolve(req?.result ?? true);
            tx.onerror = () => resolve(null);
            tx.onabort = () => resolve(null);
        } catch {
            resolve(null);
        }
    });
}

const idbPut = (rec) => idb('readwrite', (store) => store.put(rec));
const idbDelete = (key) => idb('readwrite', (store) => store.delete(key));
const idbAll = () => idb('readonly', (store) => store.getAll());
const draftPut = (rec) => idb('readwrite', (store) => store.put(rec), DRAFTS);
const draftDelete = (key) => idb('readwrite', (store) => store.delete(key), DRAFTS);
const draftAll = () => idb('readonly', (store) => store.getAll(), DRAFTS);

// ---------------------------------------------------------------- state

/** @type {Map<HTMLInputElement, {rec: object, promise: Promise<void>, status: string, cancelled: boolean, xhr: XMLHttpRequest|null}>} */
const uploads = new Map();
let submitting = false;
/** Form yang Simpan-nya sedang ditahan menunggu foto — klik Simpan berikutnya diabaikan. */
const waitingForms = new WeakSet();
/** true hanya setelah sync.register() BERHASIL di HP ini (Lapis 3). */
let backgroundSyncReady = false;

/**
 * Halaman tampil dengan error validasi? Dibaca dari #main-content (ikut
 * ditukar hx-boost), BUKAN dari <meta> di <head> — head tidak ditukar boost,
 * sehingga nilai meta bisa milik halaman sebelumnya.
 */
function pageHasErrors() {
    const main = document.getElementById('main-content');
    if (main && main.hasAttribute('data-form-has-errors')) {
        return main.getAttribute('data-form-has-errors') === '1';
    }

    return document.querySelector('meta[name="form-has-errors"]')?.content === '1';
}

/** Server mengisi ulang form lewat old()? Tanpa penanda: anggap ya (perilaku lama, aman). */
function pageHasOldInput() {
    const main = document.getElementById('main-content');

    return !main || !main.hasAttribute('data-form-has-old-input') || main.getAttribute('data-form-has-old-input') === '1';
}

/** Form pilot yang sudah dipulihkan/diinisialisasi — afterSettle juga datang dari swap parsial. */
const initializedForms = new WeakSet();

function currentUser() {
    return document.querySelector('meta[name="user-id"]')?.content || '';
}

function stagedForm(input) {
    const form = input.form;

    return form && form.hasAttribute('data-staged-upload') ? form : null;
}

function note(input, rec) {
    const el = input.nextElementSibling;
    const fromCompress = el && el.hasAttribute('data-photo-compress-status') ? el.dataset.note : '';

    return fromCompress || formatSize(rec.blob.size);
}

function say(input, rec, text, tone) {
    showStatus(input, `${note(input, rec)} · ${text}`, tone);
    const el = input.nextElementSibling;
    if (el && rec) {
        el.dataset.note = note(input, rec);
    }
}

function hiddenTokenInput(form, input) {
    const name = stagedFieldName(input.name);

    return [...form.querySelectorAll('input[type="hidden"][data-staged-token]')].find((el) => el.name === name) || null;
}

function removeToken(input) {
    const form = stagedForm(input);
    hiddenTokenInput(form, input)?.remove();
    if (input.dataset.stagedRequired === '1') {
        input.required = true;
    }
    if ('stagedPrevHasExisting' in input.dataset) {
        input.dataset.hasExisting = input.dataset.stagedPrevHasExisting;
        delete input.dataset.stagedPrevHasExisting;
    }
}

/**
 * Foto sudah di server: simpan token di form, kosongkan input supaya foto
 * tidak ikut terkirim dua kali. `required` dilepas dan `data-has-existing`
 * dinyalakan karena validasi JS halaman (Pemasangan) menghitung foto dari
 * `files.length || dataset.hasExisting` — tanpa ini teknisi diblok
 * "Foto belum lengkap" padahal fotonya sudah terkirim.
 */
function applyToken(input, rec, token) {
    const form = stagedForm(input);
    let hidden = hiddenTokenInput(form, input);
    if (!hidden) {
        hidden = document.createElement('input');
        hidden.type = 'hidden';
        hidden.name = stagedFieldName(input.name);
        hidden.setAttribute('data-staged-token', '');
        form.append(hidden);
    }
    hidden.value = token;

    if (input.required) {
        input.dataset.stagedRequired = '1';
        input.required = false;
    }
    if (!('stagedPrevHasExisting' in input.dataset)) {
        input.dataset.stagedPrevHasExisting = input.dataset.hasExisting ?? 'false';
    }
    input.dataset.hasExisting = 'true';
    input.value = '';
}

/** Upload gagal permanen: kembalikan foto ke input → ikut tombol Simpan (jalur lama). */
function fallbackToForm(input, rec, message) {
    try {
        const transfer = new DataTransfer();
        transfer.items.add(new File([rec.blob], rec.name, { type: rec.type }));
        input.files = transfer.files;
    } catch {
        // Tanpa DataTransfer foto tetap di input bila belum dikosongkan.
    }
    removeToken(input);
    say(input, rec, `${message} Foto akan dikirim bersama tombol Simpan.`, 'error');
}

function send(url, rec, onProgress) {
    return new Promise((resolve, reject) => {
        const xhr = new XMLHttpRequest();
        const body = new FormData();
        body.append('file', new File([rec.blob], rec.name, { type: rec.type }));
        xhr.open('POST', url);
        xhr.setRequestHeader('Accept', 'application/json');
        xhr.setRequestHeader('X-CSRF-TOKEN', document.querySelector('meta[name="csrf-token"]')?.content || '');
        let lastActivity = Date.now();
        let limit = STALL_MS;
        const watchdog = setInterval(() => {
            if (Date.now() - lastActivity > limit) {
                xhr.abort();
            }
        }, 1000);
        const settle = (fn) => (value) => {
            clearInterval(watchdog);
            fn(value);
        };
        resolve = settle(resolve);
        reject = settle(reject);

        xhr.upload.onprogress = (e) => {
            lastActivity = Date.now();
            if (e.lengthComputable) {
                onProgress(Math.round((e.loaded / e.total) * 100));
            }
        };
        xhr.upload.onload = () => {
            lastActivity = Date.now();
            limit = RESPONSE_WAIT_MS;
        };
        xhr.onload = () => {
            let json = {};
            try {
                json = JSON.parse(xhr.responseText || '{}');
            } catch {
                json = {};
            }
            if (xhr.status === 200 && json.token) {
                resolve(json.token);
            } else if (xhr.status === 429 || xhr.status >= 500) {
                reject({ permanent: false });
            } else if (xhr.status === 419 || xhr.status === 401) {
                reject({ permanent: true, message: 'Sesi login habis — muat ulang halaman.' });
            } else {
                const first = json.errors ? Object.values(json.errors)[0]?.[0] : null;
                reject({ permanent: true, message: first || json.message || 'Foto ditolak server.' });
            }
        };
        xhr.onerror = () => reject({ permanent: false });
        xhr.ontimeout = () => reject({ permanent: false });
        // abort() datang dari watchdog macet, event `offline`, atau cancel()
        // (foto diganti) — uploadLoop membedakan lewat state.cancelled.
        xhr.onabort = () => reject({ permanent: false });
        uploads.get(rec.input)?.xhr?.abort?.();
        const state = uploads.get(rec.input);
        if (state) {
            state.xhr = xhr;
        }
        xhr.send(body);
    });
}

/**
 * HP masuk mode pesawat / kehilangan jaringan: putus upload yang sedang
 * jalan SEKARANG supaya status langsung jujur ("belum terkirim") dan retry
 * menunggu event `online`, bukan menunggu watchdog.
 */
function onOffline() {
    uploads.forEach((state) => state.status === 'uploading' && state.xhr?.abort?.());
}

function waitBeforeRetry(ms) {
    return new Promise((resolve) => {
        const done = () => {
            clearTimeout(timer);
            window.removeEventListener('online', done);
            resolve();
        };
        const timer = setTimeout(done, navigator.onLine ? ms : 60000);
        window.addEventListener('online', done);
    });
}

async function uploadLoop(input, rec, state) {
    const url = stagedForm(input)?.dataset.stagedUploadUrl;
    let attempt = 0;

    while (!state.cancelled) {
        try {
            say(input, rec, 'Mengunggah 0%', 'busy');
            const token = await send(url, rec, (pct) => !state.cancelled && say(input, rec, progressText(input, pct), 'busy'));
            if (state.cancelled) {
                return;
            }
            rec.token = token;
            idbPut(stripInput(rec));
            applyToken(input, rec, token);
            state.status = 'done';
            say(input, rec, 'Terkirim ✓', 'ok');

            return;
        } catch (error) {
            if (state.cancelled) {
                return;
            }
            if (error.permanent) {
                state.status = 'failed';
                fallbackToForm(input, rec, error.message);

                return;
            }
            await requestBackgroundSync();
            say(input, rec, backgroundSyncReady
                ? 'Belum terkirim — sinyal lemah. Akan dikirim otomatis saat sinyal kembali, walau halaman ditutup.'
                : 'Belum terkirim — sinyal lemah, mencoba lagi. Biarkan halaman ini terbuka.', 'error');
            await waitBeforeRetry(RETRY_DELAYS_MS[Math.min(attempt, RETRY_DELAYS_MS.length - 1)]);
            attempt++;
        }
    }
}

/**
 * Serahkan foto yang belum terkirim ke service worker. Gagal (browser tanpa
 * SyncManager, SW ditolak, private mode) = diam: perilaku Lapis 2 berlaku.
 */
async function requestBackgroundSync() {
    if (backgroundSyncReady) {
        return true;
    }
    if (!('serviceWorker' in navigator) || typeof window.SyncManager === 'undefined') {
        return false;
    }
    try {
        // SW yang sama dengan Web Push (webpush.js mendaftarkan path yang sama).
        await navigator.serviceWorker.register('/sw.js');
        const registration = await navigator.serviceWorker.ready;
        await registration.sync.register(SYNC_TAG);
        backgroundSyncReady = true;
    } catch {
        backgroundSyncReady = false;
    }

    return backgroundSyncReady;
}

/** Selama Simpan ditahan, teks progres tetap menyebut bahwa simpan menunggu foto ini. */
function progressText(input, pct) {
    return waitingForms.has(input.form) ? `Mengunggah ${pct}% — Simpan menunggu foto ini` : `Mengunggah ${pct}%`;
}

function stripInput(rec) {
    const { input, ...plain } = rec;

    return plain;
}

function cancel(input) {
    const state = uploads.get(input);
    if (state) {
        state.cancelled = true;
        state.xhr?.abort?.();
        uploads.delete(input);
    }
}

function begin(input, rec) {
    cancel(input);
    rec.input = input;
    const state = { rec, status: 'uploading', cancelled: false, xhr: null, promise: null };
    uploads.set(input, state);

    if (rec.token) {
        applyToken(input, rec, rec.token);
        state.status = 'done';
        state.promise = Promise.resolve();
        say(input, rec, rec.sentBy === 'sw' ? 'Terkirim di latar ✓' : 'Terkirim ✓ (dipulihkan)', 'ok');

        return;
    }

    state.promise = uploadLoop(input, rec, state);
}

// ---------------------------------------------------------------- events

function onChange(event) {
    const input = event.target;
    if (!(input instanceof HTMLInputElement) || input.type !== 'file' || input.multiple) {
        return;
    }
    const form = stagedForm(input);
    if (!form) {
        return;
    }

    const restored = input.__stagedRestore;
    delete input.__stagedRestore;

    const file = input.files?.[0];
    if (!file) {
        cancel(input);
        removeToken(input);

        return;
    }
    if (!(file.type || '').startsWith('image/')) {
        cancel(input);
        removeToken(input);

        return; // PDF dll tetap jalur lama.
    }

    removeToken(input);
    const rec = restored && restored.blob === file ? restored : {
        key: recordKey(currentUser(), location.pathname, form.id || 'form', input.name),
        user: currentUser(),
        page: location.pathname,
        formId: form.id || 'form',
        field: input.name,
        name: file.name,
        type: file.type || 'image/jpeg',
        blob: file,
        token: null,
        // Untuk service worker (Lapis 3) — ia tidak bisa membaca DOM/meta.
        uploadUrl: form.dataset.stagedUploadUrl || '',
        csrf: document.querySelector('meta[name="csrf-token"]')?.content || '',
        createdAt: Date.now(),
        submittedAt: null,
    };
    rec.submittedAt = null;
    idbPut(stripInput(rec));
    begin(input, rec);
}

function pendingIn(form) {
    return [...uploads].filter(([input, state]) => input.form === form && state.status === 'uploading');
}

async function markSubmitted(form) {
    submitting = true;
    const now = Date.now();
    await Promise.all([...uploads]
        .filter(([input]) => input.form === form)
        .map(([, state]) => idbPut({ ...stripInput(state.rec), submittedAt: now })));
    const draft = drafts.get(form);
    if (draft) {
        clearTimeout(draft.timer);
        await saveDraft(form);
        const rec = await idb('readonly', (store) => store.get(draft.key), DRAFTS);
        if (rec) {
            await draftPut({ ...rec, submittedAt: now });
        }
    }
}

/**
 * Selesai saat kompres (Lapis 1) dan upload latar di form ini beres. Dipakai
 * halaman yang mengirim lewat `form.submit()` — jalur itu tidak memicu event
 * `submit`, jadi penjaga di bawah tidak pernah melihatnya.
 */
async function ready(form) {
    waitingForms.add(form);
    try {
        await waitForPhotos(form);
    } finally {
        waitingForms.delete(form);
    }
    if (form.hasAttribute('data-staged-upload')) {
        await markSubmitted(form);
    }
}

async function waitForPhotos(form) {
    await compressionSettled(form);
    // Kompres selesai memicu `change` ulang → upload baru mungkin baru dimulai.
    let waiting = pendingIn(form);
    while (waiting.length > 0) {
        waiting.forEach(([input, state]) => say(input, state.rec, 'Menunggu foto terkirim sebelum menyimpan…', 'busy'));
        await Promise.allSettled(waiting.map(([, state]) => state.promise));
        waiting = pendingIn(form);
    }
}

function onSubmitCapture(event) {
    const form = event.target;
    if (!(form instanceof HTMLFormElement) || !form.hasAttribute('data-staged-upload') || pendingIn(form).length === 0) {
        return;
    }

    event.preventDefault();
    event.stopImmediatePropagation();
    // Tombol Simpan halaman tidak dinonaktifkan (listener halaman ikut
    // dihentikan di atas), jadi klik kedua selama menunggu harus diabaikan —
    // kalau tidak, ready() berjalan dua kali dan form terkirim dua kali.
    if (waitingForms.has(form)) {
        return;
    }
    waitingForms.add(form);
    const submitter = event.submitter && event.submitter.form === form ? event.submitter : undefined;
    ready(form).then(() => {
        if (form.isConnected) {
            form.requestSubmit(submitter);
        }
    });
}

/** Bubble paling akhir: submit yang tidak dibatalkan validasi halaman = foto ikut tersimpan. */
function onSubmitBubble(event) {
    const form = event.target;
    if (form instanceof HTMLFormElement && form.hasAttribute('data-staged-upload') && !event.defaultPrevented) {
        markSubmitted(form);
    }
}

function onBeforeUnload(event) {
    if (submitting) {
        return;
    }
    if ([...uploads.values()].some((state) => state.status === 'uploading')) {
        // Background Sync aktif: foto tetap terkirim walau halaman ditutup —
        // peringatan "jangan tinggalkan halaman" tidak perlu lagi.
        if (backgroundSyncReady) {
            return;
        }
        event.preventDefault();
        event.returnValue = '';
    }
}

/** Halaman disembunyikan/ditutup selagi foto belum terkirim → minta SW melanjutkan. */
function onPageHide() {
    if ([...uploads.values()].some((state) => state.status === 'uploading')) {
        requestBackgroundSync();
    }
}

// ---------------------------------------------------------------- draft teks (Lapis 3)

/** @type {Map<HTMLFormElement, {key: string, initial: object, timer: number|null, createdAt: number}>} */
const drafts = new Map();

function draftableElements(form) {
    return [...form.elements].filter((el) => isDraftable(el.name, el.type) && !el.hasAttribute('data-no-draft'));
}

/**
 * Nilai form sebagai objek datar. Checkbox dikunci per nama+nilai (grup
 * `work_tools_ids[]`), radio per nama (nilai terpilih), sisanya per nama.
 */
function readFields(form) {
    const fields = {};
    for (const el of draftableElements(form)) {
        if (el.type === 'checkbox') {
            fields[`c:${el.name}:${el.value}`] = el.checked ? '1' : '0';
        } else if (el.type === 'radio') {
            if (!(`r:${el.name}` in fields)) {
                fields[`r:${el.name}`] = '';
            }
            if (el.checked) {
                fields[`r:${el.name}`] = el.value;
            }
        } else {
            fields[`v:${el.name}`] = el.value;
        }
    }

    return fields;
}

function writeFields(form, fields) {
    let applied = 0;
    const touched = new Set();
    for (const el of draftableElements(form)) {
        let changed = false;
        if (el.type === 'checkbox' && `c:${el.name}:${el.value}` in fields) {
            const want = fields[`c:${el.name}:${el.value}`] === '1';
            changed = el.checked !== want;
            el.checked = want;
        } else if (el.type === 'radio' && `r:${el.name}` in fields) {
            const want = fields[`r:${el.name}`] === el.value;
            changed = el.checked !== want;
            el.checked = want;
        } else if (!['checkbox', 'radio'].includes(el.type) && `v:${el.name}` in fields) {
            changed = el.value !== fields[`v:${el.name}`];
            el.value = fields[`v:${el.name}`];
        }
        if (changed) {
            // input + change: x-model Alpine (teks & select) dan listener halaman ikut tahu.
            el.dispatchEvent(new Event('input', { bubbles: true }));
            el.dispatchEvent(new Event('change', { bubbles: true }));
            if (!touched.has(el.name)) {
                touched.add(el.name);
                applied++;
            }
        }
    }

    return applied;
}

async function saveDraft(form) {
    const draft = drafts.get(form);
    if (!draft) {
        return;
    }
    const changed = diffFields(draft.initial, readFields(form));
    if (Object.keys(changed).length === 0) {
        await draftDelete(draft.key);

        return;
    }
    await draftPut({
        key: draft.key,
        user: currentUser(),
        page: location.pathname,
        formId: form.id || 'form',
        fields: changed,
        createdAt: draft.createdAt,
        updatedAt: Date.now(),
        submittedAt: null,
    });
}

function scheduleDraft(event) {
    const el = event.target;
    const form = el && el.form;
    if (!form || !drafts.has(form) || el.type === 'file') {
        return;
    }
    const draft = drafts.get(form);
    clearTimeout(draft.timer);
    draft.timer = setTimeout(() => saveDraft(form), 400);
}

function draftBanner(form, applied, onDiscard) {
    const box = document.createElement('div');
    box.setAttribute('data-form-draft-banner', '');
    box.setAttribute('role', 'status');
    box.className = 'mb-3 flex items-center justify-between gap-3 rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-xs text-amber-800 dark:border-amber-700 dark:bg-amber-950/40 dark:text-amber-200';
    const text = document.createElement('span');
    text.textContent = `Isian yang belum disimpan dipulihkan dari HP (${applied} kolom). Periksa lagi sebelum menyimpan.`;
    const discard = document.createElement('button');
    discard.type = 'button';
    discard.className = 'shrink-0 font-semibold underline cursor-pointer';
    discard.textContent = 'Buang isian ini';
    discard.addEventListener('click', () => {
        onDiscard();
        box.remove();
    });
    box.append(text, discard);
    form.prepend(box);
}

async function initDrafts(forms) {
    for (const old of [...drafts.keys()]) {
        if (!old.isConnected) {
            drafts.delete(old);
        }
    }
    if (forms.length === 0) {
        return;
    }
    for (const form of forms) {
        drafts.set(form, {
            key: recordKey(currentUser(), location.pathname, form.id || 'form', '#draft'),
            initial: readFields(form),
            timer: null,
            createdAt: Date.now(),
        });
    }

    const records = await draftAll();
    if (!records) {
        return;
    }
    const ctx = {
        user: currentUser(),
        page: location.pathname,
        hasErrors: pageHasErrors(),
        hasOldInput: pageHasOldInput(),
        now: Date.now(),
    };
    for (const rec of records) {
        const decision = draftDecision(rec, ctx);
        if (decision === 'delete') {
            draftDelete(rec.key);
            continue;
        }
        const form = forms.find((f) => (f.id || 'form') === rec.formId);
        const draft = form && drafts.get(form);
        if (!draft || draft.key !== rec.key) {
            continue;
        }
        draft.createdAt = rec.createdAt;
        if (decision === 'keep') {
            draftPut({ ...rec, submittedAt: null });
            continue;
        }
        if (decision !== 'restore') {
            continue;
        }
        const applied = writeFields(form, rec.fields);
        if (applied > 0) {
            draftBanner(form, applied, () => {
                writeFields(form, draft.initial);
                draftDelete(draft.key);
            });
        }
    }
}

async function restoreFromDevice(forms) {
    if (forms.length === 0) {
        return;
    }
    const records = await idbAll();
    if (!records) {
        return;
    }

    const ctx = {
        user: currentUser(),
        page: location.pathname,
        hasErrors: pageHasErrors(),
        now: Date.now(),
    };

    for (const rec of records) {
        const decision = restoreDecision(rec, ctx);
        if (decision === 'delete') {
            idbDelete(rec.key);
            continue;
        }
        if (decision !== 'restore') {
            continue;
        }

        const form = forms.find((f) => (f.id || 'form') === rec.formId);
        const input = form
            ? [...form.querySelectorAll('input[type="file"]')].find((el) => el.name === rec.field)
            : null;
        if (!input) {
            continue; // baris dinamis belum dirender — biarkan sampai kedaluwarsa
        }

        try {
            const file = new File([rec.blob], rec.name, { type: rec.type });
            const transfer = new DataTransfer();
            transfer.items.add(file);
            input.files = transfer.files;
            input.__stagedRestore = { ...rec, blob: input.files[0] };
            // `change` biasa: pratinjau halaman (onFileChange dkk) ikut tampil.
            input.dispatchEvent(new Event('change', { bubbles: true }));
        } catch {
            // DataTransfer tidak tersedia — tidak bisa memulihkan ke input.
        }
    }
}

if (typeof window !== 'undefined' && typeof document !== 'undefined' && !window.__stagedUploadInstalled) {
    window.__stagedUploadInstalled = true;
    document.addEventListener('change', onChange);
    document.addEventListener('submit', onSubmitCapture, true);
    window.addEventListener('submit', onSubmitBubble);
    window.addEventListener('beforeunload', onBeforeUnload);
    window.addEventListener('offline', onOffline);
    window.addEventListener('pagehide', onPageHide);
    document.addEventListener('input', scheduleDraft);
    document.addEventListener('change', scheduleDraft);

    window.photoUploads = { ready };

    // Pemulihan foto + draft untuk form pilot yang BARU muncul di halaman.
    //
    // Dua pemicu, keduanya wajib (bug uji end-user 2026-12-09): halaman
    // dimuat penuh (refresh, redirect setelah simpan) DAN `htmx:afterSettle`
    // — hx-boost di <body> menukar isi halaman TANPA page load saat teknisi
    // masuk dari Task Saya → Isi Laporan → Lapor Sekarang, sehingga
    // DOMContentLoaded/load tidak pernah datang untuk form laporan dan foto
    // + ketikan yang tersimpan di HP tidak pernah dipasang lagi.
    //
    // Ditunda setTimeout(0): nilai awal form untuk draft harus dibaca SETELAH
    // Alpine mengisi form (x-model, radio default) — saat dimuat penuh modul
    // ini jalan sebelum Alpine.start(), saat boost Alpine meng-init node baru
    // lewat MutationObserver (microtask) setelah swap.
    const initPage = () => setTimeout(() => {
        const forms = [...document.querySelectorAll('form[data-staged-upload]')].filter((f) => !initializedForms.has(f));
        forms.forEach((f) => initializedForms.add(f));
        initDrafts(forms);
        restoreFromDevice(forms);
    }, 0);

    if (document.readyState === 'complete') {
        initPage();
    } else {
        window.addEventListener('load', initPage, { once: true });
    }
    document.addEventListener('htmx:afterSettle', initPage);
}
