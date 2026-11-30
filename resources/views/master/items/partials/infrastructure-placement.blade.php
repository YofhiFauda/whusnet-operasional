{{--
    "Dipasang di" — tempat SN barang ini boleh dipasang di jaringan
    (rancangan hierarki §10.4/§16.1, ADHOC-331). Satu dropdown untuk satu
    fungsi: membatasi lokasi pemasangan. Dulu dua dropdown ("Tipe Node
    Tujuan" + "Posisi Pemasangan") yang sebenarnya satu fungsi, dengan opsi
    Node ganda, "Fleksibel (selain komponen OLT)", dan tipe Slot/PON
    terbaca seolah "bukan node" (keputusan user 2026-11-26).

    Pilihan → dua kolom yang sama seperti dulu (tanpa migrasi):
      Semua node        → location_kind null/'node', node_type null
                          (OLT, ODP, Switch, Server, Slot, PON — semuanya)
      OLT / ODP / …     → location_kind null/'node', node_type = tipe itu
      Slot / PON        → location_kind 'slot' / 'port' (soket kartu/SFP)
      Mini POP / POP    → location_kind 'mini_pop' / 'pop'
    Aturan pemasangannya: InventoryService::assertSerialItemFitsLocation()
    + assertNodeAcceptsSerialItem(), cerminannya serialsFor() di laporan.

    Select tampilan tidak punya name; dua hidden input yang dikirim. Saat
    terkunci (ada SN terpasang) hidden ikut disabled → tidak terkirim →
    ItemController memakai nilai lama.

    Variabel: $nodeTypes, $selectedLocationKind, $selectedNodeTypeId,
    $placementLockedCount (edit saja; jumlah SN terpasang).
--}}
@php
    $nodeKind = \App\Enums\InfrastructureLocationKind::NODE->value;
    $selectedLocationKind = (string) ($selectedLocationKind ?? '');
    $selectedNodeTypeId = (string) ($selectedNodeTypeId ?? '');
    $placementLockedCount = (int) ($placementLockedCount ?? 0);
    // Item lama menyimpan 'node' eksplisit, item lain null — artinya sama.
    // Nilai yang tersimpan dipertahankan supaya simpan tanpa perubahan tidak
    // dianggap "mengganti posisi" (dikunci bila ada SN terpasang).
    $nodeKindValue = $selectedLocationKind === $nodeKind ? $nodeKind : '';
    // Tipe Slot/PON/Port tidak ditawarkan sebagai tipe: lokasinya dipilih
    // lewat opsi "Slot" / "PON" (soket). Tetap muncul bila item lama memakainya.
    $nodeTypeOptions = $nodeTypes->filter(fn ($type) => (string) $type->id === $selectedNodeTypeId
        || (\App\Enums\InfrastructureSlotKind::fromSlotTypeCode($type->code) === null
            && \App\Enums\InfrastructurePortKind::fromPortTypeCode($type->code) === null))->values();
    $typeLabel = fn ($type) => $type->code === 'olt_chassis' ? 'OLT' : $type->name;

    $choices = [['value' => 'any', 'label' => 'Semua node (OLT, ODP, Switch, Slot, PON, …)', 'kind' => $nodeKindValue, 'type' => '']];
    foreach ($nodeTypeOptions as $type) {
        $choices[] = ['value' => 'type:'.$type->id, 'label' => $typeLabel($type), 'kind' => $nodeKindValue, 'type' => (string) $type->id];
    }
    foreach ([
        \App\Enums\InfrastructureLocationKind::SLOT->value => 'Slot (kartu/modul)',
        \App\Enums\InfrastructureLocationKind::PORT->value => 'PON / Port (SFP/transceiver)',
        \App\Enums\InfrastructureLocationKind::MINI_POP->value => 'Mini POP',
        \App\Enums\InfrastructureLocationKind::POP->value => 'POP Cabang',
    ] as $kind => $label) {
        $choices[] = ['value' => 'kind:'.$kind, 'label' => $label, 'kind' => $kind, 'type' => ''];
    }

    $selectedChoice = match (true) {
        $selectedLocationKind !== '' && $selectedLocationKind !== $nodeKind => 'kind:'.$selectedLocationKind,
        $selectedNodeTypeId !== '' => 'type:'.$selectedNodeTypeId,
        default => 'any',
    };
@endphp
<div class="pt-2" x-show="isOperational" x-cloak
     x-data="{
        choice: @js($selectedChoice),
        choices: @js(collect($choices)->keyBy('value')),
        locked: @js($placementLockedCount > 0),
        get applies() { return ownershipMode === 'infrastructure_asset' && trackingType === 'serialized' },
        current() { return this.choices[this.choice] || this.choices.any },
     }">
    <label for="infrastructure_placement" class="block text-xs font-bold uppercase tracking-wide text-slate-700 dark:text-slate-300 mb-1.5">Dipasang di</label>

    <p x-show="!applies" class="text-[11px] text-slate-500 dark:text-slate-400">
        Hanya untuk barang <span class="font-semibold">Aset Infrastruktur</span> bernomor seri (SN). Barang infrastruktur lain memakai aturan tetap:
        <span class="font-semibold">Qty</span> dipasang di node, Slot, atau PON (tidak langsung di POP);
        <span class="font-semibold">Roll</span> (kabel) dicatat lewat Master Kabel di laporan "Pasang kabel".
    </p>

    <div x-show="applies" class="space-y-1.5">
        <p x-show="locked" class="rounded border border-amber-200 bg-amber-50 px-2.5 py-1.5 text-[11px] font-medium text-amber-800 dark:border-amber-900/60 dark:bg-amber-950/30 dark:text-amber-200">
            Terkunci: {{ $placementLockedCount }} SN barang ini sedang terpasang di jaringan, jadi tempat pemasangan tidak bisa diubah.
        </p>
        <select id="infrastructure_placement" x-model="choice" :disabled="locked"
                class="w-full sm:w-2/3 px-3 py-2 rounded-md border border-slate-300 bg-white text-sm text-slate-800 disabled:cursor-not-allowed disabled:bg-slate-100 disabled:text-slate-500 dark:border-slate-600 dark:bg-slate-800 dark:text-slate-200 dark:disabled:bg-slate-900">
            @foreach($choices as $choice)
                <option value="{{ $choice['value'] }}" @selected($selectedChoice === $choice['value'])>{{ $choice['label'] }}</option>
            @endforeach
        </select>
        <p class="text-[10px] text-slate-500 dark:text-slate-400">SN barang ini hanya muncul di laporan teknisi saat memasang di lokasi yang dipilih.</p>
    </div>

    {{-- Bukan aset infrastruktur ber-SN → dikirim kosong supaya nilai basi tidak tertinggal. --}}
    <input type="hidden" name="infrastructure_location_kind" :value="applies ? current().kind : ''" :disabled="locked">
    <input type="hidden" name="infrastructure_node_type_id" :value="applies ? current().type : ''" :disabled="locked">
    @error('infrastructure_location_kind')<p class="text-[10px] text-rose-500 mt-1 font-semibold">{{ $message }}</p>@enderror
    @error('infrastructure_node_type_id')<p class="text-[10px] text-rose-500 mt-1 font-semibold">{{ $message }}</p>@enderror
</div>
