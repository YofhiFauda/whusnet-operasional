{{-- SLA survey sudah berjalan sejak pelanggan daftar, jadi waktu menunggu
     verifikasi ikut memakannya. Jam SLA-nya sama dengan yang nanti
     di-snapshot FopTask survey. --}}
@php
    $slaHours = $customer->internetPackage?->getHandlingSla(\App\Enums\TaskType::SURVEY)
        ?? \App\Enums\TaskType::SURVEY->defaultHandlingSlaHours();
@endphp
<x-countdown-timer
    deadline="{{ $customer->created_at->copy()->addHours($slaHours)->toIso8601String() }}"
    :total-seconds="$slaHours * 3600"
    label="Sisa Waktu Survey"
    :compact="$compact ?? true"
/>
