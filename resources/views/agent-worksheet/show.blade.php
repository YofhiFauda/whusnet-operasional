@extends('layouts.app')

@section('title', 'Agent: ' . $agent->name . ' - Whusnet Operasional')
@section('page_title', $agent->name)

@section('content')
    @include('partials.collector-realtime', ['channels' => $activityChannels, 'audiens' => 'admin'])

@php
    $tabs = ['pembayaran' => 'Tagihan', 'sudah_bayar' => 'Sudah Bayar', 'setoran' => 'Setoran', 'kunjungan' => 'Kunjungan', 'assign' => 'Atur Pelanggan'];
    $backUrl = auth()->user()->isCollector()
        ? route('agent-worksheet.index')
        : route('collector-worksheet.show', ['collector' => $agent->parent_collector_id, 'tab' => 'assign']);
@endphp
<div class="space-y-4 max-w-full pb-16" id="live-content">
    <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-3">
        <div class="space-y-1 min-w-0">
            <h1 class="text-lg sm:text-xl font-bold text-text-main tracking-tight leading-tight">Agent — {{ $agent->name }}</h1>
            <p class="text-xs text-text-muted leading-normal">Kolektor induk: <strong class="text-text-main">{{ $kolektor->name ?? '—' }}</strong></p>
        </div>
        <a href="{{ $backUrl }}" class="inline-flex items-center gap-1.5 px-3 py-1.5 border border-border bg-surface hover:bg-surface-muted text-text-main rounded-lg transition-colors text-xs font-medium shadow-xs shrink-0">
            Kembali
        </a>
    </div>

    @if ($errors->any())
        <x-ui.alert variant="error" title="Aksi Ditolak" class="rounded-lg">
            @foreach ($errors->all() as $error)
                <div>{{ $error }}</div>
            @endforeach
        </x-ui.alert>
    @endif

    {{-- Pesan sukses tampil sebagai toast global (components/toast). --}}

    <div class="bg-surface border border-border rounded-lg overflow-hidden shadow-xs">
        {{-- Dua angka uang agent, sengaja dipisah (saldo di tangan vs kewajiban kurang setor). --}}
        <div class="p-4 border-b border-border grid grid-cols-2 gap-3 text-xs">
            <div>
                <div class="text-text-muted">Saldo belum disetor</div>
                <div class="text-base font-bold text-text-main">Rp{{ number_format($balance, 0, ',', '.') }}</div>
                @if ($canDepositForAgent)
                    {{-- Cadangan bila agent tak bisa membuka aplikasinya. Setoran tetap
                         ke kolektor induk, yang menghitung uangnya. --}}
                    <form action="{{ route('agent-worksheet.deposit', $agent->id) }}" method="POST" class="mt-1.5"
                          data-confirm="Setorkan seluruh saldo {{ $agent->name }} sebesar Rp{{ number_format($balance, 0, ',', '.') }} atas nama dia ke kolektor induk {{ $kolektor->name ?? '' }}? Pakai ini HANYA kalau agentnya tak bisa menyetor sendiri.">
                        @csrf
                        <input type="hidden" name="idempotency_key" value="{{ \Illuminate\Support\Str::uuid() }}">
                        <button type="submit" class="text-[11px] font-medium text-primary hover:underline cursor-pointer">Setor atas nama agent</button>
                    </form>
                @endif
            </div>
            <div>
                <div class="text-text-muted">Kurang setor</div>
                <div class="text-base font-bold {{ $outstandingShortfall > 0 ? 'text-rose-600 dark:text-rose-400' : 'text-text-main' }}">Rp{{ number_format($outstandingShortfall, 0, ',', '.') }}</div>
            </div>
        </div>

        <nav class="px-4 border-b border-border flex gap-5 text-xs overflow-x-auto">
            @foreach ($tabs as $key => $label)
                <a href="{{ route('agent-worksheet.show', ['agent' => $agent->id, 'tab' => $key]) }}"
                   class="py-3 font-semibold border-b-2 -mb-px transition-colors shrink-0 inline-flex items-center gap-1.5 {{ $tab === $key ? 'border-primary text-primary' : 'border-transparent text-text-muted hover:text-text-main' }}">
                    {{ $label }}
                    @if ($key === 'setoran')
                        @include('partials.new-deposit-badge', ['count' => $newDepositCount])
                    @endif
                </a>
            @endforeach
        </nav>

        <div class="p-4">
            @if ($tab === 'pembayaran')
                <div class="border border-border rounded-lg overflow-hidden">
                    <table class="w-full text-xs">
                        <thead class="bg-surface-muted/40 text-text-muted">
                            <tr>
                                <th class="text-left p-2.5 font-semibold">Pelanggan</th>
                                <th class="text-left p-2.5 font-semibold">Tagihan</th>
                                <th class="text-left p-2.5 font-semibold">Periode</th>
                                <th class="text-right p-2.5 font-semibold">Sisa</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border">
                            @forelse ($invoices as $invoice)
                                <tr>
                                    <td class="p-2.5 text-text-main">{{ $invoice->customer->full_name ?? '—' }}</td>
                                    <td class="p-2.5 font-mono text-text-muted">{{ $invoice->invoice_number }}</td>
                                    <td class="p-2.5 text-text-muted">{{ \App\Support\IndonesianDate::periode($invoice->billing_period) }}</td>
                                    <td class="p-2.5 text-right text-text-main">Rp{{ number_format((float) $invoice->remaining_amount, 0, ',', '.') }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="p-8 text-center text-text-muted">Tidak ada tunggakan pelanggan agent ini.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="mt-3">{{ $invoices->links() }}</div>

            @elseif ($tab === 'sudah_bayar')
                @include('agent-worksheet.partials.sudah-bayar')

            @elseif ($tab === 'setoran')
                @include('agent-worksheet.partials.setoran')

            @elseif ($tab === 'kunjungan')
                <div class="border border-border rounded-lg overflow-hidden">
                    <table class="w-full text-xs">
                        <thead class="bg-surface-muted/40 text-text-muted">
                            <tr>
                                <th class="text-left p-2.5 font-semibold">Pelanggan</th>
                                <th class="text-right p-2.5 font-semibold">Tunggakan</th>
                                <th class="text-right p-2.5 font-semibold">Kunjungan gagal</th>
                                <th class="text-right p-2.5 font-semibold">Total kunjungan</th>
                                <th class="text-left p-2.5 font-semibold">Terakhir</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border">
                            @forelse ($aging as $customer)
                                <tr class="{{ $customer->kunjungan_gagal >= 3 ? 'bg-rose-500/5' : '' }}">
                                    <td class="p-2.5 text-text-main">{{ $customer->full_name }}</td>
                                    <td class="p-2.5 text-right">Rp{{ number_format((float) $customer->tunggakan, 0, ',', '.') }}</td>
                                    <td class="p-2.5 text-right">{{ $customer->kunjungan_gagal }}</td>
                                    <td class="p-2.5 text-right">{{ $customer->kunjungan_total }}</td>
                                    <td class="p-2.5 text-text-muted">{{ $customer->terakhir_dikunjungi ?? '—' }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="p-8 text-center text-text-muted">Belum ada pelanggan tertunggak.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="mt-3">{{ $aging->links() }}</div>

            @else
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 items-start">
                    <div class="border border-border rounded-lg overflow-hidden">
                        <div class="p-3.5 border-b border-border bg-surface-muted/30">
                            <h3 class="text-xs font-semibold text-text-main uppercase tracking-wider">Pelanggan Agent Ini ({{ $assignedCustomers->total() }})</h3>
                        </div>
                        <div class="divide-y divide-border max-h-[32rem] overflow-y-auto custom-scrollbar">
                            @forelse ($assignedCustomers as $customer)
                                <div class="p-3 flex items-center justify-between gap-3">
                                    <div class="min-w-0">
                                        <div class="font-semibold text-xs text-text-main truncate">{{ $customer->full_name }}</div>
                                        <div class="text-[10px] text-text-muted font-mono mt-0.5">{{ $customer->cid ?? $customer->customer_code }} &bull; {{ $customer->pop->name ?? '-' }}</div>
                                    </div>
                                    <form action="{{ route('agent-worksheet.release', ['agent' => $agent->id, 'customer' => $customer->id]) }}" method="POST"
                                          data-confirm="Lepas {{ $customer->full_name }} dari agent {{ $agent->name }}?">
                                        @csrf
                                        <button type="submit" class="px-2.5 py-1 text-xs font-medium text-rose-600 dark:text-rose-400 hover:bg-rose-500/10 rounded-md transition-colors cursor-pointer">Lepas</button>
                                    </form>
                                </div>
                            @empty
                                <div class="p-8 text-center text-xs text-text-muted">Belum ada pelanggan untuk agent ini.</div>
                            @endforelse
                        </div>
                        <div class="p-3 border-t border-border">{{ $assignedCustomers->links() }}</div>
                    </div>

                    <div class="border border-border rounded-lg overflow-hidden">
                        <div class="p-3.5 border-b border-border bg-surface-muted/30">
                            <h3 class="text-xs font-semibold text-text-main uppercase tracking-wider">Pelanggan {{ $kolektor->name ?? 'Kolektor' }} yang Belum Dibagikan</h3>
                        </div>
                        <div class="p-4 space-y-3">
                            <form action="{{ route('agent-worksheet.show', $agent->id) }}" method="GET" class="flex gap-2">
                                <input type="hidden" name="tab" value="assign">
                                <div class="relative flex-1">
                                    <input type="text" name="search" value="{{ $search }}" placeholder="Cari nama, kode, atau CID..."
                                           class="w-full text-xs pl-8 pr-3 py-2 border border-border rounded-lg bg-surface text-text-main focus:outline-none focus:border-primary">
                                    <svg class="w-3.5 h-3.5 text-text-muted absolute left-2.5 top-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                                </div>
                                <button type="submit" class="bg-primary hover:bg-primary-hover text-white text-xs font-medium py-2 px-3.5 rounded-lg transition-colors cursor-pointer">Cari</button>
                            </form>

                            {{-- "Pilih semua" sebatas halaman ini (50 baris): server hanya
                                 menerima id yang benar-benar dilihat dan dicentang. --}}
                            <form action="{{ route('agent-worksheet.assign', $agent->id) }}" method="POST" class="space-y-3"
                                  x-data="{
                                      jumlah: 0,
                                      semua: false,
                                      kotak() { return Array.from(this.$root.querySelectorAll('input[data-candidate]')); },
                                      hitung() {
                                          this.jumlah = this.kotak().filter(c => c.checked).length;
                                          this.semua = this.jumlah > 0 && this.jumlah === this.kotak().length;
                                      },
                                      pilihSemua(nilai) { this.kotak().forEach(c => c.checked = nilai); this.hitung(); },
                                  }"
                                  x-init="hitung()">
                                @csrf
                                @if ($candidates->isNotEmpty())
                                    <label class="flex items-center gap-2 text-xs font-semibold text-text-main cursor-pointer">
                                        <input type="checkbox" :checked="semua" @change="pilihSemua($event.target.checked)"
                                               class="rounded border-border text-primary focus:ring-primary cursor-pointer">
                                        <span>Pilih semua di halaman ini ({{ $candidates->count() }})</span>
                                    </label>
                                @endif
                                <div class="divide-y divide-border max-h-80 overflow-y-auto border border-border rounded-lg custom-scrollbar">
                                    @forelse ($candidates as $customer)
                                        <label class="px-3.5 py-2.5 flex items-center gap-3 hover:bg-surface-muted/40 cursor-pointer transition-colors">
                                            <input type="checkbox" name="customer_ids[]" value="{{ $customer->id }}" data-candidate @change="hitung()" class="rounded border-border text-primary focus:ring-primary">
                                            <div class="min-w-0">
                                                <div class="text-xs font-semibold text-text-main truncate">{{ $customer->full_name }}</div>
                                                <div class="text-[10px] text-text-muted">{{ $customer->cid ?? $customer->customer_code }} &bull; {{ $customer->pop->name ?? '-' }}</div>
                                            </div>
                                        </label>
                                    @empty
                                        <div class="px-4 py-8 text-center text-xs text-text-muted">Semua pelanggan kolektor sudah dibagikan, atau tak ada yang cocok.</div>
                                    @endforelse
                                </div>
                                @if ($candidates->isNotEmpty())
                                    <button type="submit" class="w-full bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-medium py-2 rounded-lg transition-colors cursor-pointer">
                                        Assign Terpilih ke {{ $agent->name }} <span x-show="jumlah > 0" x-cloak>(<span x-text="jumlah"></span>)</span>
                                    </button>
                                @endif
                                <div>{{ $candidates->links() }}</div>
                            </form>
                        </div>
                    </div>
                </div>
            @endif
        </div>
    </div>
</div>
@endsection
