{{--
    Tab Pemasangan — mengikuti redesign_detail_pelanggan_whusnet.html (TAB 6):
    ringkasan waktu/teknisi → tabel material terpakai → tabel alat kerja →
    grid 3 foto (pemasangan / TTD berita acara / speedtest) → card laporan uji.

    Palet slate/sky eksplisit + dark:, sejalan dengan customers/show.blade.php.
--}}

@php
    $tech = $customer->customerTechnicalDetail;
    // Partial ini di-include dari lebih dari satu controller (Detail
    // Pelanggan DAN customers.fieldwork) — gak semua pasti kirim variabel
    // $latestInstallation, jadi JANGAN andalkan itu. Pakai PROPERTI
    // $customer->installations (koleksi yang sudah di-load oleh pemanggil),
    // bukan panggil relasi sebagai method — lihat catatan di foreach bawah.
    $latestInst = $customer->installations->sortByDesc('id')->first();

    // Material TERPAKAI = realisasi pemasangan (beda dari ESTIMASI di tab Survey).
    // Alat kerja difilter ke FopTask PSB; task_work_tools tidak punya kolom kind.
    $materialTerpakai = \App\Models\TaskMaterial::where('customer_id', $customer->id)
        ->terpakai()->orderBy('id')->get();

    $alatPemasangan = \App\Models\TaskWorkTool::with('workTool')
        ->where('customer_id', $customer->id)
        ->whereHas('fopTask', fn ($q) => $q->where('category', \App\Enums\TaskType::PEMASANGAN->value))
        ->orderBy('id')->get();

    // Rute kabel melintang jalan (ADHOC-205) — semua rute pelanggan, termasuk yang
    // sudah ditarik, supaya riwayat penyelesaiannya tetap terlihat.
    $cableCrossings = \App\Models\CustomerCableCrossing::with(['points', 'deactTask'])
        ->where('customer_id', $customer->id)
        ->orderBy('id')->get();

    $hasTestReport = $tech &&($tech->test_date || $tech->test_download !== null || $tech->test_upload !== null || $tech->latency_ms !== null);
@endphp

<div class="px-5 py-3.5 bg-slate-50/60 dark:bg-slate-900/60 border border-slate-200 dark:border-slate-700 rounded-xl flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
    <div>
        <h3 class="text-xs font-bold text-slate-900 dark:text-slate-100">Hasil Laporan Pemasangan Perangkat &amp; Laporan Uji Speed Test</h3>
        <p class="text-[11px] text-slate-500 mt-0.5">Jadwal, tim teknisi, material terpakai, alat kerja, foto berita acara, dan metrik hasil pengujian layanan.</p>
    </div>
    <div class="flex flex-wrap items-center gap-2 shrink-0">
        {{-- Modal ringkas x-data-nya sendiri, jauh di bawah file ini
             (dekat modal Isi Data Pemasangan) — komunikasi lewat window
             event 'open-modal' (dipakai bareng <x-ui.modal>), BUKAN
             manggil method Alpine lintas komponen (dua x-data terpisah,
             gak saling lihat state). --}}

        @can('customers.detail.installation.update')
            <button type="button" onclick="openTestReportModal()" class="inline-flex items-center gap-1.5 px-3.5 py-2 border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 hover:bg-slate-50 dark:hover:bg-slate-700/50 text-slate-700 dark:text-slate-300 rounded-lg transition-colors text-xs font-semibold shadow-sm cursor-pointer">
                <i class="fa-solid fa-gauge-high"></i>
                Isi Laporan Uji (Speedtest)
            </button>
            <button type="button" onclick="openInstallationModal()" class="inline-flex items-center gap-1.5 px-3.5 py-2 bg-sky-600 hover:bg-sky-700 text-white rounded-lg transition-colors text-xs font-semibold shadow-sm cursor-pointer">
                <i class="fa-solid fa-pen-to-square"></i>
                Isi Data Pemasangan
            </button>
        @endcan

        @can('customers.detail.installation.reject')
            @if(in_array($customer->status, ['waiting_installation', 'installation_in_progress', 'revision_installation']))
                <button type="button" onclick="document.getElementById('cancel-installation-modal').classList.remove('hidden')"
                        class="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold rounded-lg border bg-rose-50 dark:bg-rose-950/40 text-rose-600 dark:text-rose-400 border-rose-200 dark:border-rose-800 hover:bg-rose-100 dark:hover:bg-rose-950/60 transition-colors cursor-pointer">
                    <i class="fa-solid fa-xmark"></i>
                    Batalkan Pemasangan
                </button>
            @endif
        @endcan
    </div>
</div>

@can('customers.detail.installation.reject')
@if(in_array($customer->status, ['waiting_installation', 'installation_in_progress', 'revision_installation']))
{{-- Server menolak isian → back() ke Detail Pelanggan; modal dibuka lagi (tab
     Pemasangan ikut dipilih lewat data-reopen-tab di customers/show) supaya
     error & isian tidak hilang di modal tertutup. --}}
@php $cancelInstallationReopen = $errors->any() && old('_reject_form') === 'installation_cancel'; @endphp
<div id="cancel-installation-modal" class="{{ $cancelInstallationReopen ? '' : 'hidden' }} fixed inset-0 z-50 flex items-center justify-center bg-black/60 backdrop-blur-sm p-4">
    <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl shadow-xl w-full max-w-md p-5">
        <h4 class="text-xs font-bold text-slate-900 dark:text-slate-100 mb-1">Batalkan Pemasangan — Tidak Layak Lanjut</h4>
        <p class="text-[11px] text-slate-500 mb-4">Pelanggan akan diubah statusnya menjadi <strong>ditolak</strong> dan tidak bisa lanjut ke tahap aktivasi. Tindakan ini tidak bisa dibatalkan.</p>
        <form action="{{ route('customers.installation.cancel', $customer) }}" method="POST">
            @csrf
            <input type="hidden" name="_reject_form" value="installation_cancel">
            <div class="mb-3">
                <x-cancel-category-select id="installation_cancel_category_id" label-class="block text-[11px] font-bold text-slate-400 mb-1"
                    class="w-full text-xs border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 bg-white dark:bg-slate-900 text-slate-800 dark:text-slate-200" />
            </div>
            <label class="block text-[11px] font-bold text-slate-400 mb-1">Alasan <span class="text-rose-600">*</span></label>
            <textarea name="reason" rows="3" required
                      class="w-full text-xs border border-slate-200 dark:border-slate-700 rounded-lg px-3 py-2 mb-4 bg-white dark:bg-slate-900 text-slate-800 dark:text-slate-200"
                      placeholder="Contoh: Pelanggan menolak pemasangan, lokasi tidak sesuai, dll.">{{ $cancelInstallationReopen ? old('reason') : '' }}</textarea>
            @if($cancelInstallationReopen)
                @error('reason')<p class="-mt-3 mb-3 text-xs text-rose-600 font-semibold">{{ $message }}</p>@enderror
            @endif
            <div class="flex justify-end gap-2">
                <button type="button" onclick="document.getElementById('cancel-installation-modal').classList.add('hidden')"
                        class="px-4 py-2 text-xs font-semibold rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-300 cursor-pointer">Batal</button>
                <button type="submit" class="px-4 py-2 text-xs font-semibold rounded-lg text-white bg-rose-600 hover:bg-rose-700 shadow-sm cursor-pointer">Ya, Batalkan Pemasangan</button>
            </div>
        </form>
    </div>
