/*
 * Kompresi foto di perangkat sebelum upload — Lapis 1 rancangan
 * docs/plan/kompress/rancangan-kompresi-foto-sisi-perangkat.md.
 *
 * Kenapa di HP, bukan di server: bottleneck teknisi ada di uplink sinyal
 * lemah. Kompres di server tetap memaksa 5–12 MB lewat jaringan itu — persis
 * pengalaman buruk yang pernah dialami user (layar blank, dikira macet).
 * Di sini foto diperkecil SEBELUM terkirim, jadi yang lewat jaringan ±0,3–1 MB.
 *
 * Cara pasang: listener global `change` (fase capture) untuk SEMUA
 * <input type="file"> — 24 halaman foto ikut tanpa ubah Blade satu per satu.
 * Opt-out per input: `data-no-compress` (mis. unggah kwitansi massal, QR-nya
 * dibaca server). Profil per input: `data-compress-profile="umum"`; default
 * `teks` karena keterbacaan bukti menang atas ukuran (keputusan user
 * 2026-12-09) dan memetakan field "bukti teks" di 24 halaman justru jadi
 * daftar yang gampang basi.
 *
 * Event `change` asli DITAHAN (stopImmediatePropagation) lalu dikirim ulang
 * setelah file diganti hasil kompres. Alasannya: beberapa konsumen menyalin
 * `File` saat change (tiket: `attachments = Array.from(files)` lalu fetch
 * sendiri). Kalau change asli dibiarkan lewat, mereka memegang file 8 MB yang
 * asli dan kompresi sia-sia. Dengan menunda, semua konsumen melihat file
 * kecil — tepat sekali.
 *
 * Format hasil JPEG (keputusan user 2026-12-09), bukan WebP: WebP cuma
 * ±18% lebih kecil pada uji 18 foto, sedangkan JPEG pasti terbuka di mana
 * saja — bukti yang diunduh admin lalu diteruskan ke pihak lain, penampil foto
 * lama, iPhone lama yang memang tak bisa membuat WebP.
 *
 * Tanpa Web Worker: decode `<img>.decode()` dan encode `canvas.toBlob()`
 * sudah asinkron di luar main thread; yang tersisa di main thread cuma
 * drawImage ke kanvas ≤ 2048 px. Worker menambah bundling & fallback tanpa
 * keuntungan nyata.
 */

export const TARGET_BYTES = 1024 * 1024;
export const DEFAULT_MAX_KB = 5120;

/**
 * side/quality = titik awal; floorSide/floorQuality = lantai keterbacaan.
 * Angka `teks` hasil uji 2026-12-09: tulisan ≥ 16 px di foto asli tetap
 * terbaca; `umum` butuh ≥ 20 px. Di bawah lantai foto TIDAK dirusak lagi
 * walau masih > 1 MB — batas server 5 MB yang menjaga.
 */
export const PROFILES = {
    teks: { side: 2048, quality: 0.85, floorSide: 1600, floorQuality: 0.75 },
    umum: { side: 1600, quality: 0.8, floorSide: 1280, floorQuality: 0.65 },
};

const COMPRESSIBLE_TYPES = ['image/jpeg', 'image/png', 'image/webp', 'image/heic', 'image/heif'];
const COMPRESSIBLE_EXT = /\.(jpe?g|png|webp|heic|heif)$/i;

/** Perlu dikompres? Hanya foto raster yang melewati target; GIF/SVG/PDF dibiarkan. */
export function isCompressible(file, targetBytes = TARGET_BYTES) {
    if (!file || typeof file.size !== 'number') {
        return false;
    }

    const type = (file.type || '').toLowerCase();
    // HEIC sering datang tanpa MIME di browser non-Safari — jatuh ke ekstensi.
    const recognised = type ? COMPRESSIBLE_TYPES.includes(type) : COMPRESSIBLE_EXT.test(file.name || '');

    return recognised && file.size > targetBytes;
}

/** Perkecil supaya sisi terpanjang ≤ maxSide; tidak pernah memperbesar. */
export function fitWithin(width, height, maxSide) {
    const scale = Math.min(1, maxSide / Math.max(width, height));

    return {
        width: Math.max(1, Math.round(width * scale)),
        height: Math.max(1, Math.round(height * scale)),
    };
}

/** Urutan percobaan: turunkan kualitas dulu, baru resolusi; berhenti di lantai. */
export function attemptPlan(profile) {
    const plan = [];
    for (const side of [profile.side, profile.floorSide]) {
        for (let q = profile.quality; q >= profile.floorQuality - 1e-9; q -= 0.05) {
            plan.push({ side, quality: Math.round(q * 100) / 100 });
        }
    }

    return plan;
}

export function compressedName(name) {
    const base = (name || 'foto').replace(/\.[^./\\]+$/, '') || 'foto';

    return `${base}.jpg`;
}

