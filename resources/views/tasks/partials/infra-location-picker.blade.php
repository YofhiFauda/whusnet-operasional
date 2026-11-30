{{--
    Pemilih lokasi (rancangan hierarki §10.1–10.4 + analisa skala 10k L1/L2).
    Dipakai dua kali: "Lokasi kerja" di atas daftar tindakan ($isWork = true,
    tidak mengirim input apa pun) dan per baris tindakan. Baris yang
    `inherit` cukup menampilkan lokasi kerja; input `loc_*`-nya tetap dikirim.

    Cara memilih: ketik di "Cari lokasi" (kode/nama, dicari di server dalam
    scope task, maks 20) ATAU jelajah dropdown bertingkat. Opsi tiap tingkat
    diambil dari server; tingkat akar scope terkunci. «Dikosongkan» = null
    eksplisit dan seluruh anak null/disabled. Mode "Titik jaringan lama"
    menampung node legacy — tetap dicek server dengan guard scope yang sama.
--}}
@php($isWork = $isWork ?? false)
@unless($isWork)
    {{-- Baris yang mewarisi lokasi kerja: cukup satu baris (perampingan
         ADHOC-330 — dulu kotak ±160px berisi breadcrumb lengkap yang sama
         persis dengan "Lokasi kerja" di atasnya). Input loc_* tetap di DOM
         di kotak tersembunyi di bawah, jadi tetap terkirim. --}}
    <div x-show="row.inherit" class="mb-3 flex items-center justify-between gap-2 text-sm">
        {{-- Nama titik di depan: yang terpotong di layar sempit cuma keterangannya. --}}
        <p class="min-w-0 truncate"><span class="text-xs text-text-muted">Lokasi:</span> <span class="font-medium text-text-main" x-text="locationLabel(row).split(' → ').pop()"></span> <span class="text-xs text-text-muted">· sama dengan lokasi kerja</span></p>
        <button type="button" @click="detachLocation(row)" class="min-h-10 shrink-0 text-xs font-semibold text-primary hover:underline">Lokasi lain</button>
    </div>
@endunless
{{-- T5 ADHOC-331: lokasi belum final (mis. area FOP di PON yang punya ODP)
     → sebut tingkat yang kurang + dua jalan pintas, tanpa membuka 6 dropdown. --}}
<div x-show="pendingLevel(row)" x-cloak
     class="mb-3 rounded-lg border border-warning-border bg-warning-bg px-3 py-2 text-xs text-text-main">
    <p><span class="font-semibold" x-text="locationHere(row)"></span> punya <span x-text="pendingLevelName(row)"></span> di bawahnya. Di mana tepatnya?</p>
    <div class="mt-1 flex flex-wrap gap-x-4">
        <button type="button" x-show="row.inherit" @click="searchDeeper(row)" class="min-h-10 font-semibold text-primary hover:underline">Cari lokasinya</button>
        <button type="button" x-show="canStopHere(row)" @click="stopHere(row)" class="min-h-10 font-semibold text-primary hover:underline" x-text="`Di ${locationHere(row)} saja`"></button>
    </div>
