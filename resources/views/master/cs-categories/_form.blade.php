{{-- Field form master kategori Laporan CS — dipakai create & edit.
     `$category` null di halaman create. --}}
@php
    $input = 'w-full px-3 py-2 border rounded-md text-sm text-slate-800 dark:text-slate-200 bg-white dark:bg-slate-800 focus:outline-none focus:ring-1';
    $ok = 'border-slate-300 dark:border-slate-600 focus:ring-sky-500 focus:border-sky-500';
    $bad = 'border-rose-500 focus:ring-rose-500';
    $label = 'block text-xs font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wide mb-1.5';
    $activeValue = (string) old('is_active', $category ? ($category->is_active ? '1' : '0') : '1');
@endphp
<div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
    <div class="sm:col-span-2">
        <label for="name" class="{{ $label }}">Nama Kategori <span class="text-rose-500">*</span></label>
        <input type="text" name="name" id="name" value="{{ old('name', $category?->name) }}" required maxlength="150"
               class="{{ $input }} {{ $errors->has('name') ? $bad : $ok }}">
        <p class="text-[10px] text-slate-400 mt-1">Tampil di dropdown form dan sebagai label di grafik Laporan CS.</p>
        @error('name')<p class="text-[10px] text-rose-500 mt-1 font-semibold">{{ $message }}</p>@enderror
    </div>
    <div>
        <label for="sort_order" class="{{ $label }}">Urutan <span class="text-rose-500">*</span></label>
        <input type="number" name="sort_order" id="sort_order" min="0" max="9999" required
               value="{{ old('sort_order', $category?->sort_order ?? $nextSortOrder ?? 0) }}"
               class="{{ $input }} font-mono {{ $errors->has('sort_order') ? $bad : $ok }}">
        <p class="text-[10px] text-slate-400 mt-1">Urutan di dropdown & grafik (kecil dulu).</p>
        @error('sort_order')<p class="text-[10px] text-rose-500 mt-1 font-semibold">{{ $message }}</p>@enderror
    </div>
</div>

<div class="grid grid-cols-1 sm:grid-cols-3 gap-4 pt-2">
    <div>
        <label for="is_active" class="{{ $label }}">Status <span class="text-rose-500">*</span></label>
        <select name="is_active" id="is_active" required class="{{ $input }} {{ $errors->has('is_active') ? $bad : $ok }}">
            <option value="1" @selected($activeValue === '1')>Aktif</option>
            <option value="0" @selected($activeValue === '0')>Nonaktif</option>
        </select>
        @error('is_active')<p class="text-[10px] text-rose-500 mt-1 font-semibold">{{ $message }}</p>@enderror
    </div>
    <p class="sm:col-span-2 self-end text-[10px] text-slate-400">Nonaktif = hilang dari dropdown baru; data yang sudah memakainya tetap utuh dan tetap terhitung di laporan bulan itu.</p>
</div>
