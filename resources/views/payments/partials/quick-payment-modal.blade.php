{{-- Modal Bayar Cepat: input pembayaran langsung dari baris invoice manapun,
     tanpa pindah halaman. Dipakai di customers/show.blade.php (tab Tagihan)
     dan invoices/index.blade.php (list global). --}}
@can('payments.create')
    {{-- HP (< md): layar penuh. FORM sendiri yang di-scroll (h-dvh + overflow-y-auto);
         header (judul + X) sticky atas dan footer (Batal + Catat) sticky bawah,
         keduanya anak langsung <form> supaya sticky berlaku sepanjang isi.
         Footer dulu ada di dalam kolom kanan — sticky bottom tak bisa keluar
         dari induknya, jadi tombol baru muncul setelah ringkasan habis di-scroll.
         md ke atas: tetap kartu 2 kolom seperti semula (footer di kolom 2,
         kolom kiri row-span-2). --}}
    <div id="quick-payment-modal" class="fixed inset-0 bg-slate-900/60 dark:bg-slate-950/80 backdrop-blur-[2px] transition-opacity z-50 flex items-start justify-center overflow-y-auto overscroll-contain max-md:p-0 max-md:overflow-hidden p-3 sm:p-4 hidden">
        <form id="quick-payment-form" class="bg-white dark:bg-slate-900 md:rounded-xl shadow-2xl md:border border-slate-200/80 dark:border-slate-800 w-full max-w-3xl md:my-auto max-md:h-dvh max-md:overflow-y-auto max-md:overscroll-contain md:overflow-hidden transform transition-all flex flex-col md:grid md:grid-cols-2">

            <!-- Modal Header (Spans both columns) -->
            <div class="col-span-2 px-4 md:px-6 py-2 md:py-4 max-md:min-h-14 max-md:sticky max-md:top-0 max-md:z-10 max-md:pt-[calc(env(safe-area-inset-top)+0.5rem)] border-b border-slate-100 dark:border-slate-800 flex items-center justify-between gap-3 bg-white dark:bg-slate-900">
                <h3 class="min-w-0 text-xs font-bold text-slate-800 dark:text-slate-100 uppercase tracking-wider flex flex-wrap items-center gap-x-2 gap-y-0.5">
                    <span>Catat Pembayaran Cepat</span>
                    <span class="text-slate-300 dark:text-slate-700 font-normal max-md:hidden">|</span>
                    <span id="qp-invoice-number" class="font-mono text-sky-700 dark:text-sky-400 font-bold max-md:w-full max-md:normal-case"></span>
                </h3>
                <button type="button" onclick="closeQuickPaymentModal()" aria-label="Tutup" class="shrink-0 max-md:-mr-2 max-md:w-11 max-md:h-11 max-md:inline-flex max-md:items-center max-md:justify-center text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 focus:outline-none focus-visible:ring-2 focus-visible:ring-sky-500/40 cursor-pointer p-1 rounded-md hover:bg-slate-50 dark:hover:bg-slate-800 transition-colors">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <!-- Left Column: Ringkasan & Rincian Biaya -->
            <div class="p-4 md:p-6 md:row-span-2 bg-slate-50/40 dark:bg-slate-800/30 max-md:border-b md:border-r border-slate-100 dark:border-slate-800 flex flex-col justify-between">
                <div>
                    <h4 class="text-[10px] font-bold text-slate-400 dark:text-slate-500 uppercase tracking-wider mb-3">Ringkasan Tagihan</h4>
                    <div class="space-y-2.5 text-xs text-slate-600 dark:text-slate-300">
                        <div class="flex justify-between gap-4 py-1.5 border-b border-slate-100/50 dark:border-slate-800/60">
                            <span class="text-slate-400 dark:text-slate-500">Pelanggan</span>
                            <span id="qp-pelanggan" class="font-semibold text-slate-800 dark:text-slate-200 text-right">-</span>
                        </div>
                        <div class="flex justify-between gap-4 py-1.5 border-b border-slate-100/50 dark:border-slate-800/60">
                            <span class="text-slate-400 dark:text-slate-500">Alamat</span>
                            <span id="qp-alamat" class="font-medium text-slate-800 dark:text-slate-200 text-right max-w-[200px] break-words">-</span>
                        </div>
                        <div class="flex justify-between gap-4 py-1.5 border-b border-slate-100/50 dark:border-slate-800/60">
                            <span class="text-slate-400 dark:text-slate-500">Paket Internet</span>
                            <span id="qp-paket" class="font-semibold text-slate-800 dark:text-slate-200 text-right">-</span>
                        </div>
                        <div class="flex justify-between gap-4 py-1.5 border-b border-slate-100/50 dark:border-slate-800/60">
                            <span class="text-slate-400 dark:text-slate-500">Region</span>
                            <span id="qp-pop" class="font-medium text-slate-800 dark:text-slate-200 text-right">-</span>
                        </div>
                        <div class="flex justify-between gap-4 py-1.5 border-b border-slate-100/50 dark:border-slate-800/60">
                            <span class="text-slate-400 dark:text-slate-500">No. Tagihan</span>
                            <span id="qp-no-tagihan-details" class="font-mono font-bold text-sky-700 dark:text-sky-400">-</span>
                        </div>
                        <div class="flex justify-between gap-4 py-1.5 border-b border-slate-100/50 dark:border-slate-800/60">
                            <span class="text-slate-400 dark:text-slate-500">Periode</span>
                            <span id="qp-periode" class="font-mono text-slate-800 dark:text-slate-200 text-right">-</span>
                        </div>
                        <div class="flex justify-between gap-4 py-1.5 border-b border-slate-100/50 dark:border-slate-800/60">
                            <span class="text-slate-400 dark:text-slate-500">Jatuh Tempo</span>
                            <span id="qp-jatuh-tempo" class="font-mono text-slate-800 dark:text-slate-200 text-right">-</span>
                        </div>
                        <div class="flex justify-between gap-4 py-1.5 border-b border-slate-100/50 dark:border-slate-800/60">
                            <span class="text-slate-400 dark:text-slate-500">Metode Bayar</span>
                            <span id="qp-summary-method" class="font-semibold text-slate-800 dark:text-slate-200 text-right">Cash</span>
                        </div>
                        <div class="flex justify-between gap-4 py-1.5 border-b border-slate-100/50 dark:border-slate-800/60">
                            <span class="text-slate-400 dark:text-slate-500">Saldo Pelanggan</span>
                            <span id="qp-summary-balance" class="font-mono font-semibold text-sky-700 dark:text-sky-400 text-right">Rp 0</span>
                        </div>
                    </div>

                    <h4 class="text-[10px] font-bold text-slate-400 dark:text-slate-500 uppercase tracking-wider mt-5 mb-3">Rincian Biaya</h4>
                    <div class="space-y-2 text-xs">
                        <div id="qp-items-list" class="space-y-1.5 hidden border-b border-slate-100 dark:border-slate-800/60 pb-2"></div>

                        <div class="flex justify-between gap-4" id="qp-subtotal-row">
                            <span class="text-slate-500 dark:text-slate-400">Subtotal (DPP)</span>
                            <span id="qp-subtotal" class="font-mono text-slate-800 dark:text-slate-200">Rp 0</span>
                        </div>
                        <div class="flex justify-between gap-4 text-green-700 dark:text-emerald-400 hidden" id="qp-discount-row">
                            <span>Potongan Diskon</span>
                            <span id="qp-discount" class="font-mono">- Rp 0</span>
                        </div>
                        <div class="flex justify-between gap-4" id="qp-ppn-row">
                            <span class="text-slate-500 dark:text-slate-400" id="qp-ppn-label">PPN</span>
                            <span id="qp-ppn" class="font-mono text-slate-800 dark:text-slate-200">Rp 0</span>
                        </div>
                        <div class="flex justify-between gap-4 hidden" id="qp-prorate-row">
                            <span class="text-slate-500 dark:text-slate-400">Tagihan Prorate</span>
                            <span id="qp-prorate" class="font-mono text-slate-800 dark:text-slate-200">Rp 0</span>
                        </div>
                        <div class="flex justify-between gap-4 hidden" id="qp-extra-cable-row">
                            <span class="text-slate-500 dark:text-slate-400">Biaya Kabel Tambahan</span>
                            <span id="qp-extra-cable" class="font-mono text-slate-800 dark:text-slate-200">Rp 0</span>
                        </div>
                        <div class="flex justify-between gap-4 hidden" id="qp-extra-installation-row">
                            <span class="text-slate-500 dark:text-slate-400">Jasa Instalasi Tambahan</span>
                            <span id="qp-extra-installation" class="font-mono text-slate-800 dark:text-slate-200">Rp 0</span>
                        </div>
                        <div class="flex justify-between gap-4 hidden" id="qp-extra-pole-row">
                            <span class="text-slate-500 dark:text-slate-400">Tambahan Tiang</span>
                            <span id="qp-extra-pole" class="font-mono text-slate-800 dark:text-slate-200">Rp 0</span>
                        </div>
                        <div class="flex justify-between gap-4 hidden" id="qp-other-row">
                            <span class="text-slate-500 dark:text-slate-400">Biaya Lain-lain</span>
                            <span id="qp-other" class="font-mono text-slate-800 dark:text-slate-200">Rp 0</span>
                        </div>
                        
                        <div class="border-t border-dashed border-slate-200 dark:border-slate-800 pt-2 space-y-1.5">
                            <div class="flex justify-between gap-4">
                                <span class="text-slate-900 dark:text-slate-100 font-bold uppercase text-[10px] tracking-wider">Total</span>
                                <span id="qp-total" class="font-mono font-bold text-slate-900 dark:text-slate-100">Rp 0</span>
                            </div>
                            <div class="flex justify-between gap-4">
                                <span class="text-slate-500 dark:text-slate-400">Terbayar</span>
                                <span id="qp-paid" class="font-mono text-slate-600 dark:text-slate-300">Rp 0</span>
                            </div>
                            <div class="flex justify-between gap-4 pt-1 border-t border-slate-100 dark:border-slate-800">
                                <span class="text-slate-900 dark:text-slate-100 font-bold uppercase text-[10px] tracking-wider">Sisa Tagihan</span>
                                <span id="qp-due" class="font-mono font-bold text-emerald-600 dark:text-emerald-400">Rp 0</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Right Column: Form Pembayaran / Pencatatan Tagihan -->
            <div class="flex flex-col bg-white dark:bg-slate-900 max-md:grow">
                <div class="p-4 md:p-6 space-y-4">
                    <h4 class="text-[10px] font-bold text-slate-400 dark:text-slate-500 uppercase tracking-wider mb-1">Form Pembayaran</h4>

                    <div id="qp-error" class="hidden text-xs text-red-700 dark:text-red-300 bg-red-50 dark:bg-red-950/80 border border-red-200 dark:border-red-800 rounded-md px-3 py-2"></div>

                    <div>
                        <label for="qp-payment-date" class="block text-[10px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider mb-1.5">Tanggal Bayar</label>
                        <input type="date" id="qp-payment-date" required
                               min="{{ \App\Support\BookPeriod::firstOpenDate() }}" max="{{ now()->format('Y-m-d') }}"
                               class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md shadow-sm focus:outline-none focus:border-sky-500 focus:ring-2 focus:ring-sky-500/25 text-xs font-mono text-slate-900 dark:text-slate-100 bg-white dark:bg-slate-800">
                    </div>

                    <div>
                        <label for="qp-payment-method" class="block text-[10px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider mb-1.5">Metode Bayar</label>
                        <select id="qp-payment-method" required
                                class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md shadow-sm focus:outline-none focus:border-sky-500 focus:ring-2 focus:ring-sky-500/25 text-xs font-semibold text-slate-900 dark:text-slate-100 bg-white dark:bg-slate-800">
                            <option value="cash">Cash</option>
                            <option value="transfer">Transfer</option>
                            <option value="kolektor">Kolektor</option>
                            <option value="lainnya">Lainnya</option>
                        </select>
                    </div>

                    {{-- Transfer: tampil hanya saat metode = transfer. Field
                         `required` diatur lewat qpToggleMethodFields(), bukan
                         atribut statis, supaya HTML5 validation tak
                         memblokir submit saat field ini tersembunyi. --}}
                    {{-- Rekening dipilih dari Master Rekening Bank (ADHOC-95),
                         bukan diketik. Opsi diisi dari `available_bank_accounts`
                         hasil fetch invoice — cuma rekening aktif. --}}
                    <div id="qp-transfer-fields" class="hidden space-y-3">
                        <div>
                            <label for="qp-bank-account" class="block text-[10px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider mb-1.5">Rekening Tujuan</label>
                            <select id="qp-bank-account" name="bank_account_id"
                                    class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md shadow-sm focus:outline-none focus:border-sky-500 focus:ring-2 focus:ring-sky-500/25 text-xs font-semibold text-slate-900 dark:text-slate-100 bg-white dark:bg-slate-800">
                                <option value="">Pilih rekening...</option>
                            </select>
                        </div>
                    </div>

                    {{-- Nama Pengirim (opsional) — cuma Transfer & Kolektor
                         (PaymentMethod::requiresSenderName()). Tidak dicetak
                         di kwitansi, cuma terlihat di Detail Pembayaran. --}}
                    <div id="qp-sender-fields" class="hidden">
                        <label for="qp-sender-name" class="block text-[10px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider mb-1.5">Nama Pengirim (opsional)</label>
                        <input type="text" id="qp-sender-name" name="sender_name" maxlength="150"
                               placeholder="Nama di bukti transfer, jika beda dari nama pelanggan"
                               class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md shadow-sm focus:outline-none focus:border-sky-500 focus:ring-2 focus:ring-sky-500/25 text-xs text-slate-900 dark:text-slate-100 bg-white dark:bg-slate-800">
                    </div>

                    {{-- Kolektor: tampil hanya saat metode = kolektor. Daftar
                         diisi dari `available_collectors` hasil fetch
                         invoice — satu sumber, bukan hardcode di blade. --}}
                    <div id="qp-collector-fields" class="hidden">
                        <label for="qp-collector" class="block text-[10px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider mb-1.5">Kolektor</label>
                        <select id="qp-collector"
                                class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md shadow-sm focus:outline-none focus:border-sky-500 focus:ring-2 focus:ring-sky-500/25 text-xs font-semibold text-slate-900 dark:text-slate-100 bg-white dark:bg-slate-800">
                            <option value="">Pilih kolektor...</option>
                        </select>
                    </div>

                    {{-- Diskon tagihan saat pembayaran (ADHOC-351, K9) — SATU
                         sumber eligibility dengan Form Bayar penuh:
                         InvoiceController::show() mengirim discount_eligible/
                         discount_ineligible_reason/discount_period_locked,
                         dihitung server dari InvoiceDiscountService
                         (lihat qpApplyDiscountEligibility()).

                         Checkbox buka/tutup (2026-12-05) — biar Modal Bayar
                         Cepat tetap ringkas: tertutup = cuma baris info
                         ringkas (ada/tidak ada diskon), dicentang = kartu
                         field diskon+alasan muncul buat diisi/diubah. --}}


                    <div>
                        <label for="qp-amount" class="block text-[10px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider mb-1.5">Nominal Diterima dari Pelanggan</label>
                        {{-- data-rupiah butuh type="text" (input number menolak
                             titik ribuan). `min` HTML ikut hilang bersamanya,
                             jadi batas bawah dijaga qpNominalValid() + validasi
                             server `amount|numeric|min:1`. --}}
                        <input type="text" inputmode="decimal" data-rupiah id="qp-amount" required
                               class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md shadow-sm focus:outline-none focus:border-sky-500 focus:ring-2 focus:ring-sky-500/25 text-xs font-mono text-slate-900 dark:text-slate-100 bg-white dark:bg-slate-800">
                        <p class="text-[10px] text-slate-500 dark:text-slate-400 mt-1">
                            Boleh diisi lebih besar dari sisa tagihan — kelebihannya otomatis tercatat sebagai lebih bayar.
                        </p>
                        {{-- Konsekuensi cicil/lunas/lebih bayar ditampilkan SEBELUM
                             submit — sinkron dengan hint di payments/create.blade.php,
                             cuma versi JS murni karena modal ini tak render Blade
                             ulang per invoice. --}}
                        <p id="qp-installment-hint" class="hidden text-[10px] font-semibold text-amber-700 dark:text-amber-400 mt-1.5 px-2 py-1.5 rounded bg-amber-50 dark:bg-amber-500/10 border border-amber-200 dark:border-amber-500/20"></p>
                        <p id="qp-settle-hint" class="hidden text-[10px] font-semibold text-emerald-700 dark:text-emerald-400 mt-1.5 px-2 py-1.5 rounded bg-emerald-50 dark:bg-emerald-500/10 border border-emerald-200 dark:border-emerald-500/20"></p>
                        <p id="qp-overpay-hint" class="hidden text-[10px] font-semibold text-sky-700 dark:text-sky-400 mt-1.5 px-2 py-1.5 rounded bg-sky-50 dark:bg-sky-500/10 border border-sky-200 dark:border-sky-500/20"></p>
                    </div>
                    <div id="qp-discount-section" class="hidden border border-violet-200 dark:border-violet-500/20 bg-violet-50/60 dark:bg-violet-500/10 rounded-md px-3 py-2.5 space-y-2">
                        <label class="flex items-center gap-2 cursor-pointer">
                            <input type="checkbox" id="qp-discount-toggle" class="rounded border-violet-300 dark:border-violet-500/40 text-violet-600 focus:ring-violet-500">
                            <span class="text-[10px] font-bold text-violet-700 dark:text-violet-400 uppercase tracking-wider">Beri/Ubah Diskon Tagihan</span>
                        </label>
                        <p id="qp-discount-summary" class="text-xs text-slate-600 dark:text-slate-300"></p>
                        <div id="qp-discount-card" class="hidden space-y-2.5 pt-1">
                            <div id="qp-discount-period-warning" class="hidden text-[10px] text-amber-800 dark:text-amber-300 bg-amber-50 dark:bg-amber-500/10 border border-amber-200 dark:border-amber-500/20 rounded px-2 py-1.5">
                                Tagihan periode ini sudah lewat. Memberi diskon akan mengubah angka Laporan Bulanan Admin periode itu.
                            </div>
                            <div>
                                <label for="qp-discount-input" class="block text-[10px] font-bold text-violet-700 dark:text-violet-400 uppercase tracking-wider mb-1">Diskon Tagihan (Rp)</label>
                                <input type="text" inputmode="decimal" data-rupiah id="qp-discount-input" placeholder="0"
                                       class="w-full px-3 py-2 border border-violet-200 dark:border-violet-500/30 rounded-md shadow-sm focus:outline-none focus:border-violet-500 focus:ring-2 focus:ring-violet-500/25 text-xs font-mono text-slate-900 dark:text-slate-100 bg-white dark:bg-slate-800">
                            </div>
                            <div>
                                <label for="qp-discount-reason" class="block text-[10px] font-bold text-violet-700 dark:text-violet-400 uppercase tracking-wider mb-1">Alasan Diskon</label>
                                <textarea id="qp-discount-reason" rows="2" maxlength="255" placeholder="Wajib diisi kalau nominal diskon diubah"
                                          class="w-full px-3 py-2 border border-violet-200 dark:border-violet-500/30 rounded-md shadow-sm focus:outline-none focus:border-violet-500 focus:ring-2 focus:ring-violet-500/25 text-xs text-slate-900 dark:text-slate-100 bg-white dark:bg-slate-800"></textarea>
                            </div>
                        </div>
                    </div>
                    <label class="flex items-start gap-2 rounded-md border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 px-3 py-2 text-xs text-slate-800 dark:text-slate-200 cursor-pointer">
                        <input type="checkbox" id="qp-is-advance-payment" class="mt-0.5 rounded border-slate-300 text-sky-600 focus:ring-sky-500">
                        <span><span class="font-semibold">Bayar beberapa bulan di muka</span><span class="block text-slate-500 dark:text-slate-400 mt-0.5">Pilih bila kelebihan pembayaran sengaja untuk tagihan bulan berikutnya.</span></span>
                    </label>

                    {{-- Peringatan piutang lama (ADHOC-84 §2.4) — non-blokir,
                         cuma menyorot supaya kasir sadar ada tagihan lebih
                         lama yang belum dibayar sebelum melanjutkan tagihan
                         yang lebih baru ini. Diisi qpApplyOlderUnpaidInvoices()
                         dari payload `older_unpaid_invoices` hasil fetch
                         `/invoices/{id}`. --}}
                    <div id="qp-piutang-warning" class="hidden text-[10px] text-amber-800 dark:text-amber-300 bg-amber-50 dark:bg-amber-500/10 border border-amber-200 dark:border-amber-500/20 rounded-md px-3 py-2 space-y-1">
                        <p class="font-bold uppercase tracking-wider">Pelanggan ini masih punya tagihan lebih lama</p>
                        <ul id="qp-piutang-warning-list" class="list-disc list-inside space-y-0.5"></ul>
                    </div>

                    {{-- Bukti Pembayaran DIHAPUS dari modal ini atas permintaan
                         user (2026-08-18) — diganti checklist Saldo Pelanggan
                         di bawah. Field `proof_file` di backend tetap nullable
                         (dipakai form penuh payments/create.blade.php), jadi
                         tak ada perubahan validasi server yang dibutuhkan.

                         Saldo Pelanggan: tampil hanya kalau pelanggan punya
                         saldo aktif (dari SISA BAYAR/lebih bayar sebelumnya —
                         CustomerBalanceService::credit() dipanggil otomatis
                         saat overpay terjadi). Nominal yang dipakai dikirim
                         TERPISAH (`use_balance_amount`) dari nominal tunai/
                         transfer/kolektor — server yang menggabungnya, supaya
                         audit tetap jelas asal tiap rupiah
                         (lihat PaymentService::record()). --}}
                    <div id="qp-balance-block" class="hidden border border-sky-200 dark:border-sky-500/20 bg-sky-50/60 dark:bg-sky-500/10 rounded-md px-3 py-2.5 space-y-2">
                        <div class="flex items-center justify-between text-xs">
                            <span class="text-sky-800 dark:text-sky-300 font-semibold">Saldo Pelanggan Tersedia</span>
                            <span id="qp-balance-available" class="font-mono font-bold text-sky-800 dark:text-sky-300">Rp 0</span>
                        </div>
                        <label class="flex items-center gap-2 text-[11px] text-sky-800 dark:text-sky-300 font-medium cursor-pointer">
                            <input type="checkbox" id="qp-use-balance" class="rounded border-sky-300 text-sky-600 focus:ring-sky-500">
                            Pakai saldo pelanggan untuk pembayaran ini
                        </label>
                        <div id="qp-use-balance-amount-wrap" class="hidden">
                            <label for="qp-use-balance-amount" class="block text-[10px] font-bold text-sky-700 dark:text-sky-400 uppercase tracking-wider mb-1">Nominal Saldo Dipakai</label>
                            <input type="text" inputmode="decimal" data-rupiah id="qp-use-balance-amount"
                                   class="w-full px-3 py-2 border border-sky-200 dark:border-sky-500/30 rounded-md shadow-sm focus:outline-none focus:border-sky-500 focus:ring-2 focus:ring-sky-500/25 text-xs font-mono text-slate-900 dark:text-slate-100 bg-white dark:bg-slate-800">
                        </div>
                    </div>

                    <div>
                        <label for="qp-note" id="qp-note-label" class="block text-[10px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider mb-1.5">Catatan</label>
                        {{-- Metode Lainnya wajib mengisi field ini — lihat qpToggleMethodFields(). --}}
                        <input type="text" id="qp-note" placeholder="Tulis catatan jika ada..."
                               class="w-full px-3 py-2 border border-slate-200 dark:border-slate-700 rounded-md shadow-sm focus:outline-none focus:border-sky-500 focus:ring-2 focus:ring-sky-500/25 text-xs text-slate-900 dark:text-slate-100 bg-white dark:bg-slate-800">
                    </div>
                </div>
            </div>

            {{-- Footer = anak langsung <form> (bukan di kolom kanan) agar bisa sticky
                 bawah di HP. Latar opak di HP karena konten di-scroll di belakangnya. --}}
            <div class="md:col-start-2 md:self-end px-4 md:px-6 py-3 md:py-4 max-md:sticky max-md:bottom-0 max-md:z-10 max-md:pb-[calc(env(safe-area-inset-bottom)+0.75rem)] border-t border-slate-100 dark:border-slate-800 flex justify-end gap-2 text-xs max-md:bg-white dark:max-md:bg-slate-900 md:bg-slate-50/30 dark:md:bg-slate-800/40">
                <button type="button" onclick="closeQuickPaymentModal()"
                        class="max-md:flex-1 max-md:h-11 px-4 py-2 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-200 bg-white dark:bg-slate-800 hover:bg-slate-50 dark:hover:bg-slate-700 font-semibold rounded-md shadow-sm transition-colors cursor-pointer focus:outline-none">
                    Batal
                </button>
                <button type="submit" id="qp-submit-btn"
                        class="max-md:flex-[2] max-md:h-11 px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white font-semibold rounded-md shadow-sm transition-colors cursor-pointer focus:outline-none focus:ring-2 focus:ring-emerald-500/25">
                    Catat Pembayaran
                </button>
            </div>
        </form>
    </div>

    {{-- Konfirmasi lebih bayar (ADHOC-84 §2.3) — satu-satunya keputusan
         sadar kasir. Server tetap tidak menolak overpay; modal ini murni
         menangkap salah ketik nominal sebelum uangnya benar-benar tersimpan
         sebagai saldo pelanggan. --}}
    <x-ui.modal name="qp-overpay-confirm" title="Konfirmasi Lebih Bayar" maxWidth="sm">
        <p class="text-xs text-text-secondary" id="qp-overpay-confirm-message"></p>

        <x-slot name="footer">
            <button type="button" id="qp-overpay-confirm-proceed"
                    class="px-4 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold cursor-pointer">
                Lanjutkan
            </button>
            <button type="button" onclick="window.dispatchEvent(new CustomEvent('close-modal', { detail: 'qp-overpay-confirm' }))"
                    class="px-4 py-2 rounded-lg border border-border text-xs font-semibold text-text-secondary hover:bg-surface-muted cursor-pointer">
                Batal, Cek Lagi
            </button>
        </x-slot>
    </x-ui.modal>

    @push('scripts')
        <script>
            // SEMUA deklarasi top-level wajib `var`, bukan `let`/`const`:
            // <body hx-boost="true"> me-re-execute script ini di dokumen yang
            // sama tiap navigasi ⇒ `let` kedua = SyntaxError "already
            // declared" ⇒ seluruh script batal, listener (checkbox diskon,
            // submit) gak terpasang ke DOM baru (regresi 2026-12-05, penjaga:
            // TopLevelLetConstBoostRedeclareTest).
            var qpInvoiceId = null;
            // URL POST pencatatan pembayaran — SELALU dari server (data-payment-store-url
            // di tombol Bayar, route('invoices.payments.store')). Modal ini dipakai dari
            // dua halaman; merakit path sendiri berarti menduplikasi definisi route di
            // klien dan, kalau nilainya kosong, POST uang ke URL halaman. ADHOC-20 langkah 3.
            var qpPaymentStoreUrl = null;
            var qpRemainingAmount = 0;
            var qpNextInstallment = 1;
            var qpCustomerBalance = 0;
            // Dasar hitung ulang Rincian Biaya saat diskon diketik — TETAP
            // (tidak berubah sepanjang invoice ini terbuka), beda dari
            // qpRemainingAmount yang bergerak tiap preview diskon berubah.
            var qpSubtotal = 0;
            var qpPpnPercent = 0;
            var qpPaidAmount = 0;
            // Diskon tersimpan di invoice (sebelum admin ubah via checkbox) —
            // dipakai qpRecalcDiscountPreview() saat checkbox TIDAK dicentang.
            var qpOriginalDiscount = 0;
            // Overpay ter-hitung dari qpRefreshInstallmentHint() — dipakai
            // gerbang konfirmasi sebelum submit (ADHOC-84 §2.3), bukan
            // dihitung ulang terpisah supaya pratinjau & gerbang tak pernah
            // menyimpang.
            var qpCurrentOverpay = 0;
            // true setelah kasir menekan "Lanjutkan" di modal konfirmasi —
            // direset tiap kali modal dibuka/nominal berubah lagi, supaya
            // submit berikutnya (nominal baru) tetap dikonfirmasi ulang.
            var qpOverpayConfirmed = false;

            var qpMethodLabels = { cash: 'Cash', transfer: 'Transfer Bank', kolektor: 'Kolektor', lainnya: 'Lainnya' };

            /** Tampilkan/sembunyikan field pendukung sesuai metode dipilih,
             *  dan geser `required` supaya field tersembunyi tak memblokir
             *  submit (HTML5 validation tetap jalan atas field yang tampak). */
            function qpToggleMethodFields() {
                const method = document.getElementById('qp-payment-method').value;
                const transferFields = document.getElementById('qp-transfer-fields');
                const collectorFields = document.getElementById('qp-collector-fields');
                const bankAccount = document.getElementById('qp-bank-account');
                const collector = document.getElementById('qp-collector');

                const isTransfer = method === 'transfer';
                const isKolektor = method === 'kolektor';
                const isLainnya = method === 'lainnya';

                transferFields.classList.toggle('hidden', !isTransfer);
                bankAccount.required = isTransfer;

                collectorFields.classList.toggle('hidden', !isKolektor);
                collector.required = isKolektor;

                document.getElementById('qp-sender-fields').classList.toggle('hidden', !(isTransfer || isKolektor));

                const note = document.getElementById('qp-note');
                const noteLabel = document.getElementById('qp-note-label');
                note.required = isLainnya;
                note.placeholder = isLainnya ? 'Jelaskan metode pembayaran (mis. OVO, Dana, GoPay)...' : 'Tulis catatan jika ada...';
                noteLabel.textContent = isLainnya ? 'Keterangan Metode (wajib)' : 'Catatan';

                document.getElementById('qp-summary-method').textContent = qpMethodLabels[method] || method;
            }

            /** Tampilkan/sembunyikan seksi diskon + prefill nilai saat ini —
             *  SATU sumber dengan payments/create.blade.php (T5): diisi
             *  `invoice.discount` kalau > 0, nilai yang disimpan MENGGANTIKAN
             *  (bukan menambah). Dipanggil tiap fetch invoice baru supaya
             *  seksi lama tidak "nyangkut" ke invoice yang sedang dibuka.
             *
             *  Checkbox SELALU di-reset tertutup setiap invoice baru dibuka
             *  (2026-12-05) — admin lihat baris info ringkas dulu, baru
             *  centang kalau mau isi/ubah. Mencegah kartu "nyangkut" terbuka
             *  dari invoice sebelumnya dan Modal Bayar Cepat tetap ringkas. */
            function qpApplyDiscountEligibility(data, currentDiscount) {
                const section = document.getElementById('qp-discount-section');
                const toggle = document.getElementById('qp-discount-toggle');
                const card = document.getElementById('qp-discount-card');
                const summary = document.getElementById('qp-discount-summary');
                const input = document.getElementById('qp-discount-input');
                const reason = document.getElementById('qp-discount-reason');
                const warning = document.getElementById('qp-discount-period-warning');

                section.classList.toggle('hidden', !data.discount_eligible);

                toggle.checked = false;
                card.classList.add('hidden');
                warning.classList.toggle('hidden', !data.discount_period_locked);

                summary.textContent = currentDiscount > 0
                    ? `Diskon aktif: - Rp ${Math.round(currentDiscount).toLocaleString('id-ID')}${data.discount_reason ? ' — ' + data.discount_reason : ''}`
                    : 'Tidak ada diskon pada tagihan ini.';

                input.value = currentDiscount > 0 ? Math.round(currentDiscount).toString() : '';
                reason.value = data.discount_reason || '';
            }

            /** Hitung ulang Rincian Biaya (panel kiri) LIVE setelah nominal
             *  diskon diketik di kartu, formula identik
             *  InvoiceDiscountService::apply() (§bab Diskon docs/plan/billing/
             *  rancangan-diskon-tagihan.md): setelah_diskon = max(0, subtotal
             *  − discount); total = setelah_diskon + (setelah_diskon × ppn%).
             *  Server tetap sumber kebenaran saat submit — ini murni pratinjau
             *  biar admin tak perlu hitung manual sebelum menyimpan. */
            function qpRecalcDiscountPreview() {
                const toggle = document.getElementById('qp-discount-toggle');
                let discount = qpOriginalDiscount;

                if (toggle.checked) {
                    const raw = document.getElementById('qp-discount-input').value;
                    const val = window.Rupiah ? window.Rupiah.angka(raw) : parseFloat(raw);
                    discount = isNaN(val) ? 0 : val;
                }

                const afterDiscount = Math.max(0, qpSubtotal - discount);
                const ppnAmount = Math.round(afterDiscount * (qpPpnPercent / 100));
                const total = afterDiscount + ppnAmount;
                const remaining = Math.max(0, Math.round((total - qpPaidAmount) * 100) / 100);

                document.getElementById('qp-discount-row').classList.toggle('hidden', discount <= 0);
                document.getElementById('qp-discount').textContent = '- Rp ' + Math.round(discount).toLocaleString('id-ID');
                document.getElementById('qp-ppn-row').classList.toggle('hidden', qpPpnPercent <= 0);
                document.getElementById('qp-ppn').textContent = 'Rp ' + Math.round(ppnAmount).toLocaleString('id-ID');
                document.getElementById('qp-total').textContent = 'Rp ' + Math.round(total).toLocaleString('id-ID');
                document.getElementById('qp-due').textContent = 'Rp ' + Math.round(remaining).toLocaleString('id-ID');

                qpRemainingAmount = remaining;
                // Nominal Diterima ikut mengikuti sisa tagihan baru — sama
                // seperti qpApplyBalanceToAmount() saat saldo dipakai berubah,
                // supaya kasir tak perlu hitung ulang manual.
                qpSetNominal(remaining);
                qpRefreshInstallmentHint();
            }

            function qpPopulateCollectors(collectors) {
                const select = document.getElementById('qp-collector');
                select.innerHTML = '<option value="">Pilih kolektor...</option>';
                (collectors || []).forEach((c) => {
                    const opt = document.createElement('option');
                    opt.value = c.id;
                    opt.textContent = c.name;
                    select.appendChild(opt);
                });
            }

            function qpPopulateBankAccounts(bankAccounts) {
                const select = document.getElementById('qp-bank-account');
                select.innerHTML = '<option value="">Pilih rekening...</option>';
                (bankAccounts || []).forEach((account) => {
                    const opt = document.createElement('option');
                    opt.value = account.id;
                    opt.textContent = account.name;
                    select.appendChild(opt);
                });
            }

            /** Peringatan piutang lama (ADHOC-84 §2.4) — non-blokir, murni
             *  render daftar yang SUDAH dihitung server (`older_unpaid_invoices`
             *  dari payload InvoiceController::show()), bukan disusun di sini. */
            function qpApplyOlderUnpaidInvoices(invoices) {
                const box = document.getElementById('qp-piutang-warning');
                const list = document.getElementById('qp-piutang-warning-list');
                list.innerHTML = '';

                if (!Array.isArray(invoices) || invoices.length === 0) {
                    box.classList.add('hidden');
                    return;
                }

                invoices.forEach((inv) => {
                    const li = document.createElement('li');
                    li.textContent = `${inv.billing_period_label} — ${inv.invoice_number}: sisa Rp ${Math.round(inv.remaining_amount).toLocaleString('id-ID')}`;
                    list.appendChild(li);
                });
                box.classList.remove('hidden');
            }

            function qpApplyCustomerBalance(balance) {
                qpCustomerBalance = parseFloat(balance) || 0;
                document.getElementById('qp-summary-balance').textContent = qpFormatRupiah(qpCustomerBalance);

                const block = document.getElementById('qp-balance-block');
                block.classList.toggle('hidden', qpCustomerBalance <= 0);
                document.getElementById('qp-balance-available').textContent = qpFormatRupiah(qpCustomerBalance);
            }

            /** Nominal saldo yang mau dipakai, dibatasi maks saldo tersedia. */
            function qpUseBalanceAmount() {
                if (!document.getElementById('qp-use-balance').checked) {
                    return 0;
                }

                const raw = document.getElementById('qp-use-balance-amount').value;
                const nilai = window.Rupiah ? window.Rupiah.angka(raw) : parseFloat(raw);

                return isNaN(nilai) ? 0 : Math.min(nilai, qpCustomerBalance);
            }

            /** Saldo dipakai memotong langsung Nominal Diterima — cashier tak
             *  perlu hitung manual "sisa tagihan minus saldo". Dipanggil tiap
             *  saldo dipakai berubah (centang/nominal), BUKAN tiap Nominal
             *  Diterima diketik manual (supaya tidak lawan input cashier). */
            function qpApplyBalanceToAmount() {
                const useBalance = qpUseBalanceAmount();
                qpSetNominal(Math.max(0, qpRemainingAmount - useBalance));
                qpRefreshInstallmentHint();
            }

            function qpFormatRupiah(value) {
                return 'Rp ' + Math.round(value).toLocaleString('id-ID');
            }

            /** Nilai nominal sebagai angka, apa pun bentuk maskingnya. */
            function qpNominal() {
                const raw = document.getElementById('qp-amount').value;

                return window.Rupiah ? window.Rupiah.angka(raw) : parseFloat(raw);
            }

            /** Nilai untuk dikirim ke server: tanpa titik ribuan. */
            function qpNominalPolos() {
                const raw = document.getElementById('qp-amount').value;

                return window.Rupiah ? window.Rupiah.polos(raw) : raw;
            }

            /** Isi ulang field dengan format ribuan. */
            function qpSetNominal(nilai) {
                // Sisa tagihan diisi APA ADANYA, tanpa dibulatkan: membulatkan
                // sisa ber-sen berarti admin menyetujui nominal yang bukan sisa
                // sebenarnya, dan bagian pecahannya diam-diam jadi lebih bayar.
                // ...tapi ekor float hasil `sisa − saldo` (22262901.740000002)
                // bukan "sisa sebenarnya" — dibulatkan ke sen dulu, kalau tidak
                // masking membacanya sebagai angka miliaran (laporan 2026-12-01).
                const teks = typeof nilai === 'number' ? String(Math.round(nilai * 100) / 100) : String(nilai ?? '');
                document.getElementById('qp-amount').value = window.Rupiah ? window.Rupiah.formatDariServer(teks) : teks;
            }

            function qpRefreshInstallmentHint() {
                const installmentHint = document.getElementById('qp-installment-hint');
                const settleHint = document.getElementById('qp-settle-hint');
                const overpayHint = document.getElementById('qp-overpay-hint');
                // Input bermasking ribuan: parseFloat('150.000') = 150, dan
                // pratinjau cicilan/lebih bayar akan berbohong tanpa parser ini.
                // Saldo yang dipakai ikut dihitung — pratinjau harus
                // mencerminkan TOTAL yang menutup tagihan, sama seperti
                // penghitungan server di PaymentService::record().
                const amount = qpNominal() + qpUseBalanceAmount();

                installmentHint.classList.add('hidden');
                settleHint.classList.add('hidden');
                overpayHint.classList.add('hidden');
                // Nominal berubah lagi setelah konfirmasi sebelumnya —
                // konfirmasi lama tak lagi berlaku untuk nominal yang baru.
                qpOverpayConfirmed = false;
                qpCurrentOverpay = 0;

                if (isNaN(amount) || amount <= 0) {
                    return;
                }

                // qp-amount SENGAJA tak dibatasi `max` HTML — nominal boleh
                // melebihi sisa tagihan, kelebihannya otomatis jadi lebih
                // bayar (dihitung PaymentController::store(), bukan di sini;
                // ini cuma pratinjau sebelum submit).
                if (amount > qpRemainingAmount) {
                    const overpay = Math.round((amount - qpRemainingAmount) * 100) / 100;
                    qpCurrentOverpay = overpay;
                    overpayHint.textContent =
                        qpFormatRupiah(qpRemainingAmount) + ' diterapkan ke tagihan (Lunas), ' +
                        qpFormatRupiah(overpay) + ' tercatat sebagai lebih bayar.';
                    overpayHint.classList.remove('hidden');
                    return;
                }

                const leftover = Math.round((qpRemainingAmount - amount) * 100) / 100;

                if (leftover > 0) {
                    installmentHint.textContent =
                        'Tercatat sebagai Cicilan Ke-' + qpNextInstallment +
                        '. Tagihan jadi berstatus Sebagian, sisa setelah ini: ' + qpFormatRupiah(leftover) + '.';
                    installmentHint.classList.remove('hidden');
                } else {
                    settleHint.textContent = 'Pembayaran ini melunasi tagihan. Status jadi Lunas.';
                    settleHint.classList.remove('hidden');
                }
            }

            function openQuickPaymentModal(invoiceId, invoiceNumber, remainingAmount, paymentStoreUrl) {
                qpInvoiceId = invoiceId;
                qpPaymentStoreUrl = paymentStoreUrl || null;
                
                // Show modal and reset loading/error state
                document.getElementById('quick-payment-modal').classList.remove('hidden');
                // HP: form yang di-scroll — buka lagi harus mulai dari atas.
                document.getElementById('quick-payment-form').scrollTop = 0;
                document.getElementById('qp-error').classList.add('hidden');
                document.getElementById('qp-submit-btn').disabled = true;
                
                // Show skeleton or placeholder values
                document.getElementById('qp-pelanggan').textContent = 'Memuat...';
                document.getElementById('qp-alamat').textContent = 'Memuat...';
                document.getElementById('qp-paket').textContent = 'Memuat...';
                document.getElementById('qp-pop').textContent = 'Memuat...';
                document.getElementById('qp-invoice-number').textContent = invoiceNumber;
                document.getElementById('qp-no-tagihan-details').textContent = invoiceNumber;
                document.getElementById('qp-periode').textContent = 'Memuat...';
                document.getElementById('qp-jatuh-tempo').textContent = 'Memuat...';
                
                // Reset pricing views
                document.getElementById('qp-subtotal').textContent = 'Rp 0';
                document.getElementById('qp-discount-row').classList.add('hidden');
                document.getElementById('qp-ppn').textContent = 'Rp 0';
                document.getElementById('qp-prorate-row').classList.add('hidden');
                document.getElementById('qp-extra-cable-row').classList.add('hidden');
                document.getElementById('qp-extra-installation-row').classList.add('hidden');
                document.getElementById('qp-extra-pole-row').classList.add('hidden');
                document.getElementById('qp-other-row').classList.add('hidden');
                document.getElementById('qp-total').textContent = 'Rp 0';
                document.getElementById('qp-paid').textContent = 'Rp 0';
                document.getElementById('qp-due').textContent = 'Rp ' + Math.round(remainingAmount).toLocaleString('id-ID');
                
                // Reset form fields
                qpSetNominal(remainingAmount);
                document.getElementById('qp-payment-date').value = new Date().toISOString().slice(0, 10);
                document.getElementById('qp-payment-method').value = 'cash';
                document.getElementById('qp-sender-name').value = '';
                document.getElementById('qp-note').value = '';
                document.getElementById('qp-is-advance-payment').checked = false;
                document.getElementById('qp-installment-hint').classList.add('hidden');
                document.getElementById('qp-settle-hint').classList.add('hidden');
                document.getElementById('qp-overpay-hint').classList.add('hidden');
                document.getElementById('qp-piutang-warning').classList.add('hidden');
                document.getElementById('qp-use-balance').checked = false;
                document.getElementById('qp-use-balance-amount').value = '';
                document.getElementById('qp-use-balance-amount-wrap').classList.add('hidden');
                qpApplyCustomerBalance(0);
                qpPopulateCollectors([]);
                qpPopulateBankAccounts([]);
                qpToggleMethodFields();
                qpRemainingAmount = remainingAmount;
                qpNextInstallment = 1;
                qpCurrentOverpay = 0;
                qpOverpayConfirmed = false;

                // Fetch dynamic data via AJAX
                fetch(`/invoices/${invoiceId}`, {
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest'
                    }
                })
                .then(async (res) => {
                    if (!res.ok) throw new Error('Gagal memuat detail tagihan.');
                    return res.json();
                })
                .then(data => {
                    // Populate data
                    document.getElementById('qp-pelanggan').textContent = data.customer ? data.customer.full_name : '-';
                    document.getElementById('qp-alamat').textContent = data.customer ? (data.customer.clean_address || '-') : '-';
                    // Nama Pengirim terakhir pelanggan (diingat PaymentObserver) —
                    // cuma nilai awal, input tetap bisa diedit.
                    document.getElementById('qp-sender-name').value = (data.customer && data.customer.last_sender_name) || '';
                    
                    let packageName = '-';
                    if (data.internet_package) {
                        packageName = data.internet_package.name + ' - ' + data.internet_package.name;
                    } else if (data.customer && data.customer.internet_package) {
                        packageName = data.customer.internet_package.name + ' - ' + data.customer.internet_package.name;
                    }
                    document.getElementById('qp-paket').textContent = packageName;
                    
                    document.getElementById('qp-pop').textContent = data.pop ? data.pop.name : '-';
                    document.getElementById('qp-invoice-number').textContent = data.invoice_number;
                    document.getElementById('qp-no-tagihan-details').textContent = data.invoice_number;
                    document.getElementById('qp-periode').textContent = data.billing_period_label || '-';
                    
                    if (data.due_date) {
                        const d = new Date(data.due_date);
                        const formattedDate = ('0' + d.getDate()).slice(-2) + '/' + ('0' + (d.getMonth() + 1)).slice(-2) + '/' + d.getFullYear();
                        document.getElementById('qp-jatuh-tempo').textContent = formattedDate;
                    } else {
                        document.getElementById('qp-jatuh-tempo').textContent = '-';
                    }

                    // Render costs
                    const subtotal = parseFloat(data.subtotal) || 0;
                    const discount = parseFloat(data.discount) || 0;
                    const ppnPercent = parseFloat(data.ppn) || 0;
                    const prorate = parseFloat(data.prorate_amount) || 0;
                    const extraCable = parseFloat(data.extra_cable_fee) || 0;
                    const extraInstallation = parseFloat(data.extra_installation_fee) || 0;
                    const extraPole = parseFloat(data.extra_pole_fee) || 0;
                    const other = parseFloat(data.other_fee) || 0;
                    
                    const afterDiscount = Math.max(0, subtotal - discount);
                    const ppnAmount = Math.round(afterDiscount * (ppnPercent / 100));

                    // Basis pratinjau live qpRecalcDiscountPreview() — subtotal
                    // & PPN% tetap selama invoice ini terbuka, cuma discount
                    // yang berubah saat admin mengetik di kartu.
                    qpSubtotal = subtotal;
                    qpPpnPercent = ppnPercent;
                    qpOriginalDiscount = discount;

                    document.getElementById('qp-subtotal').textContent = 'Rp ' + Math.round(subtotal).toLocaleString('id-ID');
                    if (discount > 0) {
                        document.getElementById('qp-discount-row').classList.remove('hidden');
                        document.getElementById('qp-discount').textContent = '- Rp ' + Math.round(discount).toLocaleString('id-ID');
                    } else {
                        document.getElementById('qp-discount-row').classList.add('hidden');
                    }

                    qpApplyDiscountEligibility(data, discount);
                    
                    if (ppnPercent > 0) {
                        document.getElementById('qp-ppn-row').classList.remove('hidden');
                        document.getElementById('qp-ppn-label').textContent = 'PPN (' + Math.round(ppnPercent) + '%)';
                        document.getElementById('qp-ppn').textContent = 'Rp ' + Math.round(ppnAmount).toLocaleString('id-ID');
                    } else {
                        document.getElementById('qp-ppn-row').classList.add('hidden');
                    }

                    // Render dynamic items (ADHOC-60)
                    const itemsList = document.getElementById('qp-items-list');
                    itemsList.innerHTML = '';
                    if (Array.isArray(data.items) && data.items.length > 0) {
                        itemsList.classList.remove('hidden');
                        data.items.forEach(item => {
                            const row = document.createElement('div');
                            row.className = 'flex justify-between gap-4 text-slate-600 dark:text-slate-300';
                            const label = document.createElement('span');
                            label.className = 'font-medium truncate max-w-[200px]';
                            label.textContent = item.subcategory_name_snapshot || item.category_name_snapshot || 'Rincian Item';
                            const val = document.createElement('span');
                            val.className = 'font-mono text-slate-800 dark:text-slate-200 shrink-0';
                            val.textContent = 'Rp ' + Math.round(parseFloat(item.amount) || 0).toLocaleString('id-ID');
                            row.appendChild(label);
                            row.appendChild(val);
                            itemsList.appendChild(row);
                        });

                        document.getElementById('qp-prorate-row').classList.add('hidden');
                        document.getElementById('qp-extra-cable-row').classList.add('hidden');
                        document.getElementById('qp-extra-installation-row').classList.add('hidden');
                        document.getElementById('qp-extra-pole-row').classList.add('hidden');
                        document.getElementById('qp-other-row').classList.add('hidden');
                    } else {
                        itemsList.classList.add('hidden');
                        if (prorate > 0) {
                            document.getElementById('qp-prorate-row').classList.remove('hidden');
                            document.getElementById('qp-prorate').textContent = 'Rp ' + Math.round(prorate).toLocaleString('id-ID');
                        }
                        if (extraCable > 0) {
                            document.getElementById('qp-extra-cable-row').classList.remove('hidden');
                            document.getElementById('qp-extra-cable').textContent = 'Rp ' + Math.round(extraCable).toLocaleString('id-ID');
                        }
                        if (extraInstallation > 0) {
                            document.getElementById('qp-extra-installation-row').classList.remove('hidden');
                            document.getElementById('qp-extra-installation').textContent = 'Rp ' + Math.round(extraInstallation).toLocaleString('id-ID');
                        }
                        if (extraPole > 0) {
                            document.getElementById('qp-extra-pole-row').classList.remove('hidden');
                            document.getElementById('qp-extra-pole').textContent = 'Rp ' + Math.round(extraPole).toLocaleString('id-ID');
                        }
                        if (other > 0) {
                            document.getElementById('qp-other-row').classList.remove('hidden');
                            document.getElementById('qp-other').textContent = 'Rp ' + Math.round(other).toLocaleString('id-ID');
                        }
                    }

                    const totalAmount = parseFloat(data.total_amount) || 0;
                    const paidAmount = parseFloat(data.paid_amount) || 0;
                    const remainingAmountFromDb = parseFloat(data.remaining_amount) || 0;
                    qpPaidAmount = paidAmount;

                    document.getElementById('qp-total').textContent = 'Rp ' + Math.round(totalAmount).toLocaleString('id-ID');
                    document.getElementById('qp-paid').textContent = 'Rp ' + Math.round(paidAmount).toLocaleString('id-ID');
                    document.getElementById('qp-due').textContent = 'Rp ' + Math.round(remainingAmountFromDb).toLocaleString('id-ID');

                    qpSetNominal(remainingAmountFromDb);

                    qpApplyCustomerBalance(data.customer_balance);
                    qpPopulateCollectors(data.available_collectors);
                    qpPopulateBankAccounts(data.available_bank_accounts);
                    qpApplyOlderUnpaidInvoices(data.older_unpaid_invoices);

                    qpRemainingAmount = remainingAmountFromDb;
                    // Sama seperti PaymentController::create() — cuma hitung
                    // pembayaran VALID biar nomor cicilan tak digeser payment
                    // yang ditolak.
                    const validPayments = Array.isArray(data.payments)
                        ? data.payments.filter(p => p.payment_status === 'valid')
                        : [];
                    qpNextInstallment = validPayments.length + 1;
                    qpRefreshInstallmentHint();

                    document.getElementById('qp-submit-btn').disabled = false;
                })
                .catch(err => {
                    document.getElementById('qp-error').textContent = err.message || 'Gagal memuat detail tagihan.';
                    document.getElementById('qp-error').classList.remove('hidden');
                    document.getElementById('qp-submit-btn').disabled = false;
                });
            }

            function closeQuickPaymentModal() {
                document.getElementById('quick-payment-modal').classList.add('hidden');
                qpInvoiceId = null;
                qpPaymentStoreUrl = null;
            }

            document.getElementById('qp-amount')?.addEventListener('input', qpRefreshInstallmentHint);

            document.getElementById('qp-discount-toggle')?.addEventListener('change', function (e) {
                document.getElementById('qp-discount-card').classList.toggle('hidden', !e.target.checked);
                qpRecalcDiscountPreview();
            });

            // Diketik di kartu diskon → Rincian Biaya (panel kiri) ikut
            // hitung ulang live, bukan menunggu submit (permintaan user
            // 2026-12-05: jangan disuruh hitung manual).
            document.getElementById('qp-discount-input')?.addEventListener('input', qpRecalcDiscountPreview);

            document.getElementById('qp-payment-method')?.addEventListener('change', function () {
                qpToggleMethodFields();
                qpRefreshInstallmentHint();
            });

            document.getElementById('qp-use-balance')?.addEventListener('change', function (e) {
                const wrap = document.getElementById('qp-use-balance-amount-wrap');
                wrap.classList.toggle('hidden', !e.target.checked);

                if (e.target.checked) {
                    // Default: pakai saldo semaksimal mungkin (dibatasi sisa
                    // tagihan) — admin boleh menurunkannya manual.
                    const max = Math.min(qpCustomerBalance, qpRemainingAmount);
                    document.getElementById('qp-use-balance-amount').value =
                        window.Rupiah ? window.Rupiah.formatDariServer(String(max)) : String(max);
                } else {
                    document.getElementById('qp-use-balance-amount').value = '';
                }

                // Nominal Diterima ikut terpotong sebesar saldo dipakai
                // (atau balik ke sisa tagihan penuh kalau saldo dibatalkan).
                qpApplyBalanceToAmount();
            });

            document.getElementById('qp-use-balance-amount')?.addEventListener('input', qpApplyBalanceToAmount);

            // Form Submit Handler
            document.getElementById('quick-payment-form')?.addEventListener('submit', function (e) {
                e.preventDefault();
                if (!qpInvoiceId || !qpPaymentStoreUrl) return;

                const submitBtn = document.getElementById('qp-submit-btn');
                const errorBox = document.getElementById('qp-error');
                errorBox.classList.add('hidden');

                // Batas bawah dulu ditegakkan atribut `min` milik input number.
                // Sejak kolomnya jadi teks bermasking, cek itu harus di sini —
                // kalau tidak, nominal 0 baru ketahuan salah setelah bolak-balik
                // ke server.
                const nominal = isNaN(qpNominal()) ? 0 : qpNominal();
                const useBalance = qpUseBalanceAmount();
                const totalPayment = nominal + useBalance;

                if (totalPayment < 1) {
                    errorBox.textContent = 'Nominal pembayaran wajib diisi minimal Rp 1 atau menggunakan Saldo Pelanggan.';
                    errorBox.classList.remove('hidden');
                    errorBox.scrollIntoView({ block: 'nearest' }); // HP: footer sticky, error di atas form harus terlihat
                    document.getElementById('qp-amount').focus();
                    return;
                }

                const method = document.getElementById('qp-payment-method').value;
                if (nominal > 0) {
                    if (method === 'transfer' && !document.getElementById('qp-bank-account').value) {
                        errorBox.textContent = 'Pilih rekening tujuan untuk metode Transfer.';
                        errorBox.classList.remove('hidden');
                    errorBox.scrollIntoView({ block: 'nearest' }); // HP: footer sticky, error di atas form harus terlihat
                        return;
                    }
                    if (method === 'kolektor' && !document.getElementById('qp-collector').value) {
                        errorBox.textContent = 'Pilih kolektor untuk metode Kolektor.';
                        errorBox.classList.remove('hidden');
                    errorBox.scrollIntoView({ block: 'nearest' }); // HP: footer sticky, error di atas form harus terlihat
                        return;
                    }
                }
                // 'note' yang dikirim ke server SELALU terisi (diawali label
                // Alokasi, lihat konstruksi payload di bawah), jadi
                // `required_if` server tak pernah menolaknya sendirian —
                // isi Catatan-nya sendiri yang wajib dicek di sini.
                if (method === 'lainnya' && !document.getElementById('qp-note').value.trim()) {
                    errorBox.textContent = 'Jelaskan metode pembayarannya di kolom Catatan untuk metode Lainnya.';
                    errorBox.classList.remove('hidden');
                    errorBox.scrollIntoView({ block: 'nearest' }); // HP: footer sticky, error di atas form harus terlihat
                    document.getElementById('qp-note').focus();
                    return;
                }

                // Konfirmasi lebih bayar (ADHOC-84 §2.3) — sekali per nominal.
                // qpCurrentOverpay dihitung qpRefreshInstallmentHint() dan
                // direset tiap nominal/saldo dipakai berubah, jadi konfirmasi
                // lama tak "menempel" ke nominal yang sudah diganti kasir.
                if (qpCurrentOverpay > 0 && !qpOverpayConfirmed) {
                    document.getElementById('qp-overpay-confirm-message').textContent =
                        'Lebih bayar Rp ' + Math.round(qpCurrentOverpay).toLocaleString('id-ID') + ' akan masuk saldo pelanggan. Lanjutkan?';
                    window.dispatchEvent(new CustomEvent('open-modal', { detail: 'qp-overpay-confirm' }));
                    return;
                }

                submitBtn.disabled = true;
                submitBtn.textContent = 'Menyimpan...';

                // Construct payload
                const payload = new FormData();
                // amount = TOTAL diterima dari pelanggan. Server yang
                // memisah bagian penutup tagihan vs lebih bayar — lihat
                // PaymentController::store().
                // Dikirim tanpa titik ribuan. Modal ini submit lewat FormData,
                // bukan event `submit`, jadi normalisasi global di
                // layouts/app.blade.php tidak ikut jalan di sini.
                payload.append('amount', qpNominalPolos());
                payload.append('payment_date', document.getElementById('qp-payment-date').value);
                payload.append('payment_method', method);
                payload.append('is_advance_payment', document.getElementById('qp-is-advance-payment').checked ? '1' : '0');

                if (method === 'transfer') {
                    payload.append('bank_account_id', document.getElementById('qp-bank-account').value);
                }

                if (method === 'transfer' || method === 'kolektor') {
                    payload.append('sender_name', document.getElementById('qp-sender-name').value.trim());
                }

                if (method === 'kolektor') {
                    payload.append('collected_by', document.getElementById('qp-collector').value);
                }

                if (useBalance > 0) {
                    payload.append('use_balance_amount', useBalance);
                }

                // `note` murni catatan kasir apa adanya — dropdown Alokasi
                // yang dulu ditempelkan di depannya sudah dihapus (ADHOC-84 §4.1).
                payload.append('note', document.getElementById('qp-note').value.trim());

                // Diskon tagihan (ADHOC-351) — cuma dikirim kalau checkbox
                // "Beri/Ubah Diskon Tagihan" dicentang (kartu terbuka) DAN
                // field diskon diisi. Checkbox tertutup = admin tidak
                // menyentuh diskon sama sekali, nilai lama di invoice tidak
                // ikut terkirim ulang. Dikirim mentah (tanpa titik ribuan,
                // sama seperti amount) — server yang menegakkan aturan
                // (K1/K3/K8), bukan JS ini.
                if (document.getElementById('qp-discount-toggle').checked) {
                    const discountRaw = document.getElementById('qp-discount-input').value.trim();
                    if (discountRaw !== '') {
                        payload.append('discount', window.Rupiah ? window.Rupiah.polos(discountRaw) : discountRaw);
                        payload.append('discount_reason', document.getElementById('qp-discount-reason').value.trim());
                    }
                }

                fetch(qpPaymentStoreUrl, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                        'Accept': 'application/json',
                    },
                    body: payload,
                })
                .then(async (res) => {
                    const data = await res.json().catch(() => ({}));
                    if (!res.ok || !data.success) {
                        throw new Error(data.message || 'Gagal mencatat pembayaran.');
                    }
                    return data;
                })
                .then((data) => {
                    closeQuickPaymentModal();

                    // Broadcast lokal: halaman yang tahu cara update barisnya
                    // sendiri (invoices/index, collectors/show) dengar event
                    // ini dan patch DOM tanpa reload. Payload sama bentuknya
                    // dengan App\Events\InvoiceStatusUpdated biar satu handler
                    // dipakai buat update lokal (punya sendiri) maupun remote
                    // (Echo, punya user lain di Region yang sama).
                    const invoiceUpdate = data.invoice ? {
                        invoice_id: data.invoice.id,
                        invoice_status: data.invoice.invoice_status,
                        paid_amount: data.invoice.paid_amount,
                        remaining_amount: data.invoice.remaining_amount,
                    } : null;

                    // dispatchEvent() balikin false kalau ada listener yang
                    // preventDefault() — di sini itu sinyal "sudah kupatch
                    // sendiri, jangan reload".
                    const handled = invoiceUpdate
                        ? !document.dispatchEvent(new CustomEvent('payment-recorded', { detail: invoiceUpdate, cancelable: true }))
                        : false;

                    window.Dialog.show({
                        title: 'Pembayaran Tercatat',
                        message: data.message,
                        icon: 'success',
                        buttons: [
                            {
                                text: 'Cetak Struk', type: 'secondary', onClick: () => {
                                    if (data.payment && data.payment.id) {
                                        window.open(`/payments/${data.payment.id}/kwitansi`, '_blank');
                                    }
                                },
                            },
                            {
                                text: 'Tutup', type: 'primary', onClick: () => {
                                    window.Dialog.close();
                                    // Listener yang berhasil update DOM-nya sendiri
                                    // memanggil preventDefault() — reload cuma jadi
                                    // fallback buat halaman yang belum tahu cara
                                    // patch barisnya (mis. tab Tagihan pelanggan).
                                    if (!handled) {
                                        window.location.reload();
                                    }
                                },
                            },
                        ],
                    });
                })
                .catch((err) => {
                    errorBox.textContent = err.message;
                    errorBox.classList.remove('hidden');
                    errorBox.scrollIntoView({ block: 'nearest' }); // HP: footer sticky, error di atas form harus terlihat
                })
                .finally(() => {
                    submitBtn.disabled = false;
                    submitBtn.textContent = 'Catat Pembayaran';
                });
            });

            // "Lanjutkan" di modal konfirmasi lebih bayar — tandai terkonfirmasi
            // lalu re-submit form yang sama (requestSubmit() ikut lewat listener
            // 'submit' di atas, kali ini lolos gerbang karena qpOverpayConfirmed).
            document.getElementById('qp-overpay-confirm-proceed')?.addEventListener('click', function () {
                qpOverpayConfirmed = true;
                window.dispatchEvent(new CustomEvent('close-modal', { detail: 'qp-overpay-confirm' }));
                document.getElementById('quick-payment-form')?.requestSubmit();
            });
        </script>
    @endpush
@endcan
