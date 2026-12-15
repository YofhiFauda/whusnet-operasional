{{-- Pembayaran agent yang masih bisa dikoreksi kolektor (rancangan-agent-penagih.md §7.1):
     belum disetor, atau setorannya belum dihitung. Tombol tolak hanya untuk kolektor induk —
     admin menolak lewat halaman Pembayaran yang punya gerbang Region-nya sendiri. --}}
@php $canReject = auth()->user()->hasRole('kolektor'); @endphp
<div class="space-y-3">
    <x-ui.alert variant="neutral" class="rounded-lg">
        Pembayaran yang tercatat agent tapi belum Anda hitung. Kalau ada salah input (pelanggan atau nominal keliru), kembalikan di sini — tagihan pelanggan kembali terbuka dan agent mencatat ulang dengan benar.
    </x-ui.alert>

    @forelse ($correctablePayments as $payment)
        <div class="border border-border rounded-lg p-3.5 space-y-2.5" x-data="{ open: false }">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 text-xs">
                <div class="min-w-0">
                    <div class="font-semibold text-text-main">{{ $payment->customer->full_name ?? '—' }}</div>
                    <div class="text-[11px] text-text-muted font-mono">
                        {{ $payment->payment_number }} &bull; {{ $payment->invoice->invoice_number ?? '—' }} ({{ $payment->invoice?->billing_period ? \App\Support\IndonesianDate::periode($payment->invoice->billing_period) : '—' }})
                        &bull; {{ $payment->collectorDeposit ? 'Disetor '.$payment->collectorDeposit->deposit_number.', menunggu Anda hitung' : 'Belum disetor' }}
                    </div>
                </div>
                <div class="flex items-center gap-3 shrink-0">
                    <span class="font-mono font-semibold">Rp{{ number_format((float) $payment->amount, 0, ',', '.') }}</span>
                    @if ($canReject)
                        <button type="button" @click="open = !open" class="px-2.5 py-1 text-xs font-medium text-rose-600 dark:text-rose-400 hover:bg-rose-500/10 rounded-md transition-colors cursor-pointer">Kembalikan</button>
                    @endif
                </div>
            </div>

            @if ($canReject)
                <form action="{{ route('agent-worksheet.payments.reject', ['agent' => $agent->id, 'payment' => $payment->id]) }}" method="POST"
                      x-show="open" x-cloak class="flex flex-col sm:flex-row gap-2"
                      data-confirm="Kembalikan pembayaran {{ $payment->payment_number }} ({{ $payment->customer->full_name ?? '' }})? Tagihan pelanggan kembali belum dibayar.">
                    @csrf
                    <input type="text" name="reject_reason" required maxlength="1000" placeholder="Alasan (wajib), misal: salah pelanggan, seharusnya Bu Sari"
                           class="flex-1 text-xs px-2.5 py-1.5 border border-border rounded-lg bg-surface text-text-main focus:outline-none focus:border-rose-500">
                    <button type="submit" class="bg-rose-600 hover:bg-rose-700 text-white text-xs font-medium py-1.5 px-4 rounded-lg transition-colors cursor-pointer shrink-0">Kembalikan Pembayaran</button>
                </form>
            @endif
        </div>
    @empty
        <div class="p-8 text-center text-xs text-text-muted border border-border rounded-lg">Tidak ada pembayaran agent yang menunggu Anda hitung.</div>
    @endforelse

    <div>{{ $correctablePayments->links() }}</div>
</div>
