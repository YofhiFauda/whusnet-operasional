{{-- Isi menu "Aksi ▾" satu kasus Monitoring Isolir — SATU sumber untuk tabel
     desktop & kartu mobile (dulu tombolnya ditulis dua kali dan gampang
     menyimpang). Gerbang tiap aksi SAMA PERSIS dengan tombol lama; gerbang
     aslinya tetap di server (toggleSuspend(), decide(), klaim NOC).

     Dikelompokkan: (1) lihat, (2) keputusan Admin, (3) eksekusi NOC,
     (4) aksi batal — pemisah garis sama seperti menu Aksi Worksheet NOC. --}}
@php
    $item = fn (string $tone) => 'w-full text-left px-3.5 py-2 text-xs font-semibold flex items-center gap-2.5 transition-colors cursor-pointer '.match ($tone) {
        'emerald' => 'text-emerald-600 dark:text-emerald-400 hover:bg-emerald-50 dark:hover:bg-emerald-950/40',
        'amber' => 'text-amber-600 dark:text-amber-400 hover:bg-amber-50 dark:hover:bg-amber-950/40',
        'rose' => 'text-rose-600 dark:text-rose-400 hover:bg-rose-50 dark:hover:bg-rose-950/40',
        'slate' => 'text-slate-600 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-700/60',
        default => 'text-sky-600 dark:text-sky-400 hover:bg-sky-50 dark:hover:bg-sky-950/40',
    };
    $icon = fn (string $path) => '<svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="'.$path.'"/></svg>';

    $isWaiting = in_array($case->status->value, $waitingStatusValues, true);
    $isReady = in_array($case->status->value, $readyStatusValues, true);

    $showDecide = $canDecide && $customer->status === 'active' && $isWaiting;
    $showPullBack = $canDecide && $customer->status === 'active' && $isReady;
    $showIsolir = $canExecuteIsolir && $customer->status === 'active' && $decisionReady($case);
    $showClaimLink = $canViewClaims && $case->pendingPaymentClaim;
    $showClaimCreate = $canClaimPayment && $customer->status === 'suspended' && $case->status === \App\Enums\IsolationCaseStatus::SUSPENDED;
    $showRestore = $canExecuteIsolir && $customer->status === 'suspended';
    $showCancel = $canUnmark && ($isWaiting || $isReady);
@endphp

@if($canViewCustomerDetail || $showClaimLink)
<div class="py-1">
    @if($canViewCustomerDetail)
    <a href="{{ route('customers.show', $customer->id) }}" role="menuitem" class="{{ $item('sky') }}">
        {!! $icon('M15 12a3 3 0 11-6 0 3 3 0 016 0z M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z') !!}
        <span>Detail Pelanggan</span>
    </a>
    @endif
    @if($showClaimLink)
    <a href="{{ route('isolir-payment-claims.show', $case->pendingPaymentClaim->id) }}" role="menuitem" class="{{ $item('amber') }}">
        {!! $icon('M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z') !!}
        <span>Lihat Klaim Bayar NOC</span>
    </a>
    @endif
</div>
@endif

@if($showDecide || $showPullBack)
<div class="py-1">
    @if($showDecide)
    <form action="{{ route('customers.isolir-queue.decide', $case->service_id) }}" method="POST">
        @csrf
        <input type="hidden" name="decision" value="execute">
        <button type="submit" role="menuitem" class="{{ $item('emerald') }}">
            {!! $icon('M5 13l4 4L19 7') !!}
            <span>Eksekusi Isolir</span>
        </button>
    </form>
    <button type="button" role="menuitem" class="{{ $item('amber') }}"
            onclick="openToleransiDialog('{{ route('customers.isolir-queue.decide', $case->service_id) }}', @js($customer->full_name))">
        {!! $icon('M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z') !!}
        <span>Toleransi</span>
    </button>
    @endif
    @if($showPullBack)
    <form action="{{ route('customers.isolir-queue.decide', $case->service_id) }}" method="POST"
          onsubmit="event.preventDefault(); window.confirmAction(@js('Tarik kasus '.$customer->full_name.' balik ke Menunggu Isolir? NOC tidak bisa isolir lagi sampai Admin mengeksekusi ulang.'), this);">
        @csrf
        <input type="hidden" name="decision" value="tolerate">
        <input type="hidden" name="note" value="Ditarik kembali ke Menunggu Isolir dari tab Siap Isolir">
        <button type="submit" role="menuitem" class="{{ $item('slate') }}">
            {!! $icon('M11 17l-5-5m0 0l5-5m-5 5h12') !!}
            <span>Tarik ke Menunggu</span>
        </button>
    </form>
    @endif
</div>
@endif

@if($showIsolir || $showClaimCreate || $showRestore)
<div class="py-1">
    @if($showIsolir)
    <form action="{{ route('customers.toggle-suspend', $customer->id) }}" method="POST"
          onsubmit="event.preventDefault(); window.confirmAction(@js('Isolir layanan pelanggan '.$customer->full_name.'?'), this);">
        @csrf
        <input type="hidden" name="note" value="Isolir Layanan dari Monitoring Isolir">
        <button type="submit" role="menuitem" class="{{ $item('amber') }}">
            {!! $icon('M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636') !!}
            <span>Isolir</span>
        </button>
    </form>
    @endif
    @if($showClaimCreate)
    <a href="{{ route('isolir-payment-claims.create', $case->id) }}" role="menuitem" class="{{ $item('sky') }}">
        {!! $icon('M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z') !!}
        <span>Terima Bayar & Aktifkan</span>
    </a>
    @endif
    @if($showRestore)
    <form action="{{ route('customers.toggle-suspend', $customer->id) }}" method="POST"
          onsubmit="event.preventDefault(); window.confirmAction(@js('Aktifkan kembali layanan pelanggan '.$customer->full_name.'?'), this);">
        @csrf
        <input type="hidden" name="note" value="Aktifkan Kembali dari Monitoring Isolir">
        <button type="submit" role="menuitem" class="{{ $item('emerald') }}">
            {!! $icon('M13 10V3L4 14h7v7l9-11h-7z') !!}
            <span>Aktifkan Kembali</span>
        </button>
    </form>
    @endif
</div>
@endif

@if($showCancel)
<div class="py-1">
    <form action="{{ route('customers.isolir-queue.destroy', $case->service_id) }}" method="POST"
          onsubmit="event.preventDefault(); window.confirmAction(@js('Batalkan kasus isolir '.$customer->full_name.'?'), this);">
        @csrf
        @method('DELETE')
        <button type="submit" role="menuitem" class="{{ $item('rose') }}">
            {!! $icon('M6 18L18 6M6 6l12 12') !!}
            <span>Batalkan Kasus</span>
        </button>
    </form>
</div>
@endif