</div>
@endif
@endcan

{{-- Kabel melintang jalan (ADHOC-205): rute lengkap beserta titik koordinat dan hasil penarikan. --}}
@if($cableCrossings->isNotEmpty())
<div class="p-4 bg-amber-50/60 dark:bg-amber-950/20 border border-amber-200 dark:border-amber-900/60 rounded-xl space-y-3">
    <div>
        <h3 class="text-xs font-bold text-slate-900 dark:text-slate-100">
            <i class="fa-solid fa-triangle-exclamation text-amber-600 mr-1"></i> Kabel Melintang Jalan
        </h3>
        <p class="text-[11px] text-slate-500 mt-0.5">Rute kabel dari titik awal sampai rumah pelanggan. Yang belum ditarik wajib diselesaikan saat Deact.</p>
    </div>

    <div class="overflow-x-auto">
        <table class="min-w-full text-xs">
            <thead class="text-[11px] text-slate-500 dark:text-slate-400">
                <tr>
                    <th class="px-2 py-1.5 text-left">Jalan</th>
                    <th class="px-2 py-1.5 text-left">Rute (titik koordinat)</th>
                    <th class="px-2 py-1.5 text-left">Meter</th>
                    <th class="px-2 py-1.5 text-left">Status</th>
                    <th class="px-2 py-1.5 text-left">Penyelesaian</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-amber-200/70 dark:divide-amber-900/50">
                @foreach($cableCrossings as $crossing)
                <tr class="align-top">
                    <td class="px-2 py-2">
                        <div class="font-semibold text-slate-900 dark:text-slate-100">{{ $crossing->nama_jalan }}</div>
                        @if($crossing->jenis_jalan)<div class="text-[11px] text-slate-500">{{ $crossing->jenis_jalan }}</div>@endif
                        <a href="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($crossing->foto_bukti) }}" target="_blank" class="text-[11px] text-sky-600 dark:text-sky-400 hover:underline">Foto bukti pemasangan</a>
                    </td>
                    <td class="px-2 py-2 font-mono text-[11px] text-slate-600 dark:text-slate-300">
                        @foreach($crossing->points as $point)
                            <div>{{ $point->urutan }}. {{ $point->label ? $point->label.' — ' : '' }}{{ $point->latitude }}, {{ $point->longitude }}</div>
                        @endforeach
                    </td>
                    <td class="px-2 py-2 text-slate-700 dark:text-slate-300">
                        {{ $crossing->meter_terpakai ? rtrim(rtrim(number_format((float) $crossing->meter_terpakai, 2, ',', '.'), '0'), ',').' m' : '—' }}
                    </td>
                    <td class="px-2 py-2">
                        @php
                            $badgeClass = match ($crossing->status) {
                                \App\Enums\CableCrossingStatus::TERPASANG => 'bg-amber-100 text-amber-800 border-amber-300 dark:bg-amber-500/10 dark:text-amber-300 dark:border-amber-500/30',
                                \App\Enums\CableCrossingStatus::TIDAK_BISA_DITARIK => 'bg-rose-50 text-rose-700 border-rose-300 dark:bg-rose-500/10 dark:text-rose-300 dark:border-rose-500/30',
                                default => 'bg-emerald-50 text-emerald-700 border-emerald-300 dark:bg-emerald-500/10 dark:text-emerald-300 dark:border-emerald-500/30',
                            };
                        @endphp
                        <span class="inline-flex items-center px-2 py-0.5 rounded border text-[11px] font-semibold {{ $badgeClass }}">{{ $crossing->status->label() }}</span>
                    </td>
                    <td class="px-2 py-2 text-slate-600 dark:text-slate-400">
                        @if($crossing->deactTask)
                            <div>Task <a href="{{ route('tasks.show', $crossing->deactTask) }}" class="text-sky-600 dark:text-sky-400 hover:underline">{{ $crossing->deactTask->task_number }}</a></div>
                            <div class="text-[11px]">{{ $crossing->diselesaikan_at?->format('d/m/Y H:i') }}</div>
                        @else
                            <span class="text-slate-400">Belum ada task Deact</span>
                        @endif
                        @if($crossing->foto_penarikan)
                            <a href="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($crossing->foto_penarikan) }}" target="_blank" class="block text-[11px] text-sky-600 dark:text-sky-400 hover:underline">Foto penarikan</a>
                        @endif
                        @if($crossing->alasan_tidak_ditarik)
                            <div class="mt-1 text-[11px] text-rose-700 dark:text-rose-300">Alasan: {{ $crossing->alasan_tidak_ditarik }}</div>
                        @endif
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endif