export function formatSize(bytes) {
    if (bytes >= 1024 * 1024) {
        return `${(bytes / (1024 * 1024)).toLocaleString('id-ID', { maximumFractionDigits: 1 })} MB`;
    }

    return `${Math.max(1, Math.round(bytes / 1024))} KB`;
}

function encodeJpeg(canvas, quality) {
    return new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', quality));
}

/**
 * Kompres satu foto. Mengembalikan Blob, atau null bila hasilnya tidak lebih
 * kecil dari asli. Melempar bila browser tidak bisa membuka foto (HEIC di
 * non-Safari, memori habis) — pemanggil yang memutuskan fallback-nya.
 *
 * `<img>` dipakai (bukan createImageBitmap) karena di semua browser modern
 * naturalWidth/drawImage-nya sudah mengikuti orientasi EXIF — foto HP yang
 * disimpan "miring" tetap tegak tanpa membaca EXIF sendiri.
 */
export async function compressImage(file, profile = PROFILES.teks, targetBytes = TARGET_BYTES) {
    const url = URL.createObjectURL(file);
    let canvas = null;

    try {
        const img = new Image();
        img.decoding = 'async';
        img.src = url;
        await img.decode();

        const sourceWidth = img.naturalWidth;
        const sourceHeight = img.naturalHeight;
        if (!sourceWidth || !sourceHeight) {
            throw new Error('Dimensi foto tidak terbaca');
        }

        let best = null;
        let drawnSide = null;
        for (const { side, quality } of attemptPlan(profile)) {
            if (side !== drawnSide) {
                const { width, height } = fitWithin(sourceWidth, sourceHeight, side);
                if (canvas) {
                    canvas.width = 0;
                }
                canvas = document.createElement('canvas');
                canvas.width = width;
                canvas.height = height;
                const ctx = canvas.getContext('2d');
                ctx.imageSmoothingEnabled = true;
                ctx.imageSmoothingQuality = 'high';
                // JPEG tak punya alpha: tanpa latar putih, PNG transparan jadi hitam.
                ctx.fillStyle = '#fff';
                ctx.fillRect(0, 0, width, height);
                ctx.drawImage(img, 0, 0, width, height);
                drawnSide = side;
            }

            const blob = await encodeJpeg(canvas, quality);
            if (!blob) {
                throw new Error('Browser gagal menyimpan ulang foto');
            }
            if (!best || blob.size < best.size) {
                best = blob;
            }
            if (blob.size <= targetBytes) {
                best = blob;
                break;
            }
        }

        return best && best.size < file.size ? best : null;
    } finally {
        if (canvas) {
            canvas.width = 0;
        }
        URL.revokeObjectURL(url);
    }
}

function maxUploadBytes() {
    const kb = Number(document.querySelector('meta[name="photo-upload-max-kb"]')?.content);

    return (Number.isFinite(kb) && kb > 0 ? kb : DEFAULT_MAX_KB) * 1024;
}

const STATUS_TONE = {
    busy: 'text-slate-500 dark:text-slate-400',
    ok: 'text-emerald-600 dark:text-emerald-400',
    error: 'text-rose-600 dark:text-rose-400',
};

/**
 * Teks status tepat setelah input. Inilah pengganti "layar blank": teknisi
 * langsung tahu sistem sedang bekerja, dan halaman tetap bisa diisi.
 */
export function showStatus(input, text, tone) {
    let el = input.nextElementSibling;
    if (!el || !el.hasAttribute('data-photo-compress-status')) {
        el = document.createElement('p');
        el.setAttribute('data-photo-compress-status', '');
        el.setAttribute('role', 'status');
        el.setAttribute('aria-live', 'polite');
        input.insertAdjacentElement('afterend', el);
    }
    el.className = `mt-1 text-[11px] leading-snug ${STATUS_TONE[tone]}`;
    el.dataset.tone = tone;
    el.textContent = text;
}

export function clearStatus(input) {
    const el = input.nextElementSibling;
    if (el && el.hasAttribute('data-photo-compress-status')) {
        el.remove();
    }
}

/**
 * Kompres semua file yang perlu di satu input. Gagal kompres tidak memblokir
 * selama asli ≤ batas server; asli > batas ditolak DI HP — jangan biarkan
 * teknisi menunggu upload lama lalu ditolak server.
 */
