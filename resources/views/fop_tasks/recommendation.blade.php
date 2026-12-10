@extends('layouts.app')

@section('title', 'Rekomendasi Teknisi — ' . $fopTask->task_number)

@section('content')
@php
    $status = $fopTask->recommendation_status;
    $statusBadge = match ($status) {
        \App\Enums\TechnicianRecommendationStatus::MENUNGGU => 'bg-amber-50 dark:bg-amber-900/20 text-amber-700 dark:text-amber-400 border-amber-200 dark:border-amber-800',
        \App\Enums\TechnicianRecommendationStatus::DISETUJUI => 'bg-green-50 dark:bg-green-900/20 text-green-700 dark:text-green-400 border-green-200 dark:border-green-800',
        default => 'bg-red-50 dark:bg-red-900/20 text-red-700 dark:text-red-400 border-red-200 dark:border-red-800',
    };
    $ticket = $fopTask->ticket;
    $activeAction = $errors->has('reason') ? 'reject' : ($errors->any() ? 'approve' : null);
@endphp
<div class="px-4 py-6 max-w-4xl mx-auto space-y-5" x-data="{ action: @js($activeAction) }">

    <nav class="flex items-center gap-1.5 text-xs text-slate-500 dark:text-slate-400 font-ui">
        <a href="{{ route('fop-tasks.index') }}" class="hover:text-blue-600 transition-colors">Task FOP</a>
        <svg class="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" /></svg>
        <span class="font-mono">{{ $fopTask->task_number }}</span>
        <svg class="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" /></svg>
        <span>Rekomendasi Teknisi</span>
    </nav>

    <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-3">
        <div>
            <span class="inline-block px-1.5 py-0.5 rounded text-[10px] font-medium border font-ui mb-1.5 {{ $statusBadge }}">{{ $status->label() }}</span>
            <h1 class="text-xl font-bold text-slate-900 dark:text-slate-100 tracking-tight font-ui">{{ $fopTask->tugas }}</h1>
            <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5 font-mono">
                {{ $fopTask->task_number }}@if($ticket) · {{ $ticket->ticket_number }}@endif · {{ $fopTask->pop?->name ?? '—' }}
            </p>
        </div>
        <a href="{{ route('fop-tasks.history.show', $fopTask) }}" class="text-xs font-semibold text-blue-600 hover:underline">Lihat detail & riwayat task →</a>
    </div>

    @if(session('success'))
        <div class="rounded border border-green-200 dark:border-green-800 bg-green-50 dark:bg-green-900/20 px-4 py-3 text-xs text-green-700 dark:text-green-400">{{ session('success') }}</div>
    @endif
    @if($errors->any())
        <div class="rounded border border-red-200 dark:border-red-800 bg-red-50 dark:bg-red-900/20 px-4 py-3 text-xs text-red-700 dark:text-red-400 space-y-0.5">
            @foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach
        </div>
    @endif

    {{-- Isi rekomendasi --}}
    <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded shadow-sm overflow-hidden">
        <div class="px-4 py-2.5 border-b border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/50">
            <h2 class="text-xs font-semibold text-slate-700 dark:text-slate-300 uppercase tracking-wider font-ui">Usulan NOC</h2>
        </div>
        <div class="grid grid-cols-2 sm:grid-cols-4 gap-4 p-4 text-[11px] font-ui">
            <div>
                <p class="text-slate-400 uppercase tracking-wider text-[10px] mb-0.5">Direkomendasikan oleh</p>
                <p class="font-medium text-slate-800 dark:text-slate-200">{{ $fopTask->recommender?->name ?? '—' }}</p>
            </div>
            <div>
                <p class="text-slate-400 uppercase tracking-wider text-[10px] mb-0.5">Waktu</p>
                <p class="font-medium text-slate-800 dark:text-slate-200">{{ $fopTask->recommended_at?->format('d/m/Y H:i') ?? '—' }}</p>
            </div>
            <div>
                <p class="text-slate-400 uppercase tracking-wider text-[10px] mb-0.5">Tanggal usulan</p>
                <p class="font-medium text-slate-800 dark:text-slate-200">{{ $fopTask->recommended_task_date ? \App\Support\IndonesianDate::date($fopTask->recommended_task_date) : '—' }}</p>
            </div>
            <div>
                <p class="text-slate-400 uppercase tracking-wider text-[10px] mb-0.5">Keluhan</p>
                <p class="font-medium text-slate-800 dark:text-slate-200">{{ \Illuminate\Support\Str::limit($fopTask->issue, 80) }}</p>
            </div>
        </div>

        @if($status !== \App\Enums\TechnicianRecommendationStatus::MENUNGGU)
            <div class="border-t border-slate-200 dark:border-slate-700 px-4 py-3 text-[11px] text-slate-600 dark:text-slate-300">
                Ditinjau {{ $fopTask->recommendationReviewer?->name ?? 'sistem' }} · {{ $fopTask->recommendation_reviewed_at?->format('d/m/Y H:i') ?? '—' }}
                @if($fopTask->recommendation_reject_reason)
                    <span class="block mt-1">Alasan: <span class="font-semibold">{{ $fopTask->recommendation_reject_reason }}</span></span>
                @endif
            </div>
        @endif
    </div>

    {{-- Teknisi usulan + ketersediaan pada tanggal yang ditinjau --}}
    <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded shadow-sm overflow-hidden">
        <div class="px-4 py-2.5 border-b border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/50 flex flex-wrap items-center justify-between gap-2">
            <h2 class="text-xs font-semibold text-slate-700 dark:text-slate-300 uppercase tracking-wider font-ui">Teknisi Usulan</h2>
            @if($canReview)
                <form method="GET" action="{{ route('fop-tasks.recommendation.show', $fopTask) }}" class="flex items-center gap-2 text-[11px]">
                    <label for="review-date" class="text-slate-500">Cek ketersediaan tanggal</label>
                    <input id="review-date" type="date" name="date" value="{{ $reviewDate }}" min="{{ now()->toDateString() }}"
                        class="rounded border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 px-2 py-1 text-[11px]">
                    <button type="submit" class="px-2.5 py-1 rounded border border-slate-300 dark:border-slate-600 font-semibold hover:bg-slate-100 dark:hover:bg-slate-700">Cek</button>
                </form>
            @endif
        </div>
        <ul class="divide-y divide-slate-100 dark:divide-slate-700 text-[11px] font-ui">
            @forelse($recommendedTechnicians as $technician)
                @php $load = $workload->get($technician->id); @endphp
                <li class="px-4 py-2.5 flex items-center justify-between gap-3">
                    <span class="font-medium text-slate-800 dark:text-slate-200">{{ $technician->name }}</span>
                    @if(! $load)
                        <span class="px-1.5 py-0.5 rounded border text-[10px] bg-red-50 text-red-700 border-red-200">Tidak aktif / bukan teknisi lagi</span>
                    @elseif($load['task_count'] === 0)
                        <span class="px-1.5 py-0.5 rounded border text-[10px] bg-green-50 text-green-700 border-green-200">Standby (0 task)</span>
                    @else
                        <span class="px-1.5 py-0.5 rounded border text-[10px] bg-amber-50 text-amber-700 border-amber-200"
                              title="{{ implode(', ', $load['task_numbers']) }}">
                            {{ $load['task_count'] }} task lain pada {{ \App\Support\IndonesianDate::date($reviewDate) }}
                        </span>
                    @endif
                </li>
            @empty
                <li class="px-4 py-2.5 text-slate-500">Teknisi usulan sudah tidak ditemukan.</li>
            @endforelse
        </ul>
    </div>

    {{-- Keputusan FOP (inline toggle — halaman Detail milik record ini sendiri) --}}
    @if($canReview)
        <div class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded shadow-sm p-4 space-y-3">
            <div class="flex flex-wrap gap-2">
                <button type="button" @click="action = action === 'approve' ? null : 'approve'"
                    class="px-4 py-2 rounded bg-green-600 hover:bg-green-700 text-white text-xs font-bold">Setujui</button>
                <button type="button" @click="action = action === 'reject' ? null : 'reject'"
                    class="px-4 py-2 rounded bg-red-600 hover:bg-red-700 text-white text-xs font-bold">Tolak</button>
            </div>

            {{-- data-confirm: pesan dialog konfirmasi global (layouts/app) — tanpa ini
                 muncul "Konfirmasi Tambah … menyimpan data ini?" yang menyesatkan. --}}
            <form x-show="action === 'approve'" x-cloak method="POST" action="{{ route('fop-tasks.recommendation.approve', $fopTask) }}" class="space-y-2 text-[11px]"
                  data-confirm="Setujui rekomendasi dan jadwalkan {{ $fopTask->task_number }} untuk teknisi usulan?">
                @csrf
                <label for="approve-date" class="block font-semibold text-slate-600 dark:text-slate-300">Tanggal jadwal (boleh dikoreksi)</label>
                <input id="approve-date" type="date" name="task_date" required min="{{ now()->toDateString() }}"
                    value="{{ old('task_date', $reviewDate) }}"
                    class="rounded border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 px-2 py-1.5">
                <p class="text-slate-500">Task langsung terjadwal untuk teknisi di atas, sama seperti assign manual dari papan FOP.</p>
                <button type="submit" class="px-4 py-2 rounded bg-green-600 hover:bg-green-700 text-white text-xs font-bold">Setujui &amp; Jadwalkan</button>
            </form>

            <form x-show="action === 'reject'" x-cloak method="POST" action="{{ route('fop-tasks.recommendation.reject', $fopTask) }}" class="space-y-2 text-[11px]"
                  data-confirm="Tolak rekomendasi teknisi untuk {{ $fopTask->task_number }}? Task tetap Draft dan perlu di-assign manual.">

                @csrf
                <label for="reject-reason" class="block font-semibold text-slate-600 dark:text-slate-300">Alasan penolakan (wajib)</label>
                <textarea id="reject-reason" name="reason" rows="3" maxlength="500" required
                    class="w-full rounded border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 px-2 py-1.5">{{ old('reason') }}</textarea>
                <p class="text-slate-500">Task tetap Draft — assign teknisi lewat papan Task FOP setelah ini.</p>
                <button type="submit" class="px-4 py-2 rounded bg-red-600 hover:bg-red-700 text-white text-xs font-bold">Kirim Penolakan</button>
            </form>
        </div>
    @endif
</div>
@endsection
