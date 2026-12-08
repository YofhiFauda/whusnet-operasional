{{-- Tanggal permintaan pelanggan + riwayat gantinya.
     $date (Carbon|null), $history (Collection<AuditLog>), $changeUrl (string|null: kosong = hanya lihat). --}}
@php
    $changeUrl = $changeUrl ?? null;
    $formatDate = fn (?string $value): string => $value ? \App\Support\IndonesianDate::date(\Illuminate\Support\Carbon::parse($value)) : '—';
@endphp
@if($date || $history->isNotEmpty() || $changeUrl)
    <div x-data="{ open: {{ $errors->has('client_request_date') || $errors->has('client_request_reason') ? 'true' : 'false' }} }"
         class="rounded-lg border border-border bg-surface p-4 space-y-3 text-xs">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <span class="font-bold text-text-secondary">Tanggal permintaan pelanggan:</span>
                <span class="font-mono font-bold text-text-main">{{ $date ? \App\Support\IndonesianDate::date($date) : 'Belum ada' }}</span>
            </div>
            @if($changeUrl)
                <button type="button" @click="open = !open" class="btn-secondary text-xs cursor-pointer">Ganti Tanggal</button>
            @endif
        </div>

        @if($changeUrl)
            <form x-show="open" x-cloak method="POST" action="{{ $changeUrl }}" class="grid gap-3 sm:grid-cols-[auto_1fr_auto] sm:items-end">
                @csrf
                @method('PUT')
                <label class="block">
                    <span class="block font-semibold text-text-secondary mb-1">Tanggal baru</span>
                    <input type="date" name="client_request_date" required min="{{ now()->toDateString() }}"
                           value="{{ old('client_request_date', $date?->toDateString()) }}"
                           class="rounded-lg border border-border bg-surface px-2.5 py-1.5 text-text-main font-mono">
                </label>
                <label class="block">
                    <span class="block font-semibold text-text-secondary mb-1">Alasan <span class="text-error">*</span></span>
                    <input type="text" name="client_request_reason" required maxlength="500" value="{{ old('client_request_reason') }}"
                           class="w-full rounded-lg border border-border bg-surface px-2.5 py-1.5 text-text-main">
                </label>
                <button type="submit" class="btn-primary text-xs cursor-pointer">Simpan Tanggal</button>
            </form>
            @error('client_request_date')<p class="text-error">{{ $message }}</p>@enderror
            @error('client_request_reason')<p class="text-error">{{ $message }}</p>@enderror
        @endif

        @if($history->isNotEmpty())
            <ul class="space-y-1 border-t border-border pt-2 text-text-muted">
                @foreach($history as $log)
                    <li>
                        <span class="font-mono">{{ $formatDate($log->old_values['client_request_date'] ?? null) }} → {{ $formatDate($log->new_values['client_request_date'] ?? null) }}</span>
                        · {{ $log->user?->name ?? 'Sistem' }}
                        · {{ \App\Support\IndonesianDate::dateTime($log->created_at) }}
                        @if(! empty($log->new_values['reason'])) · {{ $log->new_values['reason'] }} @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
@endif