async function processInput(input, files, isCurrent) {
    const profile = PROFILES[input.dataset.compressProfile] ?? PROFILES.teks;
    const maxBytes = maxUploadBytes();
    showStatus(input, files.length > 1 ? `Memperkecil ${files.length} foto…` : 'Memperkecil foto…', 'busy');

    const kept = [];
    const notes = [];
    const rejected = [];
    for (const file of files) {
        if (!isCompressible(file)) {
            kept.push(file);
            continue;
        }

        let blob = null;
        try {
            blob = await compressImage(file, profile);
        } catch {
            blob = null;
        }

        if (blob) {
            const small = new File([blob], compressedName(file.name), { type: 'image/jpeg', lastModified: Date.now() });
            kept.push(small);
            notes.push(`${formatSize(file.size)} → ${formatSize(small.size)}`);
        } else if (file.size <= maxBytes) {
            kept.push(file);
            notes.push(`${formatSize(file.size)} (tidak bisa diperkecil, dikirim apa adanya)`);
        } else {
            rejected.push(file);
        }
    }

    // Teknisi sudah memilih foto lain selagi yang ini diproses — hasil lama dibuang.
    if (!isCurrent()) {
        return false;
    }

    try {
        const transfer = new DataTransfer();
        kept.forEach((file) => transfer.items.add(file));
        input.files = transfer.files;
    } catch {
        // Browser tanpa DataTransfer yang bisa di-assign: biarkan file asli.
        clearStatus(input);

        return true;
    }

    if (rejected.length > 0) {
        if (kept.length === 0) {
            input.value = '';
        }
        const maxLabel = formatSize(maxBytes);
        showStatus(
            input,
            `Foto ${formatSize(rejected[0].size)} tidak bisa diperkecil di HP ini dan melebihi batas ${maxLabel}. Ambil ulang dengan kamera bawaan.`,
            'error',
        );
    } else {
        showStatus(input, `${notes.join(', ')} ✓`, 'ok');
        // Dibaca staged-upload.js (Lapis 2) untuk menyambung status upload
        // latar di belakang ringkasan ukuran: "8,1 MB → 620 KB · Terkirim ✓".
        input.nextElementSibling.dataset.note = notes.join(', ');
    }

    return true;
}

/** @type {Map<HTMLInputElement, Promise<void>>} */
const pending = new Map();

/**
 * Selesai ketika semua foto di form ini selesai diperkecil. Dipakai jalur
 * yang tidak memicu event `submit` (`form.submit()` di Pemasangan/Speedtest)
 * lewat `window.photoUploads.ready(form)` — lihat staged-upload.js.
 */
export function compressionSettled(form) {
    return Promise.allSettled([...pending].filter(([input]) => input.form === form).map(([, job]) => job));
}
const generation = new WeakMap();
const replayed = new WeakSet();

function onChange(event) {
    const input = event.target;
    if (replayed.has(event) || !(input instanceof HTMLInputElement) || input.type !== 'file') {
        return;
    }
    if (input.hasAttribute('data-no-compress')) {
        return;
    }

    const files = Array.from(input.files || []);
    if (!files.some((file) => isCompressible(file))) {
        clearStatus(input);

        return;
    }

    // Tahan change asli; konsumen lain menerima change ulang berisi file kecil.
    event.stopImmediatePropagation();

    const ticket = (generation.get(input) ?? 0) + 1;
    generation.set(input, ticket);
    const isCurrent = () => generation.get(input) === ticket;

    const job = processInput(input, files, isCurrent)
        .catch(() => isCurrent())
        .then((replay) => {
            if (!isCurrent()) {
                return;
            }
            pending.delete(input);
            if (replay) {
                const again = new Event('change', { bubbles: true });
                replayed.add(again);
                input.dispatchEvent(again);
            }
        });
    pending.set(input, job);
}

/**
 * Simpan ditekan saat foto masih diperkecil → tahan, lalu kirim ulang begitu
 * selesai (biasanya < 2 detik). Tanpa ini form bisa terkirim membawa foto asli
 * 8 MB, atau — kalau change masih ditahan — tanpa foto sama sekali.
 *
 * Batas: hanya submit lewat <form>. Halaman yang mengirim lewat fetch dari
 * tombol sendiri (mis. Buat Tiket) tidak tertahan di sini; jendela risikonya
 * cuma selama status "Memperkecil foto…" tampil.
 */
function onSubmit(event) {
    const form = event.target;
    if (!(form instanceof HTMLFormElement)) {
        return;
    }

    const jobs = [...pending].filter(([input]) => input.form === form).map(([, job]) => job);
    if (jobs.length === 0) {
        return;
    }

    event.preventDefault();
    event.stopImmediatePropagation();
    const submitter = event.submitter && event.submitter.form === form ? event.submitter : undefined;

    Promise.allSettled(jobs).then(() => {
        if (form.isConnected) {
            form.requestSubmit(submitter);
        }
    });
}

if (typeof window !== 'undefined' && typeof document !== 'undefined' && !window.__imageCompressInstalled) {
    window.__imageCompressInstalled = true;
    document.addEventListener('change', onChange, true);
    document.addEventListener('submit', onSubmit, true);
}