</div>
<div class="mb-4 border border-border px-3 py-3 sm:px-4" @unless($isWork) x-show="!row.inherit" @endunless>
    @unless($isWork)
        {{-- T5: lokasi final (hasil Cari / «Di … saja») = satu baris; kotak cari
             & dropdown baru tampil lagi setelah «Ganti». --}}
        <div x-show="locationCompact(row)" class="flex items-center justify-between gap-2 text-sm">
            <p class="min-w-0"><span class="text-xs text-text-muted">Lokasi:</span> <span class="font-medium text-text-main" x-text="locationHere(row)"></span> <span class="text-success">✓</span>
                <span x-show="row.location_mode === 'hierarchy'" class="block truncate text-xs text-text-muted" x-text="locationLabel(row)"></span></p>
            <button type="button" @click="editLocation(row)" class="min-h-10 shrink-0 text-xs font-semibold text-primary hover:underline">Ganti</button>
        </div>
    @endunless
    <div x-show="!locationCompact(row)" class="flex flex-wrap items-center justify-between gap-2">
        <p class="text-sm font-medium text-text-secondary">
            {{ $isWork ? 'Lokasi kerja' : 'Lokasi yang dikerjakan' }}
            @unless($isWork)<span x-show="taskType === 'infr' || row.action_type !== 'inspect'" class="text-error">*</span>@endunless
        </p>
        {{-- "Titik jaringan lama" = jalur lanjutan (ADHOC-330 fase 2). --}}
        <div class="flex gap-3 text-xs" x-show="scope && !row.inherit && (showAdvanced || row.location_mode === 'legacy')">
            <button type="button" @click="setLocationMode(row, 'hierarchy')" :class="row.location_mode === 'hierarchy' ? 'font-semibold text-primary' : 'text-text-muted hover:text-primary'">Hierarki</button>
            <button type="button" @click="setLocationMode(row, 'legacy')" :class="row.location_mode === 'legacy' ? 'font-semibold text-primary' : 'text-text-muted hover:text-primary'">Titik jaringan lama</button>
        </div>
    </div>
    @if($isWork)
        <p class="mt-1 text-xs text-text-muted">Isi sekali. Tindakan yang ditambahkan memakai lokasi ini; ubah per tindakan hanya bila berbeda.</p>
    @endif
    <p x-show="scope && !row.inherit && !locationCompact(row)" class="mt-1 text-xs text-text-muted">Scope task: <span x-text="scope?.breadcrumb"></span></p>

    <div x-show="!row.inherit && !locationCompact(row)">
        <div class="relative mt-3">
            <label class="block text-xs font-medium text-text-secondary">Cari lokasi
                <input type="search" x-model="row.search.q" @input.debounce.300ms="searchLocation(row)" @keydown.escape="row.search.open = false"
                       autocomplete="off" placeholder="Ketik kode atau nama, mis. ODP-SMN-07"
                       class="mt-1 w-full rounded-lg border border-border bg-surface px-3 py-2 text-sm text-text-main">
            </label>
            <div x-show="row.search.open && row.search.q.trim().length >= 2" x-cloak @click.outside="row.search.open = false"
                 class="absolute z-20 mt-1 max-h-72 w-full overflow-y-auto rounded-lg border border-border bg-surface shadow-lg">
                <p x-show="row.search.loading" class="px-3 py-2 text-xs text-text-muted">Mencari…</p>
                <p x-show="!row.search.loading && row.search.searched && row.search.results.length === 0" class="px-3 py-2 text-xs text-text-muted">Tidak ada lokasi cocok di scope task.</p>
                <template x-for="option in row.search.results" :key="option.id">
                    <button type="button" @click="applyLocation(row, option)" :disabled="row.location_mode === 'hierarchy' && !option.path"
                            class="block w-full border-b border-border px-3 py-2 text-left text-sm last:border-b-0 hover:bg-surface-muted disabled:cursor-not-allowed disabled:opacity-60">
                        <span class="block text-text-main" x-text="option.label"></span>
                        <span x-show="row.location_mode === 'hierarchy' && !option.path" class="block text-xs text-text-muted">Jalur tidak lengkap — pakai «Titik jaringan lama».</span>
                    </button>
                </template>
            </div>
        </div>

        {{-- Dropdown bertingkat = cadangan jelajah (T5): tersembunyi di balik
             «Pilih bertingkat». Select-nya tanpa name; yang dikirim locationInputs(). --}}
        <button type="button" x-show="row.location_mode === 'hierarchy'" @click="row.manual_open = !row.manual_open"
                class="mt-2 min-h-10 text-xs font-semibold text-primary hover:underline" x-text="row.manual_open ? 'Tutup pilihan bertingkat' : 'Pilih bertingkat'"></button>
        <template x-if="row.location_mode === 'hierarchy'">
            <div x-show="row.manual_open" class="mt-1 grid gap-3 sm:grid-cols-3">
                <template x-for="level in locationLevels" :key="level">
                    <label class="block text-xs font-medium text-text-secondary">
                        <span x-text="levelNames[level]"></span>
                        <select x-model="row.loc[level]" @focus="ensureOptions(row, level)" @change="levelChanged(row, level)"
                                :disabled="!levelEnabled(row, level)"
                                class="mt-1 w-full rounded-lg border border-border bg-surface px-3 py-2 text-sm text-text-main disabled:cursor-not-allowed disabled:bg-surface-muted disabled:text-text-muted">
                            <option value="" x-text="row.levels[level].loading ? 'Memuat…' : (row.levels[level].disabled ? 'Tidak tersedia' : 'Belum dipilih')"></option>
                            <option value="none" x-show="row.levels[level].allow_none && !levelLocked(row, level)">Dikosongkan</option>
                            <template x-for="option in row.levels[level].options" :key="option.id">
                                <option :value="String(option.id)" x-text="option.label" :selected="String(option.id) === row.loc[level]"></option>
                            </template>
                        </select>
                    </label>
                </template>
            </div>
        </template>

        <template x-if="row.location_mode === 'legacy'">
            <p class="mt-3 text-sm text-text-main"><span class="text-xs text-text-muted">Titik terpilih:</span> <span x-text="row.legacy_label || 'Belum dipilih — cari di atas'"></span></p>
        </template>
    </div>

    @unless($isWork)
        <template x-for="(value, name) in locationInputs(row)" :key="name">
            <input type="hidden" :name="'infra_actions['+index+']['+name+']'" :value="value">
        </template>
        <template x-if="row.location_mode === 'legacy'">
            <span>
                <input type="hidden" :name="'infra_actions['+index+'][network_node_id]'" :value="row.network_node_id">
                {{-- Label/tipe dikirim di LUAR `infra_actions` (tidak ikut validated/fingerprint aksi) —
                     hanya supaya old() bisa memulihkan tampilan saat validasi gagal. --}}
                <input type="hidden" :name="'infra_ui['+row.action_key+'][legacy_label]'" :value="row.legacy_label">
                <input type="hidden" :name="'infra_ui['+row.action_key+'][legacy_type]'" :value="row.legacy_type">
                <input type="hidden" :name="'infra_ui['+row.action_key+'][legacy_type_id]'" :value="row.legacy_type_id">
            </span>
        </template>
        <span x-show="taskType === 'oreq' && row.action_type === 'inspect'" class="mt-2 block text-xs text-text-muted">Pemeriksaan kantor boleh tanpa lokasi jaringan.</span>
    @endunless

    {{-- Daftar aset lokasi hanya relevan saat memeriksa/mencabut/mengganti (ADHOC-330 fase 2). --}}
    <div x-show="assetLocation(row) && (!row.action_type || ['inspect', 'retrieve', 'replace'].includes(row.action_type))" class="mt-3 grid gap-2 border-t border-border pt-3 text-xs sm:grid-cols-2">
        <div>
            <p class="font-semibold text-text-main">Aset terpasang langsung di sini</p>
            <p x-show="(row.assets?.direct || []).length === 0" class="text-text-muted">Tidak ada.</p>
            <template x-for="asset in (row.assets?.direct || [])" :key="asset.id">
                <p class="font-mono text-text-secondary" x-text="asset.serial_number + ' · ' + (asset.item || '')"></p>
            </template>
        </div>
        <div>
            <p class="font-semibold text-text-main">Aset pada turunan lokasi ini</p>
            <p class="text-text-secondary" x-text="(row.assets?.descendant_count || 0) + ' SN (tidak bisa dicabut dari tingkat ini)'"></p>
        </div>
    </div>
</div>
