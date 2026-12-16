{{--
    Badge "setoran baru" — jumlah setoran yang masuk sejak penonton terakhir
    membuka tab Setoran petugas ini (CollectorDepositSeenService). Hilang
    begitu tab dibuka; BUKAN antrean verifikasi (itu badge sidebar).

    `label` = true → "2 setoran baru" (dipakai di daftar petugas, tempat angka
    polos membingungkan: angka apa?). Default angka saja (dipakai di tab, yang
    konteksnya sudah jelas dari nama tab "Setoran").
--}}
@if (($count ?? 0) > 0)
    <span data-new-deposit-badge
          title="{{ $count }} setoran baru sejak terakhir Anda membuka tab Setoran"
          class="inline-flex items-center justify-center shrink-0 min-w-[1.25rem] rounded-full bg-rose-500 px-1.5 py-0.5 text-[10px] font-bold leading-none text-white tabular-nums">{{ $count > 99 ? '99+' : $count }}@if ($label ?? false) setoran baru @endif</span>
@endif
