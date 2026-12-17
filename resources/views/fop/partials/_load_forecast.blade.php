{{-- ══ Perkiraan 7 Hari ke Depan (algoritma bantu gel. 4 §4) ═══════════
     Tiket masuk = PERKIRAAN (rentang); PSB terjadwal = FAKTA. Dipisah tegas
     dan tanpa warna status — ini gambaran, bukan target atau penilaian. --}}
@if(! empty($loadForecast ?? null))
<div data-load-forecast class="flex flex-col gap-3 font-sans">
    <div>
        <h4 class="text-xs font-bold text-text-main uppercase tracking-wider">Perkiraan 7 Hari ke Depan</h4>
        <p class="text-[11px] text-text-muted">Tiket masuk diperkirakan dari pola {{ config('algoritma_bantu.load_forecast.weeks', 8) }} minggu terakhir · PSB terjadwal = data jadwal nyata</p>
    </div>

    <div class="bg-surface border border-border rounded-xl shadow-xs divide-y divide-border">
        @foreach($loadForecast as $row)
        <div class="px-3.5 py-2.5 flex flex-col gap-0.5">
            <span class="text-xs font-bold text-text-main">{{ $row['region'] }}</span>
            <span class="text-[11px] text-text-secondary">
                @if($row['enough_data'])
                    Tiket masuk: ±{{ $row['low'] === $row['high'] ? $row['low'] : $row['low'].'–'.$row['high'] }}
                    @if($row['busiest_day'])
                        (paling ramai: {{ $row['busiest_day'] }})
                    @endif
                @else
                    <span class="text-text-muted">Belum cukup data untuk perkiraan tiket</span>
                @endif
                &middot; PSB sudah terjadwal: {{ $row['psb_scheduled'] }}
            </span>
        </div>
        @endforeach
    </div>
</div>
@endif
