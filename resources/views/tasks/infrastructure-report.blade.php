@extends('layouts.app')

@section('title', 'Laporan ' . $task->task_type->value . ' — ' . $task->task_number)

@php
    $isOfficeRequest = $task->task_type === \App\Enums\TaskType::OREQ;
    $infraUi = [
        'taskType' => $isOfficeRequest ? 'oreq' : 'infr',
        'rows' => old('infra_actions', []),
        'summary' => old('kendala_teknis', ''),
        'customerModemChoice' => old('modem_ownership_choice', 'tidak_ganti'),
        'customerRoll' => old('selected_inventory_roll_id', ''),
        'materialAction' => old('infra_material_action', ''),
        'materialSource' => old('infra_material_source_transaction_id', ''),
        'materialQty' => old('infra_material_qty', ''),
        'materialReason' => old('infra_material_reason', ''),
        'materialNode' => old('infra_target_network_node_id', ''),
        'materialNodeLabel' => old('infra_target_network_node_label', ''),
        'materialSourceLabel' => old('infra_material_source_label', ''),
        'materialRoll' => old('infra_material_correct_roll_id', ''),
        'rowUi' => old('infra_ui', []),
        // Dropdown lokasi bertingkat (rancangan hierarki §10.2) + "Cari
        // lokasi" (L2): opsi, port, node anak, dan sumber koreksi diambil
        // dari server per lokasi terpilih (L3) — tidak ada lagi JSON seluruh
        // node/port/riwayat DEPLOY Cabang di halaman. URL dirender server.
        'scope' => $infraScope,
        'locationOptionsUrl' => route('tasks.infrastructure.location-options', $task),
        'locationAssetsUrl' => route('tasks.infrastructure.location-assets', $task),
        'locationSearchUrl' => route('tasks.infrastructure.location-search', $task),
        'materialSourcesUrl' => route('tasks.infrastructure.material-sources', $task),
        'serials' => $eligibleInfraSerials->map(fn ($serial) => [
            'id' => $serial->id, 'label' => $serial->item?->name . ' · SN ' . $serial->serial_number,
            'item_id' => $serial->item_id,
            'item_node_type_id' => $serial->item?->infrastructure_node_type_id,
            'item_node_type_code' => $serial->item?->infrastructureNodeType?->code,
            'location_kind' => $serial->item?->infrastructure_location_kind?->value,
            'category' => $serial->item?->category?->name,
        ])->values()->all(),
        'items' => $eligibleInfraCustody->map(fn ($item) => [
            'id' => $item['item_id'], 'label' => $item['name'] . ' · sisa ' . $item['available'] . ' ' . $item['unit'],
        ])->values()->all(),
        'rolls' => $eligibleInfraRolls->map(fn ($roll) => [
            'id' => $roll->id, 'item_id' => $roll->item_id, 'label' => $roll->item?->name . ' · ' . $roll->roll_code . ' · sisa ' . \App\Helpers\FormatHelper::angka($roll->length_remaining) . ' m',
            'code' => $roll->roll_code, 'remaining' => (float) $roll->length_remaining,
        ])->values()->all(),
        // Ruas kabel (ADHOC-326): kabel Cabang task yang belum dibongkar;
        // kabel yang dijadwalkan FOP jadi pilihan awal tindakan kabel.
        'cables' => $infraCables->map(fn ($cable) => [
            'id' => $cable->id, 'label' => $cable->code . ' · ' . $cable->routeLabel() . ' · ' . $cable->status->label(),
            'name' => $cable->code . ' · ' . $cable->routeLabel(), 'status' => $cable->status->value,
        ])->values()->all(),
        'scopeCableId' => $infraScopeCableId ? (string) $infraScopeCableId : '',
        // Rencana kerja FOP (ADHOC-330) — diterapkan sekali saat laporan
        // pertama dibuka; tidak saat form kembali dari validasi gagal.
        'plan' => $infraPlan,
        'planApplicable' => ! $errors->any() && old('infra_actions') === null && old('infra_material_action') === null,
    ];
@endphp

