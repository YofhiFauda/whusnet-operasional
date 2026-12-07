{{-- Setoran agent ke kolektor induk (rancangan-agent-penagih.md §6.4).
     Form hitung hanya untuk PENERIMA setoran — service menolak siapa pun selain dia,
     jadi form ini tak dirender untuk admin supaya tak ada tombol yang pasti gagal.
     Hapus buku hanya admin/Owner (agent_worksheet.approve). --}}
@php
    $viewer = auth()->user();
    $canWriteOff = $viewer->hasPermission('agent_worksheet.approve');
@endphp
<div class="space-y-3">
    @forelse ($deposits as $deposit)
        @php $computed = $deposit->computedAmount(); @endphp
        <div class="border border-border rounded-lg overflow-hidden">
            <div class="p-3.5 border-b border-border bg-surface-muted/30 flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <div class="font-mono font-bold text-sm text-text-main">{{ $deposit->deposit_number }}</div>
                    <div class="text-[11px] text-text-muted mt-0.5">
                        Disetor {{ $deposit->submitted_at?->format('d/m/Y H:i') }} &bull; {{ $deposit->payments->count() }} pembayaran
                        @if ($deposit->verified_at)
                            &bull; Dihitung {{ $deposit->verifier->name ?? '-' }} {{ $deposit->verified_at->format('d/m/Y H:i') }}
                        @endif
                    </div>
                </div>
                <span class="px-2.5 py-0.5 rounded-full text-[11px] font-medium bg-surface-muted text-text-main border border-border shrink-0">{{ $deposit->status->label() }}</span>
            </div>

            <div class="p-3.5 grid grid-cols-2 sm:grid-cols-4 gap-3 text-xs">
                <div><div class="text-text-muted text-[10px] uppercase font-semibold">Tercatat</div><div class="font-semibold">Rp{{ number_format($computed, 0, ',', '.') }}</div></div>
                <div><div class="text-text-muted text-[10px] uppercase font-semibold">Uang Fisik</div><div class="font-semibold">{{ $deposit->declared_amount !== null ? 'Rp'.number_format((float) $deposit->declared_amount, 0, ',', '.') : '—' }}</div></div>
                <div><div class="text-text-muted text-[10px] uppercase font-semibold">Selisih</div><div class="font-semibold">{{ $deposit->difference !== null ? 'Rp'.number_format((float) $deposit->difference, 0, ',', '.') : '—' }}</div></div>
                <div><div class="text-text-muted text-[10px] uppercase font-semibold">Catatan</div><div>{{ $deposit->note ?? '—' }}</div></div>
            </div>

            <div class="px-3.5 pb-3.5 text-[11px] text-text-muted">
                Pelanggan: {{ $deposit->payments->map(fn ($p) => $p->customer?->full_name)->filter()->unique()->join(', ') ?: '—' }}
            </div>

            @if ($deposit->status === \App\Enums\DepositStatus::MENUNGGU_VERIFIKASI && (int) $deposit->recipient_id === $viewer->id)
                <form action="{{ route('collector-deposits.verify', $deposit->id) }}" method="POST" class="p-3.5 border-t border-border bg-emerald-500/5 space-y-2.5">
                    @csrf
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                        <div>
                            <label class="block text-[10px] font-semibold uppercase tracking-wider text-text-muted mb-1">Uang Fisik Diterima (Rp)</label>
                            <input type="text" inputmode="decimal" data-rupiah name="declared_amount" value="{{ \App\Helpers\FormatHelper::rupiahInput($computed) }}" required
                                   class="w-full text-xs px-2.5 py-1.5 border border-border rounded-lg bg-surface text-text-main focus:outline-none focus:border-primary font-mono tabular-nums">
                        </div>
                        @if ($openShortfallDeposits->isNotEmpty())
                            <div>
                                <label class="block text-[10px] font-semibold uppercase tracking-wider text-text-muted mb-1">Melunasi Setoran</label>
                                <select name="settles_deposit_id" class="w-full text-xs px-2.5 py-1.5 border border-border rounded-lg bg-surface text-text-main focus:outline-none focus:border-primary">
                                    <option value="">— tidak ada —</option>
                                    @foreach ($openShortfallDeposits as $open)
                                        <option value="{{ $open->id }}">{{ $open->deposit_number }} (sisa Rp{{ number_format($open->outstandingShortfall(), 0, ',', '.') }})</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="block text-[10px] font-semibold uppercase tracking-wider text-text-muted mb-1">Nominal Pelunasan (Rp)</label>
                                <input type="text" inputmode="decimal" data-rupiah name="settlement_amount" value="0"
                                       class="w-full text-xs px-2.5 py-1.5 border border-border rounded-lg bg-surface text-text-main focus:outline-none focus:border-primary font-mono tabular-nums">
                            </div>
                        @endif
                    </div>
                    <div>
                        <label class="block text-[10px] font-semibold uppercase tracking-wider text-text-muted mb-1">Catatan (wajib jika ada selisih)</label>
                        <input type="text" name="note" maxlength="1000" placeholder="misal: uang kurang Rp 20.000, agent janji mengganti besok"
                               class="w-full text-xs px-2.5 py-1.5 border border-border rounded-lg bg-surface text-text-main focus:outline-none focus:border-primary">
                    </div>
                    <div class="flex justify-end">
                        <button type="submit" class="bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-medium py-1.5 px-4 rounded-lg transition-colors cursor-pointer">Verifikasi Setoran Agent</button>
                    </div>
                </form>
            @endif

            @include('collector-worksheet.partials._unverify-form')

            @if ($deposit->status === \App\Enums\DepositStatus::SELISIH && $canWriteOff)
                <form action="{{ route('collector-deposits.write-off', $deposit->id) }}" method="POST"
                      class="p-3.5 border-t border-border bg-rose-500/5 space-y-2"
                      data-confirm="Hapus buku kekurangan {{ $deposit->deposit_number }} sebesar Rp{{ number_format($deposit->outstandingShortfall(), 0, ',', '.') }}? Kerugian diakui dan tidak dapat dibatalkan.">
                    @csrf
                    <div class="flex flex-col sm:flex-row gap-2">
                        <input type="text" name="write_off_reason" required maxlength="1000" placeholder="Alasan penghapusan buku (wajib diisi)..."
                               class="flex-1 text-xs px-2.5 py-1.5 border border-border rounded-lg bg-surface text-text-main focus:outline-none focus:border-rose-500">
                        <button type="submit" class="bg-rose-600 hover:bg-rose-700 text-white text-xs font-medium py-1.5 px-4 rounded-lg transition-colors cursor-pointer shrink-0">Hapus Buku</button>
                    </div>
                </form>
            @endif
        </div>
    @empty
        <div class="p-8 text-center text-xs text-text-muted border border-border rounded-lg">Belum ada setoran dari agent ini.</div>
    @endforelse

    <div>{{ $deposits->links() }}</div>
</div>
