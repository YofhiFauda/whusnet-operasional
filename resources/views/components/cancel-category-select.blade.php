{{--
    Dropdown Kategori Cancel (wajib) untuk SEMUA form tolak pelanggan —
    Verifikasi Registrasi, Batal Survey, Batal Pemasangan, Tolak Verifikasi
    Admin. Satu daftar master aktif (RegistrationCancelCategory) yang sama di
    semua tahap; validasi server: RegistrationCancelCategory::rejectValidation().
    Datanya diambil di sini (bukan dioper dari tiap controller) supaya form tolak
    baru cukup memasang komponen ini, tanpa lupa menyiapkan datanya.

    Props:
      - labelClass : kelas label (ikut gaya form pemakainya)
      - id         : id <select> (unik per halaman)
    Atribut lain (class, dst.) diteruskan ke <select>.
--}}
@props([
    'labelClass' => 'block text-xs font-semibold text-text-secondary mb-1',
    'id' => 'cancel_category_id',
])

@php
    $cancelCategories = once(fn () => \App\Models\RegistrationCancelCategory::query()->active()->ordered()->get(['id', 'name']));
@endphp

<div>
    <label for="{{ $id }}" class="{{ $labelClass }}">Kategori Cancel <span class="text-rose-600">*</span></label>
    <select name="cancel_category_id" id="{{ $id }}" required
            {{-- class pemakai MENGGANTI default (bukan digabung) supaya ikut gaya form-nya tanpa kelas bentrok. --}}
            {{ $attributes->has('class') ? $attributes : $attributes->merge(['class' => 'w-full text-xs border border-border rounded-md px-3 py-2 bg-surface text-text-main focus:outline-none focus:border-error focus:ring-1 focus:ring-error']) }}>
        <option value="">— Pilih kategori —</option>
        @foreach($cancelCategories as $category)
            <option value="{{ $category->id }}" @selected((string) old('cancel_category_id') === (string) $category->id)>{{ $category->name }}</option>
        @endforeach
    </select>
    @error('cancel_category_id')
        <p class="text-xs text-rose-600 font-semibold mt-1">{{ $message }}</p>
    @enderror
</div>