@section('content')
<div class="mx-auto max-w-[960px] px-3 pb-24 pt-4 sm:px-5 sm:pb-8">
    <a href="{{ route('tasks.show', $task) }}" class="mb-3 inline-flex min-h-11 items-center text-sm text-text-secondary hover:text-primary">← Kembali ke detail task</a>
    <header class="mb-6">
        <p class="mb-1 text-xs font-semibold uppercase tracking-wider text-text-muted">{{ $isOfficeRequest ? 'Pekerjaan internal · O-REQ' : 'Pekerjaan jaringan · INFR-REQ' }}</p>
    </header>

    @if($errors->any() || session('error'))
        <div role="alert" class="mb-5 border-l-4 border-error py-2 pl-4 text-sm text-error">
            <p class="font-semibold">Laporan belum tersimpan.</p>
            @if(session('error'))<p>{{ session('error') }}</p>@endif
            @foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach
        </div>
    @endif

    <form action="{{ route('tasks.maintenance.store', $task) }}" method="POST" enctype="multipart/form-data"
          class="no-confirm" x-data="infrastructureReport(@js($infraUi))" x-ref="form"
          data-location-options-url="{{ route('tasks.infrastructure.location-options', $task) }}"
          data-location-assets-url="{{ route('tasks.infrastructure.location-assets', $task) }}"
          @input="reviewing = false" @change="reviewing = false" @submit.prevent="submit()">
        @csrf
        <div class="rounded-lg border border-border bg-surface">
            {{-- ADHOC-330 perampingan: dulu 4 blok bertumpuk (±250px di HP) —
                 sekarang 2–3 baris padat; isinya sama. --}}
            <section class="border-b border-border px-4 py-4 sm:px-6">
                <p class="text-xs text-text-muted"><span class="font-semibold uppercase tracking-wider">Tugas dari FOP</span> · <span class="font-mono font-semibold text-text-main">{{ $task->task_number }}</span> · {{ $task->pop?->name ?? 'Wilayah belum ditentukan' }}</p>
                <p class="mt-1 text-sm font-medium text-text-main">{{ $task->description ?: $task->title }}</p>
                @if($infraPlan)
                    <p class="mt-1 text-sm text-text-secondary"><span class="text-xs text-text-muted">Rencana pekerjaan:</span> {{ $infraPlan['label'] ?? '—' }}</p>
                @endif
            </section>
            <section class="border-b border-border px-4 py-5 sm:px-6">
                {{-- Ringkasan WAJIB diketik teknisi (keputusan user 2026-11-28).
                     Dulu (ADHOC-330 fase 2) boleh kosong bila ada tindakan lalu
                     disusun otomatis dari baris saat Tinjau — hasilnya cuma
                     salinan baris tindakan, temuan & hasil kerja tidak tercatat. --}}
                <label for="kendala_teknis" class="block text-xs font-semibold uppercase tracking-wider text-text-muted">01 · Ringkasan pekerjaan <span class="text-error">*</span></label>
                <p class="mb-3 mt-1 text-sm text-text-secondary">Apa yang ditemukan, apa yang dikerjakan, dan bagaimana hasilnya?</p>
                <textarea x-ref="summary" id="kendala_teknis" name="kendala_teknis" rows="3" required x-model="summary"
                          class="w-full rounded-lg border border-border bg-surface px-3 py-2.5 text-sm text-text-main focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20"
                          placeholder="Contoh: Ditemukan port ODC longgar. Koneksi diperbaiki dan sinyal kembali normal.">{{ old('kendala_teknis') }}</textarea>
            </section>

            {{-- O-REQ = pekerjaan internal kantor (2026-11-17): tanpa tindakan
                 jaringan & tanpa pekerjaan pelanggan. Field-nya juga ditolak
                 server (TaskMaintenanceController::store()), jadi menampilkan
                 ulang seksi ini saja tidak cukup untuk menghidupkannya. --}}
            @unless($isOfficeRequest)
            <section class="border-b border-border px-4 py-5 sm:px-6">
                <p class="text-xs font-semibold uppercase tracking-wider text-text-muted">02 · Apa yang dikerjakan?</p>
                {{-- Begitu ada baris tindakan, jalurnya sudah jelas — pemilih jalur
                     (±230px di HP) dilipat jadi satu baris (perampingan ADHOC-330). --}}
                <p x-show="!modeChooserVisible()" x-cloak class="mt-1 flex items-center justify-between gap-2 text-sm text-text-secondary">
                    <span>Jalur: <span class="font-medium text-text-main">Tindakan di jaringan</span></span>
                    <button type="button" @click="showModes = true" class="min-h-10 shrink-0 text-xs font-semibold text-primary hover:underline">Ganti jalur</button>
                </p>
                <div x-show="modeChooserVisible()">
                <p class="mt-1 text-sm text-text-secondary">Pilih jalur yang sesuai. Stok hanya berubah bila Anda mencatat pemakaian atau pelepasan barang.</p>
                <div class="mt-4 grid gap-x-5 border-t border-border" :class="showAdvanced || mode === 'correction' ? 'sm:grid-cols-3' : 'sm:grid-cols-2'">
                    <button type="button" @click="setMode('actions')" :aria-pressed="mode === 'actions'"
                            class="border-b border-border py-3 text-left text-sm font-semibold"
                            :class="mode === 'actions' ? 'text-primary' : 'text-text-main hover:text-primary'">
                        Tindakan di jaringan
                        <span class="mt-1 block text-xs font-normal text-text-muted">Periksa, pasang, cabut, ganti, atau sambung port.</span>
                    </button>
                    <button type="button" @click="setMode('correction')" :aria-pressed="mode === 'correction'" x-show="showAdvanced || mode === 'correction'" x-cloak
                            class="border-b border-border py-3 text-left text-sm font-semibold"
                            :class="mode === 'correction' ? 'text-primary' : 'text-text-main hover:text-primary'">
                        Koreksi / cabut material
                        <span class="mt-1 block text-xs font-normal text-text-muted">Perbaiki catatan qty/roll atau cabut fisiknya.</span>
                    </button>
                    <button type="button" @click="setMode('none')" :aria-pressed="mode === 'none'"
                            class="border-b border-border py-3 text-left text-sm font-semibold"
                            :class="mode === 'none' ? 'text-primary' : 'text-text-main hover:text-primary'">
                        Tanpa tindakan jaringan
                        <span class="mt-1 block text-xs font-normal text-text-muted">{{ $isOfficeRequest ? 'Untuk pekerjaan kantor tanpa lokasi jaringan.' : 'Jika pekerjaan tidak mengubah titik jaringan.' }}</span>
                    </button>
                </div>
                {{-- Koreksi material & "Titik jaringan lama" jarang dipakai (ADHOC-330 fase 2). --}}
                <button type="button" @click="showAdvanced = !showAdvanced" :aria-expanded="showAdvanced"
                        class="mt-2 min-h-10 text-xs font-medium text-primary hover:underline"
                        x-text="showAdvanced ? 'Sembunyikan opsi lanjutan' : 'Opsi lanjutan: koreksi material, titik jaringan lama'"></button>
                </div>
                <p x-show="mode === 'none'" x-cloak class="mt-4 text-sm text-text-secondary">Tidak ada perubahan pada aset, slot, atau port jaringan. Bila bagian pelanggan di bawah diisi, pemakaian barang pelanggan tetap dicatat.</p>

                <fieldset x-show="mode === 'actions'" :disabled="mode !== 'actions'" x-cloak class="mt-5 min-w-0">
                    <p x-show="planNotice" x-cloak role="status" class="mb-4 rounded-lg border border-primary-border bg-primary-soft px-3 py-2 text-sm text-text-main" x-text="planNotice"></p>
                    {{-- L1: lokasi diisi sekali di sini; scope getter `row` → `work`
                         supaya partial pemilih lokasi yang sama bisa dipakai. --}}
                    {{-- ADHOC-330 fase 2: titik yang sudah ditentukan FOP cukup satu
                         baris (dulu cascade 6 dropdown ±700px tampil walau terkunci).
                         Input lokasi tetap dikirim per baris tindakan, bukan dari sini. --}}
                    <div x-show="!workEditing" x-cloak class="mb-4 flex items-start justify-between gap-3 border border-border px-3 py-3 sm:px-4">
                        <p class="min-w-0 text-sm"><span class="block text-xs text-text-muted">Lokasi kerja (dari FOP)</span><span class="font-medium text-text-main" x-text="locationLabel(work)"></span></p>
                        <button type="button" @click="workEditing = true" class="min-h-10 shrink-0 text-xs font-semibold text-primary hover:underline">Ubah</button>
                    </div>
                    <div x-show="workEditing" x-data="{ get row() { return work } }">
                        @include('tasks.partials.infra-location-picker', ['isWork' => true])
                    </div>
                    {{-- Belum ada baris: daftar lengkap berdeskripsi. Sudah ada baris:
                         tombol ringkas 2 kolom tanpa deskripsi (±300px → ±110px). --}}
                    <p class="text-sm font-semibold text-text-main" x-text="rows.length ? 'Tambah tindakan' : 'Pilih tindakan'"></p>
                    <p x-show="!rows.length" class="mt-1 text-xs text-text-muted">Satu tindakan = satu lokasi dan satu hasil. Tambah lagi bila pekerjaan mencakup beberapa langkah.</p>
                    <div class="mt-3 grid gap-x-6" :class="rows.length ? 'grid-cols-2 gap-x-3' : 'sm:grid-cols-2'">
                        <template x-for="type in primaryActionTypes()" :key="type">
                            <button type="button" @click="addAction(type)" class="flex items-start gap-3 border-b border-border text-left hover:text-primary"
                                    :class="rows.length ? 'min-h-11 items-center gap-2 py-2' : 'min-h-14 py-2.5'">
                                <span class="font-mono text-base text-primary">+</span>
                                <span><span class="block text-sm font-semibold text-text-main" x-text="actionNames[type]"></span><span x-show="!rows.length" class="mt-0.5 block text-xs text-text-muted" x-text="actionHints[type]"></span></span>
                            </button>
                        </template>
                    </div>
                    <div x-show="otherActionTypes().length" class="mt-1">
                        <button type="button" @click="showAllActions = !showAllActions" :aria-expanded="showAllActions"
                                class="min-h-10 text-sm font-medium text-primary hover:underline"
                                x-text="showAllActions ? 'Sembunyikan tindakan lain' : 'Tindakan lain (' + otherActionTypes().length + ')'"></button>
                        <div x-show="showAllActions" x-cloak class="grid gap-x-6 sm:grid-cols-2">
                            <template x-for="type in otherActionTypes()" :key="type">
                                <button type="button" @click="addAction(type)" class="flex min-h-14 items-start gap-3 border-b border-border py-2.5 text-left hover:text-primary">
                                    <span class="font-mono text-base text-primary">+</span>
                                    <span><span class="block text-sm font-semibold text-text-main" x-text="actionNames[type]"></span><span class="mt-0.5 block text-xs text-text-muted" x-text="actionHints[type]"></span></span>
                                </button>
                            </template>
                        </div>
                    </div>
                    <p x-show="rows.length === 0" class="mt-4 text-xs text-text-muted">Belum ada tindakan. Pilih satu di atas untuk mulai mengisi.</p>
                    <div x-ref="actionList" class="mt-5 divide-y divide-border border-t border-border">
                        <template x-for="(row, index) in rows" :key="row.action_key">
                            {{-- Akordeon (ADHOC-330 fase 2): satu baris terbuka, sisanya satu
                                 ringkasan + tanda ✓/⚠. Isi baris tertutup memakai x-show (bukan
                                 x-if) supaya input-nya TETAP terkirim. --}}
                            <div class="py-3">
                                <input type="hidden" :name="'infra_actions['+index+'][action_key]'" :value="row.action_key">
                                <input type="hidden" :name="'infra_actions['+index+'][action_type]'" :value="row.action_type">
                                <div class="flex items-start justify-between gap-3">
                                    <button type="button" @click="toggleRow(row)" :aria-expanded="isOpen(row)" class="min-h-11 min-w-0 flex-1 text-left">
                                        <span class="block text-xs font-semibold uppercase tracking-wider text-text-muted" x-text="'Tindakan ' + (index + 1)"></span>
                                        <span class="mt-0.5 flex items-center gap-2">
                                            <span class="text-base font-semibold text-text-main" x-text="actionNames[row.action_type]"></span>
                                            <span class="text-xs font-semibold text-primary" x-text="isOpen(row) ? '▴ Tutup' : '▾ Ubah'"></span>
                                        </span>
                                        <span x-show="!isOpen(row)" class="mt-0.5 block truncate text-xs text-text-secondary" x-text="rowSummary(row)"></span>
                                        <span class="mt-0.5 block text-xs font-medium" :class="rowError(row) ? 'text-warning' : 'text-success'" x-text="rowError(row) ? '⚠ Belum lengkap: ' + rowError(row) : '✓ Lengkap'"></span>
                                    </button>
                                    <button type="button" @click="removeAction(index)" class="min-h-10 shrink-0 text-xs font-semibold text-error hover:underline">Hapus</button>
                                </div>
                                <div x-show="isOpen(row)" class="mt-3">
                                <p class="mb-1 text-xs text-text-muted" x-text="actionHints[row.action_type]"></p>
                                {{-- Tindakan kabel tidak memakai dropdown lokasi: lokasinya
                                     ujung A kabel dari Master Kabel (ADHOC-326). --}}
                                <template x-if="!isCableAction(row)">
                                    <div>@include('tasks.partials.infra-location-picker')</div>
                                </template>
                                <div class="grid gap-4 sm:grid-cols-2">
                                    <template x-if="isCableAction(row)">
                                        <label class="block text-sm font-medium text-text-secondary sm:col-span-2">Kabel yang dikerjakan <span class="text-error">*</span>
                                            <div class="mt-1.5">
                                                <x-combobox
                                                    name-expr="`infra_actions[${index}][infrastructure_cable_id]`"
                                                    options-expr="() => cables.map((cable) => ({ value: String(cable.id), label: cable.label }))"
                                                    value-expr="() => row.infrastructure_cable_id"
                                                    on-select-expr="row.infrastructure_cable_id = value"
                                                    placeholder="Ketik atau pilih kabel (dari ujung A ke ujung B)"
                                                />
                                            </div>
                                            <span x-show="!cables.length" class="mt-1 block text-xs font-normal text-text-muted">Belum ada kabel di Cabang ini. Minta FOP menambahkannya di Master Kabel.</span>
                                        </label>
                                    </template>
                                    {{-- Banyak roll per tarikan kabel (ADHOC-332 K5): tiap roll tetap satu
                                         transaksi sendiri, jadi jejak per roll di kabel tidak hilang. --}}
                                    <template x-if="row.action_type === 'cable_install' || row.action_type === 'cable_repair'">
                                        <div class="min-w-0 sm:col-span-2">
                                            <p class="text-sm font-medium text-text-secondary">Roll kabel &amp; meter terpakai <span x-show="row.action_type === 'cable_install'" class="text-error">*</span><span x-show="row.action_type === 'cable_repair'" class="text-xs font-normal text-text-muted">(opsional — isi bila menambah kabel)</span></p>
                                            <template x-for="(entry, rollIndex) in row.rolls" :key="rollIndex">
                                                <div class="mt-1.5 flex w-full min-w-0 items-start gap-2">
                                                    <select x-model="entry.roll_id" :name="`infra_actions[${index}][rolls][${rollIndex}][roll_id]`" :aria-label="`Roll ke-${rollIndex + 1}`"
                                                            class="min-w-0 flex-1 rounded-lg border border-border bg-surface px-3 py-2.5 text-sm text-text-main">
                                                        <option value="">Pilih roll dari tim</option>
                                                        <template x-for="roll in rolls" :key="roll.id"><option :value="roll.id" :selected="String(roll.id) === entry.roll_id" x-text="roll.label"></option></template>
                                                    </select>
                                                    {{-- Maks = sisa roll terpilih dikurangi pemakaian roll itu di entri lain (rollMaxMeters). --}}
                                                    <div class="w-24 shrink-0">
                                                        <input type="number" min="0.01" step="0.01" :max="rollMaxMeters(entry)" x-model="entry.meters" :name="`infra_actions[${index}][rolls][${rollIndex}][meters]`" placeholder="Meter" :aria-label="`Meter roll ke-${rollIndex + 1}`"
                                                               class="w-full rounded-lg border border-border bg-surface px-3 py-2.5 text-sm text-text-main">
                                                        <span x-show="rollMaxMeters(entry) !== ''" class="mt-0.5 block text-[11px] text-text-muted" x-text="`maks ${rollMaxMeters(entry)} m`"></span>
                                                    </div>
                                                    <button type="button" x-show="row.rolls.length > 1" @click="removeRoll(row, rollIndex)" aria-label="Hapus roll ini"
                                                            class="min-h-11 shrink-0 cursor-pointer rounded-lg px-2 text-text-muted hover:text-error">✕</button>
                                                </div>
                                            </template>
                                            <div class="mt-2 flex items-center justify-between gap-3 text-xs">
                                                <button type="button" @click="addRoll(row)" class="min-h-11 cursor-pointer font-semibold text-primary hover:underline">+ Tambah roll</button>
                                                <span x-show="rollEntries(row).length > 1" class="font-semibold text-text-main" x-text="`Total ${rollMeters(row)} m`"></span>
                                            </div>
                                            <span class="block text-xs font-normal text-text-muted">Kabel habis di tengah tarikan? Tambah roll berikutnya — tiap roll tercatat sendiri sebagai milik kabel terpilih.</span>
                                        </div>
                                    </template>
                                    <template x-if="isCableAction(row)">
                                        <div class="grid gap-4 sm:col-span-2 sm:grid-cols-2">
                                            <div class="sm:col-span-2">
                                                <button type="button" @click="useMyPosition(row)" :disabled="!!row.gps_loading"
                                                        class="inline-flex min-h-11 cursor-pointer items-center gap-2 rounded-lg border border-primary-border bg-primary-soft px-4 py-2 text-sm font-semibold text-primary hover:bg-primary hover:text-white disabled:cursor-wait disabled:opacity-60">
                                                    <svg aria-hidden="true" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 21s-7-6.2-7-11a7 7 0 1 1 14 0c0 4.8-7 11-7 11z"/><circle cx="12" cy="10" r="2.5"/></svg>
                                                    <span x-text="row.gps_loading ? 'Membaca GPS…' : 'Pakai lokasi saya (GPS)'"></span>
                                                </button>
                                                <p x-show="row.gps_error" x-cloak role="alert" class="mt-1.5 text-xs font-medium text-error" x-text="row.gps_error"></p>
                                            </div>
                                            <label class="block text-sm font-medium text-text-secondary">Latitude titik kerja <span class="text-xs font-normal text-text-muted">(opsional)</span>
                                                <input type="number" step="0.0000001" min="-90" max="90" x-model="row.work_latitude" :name="'infra_actions['+index+'][work_latitude]'" class="mt-1.5 w-full rounded-lg border border-border bg-surface px-3 py-2.5 text-sm text-text-main">
                                            </label>
                                            <label class="block text-sm font-medium text-text-secondary">Longitude titik kerja <span class="text-xs font-normal text-text-muted">(opsional)</span>
                                                <input type="number" step="0.0000001" min="-180" max="180" x-model="row.work_longitude" :name="'infra_actions['+index+'][work_longitude]'" class="mt-1.5 w-full rounded-lg border border-border bg-surface px-3 py-2.5 text-sm text-text-main">
                                            </label>
                                        </div>
                                    </template>
                                    <template x-if="row.action_type === 'install'">
                                        <label class="block text-sm font-medium text-text-secondary">Jenis barang <span class="text-error">*</span>
                                            <select x-model="row.material_kind" :disabled="isCard(row)" class="mt-1.5 w-full rounded-lg border border-border bg-surface px-3 py-2.5 text-sm text-text-main">
                                                <option value="serial">Perangkat bernomor seri (SN)</option>
                                                <option value="quantity">Barang satuan (qty)</option>
                                            </select>
                                            <span class="mt-1 block text-xs font-normal text-text-muted">Kabel dari roll dicatat lewat tindakan «Pasang kabel».</span>
                                            <span x-show="isCard(row)" class="mt-1 block text-xs font-normal text-text-muted">Kartu OLT harus memakai SN.</span>
                                        </label>
                                    </template>
                                    <template x-if="(row.action_type === 'install' && row.material_kind === 'serial') || row.action_type === 'replace'">
                                        <div class="grid gap-3 sm:grid-cols-2">
                                            {{-- Kategori cuma penyempit tampilan (tanpa name) — server memvalidasi serial_id. --}}
                                            <label class="block text-sm font-medium text-text-secondary">Kategori barang <span class="text-error">*</span>
                                                <select @change="serialCategoryChanged(row, $event.target.value)" :disabled="serialCategoriesFor(row).length === 0"
                                                        class="mt-1.5 w-full rounded-lg border border-border bg-surface px-3 py-2.5 text-sm text-text-main disabled:opacity-60">
                                                    <option value="" :selected="serialCategoryOf(row) === ''">Pilih kategori</option>
                                                    <template x-for="category in serialCategoriesFor(row)" :key="category">
                                                        <option :value="category" :selected="category === serialCategoryOf(row)" x-text="category"></option>
                                                    </template>
                                                </select>
                                                <span x-show="serialCategoriesFor(row).length === 0" class="mt-1 block text-xs font-normal text-text-muted">Tidak ada SN yang dibawa tim yang cocok dengan lokasi ini.</span>
                                            </label>
                                            <label class="block text-sm font-medium text-text-secondary">Barang (SN) yang dipasang <span class="text-error">*</span>
                                                <select x-model="row.serial_id" :name="'infra_actions['+index+'][serial_id]'" :disabled="serialCategoryOf(row) === ''"
                                                        class="mt-1.5 w-full rounded-lg border border-border bg-surface px-3 py-2.5 text-sm text-text-main disabled:opacity-60">
                                                    <option value="" x-text="serialCategoryOf(row) === '' ? 'Pilih kategori dulu' : 'Pilih barang'"></option>
                                                    <template x-for="serial in serialsInCategory(row)" :key="serial.id"><option :value="serial.id" x-text="serial.label" :selected="String(serial.id) === String(row.serial_id)"></option></template>
                                                </select>
                                            </label>
                                        </div>
                                    </template>
                                    <template x-if="row.action_type === 'retrieve' || row.action_type === 'replace'">
                                        <label class="block text-sm font-medium text-text-secondary">SN lama yang dilepas <span class="text-error">*</span>
                                            <select x-model="row.old_serial_id" :name="'infra_actions['+index+'][old_serial_id]'"
                                                    class="mt-1.5 w-full rounded-lg border border-border bg-surface px-3 py-2.5 text-sm text-text-main">
                                                <option value="">Pilih SN yang terpasang di lokasi ini</option>
                                                <template x-for="serial in serialsAt(row)" :key="serial.id"><option :value="serial.id" x-text="serial.label"></option></template>
                                            </select>
                                            <span x-show="row.location_mode === 'legacy' ? !row.network_node_id : !deepestLocation(row)" class="mt-1 block text-xs font-normal text-text-muted">Pilih lokasi dulu — hanya SN yang terpasang tepat di lokasi itu yang muncul.</span>
                                        </label>
                                    </template>
                                    <template x-if="row.action_type === 'install' && row.material_kind === 'quantity'">
                                        {{-- Barang + jumlah sebaris (perampingan ADHOC-330). --}}
                                        <div class="grid grid-cols-[minmax(0,1fr)_6rem] gap-3">
                                            <label class="block text-sm font-medium text-text-secondary">Barang yang dipasang <span class="text-error">*</span>
                                                <select x-model="row.item_id" :name="'infra_actions['+index+'][item_id]'"
                                                        class="mt-1.5 w-full rounded-lg border border-border bg-surface px-3 py-2.5 text-sm text-text-main">
                                                    <option value="">Pilih barang satuan dari tim</option>
                                                    <template x-for="item in items" :key="item.id"><option :value="item.id" x-text="item.label"></option></template>
                                                </select>
                                            </label>
                                            <label class="block text-sm font-medium text-text-secondary">Jumlah <span class="text-error">*</span>
                                                <input type="number" min="0.01" step="0.01" x-model="row.qty" :name="'infra_actions['+index+'][qty]'" placeholder="2"
                                                       class="mt-1.5 w-full rounded-lg border border-border bg-surface px-3 py-2.5 text-sm text-text-main">
                                            </label>
                                        </div>
                                    </template>
                                    <template x-if="['inspect', 'port_connect', 'port_release'].includes(row.action_type)">
                                        <label class="block text-sm font-medium text-text-secondary">Port pada lokasi ini <span x-show="row.action_type !== 'inspect'" class="text-error">*</span>
                                            <select x-model="row.port_id" :name="'infra_actions['+index+'][port_id]'"
                                                    class="mt-1.5 w-full rounded-lg border border-border bg-surface px-3 py-2.5 text-sm text-text-main">
                                                <option value="">Pilih port</option>
                                                <template x-for="port in portsAt(row, row.action_type)" :key="port.id"><option :value="port.id" x-text="'Port ' + port.label"></option></template>
                                            </select>
                                            <span x-show="!portNodeId(row) && !portConnectHint(row)" class="mt-1 block text-xs font-normal text-text-muted">Pilih lokasi node (mis. ODP) dulu agar portnya terlihat.</span>
                                        </label>
                                    </template>
                                    <template x-if="row.action_type === 'port_connect'">
                                        <label class="block text-sm font-medium text-text-secondary">Node tujuan <span class="text-error">*</span>
                                            <select x-model="row.target_node_id" @change="row.target_port_id = ''" :name="'infra_actions['+index+'][target_node_id]'"
                                                    class="mt-1.5 w-full rounded-lg border border-border bg-surface px-3 py-2.5 text-sm text-text-main">
                                                <option value="">Pilih node anak yang dihubungkan</option>
                                                <template x-for="node in targetNodes(row)" :key="node.id"><option :value="node.id" x-text="targetNodeLabel(node)"></option></template>
                                            </select>
                                        </label>
                                    </template>
                                    <template x-if="row.action_type === 'port_connect'">
                                        <label class="block text-sm font-medium text-text-secondary">Port pada node tujuan <span class="text-error">*</span>
                                            <select x-model="row.target_port_id" :name="'infra_actions['+index+'][target_port_id]'"
                                                    class="mt-1.5 w-full rounded-lg border border-border bg-surface px-3 py-2.5 text-sm text-text-main">
                                                <option value="">Pilih port tujuan yang kosong</option>
                                                <template x-for="port in targetPorts(row)" :key="port.id"><option :value="port.id" x-text="'Port ' + port.label"></option></template>
                                            </select>
                                        </label>
                                    </template>
                                    {{-- Alasan dropdown sambung kosong — lihat portConnectHint() di task-infrastructure-report.js. --}}
                                    <template x-if="row.action_type === 'port_connect'">
                                        <p x-show="portConnectHint(row)" x-text="portConnectHint(row)" role="status"
                                           class="sm:col-span-2 rounded-lg border border-sky-200 bg-sky-50 px-3 py-2 text-xs text-sky-800 dark:border-sky-900/60 dark:bg-sky-950/30 dark:text-sky-300"></p>
                                    </template>
                                    {{-- ODP bertingkat (ADHOC-325): beri tahu sebelum simpan bahwa induk ODP tujuan ikut pindah. --}}
                                    <template x-if="row.action_type === 'port_connect'">
                                        <p x-show="targetMoveNotice(row)" x-text="targetMoveNotice(row)" role="status"
                                           class="sm:col-span-2 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-900 dark:border-amber-900/60 dark:bg-amber-950/30 dark:text-amber-200"></p>
                                    </template>
                                    {{-- Dulu textarea "Hasil tindakan" selalu tampil di tiap baris,
                                         dobel dengan ringkasan wajib. Sekarang di balik "+ Catatan". --}}
                                    <div class="sm:col-span-2">
                                        <button type="button" x-show="!row.note_open" @click="row.note_open = true" class="min-h-10 text-xs font-medium text-primary hover:underline">+ Catatan untuk tindakan ini</button>
                                        <label x-show="row.note_open" x-cloak class="block text-sm font-medium text-text-secondary">Catatan <span class="text-xs font-normal text-text-muted">(opsional)</span>
                                            <textarea x-model="row.result_note" :name="'infra_actions['+index+'][result_note]'" rows="2" placeholder="Contoh: SN terpasang dan lampu indikator normal."
                                                      class="mt-1.5 w-full rounded-lg border border-border bg-surface px-3 py-2.5 text-sm text-text-main"></textarea>
                                        </label>
                                    </div>
                                </div>
                                </div>
                            </div>
                        </template>
                    </div>
                </fieldset>

                <fieldset x-show="mode === 'correction'" :disabled="mode !== 'correction'" x-cloak class="mt-5 min-w-0">
                    <p class="text-sm font-semibold text-text-main">Perbaiki pencatatan material</p>
                    <p class="mt-1 text-xs text-text-muted">Gunakan transaksi pemasangan sebelumnya sebagai acuan. Koreksi tidak mengurangi stok tim untuk kedua kalinya.</p>
                    <div class="mt-4 grid gap-4 sm:grid-cols-2">
                        <label class="block text-sm font-medium text-text-secondary">Apa yang dilakukan? <span class="text-error">*</span>
                            <select name="infra_material_action" x-model="correction.action" class="mt-1.5 w-full rounded-lg border border-border bg-surface px-3 py-2.5 text-sm text-text-main">
                                <option value="">Pilih tindakan</option>
                                <option value="correct">Koreksi jumlah / lokasi</option>
                                <option value="retrieve">Cabut material dari jaringan</option>
                            </select>
                        </label>
                        <div class="block text-sm font-medium text-text-secondary">Transaksi pemasangan asal <span class="text-error">*</span>
                            <input type="search" x-model="sourceSearch" @input.debounce.300ms="searchSources()" autocomplete="off"
                                   placeholder="Cari nomor referensi, barang, atau kode node"
                                   class="mt-1.5 w-full rounded-lg border border-border bg-surface px-3 py-2 text-sm text-text-main">
                            <select name="infra_material_source_transaction_id" x-model="correction.source" class="mt-2 w-full rounded-lg border border-border bg-surface px-3 py-2.5 text-sm text-text-main">
                                <option value="">Pilih barang yang pernah dipasang (20 terbaru)</option>
                                <template x-for="source in sources" :key="source.id"><option :value="String(source.id)" x-text="source.label" :selected="String(source.id) === correction.source"></option></template>
                            </select>
                            <input type="hidden" name="infra_material_source_label" :value="optionName(sources, correction.source)">
                        </div>
                        <label class="block text-sm font-medium text-text-secondary"><span x-text="correction.action === 'retrieve' ? 'Jumlah yang dicabut' : 'Jumlah yang benar'"></span> <span class="text-error">*</span>
                            <input type="number" min="0" step="0.01" name="infra_material_qty" x-model="correction.qty" placeholder="Contoh: 2" class="mt-1.5 w-full rounded-lg border border-border bg-surface px-3 py-2.5 text-sm text-text-main">
                        </label>
                        <template x-if="correction.action === 'correct'">
                            <div class="relative block text-sm font-medium text-text-secondary">Lokasi pencatatan yang benar <span class="text-error">*</span>
                                <input type="search" x-model="correctionNodeSearch.search.q" @input.debounce.300ms="searchLocation(correctionNodeSearch)"
                                       autocomplete="off" placeholder="Cari kode atau nama titik"
                                       class="mt-1.5 w-full rounded-lg border border-border bg-surface px-3 py-2 text-sm text-text-main">
                                <div x-show="correctionNodeSearch.search.open && correctionNodeSearch.search.q.trim().length >= 2" x-cloak @click.outside="correctionNodeSearch.search.open = false"
                                     class="absolute z-20 mt-1 max-h-72 w-full overflow-y-auto rounded-lg border border-border bg-surface shadow-lg">
                                    <p x-show="correctionNodeSearch.search.searched && correctionNodeSearch.search.results.length === 0" class="px-3 py-2 text-xs text-text-muted">Tidak ada titik cocok di scope task.</p>
                                    <template x-for="option in correctionNodeSearch.search.results" :key="option.id">
                                        <button type="button" @click="applyCorrectionNode(option)" class="block w-full border-b border-border px-3 py-2 text-left text-sm text-text-main last:border-b-0 hover:bg-surface-muted" x-text="option.label"></button>
                                    </template>
                                </div>
                                <span class="mt-1 block text-xs font-normal text-text-main" x-text="correction.node_label || 'Belum dipilih'"></span>
                                <input type="hidden" name="infra_target_network_node_id" :value="correction.node">
                                <input type="hidden" name="infra_target_network_node_label" :value="correction.node_label">
                            </div>
                        </template>
                        <template x-if="correction.action === 'correct'">
                            <label class="block text-sm font-medium text-text-secondary">Roll pengganti <span class="text-xs font-normal text-text-muted">(jika berubah)</span>
                                <select name="infra_material_correct_roll_id" x-model="correction.roll" class="mt-1.5 w-full rounded-lg border border-border bg-surface px-3 py-2.5 text-sm text-text-main">
                                    <option value="">Tetap memakai roll semula</option>
                                    <template x-for="roll in rolls" :key="roll.id"><option :value="roll.id" x-text="roll.label"></option></template>
                                </select>
                            </label>
                        </template>
                        <label class="block text-sm font-medium text-text-secondary sm:col-span-2">Alasan koreksi / pencabutan <span class="text-error">*</span>
                            <textarea name="infra_material_reason" x-model="correction.reason" rows="2" placeholder="Jelaskan keadaan fisik dan catatan yang perlu diperbaiki."
                                      class="mt-1.5 w-full rounded-lg border border-border bg-surface px-3 py-2.5 text-sm text-text-main"></textarea>
                        </label>
                    </div>
                </fieldset>
            </section>

            @include('tasks.partials.customer-report-extra')
            @endunless

            <section class="border-b border-border px-4 py-5 sm:px-6">
                <p class="text-xs font-semibold uppercase tracking-wider text-text-muted">{{ $isOfficeRequest ? '02' : '03' }} · Bukti & alat kerja</p>
                <p class="mt-1 text-sm text-text-secondary">Tambahkan foto dan alat yang digunakan bila ada. Data ini membantu FOP meninjau hasil kerja.</p>
                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                    <label class="block text-sm font-medium text-text-secondary">Foto lokasi / hasil <span class="text-xs font-normal text-text-muted">(opsional)</span>
                        <input type="file" name="opm_photo" accept="image/*" class="mt-1.5 block w-full rounded-lg border border-border bg-surface px-3 py-2.5 text-sm text-text-main">
                        <x-upload-limit-hint class="font-normal" />
                    </label>
                </div>
                {{-- ADHOC-330 fase 2: foto pengukuran jarang dipakai di pekerjaan
                     jaringan — disimpan di balik "Foto tambahan", bukan dihapus. --}}
                <details class="mt-4" @if($errors->has('speedtest_photo')) open @endif>
                    <summary class="cursor-pointer text-sm font-semibold text-primary">Foto tambahan: pengukuran (opsional)</summary>
                    <label class="mt-3 block text-sm font-medium text-text-secondary sm:max-w-md">Foto pengukuran
                        <input type="file" name="speedtest_photo" accept="image/*" class="mt-1.5 block w-full rounded-lg border border-border bg-surface px-3 py-2.5 text-sm text-text-main">
                        <x-upload-limit-hint class="font-normal" />
                    </label>
                </details>
                @if($workTools->isNotEmpty())
                    <details class="mt-5 border-t border-border pt-4">
                        <summary class="cursor-pointer text-sm font-semibold text-primary">Catat alat kerja yang dipakai (opsional)</summary>
                        <div class="mt-4">
                            <x-work-tool-checklist name="work_tools" :tools="$workTools" :rows="$workToolRows" />
                        </div>
                    </details>
                @endif
            </section>
            <section x-show="reviewing" x-ref="review" x-cloak class="border-b border-border px-4 py-5 sm:px-6">
                <p class="text-xs font-semibold uppercase tracking-wider text-text-muted">{{ $isOfficeRequest ? '03' : '04' }} · Tinjau laporan</p>
                <h2 class="mt-1 text-lg font-semibold text-text-main">Pastikan catatan sesuai pekerjaan fisik</h2>
                <p class="mt-3 text-sm text-text-main" x-text="summary"></p>
                <div x-show="mode === 'actions'" class="mt-4 divide-y divide-border border-t border-border">
                    <template x-for="(row, index) in rows" :key="row.action_key">
                        <div class="py-3 text-sm">
                            <p class="font-semibold text-text-main" x-text="(index + 1) + '. ' + actionNames[row.action_type]"></p>
                            <p class="mt-1 text-text-secondary"><span x-text="locationLabel(row)"></span> · <span x-text="assetSummary(row)"></span></p>
                            <p class="mt-1 text-text-muted" x-text="row.result_note"></p>
                            <p class="mt-1 text-xs font-medium text-primary" x-text="stockEffects[row.action_type]"></p>
                        </div>
                    </template>
                </div>
                <p x-show="mode === 'correction'" class="mt-3 text-sm text-text-secondary">
                    <span x-text="correction.action === 'retrieve' ? 'Pencabutan material' : 'Koreksi material'"></span>
                    · <span x-text="optionName(sources, correction.source)"></span>
                    · <span x-text="correction.qty"></span>
                    <span x-show="correction.action === 'correct'">· <span x-text="correction.node_label"></span></span>
                </p>
                <p x-show="mode === 'correction'" class="mt-1 text-xs text-text-muted" x-text="correction.reason"></p>
                @if($isOfficeRequest)
                    <p class="mt-4 text-xs text-text-muted">Setelah dikirim, laporan ini menyelesaikan task. Stok gudang tidak berubah, kecuali alat kerja yang dicatat.</p>
                @else
                    <p x-show="mode === 'none'" class="mt-3 text-sm text-text-secondary">Tanpa perubahan aset jaringan, node, slot, atau port. Material pelanggan tetap dicatat bila diisi.</p>
                    <p class="mt-4 text-xs text-text-muted">Setelah dikirim, laporan ini menyelesaikan task dan menjadi catatan Inventaris serta Gudang sesuai tindakan di atas.</p>
                @endif
            </section>

            <div role="alert" x-show="formError" x-ref="formError" x-cloak class="border-b border-error px-4 py-3 text-sm font-medium text-error" x-text="formError"></div>
            <div class="flex flex-wrap items-center justify-between gap-3 px-4 py-4 sm:px-6">
                <a href="{{ route('tasks.show', $task) }}" class="inline-flex min-h-11 items-center text-sm font-medium text-text-secondary hover:text-primary">Batal, kembali ke task</a>
                <div class="flex flex-wrap gap-2">
                    <button type="button" x-show="reviewing" @click="reviewing = false" x-cloak class="inline-flex min-h-11 items-center rounded-lg border border-border px-4 py-2 text-sm font-semibold text-text-main hover:bg-surface-muted">Ubah laporan</button>
                    <button type="button" x-show="!reviewing" @click="review()" class="inline-flex min-h-11 items-center rounded-lg bg-primary px-5 py-2 text-sm font-semibold text-white hover:bg-primary-hover">Tinjau laporan</button>
                    <button type="submit" x-show="reviewing" :disabled="submitting" x-cloak class="inline-flex min-h-11 items-center rounded-lg bg-primary px-5 py-2 text-sm font-semibold text-white hover:bg-primary-hover disabled:opacity-50">
                        <span x-text="submitting ? 'Mengirim laporan…' : 'Kirim laporan & selesaikan task'"></span>
                    </button>
                </div>
            </div>
        </div>
        <input type="hidden" name="infra_material_action_key" value="{{ old('infra_material_action_key', $infraMaterialActionKey) }}">
    </form>
</div>
@endsection
