@extends('layouts.app')

@section('title', 'Ubah Region - Whusnet Operasional')
@section('page_title', 'Ubah Region')

@section('content')
<!-- Back link and Title Header -->
<div class="mb-6 flex items-center justify-between">
    <a href="{{ route('master.pop.index') }}" class="inline-flex items-center gap-2 text-xs font-bold text-slate-500 dark:text-slate-400 hover:text-slate-800 dark:hover:text-slate-200 transition-colors">
        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
            <path stroke-linecap="round" stroke-linejoin="round" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
        </svg>
        Kembali ke Daftar Region
    </a>
</div>

<!-- Form Container -->
<form action="{{ route('master.pop.update', $pop) }}" method="POST" class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    @csrf
    @method('PUT')
    
    <!-- Left Panel: Data Utama -->
    <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg p-6 shadow-sm lg:col-span-2 space-y-5">
        <div class="border-b border-slate-100 dark:border-slate-700/50 pb-3">
            <h3 class="text-sm font-bold text-slate-800 dark:text-slate-200">Informasi Utama Region</h3>
            <p class="text-xs text-slate-400 dark:text-slate-500 mt-0.5">Ubah kode unik, nama, tipe, parent, dan status keaktifan Region.</p>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <!-- Kode Region -->
            <div>
                <label for="code" class="block text-xs font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wide mb-1.5">Kode Region <span class="text-rose-500">*</span></label>
                <input type="text" name="code" id="code" value="{{ old('code', $pop->code) }}" required placeholder="Contoh: POP-SMN-01"
                       class="w-full px-3 py-2 border @error('code') border-rose-500 focus:ring-rose-500 @else border-slate-300 dark:border-slate-600 focus:ring-sky-500 focus:border-sky-500 @enderror rounded-md text-sm text-slate-800 dark:text-slate-200 focus:outline-none focus:ring-1">
                @error('code')
                    <p class="text-[10px] text-rose-500 mt-1 font-semibold">{{ $message }}</p>
                @enderror
            </div>

            <!-- Nama Region -->
            <div>
                <label for="name" class="block text-xs font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wide mb-1.5">Nama Region <span class="text-rose-500">*</span></label>
                <input type="text" name="name" id="name" value="{{ old('name', $pop->name) }}" required placeholder="Contoh: Region Sleman"
                       class="w-full px-3 py-2 border @error('name') border-rose-500 focus:ring-rose-500 @else border-slate-300 dark:border-slate-600 focus:ring-sky-500 focus:border-sky-500 @enderror rounded-md text-sm text-slate-800 dark:text-slate-200 focus:outline-none focus:ring-1">
                @error('name')
                    <p class="text-[10px] text-rose-500 mt-1 font-semibold">{{ $message }}</p>
                @enderror
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 border-t border-slate-100 dark:border-slate-700/50 pt-5">
            <!-- Kode Identifier Region -->
            <div>
                <label for="pop_code" class="block text-xs font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wide mb-1.5">Kode Identifier Region <span class="text-rose-500">*</span></label>
                <input type="text" name="pop_code" id="pop_code" value="{{ old('pop_code', $pop->pop_code) }}" required placeholder="Contoh: SMN"
                       class="w-full px-3 py-2 border @error('pop_code') border-rose-500 focus:ring-rose-500 @else border-slate-300 dark:border-slate-600 focus:ring-sky-500 focus:border-sky-500 @enderror rounded-md text-sm text-slate-800 dark:text-slate-200 focus:outline-none focus:ring-1 uppercase">
                @error('pop_code')
                    <p class="text-[10px] text-rose-500 mt-1 font-semibold">{{ $message }}</p>
                @enderror
            </div>

            <!-- Prefix ID Request -->
            <div>
                <label for="registration_prefix" class="block text-xs font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wide mb-1.5">Prefix ID Request <span class="text-rose-500">*</span></label>
                <input type="text" name="registration_prefix" id="registration_prefix" value="{{ old('registration_prefix', $pop->registration_prefix) }}" required placeholder="Contoh: C"
                       class="w-full px-3 py-2 border @error('registration_prefix') border-rose-500 focus:ring-rose-500 @else border-slate-300 dark:border-slate-600 focus:ring-sky-500 focus:border-sky-500 @enderror rounded-md text-sm text-slate-800 dark:text-slate-200 focus:outline-none focus:ring-1 uppercase">
                @error('registration_prefix')
                    <p class="text-[10px] text-rose-500 mt-1 font-semibold">{{ $message }}</p>
                @enderror
            </div>

            <!-- Prefix CID -->
            <div>
                <label for="cid_prefix" class="block text-xs font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wide mb-1.5">Prefix CID <span class="text-rose-500">*</span></label>
                <input type="text" name="cid_prefix" id="cid_prefix" value="{{ old('cid_prefix', $pop->cid_prefix) }}" required placeholder="Contoh: D"
                       class="w-full px-3 py-2 border @error('cid_prefix') border-rose-500 focus:ring-rose-500 @else border-slate-300 dark:border-slate-600 focus:ring-sky-500 focus:border-sky-500 @enderror rounded-md text-sm text-slate-800 dark:text-slate-200 focus:outline-none focus:ring-1 uppercase">
                @error('cid_prefix')
                    <p class="text-[10px] text-rose-500 mt-1 font-semibold">{{ $message }}</p>
                @enderror
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <!-- Tipe Region -->
            <div>
                <label for="type" class="block text-xs font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wide mb-1.5">Tipe Region <span class="text-rose-500">*</span></label>
                <select name="type" id="type" required 
                        class="w-full px-3 py-2 border @error('type') border-rose-500 focus:ring-rose-500 @else border-slate-300 dark:border-slate-600 focus:ring-sky-500 focus:border-sky-500 @enderror rounded-md text-sm text-slate-800 dark:text-slate-200 focus:outline-none focus:ring-1 bg-white dark:bg-slate-800">
                    <option value="pusat" {{ old('type', $pop->type) === 'pusat' ? 'selected' : '' }}>Pusat</option>
                    <option value="cabang" {{ old('type', $pop->type) === 'cabang' ? 'selected' : '' }}>Region</option>
                    <option value="mini_pop" {{ old('type', $pop->type) === 'mini_pop' ? 'selected' : '' }}>POP</option>
                </select>
                @error('type')
                    <p class="text-[10px] text-rose-500 mt-1 font-semibold">{{ $message }}</p>
                @enderror
            </div>

            <!-- Parent Region -->
            <div>
                <label for="parent_id" class="block text-xs font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wide mb-1.5">Parent Region</label>
                <select name="parent_id" id="parent_id" 
                        class="w-full px-3 py-2 border @error('parent_id') border-rose-500 focus:ring-rose-500 @else border-slate-300 dark:border-slate-600 focus:ring-sky-500 focus:border-sky-500 @enderror rounded-md text-sm text-slate-800 dark:text-slate-200 focus:outline-none focus:ring-1 bg-white dark:bg-slate-800">
                    <option value="">-- Tanpa Parent (Region Utama) --</option>
                    @foreach($parents as $parent)
                        <option value="{{ $parent->id }}" {{ old('parent_id', $pop->parent_id) == $parent->id ? 'selected' : '' }}>
                            {{ $parent->name }} ({{ $parent->code }})
                        </option>
                    @endforeach
                </select>
                @error('parent_id')
                    <p class="text-[10px] text-rose-500 mt-1 font-semibold">{{ $message }}</p>
                @enderror
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 border-t border-slate-100 dark:border-slate-700/50 pt-5">
            <!-- Status Keaktifan -->
            <div>
                <label for="status" class="block text-xs font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wide mb-1.5">Status Region <span class="text-rose-500">*</span></label>
                <select name="status" id="status" required 
                        class="w-full px-3 py-2 border @error('status') border-rose-500 focus:ring-rose-500 @else border-slate-300 dark:border-slate-600 focus:ring-sky-500 focus:border-sky-500 @enderror rounded-md text-sm text-slate-800 dark:text-slate-200 focus:outline-none focus:ring-1 bg-white dark:bg-slate-800">
                    <option value="active" {{ old('status', $pop->status) === 'active' ? 'selected' : '' }}>Aktif</option>
                    <option value="inactive" {{ old('status', $pop->status) === 'inactive' ? 'selected' : '' }}>Nonaktif</option>
                </select>
                @error('status')
                    <p class="text-[10px] text-rose-500 mt-1 font-semibold">{{ $message }}</p>
                @enderror
            </div>
        </div>

        <div class="border-t border-slate-100 dark:border-slate-700/50 pt-5 space-y-4">
            <div class="pb-1">
                <h3 class="text-xs font-bold text-slate-800 dark:text-slate-200 uppercase tracking-wider">Penanggung Jawab (PIC)</h3>
                <p class="text-[11px] text-slate-400 dark:text-slate-500">Kontak person yang bertanggung jawab penuh terhadap Region ini.</p>
            </div>
            
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <!-- Nama PIC -->
                <div>
                    <label for="pic_name" class="block text-xs font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wide mb-1.5">Nama Lengkap PIC</label>
                    <input type="text" name="pic_name" id="pic_name" value="{{ old('pic_name', $pop->pic_name) }}" placeholder="Contoh: Ahmad Subardjo"
                           class="w-full px-3 py-2 border @error('pic_name') border-rose-500 focus:ring-rose-500 @else border-slate-300 dark:border-slate-600 focus:ring-sky-500 focus:border-sky-500 @enderror rounded-md text-sm text-slate-800 dark:text-slate-200 focus:outline-none focus:ring-1">
                    @error('pic_name')
                        <p class="text-[10px] text-rose-500 mt-1 font-semibold">{{ $message }}</p>
                    @enderror
                </div>

                <!-- Kontak PIC -->
                <div>
                    <label for="pic_phone" class="block text-xs font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wide mb-1.5">No. HP / WA PIC</label>
                    <input type="text" name="pic_phone" id="pic_phone" value="{{ old('pic_phone', $pop->pic_phone) }}" placeholder="Contoh: 08123456789"
                           class="w-full px-3 py-2 border @error('pic_phone') border-rose-500 focus:ring-rose-500 @else border-slate-300 dark:border-slate-600 focus:ring-sky-500 focus:border-sky-500 @enderror rounded-md text-sm text-slate-800 dark:text-slate-200 focus:outline-none focus:ring-1">
                    @error('pic_phone')
                        <p class="text-[10px] text-rose-500 mt-1 font-semibold">{{ $message }}</p>
                    @enderror
                </div>
            </div>
        </div>
    </div>

    <!-- Right Panel: Lokasi & Wilayah -->
    <div class="space-y-6 lg:col-span-1">
        <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg p-6 shadow-sm space-y-4">
            <div class="border-b border-slate-100 dark:border-slate-700/50 pb-3">
                <h3 class="text-sm font-bold text-slate-800 dark:text-slate-200">Detail Alamat & Lokasi</h3>
                <p class="text-xs text-slate-400 dark:text-slate-500 mt-0.5">Ubah alamat fisik dan koordinat geografis presisi Region.</p>
            </div>

            <!-- Alamat Lengkap -->
            <div>
                <label for="address" class="block text-xs font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wide mb-1.5">Alamat Lengkap</label>
                <textarea name="address" id="address" rows="3" placeholder="Jl. Diponegoro No. 23, RT 02/05..."
                          class="w-full px-3 py-2 border @error('address') border-rose-500 focus:ring-rose-500 @else border-slate-300 dark:border-slate-600 focus:ring-sky-500 focus:border-sky-500 @enderror rounded-md text-sm text-slate-800 dark:text-slate-200 focus:outline-none focus:ring-1">{{ old('address', $pop->address) }}</textarea>
                @error('address')
                    <p class="text-[10px] text-rose-500 mt-1 font-semibold">{{ $message }}</p>
                @enderror
            </div>

            <!-- Wilayah Administratif -->
            <div class="space-y-3">
                <div>
                    <label for="city" class="block text-xs font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wide mb-1.5">Kota / Kabupaten</label>
                    <input type="text" name="city" id="city" value="{{ old('city', $pop->city) }}" placeholder="Sleman"
                           class="w-full px-3 py-2 border @error('city') border-rose-500 focus:ring-rose-500 @else border-slate-300 dark:border-slate-600 focus:ring-sky-500 focus:border-sky-500 @enderror rounded-md text-sm text-slate-800 dark:text-slate-200 focus:outline-none focus:ring-1">
                    @error('city')
                        <p class="text-[10px] text-rose-500 mt-1 font-semibold">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="district" class="block text-xs font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wide mb-1.5">Kecamatan</label>
                    <input type="text" name="district" id="district" value="{{ old('district', $pop->district) }}" placeholder="Depok"
                           class="w-full px-3 py-2 border @error('district') border-rose-500 focus:ring-rose-500 @else border-slate-300 dark:border-slate-600 focus:ring-sky-500 focus:border-sky-500 @enderror rounded-md text-sm text-slate-800 dark:text-slate-200 focus:outline-none focus:ring-1">
                    @error('district')
                        <p class="text-[10px] text-rose-500 mt-1 font-semibold">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="village" class="block text-xs font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wide mb-1.5">Desa / Kelurahan</label>
                    <input type="text" name="village" id="village" value="{{ old('village', $pop->village) }}" placeholder="Caturtunggal"
                           class="w-full px-3 py-2 border @error('village') border-rose-500 focus:ring-rose-500 @else border-slate-300 dark:border-slate-600 focus:ring-sky-500 focus:border-sky-500 @enderror rounded-md text-sm text-slate-800 dark:text-slate-200 focus:outline-none focus:ring-1">
                    @error('village')
                        <p class="text-[10px] text-rose-500 mt-1 font-semibold">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            <!-- Koordinat Geografis -->
            <div class="grid grid-cols-2 gap-3 border-t border-slate-100 dark:border-slate-700/50 pt-4">
                <div>
                    <label for="latitude" class="block text-xs font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wide mb-1.5">Latitude</label>
                    <input type="text" name="latitude" id="latitude" value="{{ old('latitude', $pop->latitude) }}" placeholder="-7.782"
                           class="w-full px-3 py-2 border @error('latitude') border-rose-500 focus:ring-rose-500 @else border-slate-300 dark:border-slate-600 focus:ring-sky-500 focus:border-sky-500 @enderror rounded-md text-sm text-slate-800 dark:text-slate-200 focus:outline-none focus:ring-1">
                    @error('latitude')
                        <p class="text-[10px] text-rose-500 mt-1 font-semibold">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="longitude" class="block text-xs font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wide mb-1.5">Longitude</label>
                    <input type="text" name="longitude" id="longitude" value="{{ old('longitude', $pop->longitude) }}" placeholder="110.372"
                           class="w-full px-3 py-2 border @error('longitude') border-rose-500 focus:ring-rose-500 @else border-slate-300 dark:border-slate-600 focus:ring-sky-500 focus:border-sky-500 @enderror rounded-md text-sm text-slate-800 dark:text-slate-200 focus:outline-none focus:ring-1">
                    @error('longitude')
                        <p class="text-[10px] text-rose-500 mt-1 font-semibold">{{ $message }}</p>
                    @enderror
                </div>
            </div>
        </div>

        <!-- Submit Actions -->
        <div class="flex items-center gap-3">
            <a href="{{ route('master.pop.index') }}" class="flex-1 inline-flex items-center justify-center px-4 py-2.5 border border-slate-300 dark:border-slate-600 rounded-md shadow-sm text-sm font-semibold text-slate-700 dark:text-slate-300 bg-white dark:bg-slate-800 hover:bg-slate-50 dark:hover:bg-slate-700/50 dark:hover:bg-slate-800/50 transition-colors focus:outline-none cursor-pointer">
                Batal
            </a>
            <button type="submit" class="flex-1 inline-flex items-center justify-center px-4 py-2.5 border border-transparent rounded-md shadow-sm text-sm font-semibold text-white bg-sky-600 dark:bg-sky-500 hover:bg-sky-700 dark:hover:bg-sky-600 transition-colors focus:outline-none cursor-pointer">
                Perbarui Region
            </button>
        </div>
    </div>
</form>
@endsection

@section('scripts')
<script>
    window.onPageReady(function() {
        // Form milik halaman, BUKAN document.querySelector('form') — itu
        // mengembalikan #logout-form di sidebar layout (muncul lebih dulu di
        // DOM), jadi spinner submit dulu nempel ke form logout (ADHOC-297 P3).
        const form = document.querySelector('#main-content form');
        if (form) {
            form.addEventListener('submit', function() {
                const submitBtn = this.querySelector('button[type="submit"]');
                if (submitBtn) {
                    submitBtn.disabled = true;
                    submitBtn.classList.add('opacity-75', 'cursor-not-allowed');
                    submitBtn.innerHTML = `
                        <svg class="animate-spin -ml-1 mr-2 h-4 w-4 text-white" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                        </svg>
                        Memproses...
                    `;
                }
            });
        }
    });
</script>
@endsection
