{{-- Kolom WAKTU (LIVE). Prop $idPrefix wajib beda antara render tabel dan
     render kartu mobile — keduanya ada di DOM sekaligus (yang satu cuma
     disembunyikan CSS), jadi id yang sama bikin countdown mobile tak pernah
     ter-update: querySelector berhenti di elemen desktop. --}}
@php
    $installation = $installation ?? $customer->latestInstallation;
    $idPrefix = $idPrefix ?? '';
@endphp
@if (($customer->status === 'installation_in_progress' || $customer->status === 'revision_installation') && $installation && $installation->started_at)
    <span class="font-mono text-xs font-bold" id="countdown-{{ $idPrefix }}{{ $customer->id }}" data-start="{{ $installation->started_at->toIso8601String() }}" style="color:var(--color-info)">
        Menghitung...
    </span>
@elseif ($customer->status === 'waiting_installation' || $customer->status === 'waiting_acc' || $customer->status === 'surveyed')
    @php
        $surveyCompletedAt = $customer->tasks->first()?->completed_at;
        // Task pemasangan di FOP, kalau sudah ada, adalah sumber batasnya.
        $fopTask = $customer->fopTasks->first()?->setRelation('customer', $customer);
        // Belum ada task: rumus yang sama dipakai dari tanggal permintaan survey.
        $requestedDate = $customer->latestSurvey?->requested_installation_date;
        $slaHours = $customer->internetPackage?->getHandlingSla(\App\Enums\TaskType::PEMASANGAN)
            ?? \App\Enums\TaskType::PEMASANGAN->defaultHandlingSlaHours();
    @endphp
    @if ($fopTask?->isScheduledForFutureClientDate())
        <span class="text-xs font-semibold text-info">Dijadwalkan {{ $fopTask->client_request_date->format('d/m/Y') }}</span>
    @elseif ($fopTask)
        <x-countdown-timer
            deadline="{{ $fopTask->slaDeadline()->toIso8601String() }}"
            :total-seconds="$fopTask->slaTotalSeconds()"
            label="Sisa Pemasangan"
            :compact="true"
        />
    @elseif ($requestedDate?->isFuture())
        <span class="text-xs font-semibold text-info">Dijadwalkan {{ $requestedDate->format('d/m/Y') }}</span>
    @elseif ($surveyCompletedAt)
        <x-countdown-timer
            deadline="{{ ($requestedDate ? \App\Models\FopTask::requestDateDeadline($requestedDate, $slaHours) : \Carbon\Carbon::parse($surveyCompletedAt)->addDays(3))->toIso8601String() }}"
            :total-seconds="$requestedDate ? \App\Models\FopTask::requestSlaDays($slaHours) * 86400 : 259200"
            label="Sisa Pemasangan"
            :compact="true"
        />
    @else
        <span class="text-xs text-text-muted">Belum Mulai</span>
    @endif
@else
    <span class="text-xs font-semibold text-success">Selesai</span>
@endif
