{{--
    Isian Master Kabel bersama (create/edit). `$cable` null = tambah.
    Ujung A/B memakai "Cari Titik" (server-side, maks 20 hasil) — bukan
    dropdown seluruh node. Selama kabel bukan `rencana`, ujung ditampilkan
    terkunci (ganti ujung = bongkar + kabel baru, ADHOC-326 §3.4).
--}}
@php
    $field = 'w-full px-3 py-2 border border-slate-300 dark:border-slate-600 rounded-md text-sm text-slate-800 dark:text-slate-200 bg-white dark:bg-slate-800 focus:outline-none focus:ring-1 focus:ring-sky-500 focus:border-sky-500';
    $label = 'block text-xs font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wide mb-1.5';
    $endsEditable = $cable === null || $cable->status->endsEditable();
@endphp

<div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
    <div>
        <label for="code" class="{{ $label }}">Kode kabel <span class="text-rose-500">*</span></label>
        <input type="text" name="code" id="code" required maxlength="60" value="{{ old('code', $cable?->code) }}"
               placeholder="Contoh: DC-8C-I1-1-I1-2" class="{{ $field }} font-mono">
        <p class="text-[11px] text-slate-400 mt-1">Ketik sesuai label fisik di lapangan. Unik per Cabang. Bukan kode barang gudang.</p>
        @error('code') <p class="text-[11px] text-rose-500 mt-1 font-semibold">{{ $message }}</p> @enderror
    </div>

    <div>
        <label for="pop_id" class="{{ $label }}">Cabang <span class="text-rose-500">*</span></label>
        @if($cable === null)
            <select name="pop_id" id="pop_id" required class="{{ $field }}">
                <option value="">Pilih Cabang</option>
                @foreach($cabangs as $cabang)
                    <option value="{{ $cabang->id }}" @selected((string) old('pop_id') === (string) $cabang->id)>{{ $cabang->name }}</option>
                @endforeach
            </select>
            @error('pop_id') <p class="text-[11px] text-rose-500 mt-1 font-semibold">{{ $message }}</p> @enderror
        @else
            <p class="px-3 py-2 text-sm text-slate-700 dark:text-slate-300">{{ $cable->pop?->name }}</p>
        @endif
    </div>
</div>

<div class="rounded-lg border border-sky-100 dark:border-sky-900/40 bg-sky-50/60 dark:bg-sky-900/10 p-4 space-y-3">
    <p class="text-xs text-slate-600 dark:text-slate-300">
        <b>Arah kabel:</b> ujung A = pemasok (sisi sumber sinyal), ujung B = penerima. Saat laporan Pasang kabel,
        B dijadikan anak A di Master Node bila jenis node mengizinkan.
    </p>
    @if($endsEditable)
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <label class="{{ $label }}">Ujung A (pemasok) <span class="text-rose-500">*</span></label>
                <x-node-search-picker name="end_a_node_id" :search-url="route('network.nodes.search')"
                    :value="old('end_a_node_id', $cable?->end_a_node_id)"
                    :label="old('end_a_node_id_label', $cable?->endA ? $cable->endA->code.' — '.$cable->endA->name : null)"
                    placeholder="Cari kode/nama node, mis. ODP I1-1" />
                @error('end_a_node_id') <p class="text-[11px] text-rose-500 mt-1 font-semibold">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="{{ $label }}">Ujung B (penerima) <span class="text-rose-500">*</span></label>
                <x-node-search-picker name="end_b_node_id" :search-url="route('network.nodes.search')"
                    :value="old('end_b_node_id', $cable?->end_b_node_id)"
                    :label="old('end_b_node_id_label', $cable?->endB ? $cable->endB->code.' — '.$cable->endB->name : null)"
                    placeholder="Cari kode/nama node, mis. ODP I1-2" />
                @error('end_b_node_id') <p class="text-[11px] text-rose-500 mt-1 font-semibold">{{ $message }}</p> @enderror
            </div>
        </div>
    @else
        <p class="text-sm font-semibold text-slate-800 dark:text-slate-200">{{ $cable->routeLabel() }}</p>
        <p class="text-[11px] text-amber-700 dark:text-amber-400">Ujung terkunci karena kabel sudah {{ strtolower($cable->status->label()) }}. Untuk ganti ujung, bongkar kabel ini lalu buat kabel baru.</p>
        @error('end_a_node_id') <p class="text-[11px] text-rose-500 mt-1 font-semibold">{{ $message }}</p> @enderror
    @endif
</div>

<div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
    <div>
        <label for="cable_item_id" class="{{ $label }}">Jenis kabel</label>
        <select name="cable_item_id" id="cable_item_id" class="{{ $field }}">
            <option value="">— Tidak diisi —</option>
            @foreach($cableItems as $item)
                <option value="{{ $item->id }}" @selected((string) old('cable_item_id', $cable?->cable_item_id) === (string) $item->id)>{{ $item->code }} — {{ $item->name }}</option>
            @endforeach
        </select>
        @error('cable_item_id') <p class="text-[11px] text-rose-500 mt-1 font-semibold">{{ $message }}</p> @enderror
    </div>
    <div>
        <label for="core_count" class="{{ $label }}">Jumlah core</label>
        <input type="number" name="core_count" id="core_count" min="1" max="1000" value="{{ old('core_count', $cable?->core_count) }}" class="{{ $field }}">
        @error('core_count') <p class="text-[11px] text-rose-500 mt-1 font-semibold">{{ $message }}</p> @enderror
    </div>
    <div>
        <label for="design_length_m" class="{{ $label }}">Panjang rencana (m)</label>
        <input type="number" step="0.01" min="0" name="design_length_m" id="design_length_m" value="{{ old('design_length_m', \App\Helpers\FormatHelper::inputAngka($cable?->design_length_m)) }}" class="{{ $field }}">
        <p class="text-[11px] text-slate-400 mt-1">Panjang terpasang dihitung dari laporan teknisi.</p>
        @error('design_length_m') <p class="text-[11px] text-rose-500 mt-1 font-semibold">{{ $message }}</p> @enderror
    </div>
</div>

<div>
    <label for="notes" class="{{ $label }}">Catatan</label>
    <textarea name="notes" id="notes" rows="2" maxlength="1000" class="{{ $field }}">{{ old('notes', $cable?->notes) }}</textarea>
    @error('notes') <p class="text-[11px] text-rose-500 mt-1 font-semibold">{{ $message }}</p> @enderror
</div>
