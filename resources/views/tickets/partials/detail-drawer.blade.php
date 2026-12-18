{{--
    Drawer detail tiket — SATU partial dipakai Worksheet Helpdesk
    (tickets/create.blade.php) DAN Worksheet NOC (noc/worksheet.blade.php).
    Acuan layout: worksheet_helpdesk_noc_v2.html (#ticketDrawer).

    Dua halaman kerja itu SENGAJA gak melempar user ke /tickets/{id} cuma buat
    baca detail — halaman penuh disisakan buat arsip (Ticket Selesai, Ticket
    Dibatalkan, History Ticketing) yang memang berangkat dari daftar statis.

    Kontrak dengan halaman pemanggil (biar partial ini gak tahu-menahu soal
    struktur data masing-masing halaman):

      buka          : window.dispatchEvent(new CustomEvent('open-ticket-drawer', { detail: { id } }))
      tutup         : window.dispatchEvent(new CustomEvent('close-ticket-drawer'))
      tombol aksi   : partial ini men-dispatch 'ticket-drawer-action'
                      { detail: { id, action: 'close'|'fop'|'noc'|'return'|'cancel' } }
                      → halaman pemanggil yang nyambungin ke dialog konfirmasi
                        + endpoint-nya sendiri. Konfirmasi & POST TIDAK diduplikasi
                        di sini; satu sumber per halaman.

    Isi drawer diambil dari endpoint `tickets.detail-json` (bercek `tickets.view`
    + Region scope), bukan dari payload daftar — riwayat & lampiran cuma dibutuhin
    buat satu tiket yang dibuka.
--}}
{{--
    x-effect: kunci scroll halaman selama drawer kebuka — tanpa ini, scroll di
    atas backdrop malah menggeser tabel di belakangnya, dan waktu drawer ditutup
    posisi baris yang tadi diklik udah pindah. Pola sama dengan components/ui/drawer.

    `body.overflow-hidden` doang CUKUP di desktop (mouse wheel scroll body),
    tapi TIDAK di real device (touch): browser mobile scroll `<body>` lewat
    touch-drag walau `overflow:hidden` — itu cuma matiin scrollbar/scroll
    programatik body, bukan gesture touch di atasnya. Efeknya: list di
    belakang backdrop kebawa scroll pas jari geser drawer, bikin drawer
    "loncat"/misalign secara visual. Fix baku: kunci beneran pakai
    `position:fixed` di body sambil nyimpen `scrollY`, baru dibalikin lewat
    `window.scrollTo` pas ditutup — teknik ini yang bikin touch-drag gak
    tembus ke document di belakang (Android Chrome & iOS Safari sama-sama
    butuh ini, gak cukup overflow-hidden doang).

    Sekalian dispatch 'ticket-drawer-shown'/'ticket-drawer-hidden' tiap `shown`
    beneran berubah — SATU-SATUNYA sinyal yang bisa dipercaya halaman pemanggil
    buat tahu drawer lagi kebuka/ketutup. `close-ticket-drawer` (event di bawah)
    itu PERMINTAAN tutup dari luar, BUKAN notifikasi state — close() yang
    dipicu dari dalam sini sendiri (tombol X, klik backdrop, Escape) cuma
    nyetel `shown = false` langsung, gak pernah lewat event itu. Halaman
    pemanggil yang nebak status drawer dari `open-ticket-drawer`/
    `close-ticket-drawer` doang bakal salah tiap kali drawer ditutup manual —
    lihat docs/plan/analisa-percepatan-alur-helpdesk-noc.md (bug row-navigasi
    kececer abis Escape).
--}}
<div x-data="ticketDetailDrawer()" x-on:open-ticket-drawer.window="open($event.detail.id)"
     x-on:close-ticket-drawer.window="close()"
     x-on:keydown.escape.window="close()"
     x-effect="lockBodyScroll(shown); window.dispatchEvent(new CustomEvent(shown ? 'ticket-drawer-shown' : 'ticket-drawer-hidden'))">

    {{--
        Backdrop mulai di bawah navbar (top-16 = tinggi header layout) supaya
        navbar tetap utuh & bisa diklik, bukan ketiban panel setengah transparan.

        z-[60] LITERAL, bukan `z-drawer`: token `--z-drawer` cuma dideklarasikan
        di :root, DI LUAR blok @theme — dan z-index bukan namespace yang
        di-generate Tailwind v4 dari @theme. Jadi class `z-drawer` gak pernah ada
        di CSS hasil build (cek: public/build/assets/*.css cuma punya .z-10..z-50)
        dan elemennya jatuh ke z-index:auto — kalah sama sidebar mobile (z-40).
        Pola yang beneran jalan di repo ini: literal (lihat components/dialog z-[100]).
    --}}
    <div x-show="shown" x-transition.opacity @click="close()"
         class="fixed inset-0 top-16 bg-slate-950/60 backdrop-blur-sm z-[60]" x-cloak></div>

    {{--
        Panel kanan — masuk dari kanan ke kiri (translate-x-full → 0), keluar
        kiri ke kanan (0 → translate-x-full). Durasi & easing (320ms,
        cubic-bezier(0.4,0,0.2,1)) SAMA persis dengan `.panel-motion` yang
        dipakai panel "Buat Tiket Baru" (resources/css/app.css) — dua drawer
        ini kebuka gantian di halaman yang sama, jadi bahasa geraknya harus
        satu, bukan dua kurva/durasi beda yang kerasa gak nyambung.
    --}}
    <div x-show="shown" x-cloak
         x-transition:enter="transform transition-transform duration-[320ms] ease-[cubic-bezier(0.4,0,0.2,1)]"
         x-transition:enter-start="translate-x-full"
         x-transition:enter-end="translate-x-0"
         x-transition:leave="transform transition-transform duration-[320ms] ease-[cubic-bezier(0.4,0,0.2,1)]"
         x-transition:leave-start="translate-x-0"
         x-transition:leave-end="translate-x-full"
         {{-- dvh (bukan vh): di mobile, address bar yang muncul-hilang bikin 100vh
              lebih tinggi dari area kelihatan, footer drawer kepotong. Halaman
              Worksheet Helpdesk sudah pakai 100dvh, samakan. --}}
         class="fixed top-16 right-0 bottom-0 h-[calc(100dvh-4rem)] w-full max-w-2xl bg-surface border-l border-border shadow-md z-[60] flex flex-col overflow-hidden"
         role="dialog" aria-modal="true" aria-label="Detail Ticket">

        {{-- Header --}}
        <div class="p-4 bg-surface-muted border-b border-border flex items-start justify-between shrink-0">
            <div class="min-w-0">
                <div class="flex items-center gap-2 flex-wrap">
                    <h2 class="text-base font-extrabold font-mono text-sky-600 dark:text-sky-400" x-text="ticket?.code ?? '—'"></h2>
                    {{--
                        Prioritas bisa diubah langsung di sini selama tiket masih
                        di meja Ticketing (flag can_change_priority = gerbang
                        Close/Escalate). Sudah di FOP → badge baca-saja; ubahnya
                        lewat /fop-tasks (lihat TicketService::changePriority()).
                    --}}
                    <template x-if="ticket?.priority && !ticket?.actions?.can_change_priority">
                        <span class="px-2 py-0.5 text-[10px] font-bold rounded border border-border bg-surface text-text-secondary" x-text="ticket.priority"></span>
                    </template>
                    <template x-if="ticket?.actions?.can_change_priority">
                        <label class="relative inline-flex items-center" title="Ubah prioritas ticket">
                            <span class="sr-only">Prioritas</span>
                            <select :value="ticket.priority" @change="changePriority($event.target.value, $event.target)"
                                    :disabled="savingPriority"
                                    data-drawer-priority
                                    class="pl-2 pr-6 py-0.5 text-[10px] font-bold rounded border border-sky-300 dark:border-sky-700 bg-surface text-text-main appearance-none cursor-pointer focus:outline-none focus:ring-2 focus:ring-sky-500/20 disabled:opacity-60 disabled:cursor-wait">
                                @foreach(\App\Enums\FopTaskPriority::cases() as $p)
                                    <option value="{{ $p->value }}">{{ $p->value }}</option>
                                @endforeach
                            </select>
                            <svg class="h-3 w-3 absolute right-1.5 text-text-muted pointer-events-none" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" />
                            </svg>
                        </label>
                    </template>
                    <template x-if="ticket?.type">
                        <span class="px-2 py-0.5 text-[10px] font-bold font-mono rounded border border-border bg-surface text-text-secondary" x-text="ticket.type_label ?? ticket.type"></span>
                    </template>
                </div>
                <p class="text-[11px] text-text-muted mt-0.5">Detail Ticket — routing Helpdesk / NOC / FOP</p>
            </div>
            <button type="button" @click="close()"
                    class="shrink-0 w-8 h-8 rounded-lg border border-border bg-surface text-text-muted hover:text-text-main hover:bg-surface-muted flex items-center justify-center cursor-pointer">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                </svg>
                <span class="sr-only">Tutup</span>
            </button>
        </div>

        <div class="flex-1 overflow-y-auto custom-scrollbar p-4 space-y-4 text-xs">

            <template x-if="loading">
                <div class="space-y-3">
                    <div class="h-20 rounded-lg bg-surface-muted animate-pulse"></div>
                    <div class="h-32 rounded-lg bg-surface-muted animate-pulse"></div>
                    <div class="h-24 rounded-lg bg-surface-muted animate-pulse"></div>
                </div>
            </template>

            <template x-if="!loading && failed">
                <p class="p-4 rounded-lg border border-border bg-surface-muted text-text-muted">
                    Gagal memuat detail ticket. Tutup drawer dan coba lagi.
                </p>
            </template>

            <template x-if="!loading && ticket">
                <div class="space-y-4">

                    {{-- Status + atribusi --}}
                    <div class="rounded-lg border border-border bg-surface-muted p-4 space-y-3">
                        <div class="flex items-center justify-between gap-2 border-b border-border pb-2.5 flex-wrap">
                            <div class="flex items-center gap-2">
                                <span class="text-xs font-semibold text-text-muted">Status:</span>
                                <span class="px-2.5 py-0.5 text-xs font-bold rounded border" :class="ticket.status_badge" x-text="ticket.status_label"></span>
                            </div>
                            <template x-if="ticket.fop_task_number">
                                <span class="px-2.5 py-0.5 text-[10px] font-bold font-mono rounded border border-border bg-surface text-text-secondary"
                                      x-text="'Task FOP ' + ticket.fop_task_number"></span>
                            </template>
                        </div>
                        <dl class="grid grid-cols-2 gap-2">
                            <div>
                                <dt class="text-[10px] font-bold uppercase tracking-wider text-text-muted">Dikirim Oleh</dt>
                                <dd class="text-text-secondary font-medium" x-text="ticket.created_by ?? '—'"></dd>
                            </div>
                            <div>
                                <dt class="text-[10px] font-bold uppercase tracking-wider text-text-muted">Waktu Masuk</dt>
                                <dd class="text-text-secondary font-mono" x-text="ticket.created_at"></dd>
                            </div>
                            <div>
                                <dt class="text-[10px] font-bold uppercase tracking-wider text-text-muted">Kategori Issue</dt>
                                <dd class="text-text-secondary" x-text="ticket.issue_category ?? '—'"></dd>
                            </div>
                            <div>
                                {{--
                                    Buat tiket jalur FOP, ini "kapan diserahkan ke FOP" &
                                    "berapa lama di meja Ticketing" — BUKAN waktu pekerjaan
                                    lapangan beres (itu diukur di modul FOP).
                                --}}
                                <dt class="text-[10px] font-bold uppercase tracking-wider text-text-muted">Selesai / Diserahkan</dt>
                                <dd class="text-text-secondary font-mono">
                                    <span x-text="ticket.resolved_at ?? '—'"></span>
                                    <span x-show="ticket.solving_time" class="text-text-muted" x-text="' (' + ticket.solving_time + ')'"></span>
                                </dd>
                            </div>
                        </dl>
                    </div>

                    {{-- Linked Task FOP Info Box --}}
                    <template x-if="ticket.fop_task">
                        <div class="rounded-lg border border-sky-200 dark:border-sky-900/50 bg-sky-50/50 dark:bg-slate-900/40 p-3.5 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                            <div class="flex items-center gap-3 min-w-0">
                                <div class="p-2 rounded-lg bg-sky-100 dark:bg-sky-950 text-sky-600 dark:text-sky-400 shrink-0">
                                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2" />
                                    </svg>
                                </div>
                                <div class="text-xs min-w-0">
                                    <div class="flex items-center gap-2">
                                        <span class="font-bold text-text-main">Task FOP Lapangan Terkait:</span>
                                        <span class="font-mono font-bold text-sky-600 dark:text-sky-400" x-text="ticket.fop_task.number"></span>
                                    </div>
                                    <p class="text-text-muted mt-0.5 truncate">
                                        Teknisi: <span class="font-medium text-text-main" x-text="ticket.fop_task.technicians || 'Belum ada teknisi FOP ditugaskan'"></span>
                                    </p>
                                </div>
                            </div>
                            <template x-if="ticket.fop_task.can_view">
                                <a :href="ticket.fop_task.url"
                                   class="shrink-0 inline-flex items-center gap-1 px-3 py-1.5 rounded bg-sky-600 text-white text-xs font-bold hover:bg-sky-700 transition-colors shadow-xs">
                                    Buka Task FOP →
                                </a>
                            </template>
                        </div>
                    </template>

                    {{--
                        Tiket "Terputus" — pernah dieskalasi ke FOP tapi FopTask-nya
                        udah dihapus (fop_task_id nullOnDelete). Pakai flag
                        `fop_task_orphan` dari server, JANGAN dicek lewat
                        `!fop_task && fop_task_number`: dua-duanya turunan relasi yang
                        sama, jadi begitu task-nya hilang dua-duanya null dan kondisi
                        itu gak akan pernah nyala. Tanpa region ini, box FOP hilang
                        gitu aja tanpa penjelasan.
                    --}}
                    <template x-if="ticket.fop_task_orphan">
                        <div class="rounded-lg border border-border bg-surface-muted p-3.5 flex items-center gap-2 text-text-muted">
                            <svg class="h-4 w-4 text-amber-500 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                            <span>Task FOP untuk ticket ini sudah tidak aktif — data ticket tetap tersimpan sebagai riwayat audit.</span>
                        </div>
                    </template>

                    {{-- Aksi — flag dari Ticket::actionFlagsFor(), gerbang tampilan doang --}}
                    <div class="rounded-lg border border-border bg-surface-muted p-4">
                        <p class="text-[11px] font-bold uppercase tracking-wider text-text-muted mb-2.5">Aksi Ticket</p>

                        <div class="flex items-center gap-2 flex-wrap">
                            <template x-if="ticket.actions?.can_close">
                                <button type="button" data-drawer-action @click="act('close')"
                                        class="px-3 py-2 rounded-lg text-[10px] font-bold uppercase tracking-wide bg-emerald-600 text-white hover:bg-emerald-700 active:scale-95 transition-all cursor-pointer">
                                    Selesai
                                </button>
                            </template>
                            <template x-if="ticket.actions?.can_escalate_noc">
                                <button type="button" data-drawer-action @click="act('noc')"
                                        class="px-3 py-2 rounded-lg text-[10px] font-bold uppercase tracking-wide bg-amber-600 text-white hover:bg-amber-700 active:scale-95 transition-all cursor-pointer">
                                    Assign NOC
                                </button>
                            </template>
                            <template x-if="ticket.actions?.can_escalate_fop">
                                <button type="button" data-drawer-action @click="act('fop')"
                                        class="px-3 py-2 rounded-lg text-[10px] font-bold uppercase tracking-wide bg-sky-600 text-white hover:bg-sky-700 active:scale-95 transition-all cursor-pointer">
                                    Assign FOP
                                </button>
                            </template>
                            <template x-if="ticket.actions?.can_return_to_helpdesk">
                                <button type="button" data-drawer-action @click="act('return')"
                                        class="px-3 py-2 rounded-lg text-[10px] font-bold uppercase tracking-wide bg-slate-600 text-white hover:bg-slate-700 active:scale-95 transition-all cursor-pointer">
                                    Kembalikan
                                </button>
                            </template>
                            <template x-if="ticket.actions?.can_cancel">
                                <button type="button" data-drawer-action @click="act('cancel')"
                                        class="px-3 py-2 rounded-lg text-[10px] font-bold uppercase tracking-wide bg-red-600 text-white hover:bg-red-700 active:scale-95 transition-all cursor-pointer">
                                    Batalkan
                                </button>
                            </template>
                        </div>

                        <p x-show="!hasAnyAction" class="text-[11px] text-text-muted">
                            Ticket sudah di tangan FOP. Pembatalan &amp; perubahan berikutnya dilakukan dari modul Task FOP.
                        </p>
                    </div>

                    {{--
                        Snapshot Pelanggan vs Roster Pelanggan Terdampak (Batch)
                    --}}
                    <template x-if="ticket.is_batch">
                        <div class="rounded-lg border border-violet-300 dark:border-violet-800/80 bg-violet-50/40 dark:bg-violet-950/20 p-4 space-y-3">
                            <div class="flex items-center justify-between border-b border-violet-200 dark:border-violet-800/60 pb-2.5">
                                <div class="flex items-center gap-2">
                                    <span class="w-2 h-2 rounded-full bg-violet-500 animate-pulse"></span>
                                    <h3 class="text-[11px] font-black uppercase tracking-wider text-violet-700 dark:text-violet-300">
                                        Pelanggan Terdampak (Batch)
                                    </h3>
                                </div>
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold font-mono bg-violet-100 dark:bg-violet-900/60 text-violet-700 dark:text-violet-300 border border-violet-300 dark:border-violet-700"
                                      x-text="ticket.batch_members_count + ' Pelanggan'"></span>
                            </div>

                            <p class="text-[11px] text-text-muted">
                                Insiden jaringan di Region <strong class="text-text-main" x-text="ticket.customer.pop || '—'"></strong> berdampak pada pelanggan berikut:
                            </p>

                            <div class="space-y-1.5 max-h-60 overflow-y-auto custom-scrollbar pr-1">
                                <template x-for="(m, i) in ticket.batch_members" :key="m.id">
                                    <div class="p-2 rounded-lg border border-border bg-surface hover:bg-surface-muted/50 transition-colors flex items-center justify-between gap-2 shadow-2xs">
                                        <div class="min-w-0 flex items-center gap-2">
                                            <span class="font-mono text-[10px] font-bold text-sky-600 dark:text-sky-400 bg-sky-50 dark:bg-sky-950/60 px-2 py-0.5 rounded-md border border-sky-200 dark:border-sky-900 shrink-0"
                                                  x-text="m.cid"></span>
                                            <span class="font-bold text-text-main text-xs truncate" :title="m.customer_name" x-text="m.customer_name"></span>
                                        </div>

                                        <div class="shrink-0 flex items-center gap-1.5">
                                            <template x-if="m.phone && m.phone !== '—'">
                                                <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-md bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-400 border border-emerald-200 dark:border-emerald-800/60 text-[10px] font-mono font-bold"
                                                      title="Nomor WhatsApp">
                                                    <svg class="h-3 w-3 text-emerald-600 dark:text-emerald-400 shrink-0" fill="currentColor" viewBox="0 0 24 24">
                                                        <path d="M.057 24l1.687-6.163c-1.041-1.804-1.588-3.849-1.587-5.946.003-6.556 5.338-11.891 11.893-11.891 3.181.001 6.167 1.24 8.413 3.488 2.245 2.248 3.481 5.236 3.48 8.414-.003 6.557-5.338 11.892-11.893 11.892-1.99-.001-3.951-.5-5.688-1.448l-6.305 1.654zm6.597-3.807c1.676.995 3.276 1.591 5.392 1.592 5.448 0 9.886-4.434 9.889-9.885.002-5.462-4.415-9.89-9.881-9.892-5.452 0-9.887 4.434-9.889 9.884-.001 2.225.651 3.891 1.746 5.634l-.999 3.648 3.742-.981z"/>
                                                    </svg>
                                                    <span x-text="m.phone"></span>
                                                </span>
                                            </template>
                                            <template x-if="!m.phone || m.phone === '—'">
                                                <span class="text-text-muted italic text-[10px]">—</span>
                                            </template>
                                        </div>
                                    </div>
                                </template>
                                <p x-show="ticket.batch_members.length === 0" class="text-[11px] text-text-muted italic text-center py-2">
                                    Belum ada pelanggan terdampak yang dicatat.
                                </p>
                            </div>
                        </div>
                    </template>

                    {{-- Snapshot pelanggan (Non-Batch) — nilai saat tiket dibuat --}}
                    <template x-if="!ticket.is_batch">
                        <div class="rounded-lg border border-border bg-surface-muted p-4 space-y-3">
                            <h3 class="text-[11px] font-bold uppercase tracking-wider text-sky-600 dark:text-sky-400 border-b border-border pb-2">
                                Snapshot Pelanggan
                            </h3>

                            <div class="rounded-lg border border-border bg-surface overflow-hidden">
                                <div class="grid grid-cols-2 border-b border-border">
                                    <div class="p-2.5 border-r border-border">
                                        <span class="block text-[10px] font-bold uppercase text-text-muted">Nama</span>
                                        <span class="font-semibold text-text-main" x-text="ticket.customer.name ?? '—'"></span>
                                    </div>
                                    <div class="p-2.5">
                                        <span class="block text-[10px] font-bold uppercase text-text-muted">CID</span>
                                        <span class="font-bold font-mono text-sky-600 dark:text-sky-400" x-text="ticket.customer.cid ?? '—'"></span>
                                    </div>
                                </div>
                                <div class="grid grid-cols-2 border-b border-border">
                                    <div class="p-2.5 border-r border-border">
                                        <span class="block text-[10px] font-bold uppercase text-text-muted">No HP</span>
                                        <template x-if="ticket.customer.phone">
                                            <span class="inline-flex items-center gap-1.5 font-mono text-emerald-600 dark:text-emerald-400 font-semibold text-xs"
                                                  title="Nomor WhatsApp">
                                                <svg class="h-3.5 w-3.5 fill-current text-emerald-600 dark:text-emerald-400 shrink-0" viewBox="0 0 24 24">
                                                    <path d="M.057 24l1.687-6.163c-1.041-1.804-1.588-3.849-1.587-5.946.003-6.556 5.338-11.891 11.893-11.891 3.181.001 6.167 1.24 8.413 3.488 2.245 2.248 3.481 5.236 3.48 8.414-.003 6.557-5.338 11.892-11.893 11.892-1.99-.001-3.951-.5-5.688-1.448l-6.305 1.654zm6.597-3.807c1.676.995 3.276 1.591 5.392 1.592 5.448 0 9.886-4.434 9.889-9.885.002-5.462-4.415-9.89-9.881-9.892-5.452 0-9.887 4.434-9.889 9.884-.001 2.225.651 3.891 1.746 5.634l-.999 3.648 3.742-.981z"/>
                                                </svg>
                                                <span x-text="ticket.customer.phone"></span>
                                            </span>
                                        </template>
                                        <span x-show="!ticket.customer.phone" class="text-text-muted">—</span>
                                    </div>
                                    <div class="p-2.5">
                                        <span class="block text-[10px] font-bold uppercase text-text-muted">Paket</span>
                                        <span class="font-semibold text-text-secondary" x-text="ticket.customer.package ?? '—'"></span>
                                    </div>
                                </div>
                                <div class="p-2.5 border-b border-border">
                                    <span class="block text-[10px] font-bold uppercase text-text-muted">Alamat / Desa</span>
                                    <span class="text-text-secondary" x-text="[ticket.customer.address, ticket.customer.village].filter(Boolean).join(' — ') || '—'"></span>
                                    <template x-if="ticket.customer.maps_url">
                                        <a :href="ticket.customer.maps_url" target="_blank" rel="noopener"
                                           class="block mt-1 font-bold text-sky-600 dark:text-sky-400 hover:underline">Buka di Google Maps</a>
                                    </template>
                                </div>
                                <div class="grid grid-cols-2">
                                    <div class="p-2.5 border-r border-border">
                                        <span class="block text-[10px] font-bold uppercase text-text-muted">Region / ODP</span>
                                        <span class="text-text-secondary"
                                              x-text="(ticket.customer.pop ?? '—') + ' / ' + (ticket.customer.odp ?? '—')"></span>
                                    </div>
                                    <div class="p-2.5">
                                        <span class="block text-[10px] font-bold uppercase text-text-muted">Perangkat</span>
                                        <span class="font-mono text-text-secondary" x-text="ticket.customer.device ?? '—'"></span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </template>

                    {{-- Keluhan & catatan teknis --}}
                    <div class="rounded-lg border border-border bg-surface-muted p-4 space-y-3">
                        <h3 class="text-[11px] font-bold uppercase tracking-wider text-sky-600 dark:text-sky-400 border-b border-border pb-2">
                            Keluhan &amp; Catatan
                        </h3>
                        <div>
                            <p class="text-[10px] font-bold uppercase text-text-muted mb-1">Detail Keluhan</p>
                            <p class="p-3 rounded-lg border border-border bg-surface text-text-secondary whitespace-pre-line"
                               x-text="ticket.detail_keluhan || '—'"></p>
                        </div>
                        <div>
                            <p class="text-[10px] font-bold uppercase text-text-muted mb-1">Catatan Teknis</p>
                            <p class="p-3 rounded-lg border border-border bg-surface text-text-muted italic whitespace-pre-line"
                               x-text="ticket.catatan_teknis || '—'"></p>
                        </div>
                    </div>

                    {{-- Lampiran — disk privat, link lewat endpoint bercek permission --}}
                    <div x-show="ticket.attachments.length" class="rounded-lg border border-border bg-surface-muted p-4 space-y-2">
                        <h3 class="text-[11px] font-bold uppercase tracking-wider text-text-secondary border-b border-border pb-2">Lampiran</h3>
                        <template x-for="file in ticket.attachments" :key="file.url">
                            <a :href="file.url" target="_blank" rel="noopener"
                               class="flex items-center justify-between gap-2 p-2.5 rounded-lg border border-border bg-surface hover:bg-surface-muted transition-colors">
                                <div class="flex items-center gap-2 min-w-0">
                                    <template x-if="file.is_image">
                                        <svg class="h-4 w-4 shrink-0 text-sky-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z" />
                                        </svg>
                                    </template>
                                    <template x-if="!file.is_image">
                                        <svg class="h-4 w-4 shrink-0 text-amber-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z" />
                                        </svg>
                                    </template>
                                    <span class="truncate font-medium text-text-main" x-text="file.name"></span>
                                </div>
                                <span class="text-[10px] text-text-muted shrink-0 font-mono" x-text="(file.size || '') + (file.uploader ? ' • ' + file.uploader : '')"></span>
                            </a>
                        </template>
                    </div>

                    {{-- Riwayat Task FOP (Teknisi Lapangan) --}}
                    <template x-if="ticket.fop_task && ticket.fop_task.histories && ticket.fop_task.histories.length">
                        <div class="rounded-lg border border-border bg-surface-muted p-4 space-y-2">
                            <h3 class="text-[11px] font-bold uppercase tracking-wider text-text-secondary border-b border-border pb-2">
                                Riwayat Task FOP (Teknisi Lapangan)
                            </h3>
                            <template x-for="(history, index) in ticket.fop_task.histories" :key="index">
                                <div class="p-2.5 rounded-lg border border-border bg-surface space-y-1">
                                    <div class="flex items-center justify-between gap-2 flex-wrap">
                                        <span class="px-2 py-0.5 rounded border border-border bg-surface-muted text-[10px] font-bold font-mono text-text-main" x-text="history.label"></span>
                                        <span class="text-[10px] font-mono text-text-muted" x-text="history.happened_at"></span>
                                    </div>
                                    <p class="text-text-secondary">oleh <span class="font-semibold text-text-main" x-text="history.changed_by"></span></p>
                                </div>
                            </template>
                        </div>
                    </template>

                    {{-- Riwayat --}}
                    <div class="rounded-lg border border-border bg-surface-muted p-4 space-y-2">
                        <h3 class="text-[11px] font-bold uppercase tracking-wider text-text-secondary border-b border-border pb-2">
                            Riwayat Ticket &amp; Audit
                        </h3>
                        <template x-for="(history, index) in ticket.histories" :key="index">
                            <div class="p-2.5 rounded-lg border border-border bg-surface space-y-1">
                                <div class="flex items-center justify-between gap-2 flex-wrap">
                                    <span class="px-2 py-0.5 rounded border text-[10px] font-bold font-mono" :class="history.badge" x-text="history.label"></span>
                                    <span class="text-[10px] font-mono text-text-muted" x-text="history.happened_at"></span>
                                </div>
                                <p class="text-text-secondary">oleh <span class="font-semibold text-text-main" x-text="history.actor"></span></p>
                                <p x-show="history.reason" class="p-2 rounded-md border border-border bg-surface-muted font-mono text-text-muted"
                                   x-text="'Alasan: ' + history.reason"></p>
                            </div>
                        </template>
                        <p x-show="!ticket.histories.length" class="text-text-muted">Belum ada riwayat.</p>
                    </div>
                </div>
            </template>
        </div>

        <div class="p-3 bg-surface-muted border-t border-border flex items-center justify-between shrink-0">
            <span class="text-[10px] text-text-muted">Semua perubahan status tercatat di riwayat ticket</span>
            <button type="button" @click="close()"
                    class="px-4 py-1.5 rounded-lg border border-border bg-surface text-text-secondary hover:bg-surface-muted text-xs font-bold cursor-pointer">
                Tutup
            </button>
        </div>
    </div>
</div>

@push('scripts')
<script>
    function ticketDetailDrawer() {
        return {
            shown: false,
            loading: false,
            failed: false,
            ticket: null,
            savingPriority: false,
            _scrollY: 0,

            /**
             * `overflow-hidden` di body doang gak nahan touch-drag di HP —
             * lihat komentar x-effect di atas. `position:fixed` beneran
             * ngunci viewport; scrollY disimpen manual soalnya browser
             * reset posisi scroll begitu body jadi fixed.
             */
            lockBodyScroll(shown) {
                const body = document.body;

                if (shown) {
                    if (body.style.position === 'fixed') {
                        return;
                    }

                    this._scrollY = window.scrollY;
                    body.style.position = 'fixed';
                    body.style.top = `-${this._scrollY}px`;
                    body.style.left = '0';
                    body.style.right = '0';
                    body.classList.add('overflow-hidden');

                    return;
                }

                if (body.style.position !== 'fixed') {
                    return;
                }

                body.style.position = '';
                body.style.top = '';
                body.style.left = '';
                body.style.right = '';
                body.classList.remove('overflow-hidden');
                window.scrollTo(0, this._scrollY);
            },

            get hasAnyAction() {
                const a = this.ticket?.actions ?? {};

                return Boolean(a.can_close || a.can_escalate_noc || a.can_escalate_fop || a.can_return_to_helpdesk || a.can_cancel);
            },

            async open(id, silent = false) {
                // Tiket yang sama dibuka ulang tetap di-fetch: flag aksi &
                // riwayat bisa berubah gara-gara aksi user lain.
                // `silent` = muat ulang di tempat (habis ubah prioritas) tanpa
                // mengosongkan isi drawer jadi skeleton.
                this.shown = true;
                this.failed = false;

                if (! silent) {
                    this.loading = true;
                    this.ticket = null;
                }

                try {
                    const res = await fetch(`{{ url('/api/tickets') }}/${id}/detail`, {
                        headers: { 'Accept': 'application/json' },
                    });

                    if (! res.ok) {
                        this.failed = true;
                        return;
                    }

                    this.ticket = await res.json();
                } catch (e) {
                    this.failed = true;
                } finally {
                    this.loading = false;
                }
            },

            close() {
                this.shown = false;
            },

            /**
             * Beda dari act(): ubah prioritas gak butuh dialog konfirmasi
             * (gak memindah tiket, bisa diubah balik), jadi POST-nya di sini.
             * URL dari server (`priority_url`). Sukses → muat ulang detail
             * (riwayat & SLA ikut berubah) + kabari halaman pemanggil lewat
             * 'ticket-priority-changed' supaya daftarnya ikut segar.
             */
            async changePriority(priority, selectEl) {
                if (! this.ticket || priority === this.ticket.priority) {
                    return;
                }

                const id = this.ticket.id;
                const previous = this.ticket.priority;
                this.savingPriority = true;

                try {
                    const res = await fetch(this.ticket.priority_url, {
                        method: 'POST',
                        headers: {
                            'Accept': 'application/json',
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                        },
                        body: JSON.stringify({ priority }),
                    });
                    const body = await res.json().catch(() => ({}));

                    if (! res.ok) {
                        const firstError = body.errors ? Object.values(body.errors).flat()[0] : null;
                        window.Toast?.error('Gagal', firstError || body.message || 'Prioritas gagal diubah.');
                        selectEl.value = previous;
                        return;
                    }

                    window.Toast?.success('Berhasil', body.message);
                    window.dispatchEvent(new CustomEvent('ticket-priority-changed', { detail: { id, priority } }));
                    await this.open(id, true);
                } catch (e) {
                    window.Toast?.error('Gagal', 'Prioritas gagal diubah, periksa koneksi.');
                    selectEl.value = previous;
                } finally {
                    this.savingPriority = false;
                }
            },

            /**
             * Aksi TIDAK dieksekusi di sini — halaman pemanggil yang punya
             * dialog konfirmasi + jalur POST-nya sendiri (satu sumber per
             * halaman, biar riwayat & refresh daftar tetap konsisten).
             */
            act(action) {
                window.dispatchEvent(new CustomEvent('ticket-drawer-action', {
                    detail: { id: this.ticket.id, action },
                }));
            },
        };
    }
</script>
@endpush
