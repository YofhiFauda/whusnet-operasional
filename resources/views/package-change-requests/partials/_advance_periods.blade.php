{{-- Tagihan bulan depan yang sudah terbit (ADHOC-346) — sebulan penuh paket
     baru. Lunas → selisih masuk tagihan Upgrade Paket / deposit; belum lunas →
     dihitung ulang. Data dari CustomerPackageService::previewChange(). --}}
@if(! empty($preview['advance_periods']))
<div class="mt-3 pt-3 border-t border-border">
    <p class="text-[11px] text-text-muted mb-1">Tagihan bulan depan yang sudah terbit (sebulan penuh paket baru)</p>
    <dl class="text-xs divide-y divide-border">
        @foreach($preview['advance_periods'] as $period)
            @php
                if ($period['is_prepaid']) {
                    $effect = $period['sisa_tagih'] > 0
                        ? '+ '.$rupiah($period['sisa_tagih']).' (Upgrade Paket)'
                        : ($period['deposit_baru'] > 0 ? $rupiah($period['deposit_baru']).' → deposit' : 'tidak berubah');
                } else {
                    $effect = $rupiah($period['total_tagihan']).' → '.$rupiah($period['total_baru']);
                }
            @endphp
            {!! $row($period['billing_period'].' · '.$period['invoice_number'].($period['is_prepaid'] ? ' (lunas)' : ' (belum lunas)'), $effect) !!}
        @endforeach
        @if(($preview['surcharge_total'] ?? 0) > 0)
            {!! $row('Total tagihan "Upgrade Paket" (semua periode)', $rupiah($preview['surcharge_total'])) !!}
        @endif
    </dl>
</div>
@endif
