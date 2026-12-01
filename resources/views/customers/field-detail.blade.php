@extends('layouts.app')

@section('title', 'Detail Survey & Pemasangan - '.$customer->full_name)
@section('page_title', 'Detail Survey & Pemasangan')

@section('content')
@php
    $survey = $customer->latestSurvey;
    $installation = $customer->latestInstallation;
    $label = fn (?string $value) => filled($value) ? $value : '-';
@endphp

<div class="max-w-3xl mx-auto space-y-4">
    <button type="button" onclick="history.back()" class="text-sm text-primary hover:underline">&larr; Kembali</button>

    <div class="bg-surface border border-border rounded-lg p-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <h2 class="text-lg font-semibold text-text">{{ $customer->full_name }}</h2>
                <p class="text-xs text-text-muted font-mono">{{ $customer->display_id ?? $customer->cid }}</p>
            </div>
            <span class="text-xs px-2 py-1 rounded border border-border text-text-muted">Mode baca saja</span>
        </div>
        <dl class="mt-3 grid grid-cols-1 sm:grid-cols-3 gap-3 text-sm">
            <div>
                <dt class="text-text-muted text-xs">Status</dt>
                <dd class="text-text">{{ $label($customer->status) }}</dd>
            </div>
            <div>
                <dt class="text-text-muted text-xs">Cabang POP</dt>
                <dd class="text-text">{{ $customer->pop?->name ?? '-' }}</dd>
            </div>
        </dl>
    </div>

    <div class="bg-surface border border-border rounded-lg p-4">
        <h3 class="text-sm font-semibold text-text mb-3">Survey</h3>
        @if($survey)
            <dl class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-sm">
                <div>
                    <dt class="text-text-muted text-xs">Status survey</dt>
                    <dd class="text-text">{{ $label($survey->survey_status) }}</dd>
                </div>
                <div>
                    <dt class="text-text-muted text-xs">Tanggal survey</dt>
                    <dd class="text-text">{{ $survey->survey_date?->format('d/m/Y') ?? '-' }}</dd>
                </div>
                <div>
                    <dt class="text-text-muted text-xs">ODP terdekat</dt>
                    <dd class="text-text">{{ $label($survey->nearest_odp) }}</dd>
                </div>
                <div>
                    <dt class="text-text-muted text-xs">Estimasi kabel (meter)</dt>
                    <dd class="text-text">{{ $survey->cable_estimation_meter ?? '-' }}</dd>
                </div>
                <div>
                    <dt class="text-text-muted text-xs">Tingkat kesulitan</dt>
                    <dd class="text-text">{{ $label($survey->difficulty_level) }}</dd>
                </div>
                <div>
                    <dt class="text-text-muted text-xs">Teknisi</dt>
                    <dd class="text-text">{{ $survey->technician?->name ?? '-' }}</dd>
                </div>
                <div class="sm:col-span-2">
                    <dt class="text-text-muted text-xs">Catatan survey</dt>
                    <dd class="text-text whitespace-pre-line">{{ $label($survey->survey_note) }}</dd>
                </div>
            </dl>
        @else
            <p class="text-sm text-text-muted">Belum ada data survey.</p>
        @endif
    </div>

    <div class="bg-surface border border-border rounded-lg p-4">
        <h3 class="text-sm font-semibold text-text mb-3">Pemasangan</h3>
        @if($installation)
            <dl class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-sm">
                <div>
                    <dt class="text-text-muted text-xs">Status pemasangan</dt>
                    <dd class="text-text">{{ $label($installation->installation_status) }}</dd>
                </div>
                <div>
                    <dt class="text-text-muted text-xs">Jadwal</dt>
                    <dd class="text-text">{{ $installation->scheduled_date?->format('d/m/Y') ?? '-' }}</dd>
                </div>
                <div>
                    <dt class="text-text-muted text-xs">Tanggal selesai</dt>
                    <dd class="text-text">{{ $installation->finished_date?->format('d/m/Y') ?? '-' }}</dd>
                </div>
                <div>
                    <dt class="text-text-muted text-xs">Teknisi</dt>
                    <dd class="text-text">{{ $installation->technician?->name ?? '-' }}</dd>
                </div>
                <div class="sm:col-span-2">
                    <dt class="text-text-muted text-xs">Catatan pemasangan</dt>
                    <dd class="text-text whitespace-pre-line">{{ $label($installation->installation_note) }}</dd>
                </div>
            </dl>
        @else
            <p class="text-sm text-text-muted">Belum ada data pemasangan.</p>
        @endif
    </div>
</div>
@endsection
