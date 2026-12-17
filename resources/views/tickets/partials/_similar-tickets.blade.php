{{-- Isi panel "Tiket serupa" (algoritma bantu gel. 4 §2). Read-only: nomor
     tiket, potongan keluhan, ringkas penyelesaian. Skor kemiripan sengaja
     tidak ditampilkan. Kosong → pesan netral, bukan error. --}}
@if(empty($similarTickets))
    <p data-similar-empty class="text-xs text-text-muted">Belum ada tiket selesai yang cukup mirip dalam {{ config('algoritma_bantu.similar_tickets.window_days', 60) }} hari terakhir di Region ini.</p>
@else
    <ul data-similar-list class="divide-y divide-border">
        @foreach($similarTickets as $item)
            <li class="py-2.5 first:pt-0 last:pb-0 text-xs leading-relaxed">
                <a href="{{ route('tickets.show', $item['id']) }}" class="font-mono font-semibold text-primary hover:underline">{{ $item['ticket_number'] }}</a>
                <span class="text-text-main">· "{{ $item['snippet'] }}"</span>
                <span class="block text-text-muted">
                    Selesai{{ $item['resolution'] ? ': '.$item['resolution'] : '' }}
                </span>
            </li>
        @endforeach
    </ul>
@endif
