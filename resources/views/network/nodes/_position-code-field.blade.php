{{--
    "Kode Titik" Slot/PON/Port pada form tambah & edit. Opsional: dikosongkan =
    otomatis dari induk (`{induk}-S{n}` / `-P{n}`). Kode manual tidak ikut
    berubah saat nomor atau kode induk diganti (InfrastructurePositionService).

    Variabel: $value (kode saat ini; null pada form tambah).
--}}
<label class="block text-xs font-semibold text-text-secondary">Kode Titik
    <input type="text" name="code" maxlength="120" value="{{ old('code', $value) }}" placeholder="Kosongkan = otomatis"
           class="mt-1 block w-full min-w-48 rounded-lg border border-border bg-surface px-3 py-1.5 text-xs font-mono uppercase text-text-main focus:border-primary focus:ring-2 focus:ring-primary/20 outline-none">
</label>
