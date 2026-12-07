{{--
    Tab Home | Bisnis di atas laporan yang dipakai dua segmen (Tagihan,
    Pembayaran, Bulanan Admin). Tiap tab = LINK ke URL segmennya sendiri
    (`/reports/*` vs `/business-development/reports/*`), bukan `?segment=`:
    permission dicek per URL, jadi pemegang izin Home tidak bisa membuka
    data Bisnis lewat query string (BillingSegment::fromRoute).

    Param:
      $segment        BillingSegment halaman yang sedang dibuka
      $suffix         nama route tanpa awalan, mis. 'invoices.index'
      $homePermission permission halaman Home yang setara (reports.view / collector_report.view)

    Tab hanya ditampilkan untuk segmen yang boleh dibuka user; kalau cuma
    punya satu izin, tab tidak perlu (judul halaman sudah menyebut segmennya).
    Filter ikut terbawa (request()->query()) supaya pindah tab tidak
    mengosongkan periode/cabang yang sedang dilihat.
--}}
@php
    $tabs = collect(\App\Enums\BillingSegment::cases())
        ->filter(fn ($s) => auth()->user()->hasPermission($s->permission($homePermission)))
        ->values();
@endphp
@if($tabs->count() > 1)
    <div class="mb-4 inline-flex rounded-lg border border-slate-200 dark:border-slate-700 p-1 bg-slate-50 dark:bg-slate-900/40" role="tablist" aria-label="Segmen laporan">
        @foreach($tabs as $tab)
            <a href="{{ route($tab->routeName($suffix), request()->query()) }}"
               role="tab"
               aria-selected="{{ $tab === $segment ? 'true' : 'false' }}"
               class="px-4 py-1.5 text-sm font-semibold rounded-md {{ $tab === $segment ? 'bg-blue-700 text-white' : 'text-slate-600 dark:text-slate-300 hover:bg-white dark:hover:bg-slate-800' }}">{{ $tab->label() }}</a>
        @endforeach
    </div>
@endif
