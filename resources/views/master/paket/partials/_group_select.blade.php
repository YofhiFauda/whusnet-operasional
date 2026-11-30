{{-- Dropdown Group Paket — HARUS di dalam komponen Alpine form paket yang
     punya `category`, `group`, `options` (lihat create/edit). Pilihannya
     mengikuti kategori terpilih; tanpa kategori, dropdown dikunci. --}}
<div>
    <div class="flex items-center justify-between mb-1.5">
        <label for="package_group" class="block text-xs font-semibold text-slate-600 dark:text-slate-400">Group Paket <span class="text-rose-500">*</span></label>
        <button type="button" data-store-url="{{ route('master.paket.groups.store') }}"
                x-on:click="openPackageGroupModal($el.dataset.storeUrl, category)" x-bind:disabled="!category"
                class="text-[11px] font-semibold text-sky-600 hover:text-sky-700 dark:text-sky-400 cursor-pointer disabled:text-slate-400 disabled:cursor-not-allowed">+ Tambah Group</button>
    </div>
    <select id="package_group" name="package_group" x-model="group" x-bind:disabled="!category"
            class="w-full px-3 py-2 border rounded-md text-sm bg-white dark:bg-slate-800 disabled:bg-slate-100 dark:disabled:bg-slate-900 disabled:cursor-not-allowed {{ $errors->has('package_group') ? 'border-rose-400 bg-rose-50 dark:bg-rose-900/20' : 'border-slate-300 dark:border-slate-600' }}">
        <option value="" x-text="category ? '-- Pilih Group --' : '-- Pilih Kategori dulu --'">-- Pilih Group --</option>
        <template x-for="name in options" x-bind:key="name">
            <option x-bind:value="name" x-text="name" x-bind:selected="name === group"></option>
        </template>
    </select>
    <p x-show="category && options.length === 0" x-cloak class="mt-1 text-[11px] text-amber-600 dark:text-amber-400">
        Belum ada group untuk kategori ini — klik "+ Tambah Group".
    </p>
    @error('package_group')<p class="mt-1 text-xs text-rose-500">{{ $message }}</p>@enderror
</div>
