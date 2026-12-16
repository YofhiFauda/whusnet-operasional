{{--
    Riwayat setoran kas SENDIRI — pandangan PENYETOR, isi tab "Riwayat Setoran
    Kas" Worksheet Admin.

    Ada DUA tingkat rincian di modul ini, dan bedanya bukan estetika melainkan
    kewenangan (docs/plan/kolektor/analisa-setoran-kas-admin.md §10):

      - PENYETOR (admin, `cash_deposit.create`) → berkas ini. Pertanyaannya
        cuma "setoran saya sudah diperiksa belum, hasilnya apa". Tidak memuat
        nama pelanggan, nama kolektor, maupun kas orang lain. (Dikonfirmasi
        ulang user 2026-12-16 saat riwayat dipindah ke tab sendiri.)
      - PEMERIKSA (Owner/atasan, `cash_deposit.view`) → halaman `/cash-deposits`.

    Dulu panel lipat 5 baris di atas halaman — begitu setoran banyak,
    menumpuk dan tak bisa dicari. Kini tab sendiri, 20 baris per halaman,
    berfilter periode untuk audit.

    Parameter: $riwayat (LengthAwarePaginator<CashDeposit>), $filter, $rekap
--}}
<div class="space-y-4">
    @include('partials.cash-deposit-history-filter', [
        'filter' => $filter,
        'rekap' => $rekap,
        'action' => route('collector-worksheet.index'),
        'tabValue' => 'riwayat_kas',
        'resetUrl' => route('collector-worksheet.index', ['tab' => 'riwayat_kas']),
    ])

    <div class="bg-white dark:bg-slate-800/90 border border-slate-200/80 dark:border-slate-700/80 rounded-2xl overflow-hidden">
        <div class="px-4 sm:px-5 py-3 border-b border-slate-100 dark:border-slate-700/80">
            <h3 class="text-sm font-bold text-slate-900 dark:text-slate-100">Riwayat Setoran Kas Anda</h3>
            <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Uang yang Anda serahkan ke Owner/bank beserta hasil pemeriksaannya.</p>
        </div>

        <div class="divide-y divide-slate-100 dark:divide-slate-700/60">
            @forelse ($riwayat as $setoran)
                @php($tercatat = $setoran->computedAmount())
                <div class="px-4 sm:px-5 py-3 flex items-start justify-between gap-3 hover:bg-slate-50/40 dark:hover:bg-slate-700/10 transition-colors">
                    <div class="min-w-0">
                        <div class="flex items-center gap-2 flex-wrap">
                            <span class="font-mono text-xs font-bold text-slate-900 dark:text-slate-100">{{ $setoran->deposit_number }}</span>
                            <span class="text-[10px] font-semibold px-2 py-0.5 rounded-lg {{ $setoran->status->badgeClasses() }}">
                                {{ $setoran->status->label() }}
                            </span>
                        </div>
                        <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-1">
                            {{ $setoran->channel?->label() ?? '—' }}
                            @if ($setoran->bank_name)
                                · {{ $setoran->bank_name }}
                            @endif
                            @if ($setoran->reference_no)
                                · Ref <span class="font-mono">{{ $setoran->reference_no }}</span>
                            @endif
                            · {{ $setoran->submitted_at?->translatedFormat('d/m/Y H:i') }}
                        </div>
                        @if ($setoran->verifier)
                            <div class="text-[11px] text-slate-400 mt-0.5">Diperiksa {{ $setoran->verifier->name }} · {{ $setoran->verified_at?->format('d/m/Y H:i') }}</div>
                        @endif
                        @if ($setoran->note)
                            <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-1 italic">{{ $setoran->note }}</p>
                        @endif
                        @if ($setoran->proof_path)
                            <a href="{{ route('cash-deposits.download', $setoran->id) }}" hx-boost="false"
                               class="inline-block mt-1 text-[11px] font-semibold text-sky-600 dark:text-sky-400 hover:underline">Unduh bukti</a>
                        @endif
                    </div>

                    <div class="text-right shrink-0">
                        <div class="font-mono text-sm font-bold text-slate-900 dark:text-slate-100">
                            Rp {{ number_format($tercatat, 0, ',', '.') }}
                        </div>
                        <div class="text-[10px] text-slate-400">tercatat sistem</div>
                        @if ($setoran->status->isVerified())
                            <div class="font-mono text-[11px] text-slate-600 dark:text-slate-300 mt-1">
                                Diterima: Rp {{ number_format((float) $setoran->declared_amount, 0, ',', '.') }}
                            </div>
                            @if (! \App\Support\Money::isZero($setoran->difference))
                                {{-- Selisih ditampilkan apa adanya ke penyetor: ini
                                     kewajiban (atau kelebihan) yang menyangkut dirinya
                                     langsung, bukan temuan internal pemeriksa. --}}
                                <div class="font-mono text-[11px] font-bold {{ (float) $setoran->difference < 0 ? 'text-red-600 dark:text-red-400' : 'text-sky-600 dark:text-sky-400' }}">
                                    Selisih Rp {{ number_format(abs((float) $setoran->difference), 0, ',', '.') }}
                                    ({{ (float) $setoran->difference < 0 ? 'kurang' : 'lebih' }})
                                </div>
                            @endif
                        @endif
                    </div>
                </div>
            @empty
                <div class="px-4 sm:px-5 py-10 text-center">
                    <p class="text-xs font-semibold text-slate-700 dark:text-slate-300">Tidak Ada Setoran Kas</p>
                    <p class="text-xs text-slate-400 dark:text-slate-500 mt-1">Tidak ada setoran pada periode / filter ini.</p>
                </div>
            @endforelse
        </div>

        @if ($riwayat->hasPages())
            <div class="px-4 sm:px-5 py-3 border-t border-slate-100 dark:border-slate-700/80 bg-slate-50/30 dark:bg-slate-800/10">
                {{ $riwayat->links() }}
            </div>
        @endif
    </div>
</div>
