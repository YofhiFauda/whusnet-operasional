@extends('layouts.app')

{{-- Klaim Bayar NOC (docs/superpowers/specs/2026-11-30-klaim-bayar-noc-isolir-design.md).
     Halaman create tersendiri (bukan modal) — mutasi + upload bukti; gagal
     validasi harus kembali ke form ini lengkap dengan pesan error. --}}
@section('title', 'Terima Bayar & Aktifkan - Whusnet Operasional')
@section('page_title', 'Terima Bayar & Aktifkan')
@section('breadcrumb_parent', 'Monitoring Isolir')
@section('breadcrumb_parent_url', route('customers.isolir-queue.index', ['tab' => 'diisolir']))

@php
    $rupiah = fn ($v) => 'Rp '.number_format((float) $v, 0, ',', '.');
    $inputClass = 'w-full px-3 py-2 border border-border rounded-lg shadow-2xs focus:ring-2 focus:ring-primary/25 focus:border-primary text-xs bg-surface text-text-main transition-colors';
    $labelClass = 'block text-[10px] font-bold text-text-muted uppercase tracking-wider mb-1.5';
@endphp

@section('content')
<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="text-xl sm:text-2xl font-bold text-text-main tracking-tight">Terima Bayar & Aktifkan</h1>
            <p class="text-xs text-text-muted mt-1">{{ $case->customer->full_name }} · {{ $case->customer->cid }} · Kasus {{ $case->case_number }}</p>
        </div>
        <a href="{{ route('customers.isolir-queue.index', ['tab' => 'diisolir']) }}" class="inline-flex items-center gap-1.5 px-3.5 py-2 border border-border bg-surface hover:bg-surface-muted text-text-secondary rounded-lg transition-colors text-xs font-semibold shadow-2xs">
            Kembali ke Monitoring Isolir
        </a>
    </div>

    <div class="text-xs text-amber-800 dark:text-amber-300 bg-amber-50 dark:bg-amber-500/10 border border-amber-200 dark:border-amber-500/20 rounded-lg px-4 py-3">
        Layanan langsung <strong>diaktifkan kembali</strong> setelah disimpan, tetapi pembayaran <strong>belum sah</strong> dan tagihan
        <strong>belum lunas</strong> sampai admin menyetujui klaim ini. Kalau admin menolak, pelanggan masuk antrean isolir lagi.
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="lg:col-span-2 bg-surface border border-border rounded-xl shadow-2xs overflow-hidden">
            <div class="px-6 py-4 border-b border-border bg-surface-muted/30">
                <h2 class="text-xs font-bold text-text-main uppercase tracking-wider">Data Pembayaran</h2>
            </div>

            {{-- SENGAJA tanpa flag `submitting` Alpine: dialog konfirmasi global
                 (layouts/app) mencegat submit SETELAH handler form jalan — kalau
                 tombol didisable di @submit lalu user tekan "Batal", tombol mati
                 sampai refresh (bug user 2026-11-30). Klik dobel sudah dijaga
                 server (kasus bukan lagi SUSPENDED ⇒ klaim kedua ditolak). --}}
            <form action="{{ route('isolir-payment-claims.store', $case->id) }}" method="POST" enctype="multipart/form-data" class="p-6 space-y-5"
                  data-confirm="Layanan {{ $case->customer->full_name }} akan langsung diaktifkan kembali. Pembayaran baru sah setelah disetujui admin. Lanjutkan?"
                  x-data="{ method: @js(old('payment_method', 'cash')) }">
                @csrf

                <div>
                    <label for="amount" class="{{ $labelClass }}">Nominal Diterima <span class="text-rose-600">*</span></label>
                    {{-- type="text" + data-rupiah: browser number input menolak titik ribuan
                         (lihat komentar di layouts/app). Nilai dikembalikan ke angka polos saat submit. --}}
                    <div class="relative">
                        <span class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none font-mono text-xs font-bold text-text-muted">Rp</span>
                        <input type="text" inputmode="decimal" name="amount" id="amount" data-rupiah required
                               value="{{ old('amount', \App\Helpers\FormatHelper::rupiahInput($outstanding)) }}"
                               class="{{ $inputClass }} pl-9 font-mono font-bold">
                    </div>
                    <p class="text-[11px] text-text-muted mt-1">Wajib sama dengan sisa tagihan kasus: <span class="font-mono font-semibold">{{ $rupiah($outstanding) }}</span>.</p>
                    @error('amount')<p class="text-[11px] text-rose-600 mt-1">{{ $message }}</p>@enderror
                </div>

                <div>
                    <span class="{{ $labelClass }}">Metode</span>
                    <div class="flex gap-3">
                        @foreach($methods as $method)
                        <label class="flex items-center gap-2 px-3 py-2 border border-border rounded-lg text-xs cursor-pointer has-[:checked]:border-primary has-[:checked]:bg-primary/5">
                            <input type="radio" name="payment_method" value="{{ $method->value }}" x-model="method">
                            {{ $method->label() }}
                        </label>
                        @endforeach
                    </div>
                    @error('payment_method')<p class="text-[11px] text-rose-600 mt-1">{{ $message }}</p>@enderror
                </div>

                <div x-show="method === 'transfer'" x-cloak class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="bank_account_id" class="{{ $labelClass }}">Rekening Tujuan</label>
                        <select name="bank_account_id" id="bank_account_id" class="{{ $inputClass }}">
                            <option value="">— Pilih rekening —</option>
                            @foreach($bankAccounts as $account)
                            <option value="{{ $account->id }}" @selected((string) old('bank_account_id') === (string) $account->id)>{{ $account->bank_name }} · {{ $account->account_number }}</option>
                            @endforeach
                        </select>
                        @error('bank_account_id')<p class="text-[11px] text-rose-600 mt-1">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="sender_name" class="{{ $labelClass }}">Nama Pengirim</label>
                        <input type="text" name="sender_name" id="sender_name" value="{{ old('sender_name') }}" class="{{ $inputClass }}">
                    </div>
                </div>

                <div>
                    <label for="received_at" class="{{ $labelClass }}">Waktu Uang Diterima</label>
                    <input type="datetime-local" name="received_at" id="received_at" required max="{{ now()->format('Y-m-d\TH:i') }}"
                           value="{{ old('received_at', now()->format('Y-m-d\TH:i')) }}" class="{{ $inputClass }} font-mono">
                    @error('received_at')<p class="text-[11px] text-rose-600 mt-1">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label for="proof" class="{{ $labelClass }}">Bukti <span x-show="method === 'transfer'">(wajib untuk transfer)</span><span x-show="method !== 'transfer'">(opsional)</span></label>
                    <input type="file" name="proof" id="proof" accept="image/*,application/pdf" class="{{ $inputClass }}">
                    @error('proof')<p class="text-[11px] text-rose-600 mt-1">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label for="notes" class="{{ $labelClass }}">Catatan</label>
                    <textarea name="notes" id="notes" rows="3" class="{{ $inputClass }}" placeholder="Mis. pelanggan transfer jam 21.30, konfirmasi via WA">{{ old('notes') }}</textarea>
                    @error('notes')<p class="text-[11px] text-rose-600 mt-1">{{ $message }}</p>@enderror
                </div>

                <div class="flex justify-end">
                    <button type="submit" class="px-4 py-2 text-xs font-bold uppercase tracking-wider text-white bg-emerald-600 hover:bg-emerald-700 rounded-lg transition-colors cursor-pointer">
                        Simpan & Aktifkan Layanan
                    </button>
                </div>
            </form>
        </div>

        <div class="bg-surface border border-border rounded-xl shadow-2xs overflow-hidden h-fit">
            <div class="px-6 py-4 border-b border-border bg-surface-muted/30">
                <h2 class="text-xs font-bold text-text-main uppercase tracking-wider">Tagihan yang Dilunasi</h2>
            </div>
            <ul class="divide-y divide-border">
                @foreach($invoices as $invoice)
                <li class="px-6 py-3 flex items-center justify-between text-xs">
                    <span><span class="font-mono">{{ $invoice->invoice_number }}</span><br><span class="text-text-muted">Periode {{ \App\Support\IndonesianDate::periode($invoice->billing_period) }}</span></span>
                    <span class="font-mono font-semibold">{{ $rupiah($invoice->remaining_amount) }}</span>
                </li>
                @endforeach
                <li class="px-6 py-3 flex items-center justify-between text-xs font-bold">
                    <span>Total</span>
                    <span class="font-mono">{{ $rupiah($outstanding) }}</span>
                </li>
            </ul>
        </div>
    </div>
</div>
@endsection
