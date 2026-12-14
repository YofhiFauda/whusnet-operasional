{{-- Skrip daftar pelanggan: navigasi keyboard tabel + seluruh perilaku modal
     Quick Hub / Network Assignment. Pasangan wajib _list_table + _quick_hub_modal.

     Badan skripnya ada di resources/js/customer-list.js (modul Vite, di-cache
     browser) — bukan inline lagi (audit Lighthouse 2026-11-24: ±50 KB ikut di
     HTML tiap load & tiap navigasi boost). Di sini tinggal: konfigurasi dari
     server + loader yang memanggil CustomerList.init() tiap halaman tampil.
     Modul cuma dieksekusi SEKALI per dokumen, jadi init() wajib dipanggil
     ulang tiap navigasi hx-boost — itu tugas loader di bawah. --}}
@include('customers.partials._list_density_script')
@include('customers.partials._list_columns_script')
<div id="customer-list-config" hidden
     data-status-filter="{{ $status ?? '' }}"
     data-isolir-queue-store-url="{{ auth()->user()->hasPermission('customers.isolir_queue.create') ? route('customers.isolir-queue.store') : '' }}"
     data-status-counts-url="{{ route('customers.status-counts') }}"
     {{-- Region yang tampil di HALAMAN INI — channel realtime customers-list.{popId}. --}}
     data-pop-ids="{{ json_encode($customers->pluck('pop_id')->filter()->unique()->values()) }}"></div>
@vite('resources/js/customer-list.js')
<script>
    window.onPageReady(function () {
        var start = function () {
            window.CustomerList.init(document.getElementById('customer-list-config'));
        };
        // Full load: modul (deferred) sudah jalan sebelum onPageReady memanggil
        // ini. Navigasi boost PERTAMA ke halaman ini: modul baru mulai diunduh,
        // jadi tunggu sinyal 'customer-list:ready' dari ujung modulnya.
        if (window.CustomerList) {
            start();
        } else {
            window.addEventListener('customer-list:ready', start, { once: true });
        }
    });
</script>
<script>
@include('customers.partials._network_assignment_js')
</script>