@if($customer->installations->count() > 0)
    <div class="space-y-6">
        {{-- Pakai PROPERTI (koleksi yang sudah di-load CustomerController::show()
             via ->load('installations.technician.role', ...)), BUKAN panggil
             relasi sebagai method: method = query baru yang modelnya TIDAK
             ikut bawa technician/technician2/technician3 ter-eager-load →
             akses $installation->technician dkk di bawah nge-throw
             LazyLoadingViolationException begitu ada >= 2 baris installation
             (bug nyata, 500, ketemu 2026-12-05). sortByDesc('id') biar urutan
             sama dengan "terbaru" versi Ringkasan. --}}
        @foreach($customer->installations->sortByDesc('id') as $installation)
            @php
                $statusLabel = match($installation->installation_status) {
                    'completed' => 'Terpasang & Aktif',
                    'failed' => 'Gagal',
                    'in_progress' => 'Proses',
                    'scheduled' => 'Terjadwal',
                    default => $installation->installation_status,
                };
                $statusBadge = match($installation->installation_status) {
                    'completed' => 'bg-emerald-50 dark:bg-emerald-950/50 text-emerald-600 dark:text-emerald-400 border-emerald-200 dark:border-emerald-800',
                    'failed' => 'bg-rose-50 dark:bg-rose-950/50 text-rose-600 dark:text-rose-400 border-rose-200 dark:border-rose-800',
                    'in_progress' => 'bg-sky-50 dark:bg-sky-950/50 text-sky-600 dark:text-sky-400 border-sky-200 dark:border-sky-800',
                    'scheduled' => 'bg-amber-50 dark:bg-amber-950/50 text-amber-600 dark:text-amber-400 border-amber-200 dark:border-amber-800',
                    default => 'bg-slate-100 dark:bg-slate-700 text-slate-600 dark:text-slate-300 border-slate-200 dark:border-slate-600',
                };

                // Fallback to related Task Pemasangan if installation technician relations are not yet saved
                $installTask = $customer->tasks()
                    ->where('task_type', \App\Enums\TaskType::PEMASANGAN->value)
                    ->with(['teamMembers.user'])
                    ->latest('id')
                    ->first();

                $taskLead = $installTask?->teamMembers?->firstWhere('role_in_task', 'lead')?->user ?? $installTask?->teamMembers?->first()?->user;
                $taskOtherMembers = $installTask?->teamMembers?->filter(fn($m) => $m->user_id !== ($taskLead?->id ?? null))->map(fn($m) => $m->user?->name)->filter()->values() ?? collect();
                $allTaskMemberNames = $installTask?->teamMembers?->map(fn($m) => $m->user?->name)->filter()->values() ?? collect();

                $teknisiUtama = $installation->technician?->name
                    ?? ($installation->technicians ?: ($taskLead?->name ?? '-'));

                $timTeknisiList = collect([
                    $installation->technician?->name ?? ($taskLead?->name ?? null),
                    $installation->technician2?->name ?? ($taskOtherMembers->get(0) ?? null),
                    $installation->technician3?->name ?? ($taskOtherMembers->get(1) ?? null),
                ])->filter()->values();

                if ($timTeknisiList->isEmpty() && $installation->technicians) {
                    $timTeknisiList = collect([$installation->technicians]);
                }

                $timTeknisi = $timTeknisiList->implode(', ') ?: ($allTaskMemberNames->implode(', ') ?: '-');

                $tglJadwal = $installation->scheduled_date
                    ? \App\Support\IndonesianDate::date($installation->scheduled_date)
                    : ($installTask?->scheduled_at ? \App\Support\IndonesianDate::date($installTask->scheduled_at) : '-');
                $tglMulai = $installation->started_at
                    ? \App\Support\IndonesianDate::date($installation->started_at)
                    : ($installation->scheduled_date ? \App\Support\IndonesianDate::date($installation->scheduled_date) : ($installTask?->scheduled_at ? \App\Support\IndonesianDate::date($installTask->scheduled_at) : ($installation->created_at ? \App\Support\IndonesianDate::date($installation->created_at) : '-')));
                $tglSelesai = $installation->finished_date
                    ? \App\Support\IndonesianDate::date($installation->finished_date)
                    : ($installation->completed_at ? \App\Support\IndonesianDate::date($installation->completed_at) : $tglMulai);
            @endphp

            <div class="border border-slate-200 dark:border-slate-700 rounded-xl overflow-hidden">
                <div class="px-5 py-3.5 bg-slate-50/50 dark:bg-slate-900/50 border-b border-slate-200 dark:border-slate-700 flex flex-wrap gap-2 justify-between items-center">
                    <span class="text-xs font-bold text-slate-900 dark:text-slate-100">Pemasangan — {{ $tglMulai !== '-' ? $tglMulai : $tglJadwal }}</span>
                    <span class="px-2 py-0.5 rounded text-[11px] font-bold border {{ $statusBadge }}">{{ $statusLabel }}</span>
                </div>

                <div class="p-5 space-y-6">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6 text-xs">
                        <div class="space-y-2.5">
                            <div class="flex justify-between gap-3 py-1 border-b border-slate-100 dark:border-slate-700/50">
                                <span class="text-slate-400">Petugas FOP Penugasan Pemasangan</span>
                                <span class="font-semibold text-slate-900 dark:text-slate-100 searchable-text">{{ $installation->fop?->name ?: ($installation->fop_id ?: ($installTask?->fop?->name ?: '-')) }}</span>
                            </div>
                            <div class="flex justify-between gap-3 py-1 border-b border-slate-100 dark:border-slate-700/50">
                                <span class="text-slate-400">Waktu Penugasan FOP Pasang</span>
                                <span class="font-mono font-semibold text-slate-900 dark:text-slate-100 searchable-text">
                                    {{ $installation->assigned_at ? \App\Support\IndonesianDate::dateTime($installation->assigned_at) . ' WIB' : ($installTask?->created_at ? \App\Support\IndonesianDate::dateTime($installTask->created_at) . ' WIB' : ($installation->created_at ? \App\Support\IndonesianDate::dateTime($installation->created_at) . ' WIB' : '-')) }}
                                </span>
                            </div>
                            <div class="flex justify-between gap-3 py-1 border-b border-slate-100 dark:border-slate-700/50">
                                <span class="text-slate-400">Jadwal Pemasangan</span>
                                <span class="font-semibold text-slate-900 dark:text-slate-100 searchable-text">
                                    {{ $tglJadwal }}{{ $installation->scheduled_time ? ' — ' . substr($installation->scheduled_time, 0, 5) . ' WIB' : ($installTask?->scheduled_at ? ' — ' . $installTask->scheduled_at->format('H:i') . ' WIB' : '') }}
                                </span>
                            </div>
                            <div class="flex justify-between gap-3 py-1 border-b border-slate-100 dark:border-slate-700/50">
                                <span class="text-slate-400">Tanggal &amp; Waktu Mulai Pasang</span>
                                <span class="font-semibold text-slate-900 dark:text-slate-100 searchable-text">
                                    {{ $tglMulai }} — {{ $installation->start_time ? substr($installation->start_time, 0, 5) . ' WIB' : '-' }}
                                </span>
                            </div>
                            <div class="flex justify-between gap-3 py-1 border-b border-slate-100 dark:border-slate-700/50">
                                <span class="text-slate-400">Tanggal &amp; Waktu Selesai Pasang</span>
                                <span class="font-semibold text-slate-900 dark:text-slate-100 searchable-text">
                                    {{ $tglSelesai }} — {{ $installation->end_time ? substr($installation->end_time, 0, 5) . ' WIB' : '-' }}
                                </span>
                            </div>
                        </div>

                        <div class="space-y-2.5">
                            <div class="flex justify-between gap-3 py-1 border-b border-slate-100 dark:border-slate-700/50">
                                <span class="text-slate-400">Teknisi 1 (Utama)</span>
                                <span class="font-semibold text-slate-900 dark:text-slate-100 searchable-text">{{ $teknisiUtama }}</span>
                            </div>
                            <div class="flex justify-between gap-3 py-1 border-b border-slate-100 dark:border-slate-700/50">
                                <span class="text-slate-400">Teknisi Bertugas (Tim)</span>
                                <span class="font-semibold text-slate-900 dark:text-slate-100 text-right searchable-text">{{ $timTeknisi }}</span>
                            </div>
                            <div class="flex justify-between gap-3 py-1 border-b border-slate-100 dark:border-slate-700/50">
                                <span class="text-slate-400">Status Pengujian Uji Coba</span>
                                <span class="font-bold searchable-text {{ $hasTestReport ? 'text-emerald-600 dark:text-emerald-400' : 'text-slate-400' }}">
                                    {{ $hasTestReport ? 'Lolos Pengujian Uji Coba' : 'Belum Ada Laporan Uji' }}
                                </span>
                            </div>
                            <div class="pt-1">
                                <span class="block text-[11px] font-bold text-slate-400 mb-1">Catatan Pemasangan</span>
                                <p class="p-3 bg-slate-50 dark:bg-slate-900/50 rounded border border-slate-200 dark:border-slate-700 italic text-slate-600 dark:text-slate-300 searchable-text">
                                    {{ $installation->installation_note ?: 'Tidak ada catatan' }}
                                </p>
                            </div>
                        </div>
                    </div>

                    {{-- 1. TABEL PERANGKAT PASIF & MATERIAL TERPAKAI AKTUAL --}}
                    <div>
                        <span class="block text-[11px] font-bold text-slate-400 mb-2">
                            <i class="fa-solid fa-boxes-stacked text-sky-600 mr-1"></i> 1. TABEL PERANGKAT PASIF &amp; MATERIAL TERPAKAI AKTUAL
                        </span>
                        @if($materialTerpakai->isNotEmpty())
                            <div class="overflow-x-auto border border-slate-200 dark:border-slate-700 rounded-xl">
                                <table class="w-full text-left border-collapse text-xs">
                                    <thead>
                                        <tr class="bg-slate-50/60 dark:bg-slate-900/60 border-b border-slate-200 dark:border-slate-700 text-[11px] font-bold text-slate-400">
                                            <th class="px-4 py-2">Nama Barang / Perangkat Pasif</th>
                                            <th class="px-4 py-2 text-center">Jumlah (Qty)</th>
                                            <th class="px-4 py-2">Satuan</th>
                                            <th class="px-4 py-2">Keterangan Pemasangan</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-200 dark:divide-slate-700 font-mono">
                                        @foreach($materialTerpakai as $material)
                                            <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-900/30 transition-colors">
                                                <td class="px-4 py-2 font-sans font-semibold text-slate-900 dark:text-slate-100 searchable-text">{{ $material->item_name }}</td>
                                                <td class="px-4 py-2 text-center font-bold text-slate-900 dark:text-slate-100">{{ rtrim(rtrim(number_format($material->qty, 2, ',', '.'), '0'), ',') }}</td>
                                                <td class="px-4 py-2 font-sans text-slate-700 dark:text-slate-300">{{ $material->unit }}</td>
                                                <td class="px-4 py-2 font-sans text-slate-500">{{ $material->note ?: $material->category_label }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @else
                            <div class="py-5 text-center text-[11px] text-slate-400 bg-slate-50/50 dark:bg-slate-900/30 border border-dashed border-slate-200 dark:border-slate-700 rounded-xl">
                                Belum ada material terpakai yang dicatat teknisi pemasangan.
                            </div>
                        @endif
                    </div>

                    {{-- 2. TABEL ALAT KERJA OPSIONAL (TOOLS PEMASANGAN) --}}
                    <div>
                        <span class="block text-[11px] font-bold text-slate-400 mb-2">
                            <i class="fa-solid fa-screwdriver-wrench text-indigo-600 mr-1"></i> 2. TABEL ALAT KERJA OPSIONAL (TOOLS PEMASANGAN)
                        </span>
                        @if($alatPemasangan->isNotEmpty())
                            <div class="overflow-x-auto border border-slate-200 dark:border-slate-700 rounded-xl">
                                <table class="w-full text-left border-collapse text-xs">
                                    <thead>
                                        <tr class="bg-slate-50/60 dark:bg-slate-900/60 border-b border-slate-200 dark:border-slate-700 text-[11px] font-bold text-slate-400">
                                            <th class="px-4 py-2">Nama Alat Kerja Opsional</th>
                                            <th class="px-4 py-2">Keterangan / Penggunaan Field</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-200 dark:divide-slate-700">
                                        @foreach($alatPemasangan as $alat)
                                            <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-900/30 transition-colors">
                                                <td class="px-4 py-2 font-semibold text-slate-900 dark:text-slate-100 searchable-text">{{ $alat->tool_name }}</td>
                                                <td class="px-4 py-2 text-slate-500">{{ $alat->note ?: ($alat->workTool->note ?? '-') }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @else
                            <div class="py-5 text-center text-[11px] text-slate-400 bg-slate-50/50 dark:bg-slate-900/30 border border-dashed border-slate-200 dark:border-slate-700 rounded-xl">
                                Belum ada alat kerja opsional yang dicatat pada FOP Task Pemasangan pelanggan ini.
                            </div>
                        @endif
                    </div>

                    {{-- FOTO DOKUMENTASI PEMASANGAN, SPEED TEST & BERITA ACARA --}}
                    <div>
                        <span class="block text-[11px] font-bold text-slate-400 mb-2">Foto dokumentasi pemasangan, speed test &amp; berita acara</span>
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                            @foreach ([
                                ['path' => $installation->installation_photo, 'title' => 'FOTO PEMASANGAN LAPANGAN', 'icon' => 'fa-wifi'],
                                ['path' => $installation->signature_photo, 'title' => 'FOTO TTD PELANGGAN', 'icon' => 'fa-signature'],
                                ['path' => $tech?->speedtest_photo, 'title' => 'FOTO BUKTI SPEED TEST', 'icon' => 'fa-gauge-high'],
                            ] as $photo)
                                <div class="border border-slate-200 dark:border-slate-700 rounded-xl p-3 bg-slate-50 dark:bg-slate-900/40 text-center">
                                    @php $url = foto_publik($photo['path']); @endphp
                                    @if($url)
                                        <div class="h-32 rounded mb-2 overflow-hidden bg-slate-200 dark:bg-slate-700">
                                            <img src="{{ $url }}" alt="{{ $photo['title'] }}" class="w-full h-32 object-cover">
                                        </div>
                                        <span class="block text-xs font-bold text-slate-800 dark:text-slate-200">{{ $photo['title'] }}</span>
                                        <a href="{{ $url }}" target="_blank" class="text-[11px] text-sky-600 font-bold hover:underline">Lihat Full Resolusi ↗</a>
                                    @elseif($photo['path'])
                                        <div class="h-32 bg-slate-200 dark:bg-slate-700 rounded mb-2 flex flex-col items-center justify-center text-slate-500">
                                            <i class="fa-solid fa-triangle-exclamation text-3xl mb-1 text-yellow-500"></i>
                                            <span class="text-[11px] font-mono">FILE TIDAK ADA</span>
                                        </div>
                                        <span class="block text-xs font-bold text-slate-800 dark:text-slate-200">{{ $photo['title'] }}</span>
                                        <span class="text-[11px] text-yellow-600 dark:text-yellow-400 font-semibold">Berkas hilang di penyimpanan</span>
                                    @else
                                        <div class="h-32 bg-slate-200 dark:bg-slate-700 rounded mb-2 flex flex-col items-center justify-center text-slate-500">
                                            <i class="fa-solid {{ $photo['icon'] }} text-3xl mb-1 text-slate-400"></i>
                                            <span class="text-[11px] font-mono">Tidak ada file</span>
                                        </div>
                                        <span class="block text-xs font-bold text-slate-800 dark:text-slate-200">{{ $photo['title'] }}</span>
                                        <span class="text-[11px] text-slate-400 font-semibold">Belum diunggah</span>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>
@else
    <div class="py-12 text-center text-slate-400 bg-slate-50/50 dark:bg-slate-900/30 border border-dashed border-slate-200 dark:border-slate-700 rounded-xl">
        <i class="fa-solid fa-screwdriver-wrench text-3xl mb-2 text-slate-300 dark:text-slate-600"></i>
        <h4 class="text-xs font-bold text-slate-900 dark:text-slate-100">Belum Ada Data Pemasangan</h4>
        <p class="text-[11px] text-slate-500 mt-1">Silakan isi jadwal atau hasil pemasangan melalui tombol di atas.</p>
    </div>
@endif

{{-- CARD LAPORAN UJI HASIL SPEEDTEST (QUALITY REPORT) --}}
@if($hasTestReport)
    @php
        $paketTarget = (float) ($customer->internetPackage->download_speed_mbps ?? 0);
        $conformity = $tech->speed_conformity_percent;
        if ($conformity === null && $paketTarget > 0 && $tech->test_download !== null) {
            $conformity = round(((float) $tech->test_download / $paketTarget) * 100, 1);
        }
        $conformityBadge = $conformity === null
            ? 'bg-slate-100 dark:bg-slate-700 text-slate-600 dark:text-slate-300 border-slate-200 dark:border-slate-600'
            : ($conformity >= 80
                ? 'bg-emerald-50 dark:bg-emerald-950/50 text-emerald-600 dark:text-emerald-400 border-emerald-200 dark:border-emerald-800'
                : ($conformity >= 50
                    ? 'bg-amber-50 dark:bg-amber-950/50 text-amber-600 dark:text-amber-400 border-amber-200 dark:border-amber-800'
                    : 'bg-rose-50 dark:bg-rose-950/50 text-rose-600 dark:text-rose-400 border-rose-200 dark:border-rose-800'));
    @endphp

    <div class="p-4 bg-slate-50/70 dark:bg-slate-900/40 border border-slate-200 dark:border-slate-700 rounded-xl space-y-3">
        <div class="flex flex-wrap gap-2 items-center justify-between pb-2 border-b border-slate-200 dark:border-slate-700">
            <div>
                <span class="text-[11px] font-bold text-slate-400 block">Laporan uji hasil speedtest (quality report)</span>
                <span class="text-xs font-bold text-slate-900 dark:text-slate-100">
                    Waktu Uji: {{ $tech->test_date ? \App\Support\IndonesianDate::date($tech->test_date) : '-' }}{{ $tech->test_time ? ' — ' . substr($tech->test_time, 0, 5) . ' WIB' : '' }}
                </span>
            </div>
            <span class="text-[11px] font-mono font-bold px-2.5 py-1 rounded border {{ $conformityBadge }}">
                @if($conformity !== null)
                    {{ number_format($conformity, 1) }}% (Target Paket {{ $paketTarget > 0 ? rtrim(rtrim(number_format($paketTarget, 2, '.', ''), '0'), '.') . ' Mbps' : '-' }} — Hasil {{ $tech->test_download !== null ? number_format($tech->test_download, 2) . ' Mbps' : '-' }})
                @else
                    Kesesuaian paket belum bisa dihitung
                @endif
            </span>
        </div>

        <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 font-mono text-xs">
            <div class="p-3 bg-white dark:bg-slate-800 rounded border border-slate-200 dark:border-slate-700">
                <span class="text-[11px] text-slate-400 font-sans block">Speed Download</span>
                <span class="text-base font-bold text-slate-900 dark:text-slate-100 searchable-text">{{ $tech->test_download !== null ? number_format($tech->test_download, 2) . ' Mbps' : '-' }}</span>
            </div>
            <div class="p-3 bg-white dark:bg-slate-800 rounded border border-slate-200 dark:border-slate-700">
                <span class="text-[11px] text-slate-400 font-sans block">Speed Upload</span>
                <span class="text-base font-bold text-slate-900 dark:text-slate-100 searchable-text">{{ $tech->test_upload !== null ? number_format($tech->test_upload, 2) . ' Mbps' : '-' }}</span>
            </div>
            <div class="p-3 bg-white dark:bg-slate-800 rounded border border-slate-200 dark:border-slate-700">
                <span class="text-[11px] text-slate-400 font-sans block">Latency (Ping) / Jitter</span>
                <span class="text-base font-bold text-slate-900 dark:text-slate-100 searchable-text">
                    {{ $tech->latency_ms !== null ? number_format($tech->latency_ms, 1) . 'ms' : '-' }} / {{ $tech->jitter_ms !== null ? number_format($tech->jitter_ms, 1) . 'ms' : '-' }}
                </span>
            </div>
            <div class="p-3 bg-white dark:bg-slate-800 rounded border border-slate-200 dark:border-slate-700">
                <span class="text-[11px] text-slate-400 font-sans block">Packet Loss / Rating</span>
                <span class="text-base font-bold text-emerald-600 dark:text-emerald-400 searchable-text">
                    {{ $tech->packet_loss_percent !== null ? number_format($tech->packet_loss_percent, 2) . '%' : '0.00%' }} ({{ $tech->quality_score ? $tech->quality_score . '/5 ★' : '—' }})
                </span>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-x-6 gap-y-1 text-xs text-slate-600 dark:text-slate-300 pt-2 border-t border-slate-200 dark:border-slate-700">
            <span>Sinyal Redaman Awal Pemasangan: <strong class="font-mono text-slate-900 dark:text-slate-100">{{ $tech->initial_attenuation ?: '-' }} dBm</strong></span>
            <span>Redaman Terkini (Aktual): <strong class="font-mono text-emerald-600 dark:text-emerald-400">{{ $tech->actual_attenuation ?: '-' }} dBm</strong></span>
            <span>Skor Kualitas Uji: <strong class="font-bold text-emerald-600 dark:text-emerald-400">{{ $tech->quality_score ? $tech->quality_score . '/5' : '-' }}</strong></span>
        </div>
    </div>
@endif

@can('customers.qr.view')
{{--
    Modal ringkas QR (dipicu tombol "QR Pelanggan" di header tab ini) —
    versi ciut dari halaman penuh customers.qr.show: SENGAJA nol Riwayat
    PIN, nol Reset PIN, nol Cabut Token. Cuma "ada QR apa enggak" → gambar →
    Terbitkan (kalau belum ada) → Cetak Stiker. Reset PIN/riwayat/cabut
    tetap khusus halaman penuh (link "Kelola lengkap" di footer modal ini) —
    aksi destruktif itu sengaja gak dibikin gampang ke-klik dari sini.
--}}
<div x-data="qrPeekModal('{{ route('customers.qr.status', $customer) }}', '{{ route('customers.qr.issue', $customer) }}')"
     x-on:open-modal.window="$event.detail === 'qr-peek' && load()">
    <x-ui.modal name="qr-peek" title="QR Pelanggan" maxWidth="sm">
        <div class="min-h-[220px] flex flex-col items-center justify-center gap-3 text-center">
            {{-- Loading --}}
            <template x-if="loading">
                <div class="flex flex-col items-center gap-2 py-8 text-text-muted">
                    <svg class="animate-spin h-6 w-6 text-sky-500" viewBox="0 0 24 24" fill="none">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                    </svg>
                    <span class="text-xs">Memuat status QR…</span>
                </div>
            </template>

            {{-- Belum ada token --}}
            <template x-if="!loading && !status.has_token">
                <div class="flex flex-col items-center gap-3 py-6">
                    <i class="fa-solid fa-qrcode text-4xl text-slate-300 dark:text-slate-600"></i>
                    <p class="text-xs text-text-secondary">Pelanggan ini belum punya QR aktif.</p>
                    @can('customers.qr.create')
                        <button type="button" :disabled="issuing" @click="issue()"
                                class="px-4 py-2 rounded-lg bg-sky-600 hover:bg-sky-700 disabled:opacity-60 text-white text-xs font-semibold cursor-pointer">
                            <span x-show="!issuing">Terbitkan QR</span>
                            <span x-show="issuing" x-cloak>Menerbitkan…</span>
                        </button>
                    @endcan
                </div>
            </template>

            {{-- Sudah ada token — QR fade+scale in, bukan langsung nongol polos --}}
            <template x-if="!loading && status.has_token">
                <div class="w-full flex flex-col items-center gap-2"
                     x-transition:enter="transition ease-out duration-500"
                     x-transition:enter-start="opacity-0 scale-90"
                     x-transition:enter-end="opacity-100 scale-100">
                    <img :src="status.qr_data_uri" alt="QR Pelanggan" class="w-36 h-36">
                    <div class="font-bold text-sm text-text-main" x-text="status.customer.full_name"></div>
                    <div class="text-xs font-mono text-text-muted" x-text="status.customer.customer_code + ' · ' + (status.customer.pop_name || '')"></div>
                    <div class="text-xs font-mono font-bold text-sky-600" x-text="'Login ID: ' + (status.customer.portal_login_id || '—')"></div>
                    <div class="text-[11px] text-text-muted pt-1" x-text="'Diterbitkan ' + status.issued_at + ' · ' + status.scan_count + 'x discan'"></div>
                </div>
            </template>
        </div>

        <x-slot name="footer">
            <a :href="status.print_url" target="_blank" x-show="!loading && status.has_token"
               class="px-4 py-2 rounded-lg bg-sky-600 hover:bg-sky-700 text-white text-xs font-semibold cursor-pointer">
                Cetak Stiker
            </a>
            <a href="{{ route('customers.qr.show', $customer) }}"
               class="px-4 py-2 rounded-lg border border-border text-xs font-semibold text-text-secondary hover:bg-surface-muted cursor-pointer">
                Kelola Lengkap
            </a>
        </x-slot>
    </x-ui.modal>
</div>
@endcan

@can('fill_installation')
<div id="installation-modal" class="fixed inset-0 bg-black/60 backdrop-blur-sm transition-opacity z-50 flex items-center justify-center p-4 hidden">
    <div class="bg-white dark:bg-slate-800 rounded-xl shadow-xl border border-slate-200 dark:border-slate-700 w-full max-w-2xl overflow-hidden max-h-[90vh] flex flex-col">
        <div class="px-5 py-4 border-b border-slate-200 dark:border-slate-700 flex items-center justify-between shrink-0">
            <h3 class="text-xs font-bold text-slate-900 dark:text-slate-100">Input Data Pemasangan</h3>
            <button type="button" onclick="closeInstallationModal()" class="text-slate-400 hover:text-slate-600 cursor-pointer">
                <i class="fa-solid fa-xmark text-base"></i>
            </button>
        </div>
        <form action="{{ route('customers.installation.store', $customer->id) }}" method="POST" enctype="multipart/form-data" class="overflow-y-auto">
            @csrf
            <div class="p-6 grid grid-cols-1 md:grid-cols-2 gap-4 text-xs">
                <div class="md:col-span-2">
                    <label class="block text-[11px] font-bold text-slate-400 mb-1">Status Pemasangan</label>
                    <div class="flex flex-wrap gap-4">
                        @foreach(['scheduled' => 'Terjadwal', 'in_progress' => 'Proses', 'completed' => 'Selesai', 'failed' => 'Gagal'] as $value => $label)
                            <label class="inline-flex items-center">
                                <input type="radio" name="installation_status" value="{{ $value }}" class="accent-sky-600"
                                       {{ ($latestInst && $latestInst->installation_status === $value) || (! $latestInst && $value === 'scheduled') ? 'checked' : '' }}>
                                <span class="ml-2 text-xs text-slate-800 dark:text-slate-200">{{ $label }}</span>
                            </label>
                        @endforeach
                    </div>
                </div>

                <div>
                    <label for="scheduled_date" class="block text-[11px] font-bold text-slate-400 mb-1">Tanggal Jadwal</label>
                    <input type="date" name="scheduled_date" id="scheduled_date" value="{{ $latestInst && $latestInst->scheduled_date ? $latestInst->scheduled_date->format('Y-m-d') : date('Y-m-d') }}" required
                           class="w-full px-3 py-2 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-lg text-xs font-mono text-slate-800 dark:text-slate-200">
                </div>

                <div>
                    <label for="scheduled_time" class="block text-[11px] font-bold text-slate-400 mb-1">Jam Jadwal</label>
                    <input type="time" name="scheduled_time" id="scheduled_time" value="{{ $latestInst && $latestInst->scheduled_time ? substr($latestInst->scheduled_time, 0, 5) : '09:00' }}"
                           class="w-full px-3 py-2 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-lg text-xs font-mono text-slate-800 dark:text-slate-200">
                </div>

                <div>
                    <label for="start_time" class="block text-[11px] font-bold text-slate-400 mb-1">Waktu Mulai Pemasangan</label>
                    <input type="time" name="start_time" id="start_time" value="{{ $latestInst && $latestInst->start_time ? substr($latestInst->start_time, 0, 5) : '' }}"
                           class="w-full px-3 py-2 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-lg text-xs font-mono text-slate-800 dark:text-slate-200">
                </div>

                <div>
                    <label for="end_time" class="block text-[11px] font-bold text-slate-400 mb-1">Waktu Selesai Pemasangan</label>
                    <input type="time" name="end_time" id="end_time" value="{{ $latestInst && $latestInst->end_time ? substr($latestInst->end_time, 0, 5) : '' }}"
                           class="w-full px-3 py-2 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-lg text-xs font-mono text-slate-800 dark:text-slate-200">
                </div>

                <div>
                    <label for="finished_date" class="block text-[11px] font-bold text-slate-400 mb-1">Tanggal Selesai (Aktual)</label>
                    <input type="date" name="finished_date" id="finished_date" value="{{ $latestInst && $latestInst->finished_date ? $latestInst->finished_date->format('Y-m-d') : '' }}"
                           class="w-full px-3 py-2 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-lg text-xs font-mono text-slate-800 dark:text-slate-200">
                </div>

                <div>
                    <label for="fop_id_inst" class="block text-[11px] font-bold text-slate-400 mb-1">ID FOP / Penugasan</label>
                    <input type="text" name="fop_id" id="fop_id_inst" placeholder="TFOP-2026-...." value="{{ $latestInst ? $latestInst->fop_id : '' }}"
                           class="w-full px-3 py-2 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-lg text-xs font-mono text-slate-800 dark:text-slate-200">
                </div>

                <div>
                    <label for="assigned_at_inst" class="block text-[11px] font-bold text-slate-400 mb-1">Waktu Penugasan Pemasangan</label>
                    <input type="datetime-local" name="assigned_at" id="assigned_at_inst" value="{{ $latestInst && $latestInst->assigned_at ? $latestInst->assigned_at->format('Y-m-d\TH:i') : '' }}"
                           class="w-full px-3 py-2 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-lg text-xs font-mono text-slate-800 dark:text-slate-200">
                </div>

                <div>
                    <label for="installation_technician_id" class="block text-[11px] font-bold text-slate-400 mb-1">Teknisi 1 (Utama)</label>
                    <select name="technician_id" id="installation_technician_id" required
                            class="w-full px-3 py-2 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-lg text-xs text-slate-800 dark:text-slate-200">
                        <option value="{{ auth()->id() }}" {{ $latestInst && $latestInst->technician_id == auth()->id() ? 'selected' : '' }}>{{ auth()->user()->name }} (Saya)</option>
                        @if(isset($activeUsers))
                            @foreach($activeUsers->where('id', '!=', auth()->id()) as $u)
                                <option value="{{ $u->id }}" {{ $latestInst && $latestInst->technician_id == $u->id ? 'selected' : '' }}>{{ $u->name }}</option>
                            @endforeach
                        @endif
                    </select>
                </div>

                <div>
                    <label for="technician_2_id" class="block text-[11px] font-bold text-slate-400 mb-1">Teknisi 2</label>
                    <select name="technician_2_id" id="technician_2_id"
                            class="w-full px-3 py-2 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-lg text-xs text-slate-800 dark:text-slate-200">
                        <option value="">— Tidak ada —</option>
                        @if(isset($activeUsers))
                            @foreach($activeUsers as $u)
                                <option value="{{ $u->id }}" {{ $latestInst && $latestInst->technician_2_id == $u->id ? 'selected' : '' }}>{{ $u->name }}</option>
                            @endforeach
                        @endif
                    </select>
                </div>

                <div>
                    <label for="technician_3_id" class="block text-[11px] font-bold text-slate-400 mb-1">Teknisi 3</label>
                    <select name="technician_3_id" id="technician_3_id"
                            class="w-full px-3 py-2 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-lg text-xs text-slate-800 dark:text-slate-200">
                        <option value="">— Tidak ada —</option>
                        @if(isset($activeUsers))
                            @foreach($activeUsers as $u)
                                <option value="{{ $u->id }}" {{ $latestInst && $latestInst->technician_3_id == $u->id ? 'selected' : '' }}>{{ $u->name }}</option>
                            @endforeach
                        @endif
                    </select>
                </div>

                <div class="md:col-span-2">
                    <label for="technicians" class="block text-[11px] font-bold text-slate-400 mb-1">Nama Tim Teknisi (Opsional)</label>
                    <input type="text" name="technicians" id="technicians" placeholder="Contoh: Tim Pemasangan - Budi, Andi" value="{{ $latestInst ? $latestInst->technicians : '' }}"
                           class="w-full px-3 py-2 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-lg text-xs text-slate-800 dark:text-slate-200">
                </div>

                <div class="md:col-span-2">
                    <label for="installation_note" class="block text-[11px] font-bold text-slate-400 mb-1">Catatan Pemasangan</label>
                    <textarea name="installation_note" id="installation_note" rows="3" placeholder="Tuliskan catatan pemasangan pelanggan..."
                              class="w-full px-3 py-2 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-lg text-xs text-slate-800 dark:text-slate-200">{{ $latestInst ? $latestInst->installation_note : '' }}</textarea>
                </div>

                <div class="md:col-span-2">
                    <label for="installation_photo" class="block text-[11px] font-bold text-slate-400 mb-1">Foto Pemasangan</label>
                    <input type="file" name="installation_photo" id="installation_photo" accept="image/*"
                           class="w-full px-3 py-2 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-lg text-xs text-slate-800 dark:text-slate-200">
                    <x-upload-limit-hint format="Format JPG/PNG" />
                </div>
            </div>
            <div class="px-5 py-3.5 bg-slate-50 dark:bg-slate-900/50 border-t border-slate-200 dark:border-slate-700 flex justify-end gap-2 text-xs">
                <button type="button" onclick="closeInstallationModal()" class="px-4 py-2 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-300 bg-white dark:bg-slate-800 font-semibold rounded-lg shadow-sm cursor-pointer">
                    Batal
                </button>
                <button type="submit" class="px-4 py-2 bg-sky-600 hover:bg-sky-700 text-white font-semibold rounded-lg shadow-sm cursor-pointer">
                    Simpan Data Pemasangan
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Input Laporan Uji (Speedtest) -->
<div id="test-report-modal" class="fixed inset-0 bg-black/60 backdrop-blur-sm transition-opacity z-50 flex items-center justify-center p-4 hidden">
    <div class="bg-white dark:bg-slate-800 rounded-xl shadow-xl border border-slate-200 dark:border-slate-700 w-full max-w-2xl overflow-hidden max-h-[90vh] flex flex-col">
        <div class="px-5 py-4 border-b border-slate-200 dark:border-slate-700 flex items-center justify-between shrink-0">
            <h3 class="text-xs font-bold text-slate-900 dark:text-slate-100">Laporan Hasil Pengujian Layanan (Speedtest)</h3>
            <button type="button" onclick="closeTestReportModal()" class="text-slate-400 hover:text-slate-600 cursor-pointer">
                <i class="fa-solid fa-xmark text-base"></i>
            </button>
        </div>
        <form action="{{ route('customers.test-report.store', $customer->id) }}" method="POST" enctype="multipart/form-data" class="overflow-y-auto">
            @csrf
            <div class="p-6 grid grid-cols-1 md:grid-cols-2 gap-4 text-xs">
                <div>
                    <label for="test_date" class="block text-[11px] font-bold text-slate-400 mb-1">Tanggal Uji</label>
                    <input type="date" name="test_date" id="test_date" value="{{ date('Y-m-d') }}" required
                           class="w-full px-3 py-2 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-lg text-xs font-mono text-slate-800 dark:text-slate-200">
                </div>

                <div>
                    <label for="test_time" class="block text-[11px] font-bold text-slate-400 mb-1">Jam Uji</label>
                    <input type="time" name="test_time" id="test_time" value="{{ date('H:i') }}"
                           class="w-full px-3 py-2 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-lg text-xs font-mono text-slate-800 dark:text-slate-200">
                </div>

                <div>
                    <label for="test_download" class="block text-[11px] font-bold text-slate-400 mb-1">Speed Download (Mbps)</label>
                    <input type="number" step="0.01" name="test_download" id="test_download" required
                           class="w-full px-3 py-2 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-lg text-xs font-mono text-slate-800 dark:text-slate-200">
                </div>

                <div>
                    <label for="test_upload" class="block text-[11px] font-bold text-slate-400 mb-1">Speed Upload (Mbps)</label>
                    <input type="number" step="0.01" name="test_upload" id="test_upload" required
                           class="w-full px-3 py-2 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-lg text-xs font-mono text-slate-800 dark:text-slate-200">
                </div>

                <div>
                    <label for="latency_ms" class="block text-[11px] font-bold text-slate-400 mb-1">Latency (Ping ms)</label>
                    <input type="number" step="0.1" name="latency_ms" id="latency_ms"
                           class="w-full px-3 py-2 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-lg text-xs font-mono text-slate-800 dark:text-slate-200">
                </div>

                <div>
                    <label for="jitter_ms" class="block text-[11px] font-bold text-slate-400 mb-1">Jitter (ms)</label>
                    <input type="number" step="0.1" name="jitter_ms" id="jitter_ms"
                           class="w-full px-3 py-2 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-lg text-xs font-mono text-slate-800 dark:text-slate-200">
                </div>

                <div>
                    <label for="packet_loss_percent" class="block text-[11px] font-bold text-slate-400 mb-1">Packet Loss (%)</label>
                    <input type="number" step="0.01" name="packet_loss_percent" id="packet_loss_percent"
                           class="w-full px-3 py-2 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-lg text-xs font-mono text-slate-800 dark:text-slate-200">
                </div>

                <div>
                    <label for="quality_score" class="block text-[11px] font-bold text-slate-400 mb-1">Skor Kualitas (1-5)</label>
                    <select name="quality_score" id="quality_score"
                            class="w-full px-3 py-2 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-lg text-xs text-slate-800 dark:text-slate-200">
                        <option value="5">⭐⭐⭐⭐⭐ (Sangat Bagus)</option>
                        <option value="4">⭐⭐⭐⭐ (Bagus)</option>
                        <option value="3" selected>⭐⭐⭐ (Cukup)</option>
                        <option value="2">⭐⭐ (Kurang)</option>
                        <option value="1">⭐ (Buruk)</option>
                    </select>
                </div>

                <div>
                    <label for="initial_attenuation" class="block text-[11px] font-bold text-slate-400 mb-1">Redaman Awal (dBm)</label>
                    <input type="text" name="initial_attenuation" id="initial_attenuation" placeholder="-19.50"
                           class="w-full px-3 py-2 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-lg text-xs font-mono text-slate-800 dark:text-slate-200">
                </div>

                <div>
                    <label for="actual_attenuation" class="block text-[11px] font-bold text-slate-400 mb-1">Redaman Aktual (dBm)</label>
                    <input type="text" name="actual_attenuation" id="actual_attenuation" placeholder="-21.20"
                           class="w-full px-3 py-2 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-lg text-xs font-mono text-slate-800 dark:text-slate-200">
                </div>

                <div class="md:col-span-2">
                    <label for="speedtest_photo" class="block text-[11px] font-bold text-slate-400 mb-1">Foto Hasil Speedtest</label>
                    <input type="file" name="speedtest_photo" id="speedtest_photo" accept="image/*"
                           class="w-full px-3 py-2 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-lg text-xs text-slate-800 dark:text-slate-200">
                    <x-upload-limit-hint format="Format JPG/PNG" />
                </div>
            </div>
            <div class="px-5 py-3.5 bg-slate-50 dark:bg-slate-900/50 border-t border-slate-200 dark:border-slate-700 flex justify-end gap-2 text-xs">
                <button type="button" onclick="closeTestReportModal()" class="px-4 py-2 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-300 bg-white dark:bg-slate-800 font-semibold rounded-lg shadow-sm cursor-pointer">
                    Batal
                </button>
                <button type="submit" class="px-4 py-2 bg-sky-600 hover:bg-sky-700 text-white font-semibold rounded-lg shadow-sm cursor-pointer">
                    Simpan Laporan Hasil Uji
                </button>
            </div>
        </form>
    </div>
</div>
@endcan

<script>
    // Dideklarasikan di partial ini (bukan customers/show.blade.php atau
    // fieldwork.blade.php) — partial ini di-include di DUA halaman
    // berbeda, taruh di sini sekali cukup, gak perlu didaftarin ulang di
    // tiap halaman pemanggil.
    function qrPeekModal(statusUrl, issueUrl) {
        return {
            loading: false,
            issuing: false,
            loaded: false,
            status: { has_token: false, customer: {}, print_url: '#' },

            async load() {
                // Fetch ulang tiap modal dibuka (bukan cuma sekali) — token
                // bisa saja baru diterbitkan dari halaman lain/tab lain
                // sejak modal terakhir kebuka, status basi lebih buruk
                // daripada nunggu fetch sebentar.
                this.loading = true;
                try {
                    const res = await fetch(statusUrl, { headers: { 'Accept': 'application/json' } });
                    if (res.ok) {
                        this.status = await res.json();
                        this.loaded = true;
                    }
                } finally {
                    this.loading = false;
                }
            },

            async issue() {
                this.issuing = true;
                try {
                    const res = await fetch(issueUrl, {
                        method: 'POST',
                        headers: {
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                            'Accept': 'application/json',
                        },
                    });
                    // issue() di controller bisa balas JSON (PIN baru
                    // sekaligus terbit) ATAU redirect (token sudah ada) —
                    // modal ringkas ini gak peduli PIN-nya, cukup re-fetch
                    // status buat dapat qr_data_uri terbaru dalam bentuk
                    // yang konsisten, bukan parse dua bentuk respons beda.
                    if (res.ok || res.redirected) {
                        await this.load();
                    }
                } finally {
                    this.issuing = false;
                }
            },
        };
    }
</script>
