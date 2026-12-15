@props(['packages', 'selected' => null])
{{-- Isi <option> dropdown paket internet — SATU sumber untuk semua titik
     pilih paket (Registrasi, Edit, Laporan Survey, Laporan Pemasangan,
     Verifikasi, modal Ganti Paket). Dikelompokkan per kategori (<optgroup>),
     urut harga termurah, teks "Kode · Kecepatan · Harga". Jangan rakit lagi
     `package_code — name (Rp …)` di view: dulu tampil "Net138 — Net138"
     tanpa kecepatan dan bikin user bingung (2026-12-15).

     Placeholder (<option value="">) tetap ditulis pemanggil — teksnya beda
     per halaman. `data-*` dibaca JS halaman (data-price → rincian harga) dan
     komponen x-package-summary. --}}
@foreach (\App\Models\InternetPackage::groupForSelect(collect($packages)) as $category => $group)
    <optgroup label="{{ $category }}">
        @foreach ($group as $package)
            <option value="{{ $package->id }}"
                    data-price="{{ $package->monthly_price }}"
                    data-price-label="{{ $package->monthly_price_formatted }}"
                    data-label="{{ $package->display_label }}"
                    data-speed="{{ $package->speed_label }}"
                    data-group="{{ $package->package_group }}"
                    @selected($selected !== null && (string) $selected === (string) $package->id)>{{ $package->option_label }}</option>
        @endforeach
    </optgroup>
@endforeach
