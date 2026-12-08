<?php

namespace App\Console\Commands\Scheduled;

use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Models\Task;
use App\Services\TelegramBotService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * Alarm Telegram untuk survey/pemasangan yang SEDANG dikerjakan dan melewati
 * batas SLA pengerjaannya. Batasnya ditanya ke Task::isOverSla() (sama dengan
 * badge di halaman teknisi) — jangan pakai angka menit sendiri di sini.
 */
class CheckCountdownStatus extends Command
{
    protected $signature = 'check:countdown';

    protected $description = 'Notifikasi Telegram untuk survey/pemasangan berjalan yang melewati batas SLA';

    public function handle(TelegramBotService $telegram): int
    {
        $tasks = Task::query()
            ->where('status', TaskStatus::IN_PROGRESS->value)
            ->whereIn('task_type', [TaskType::SURVEY->value, TaskType::PEMASANGAN->value])
            ->with('customer:id,full_name')
            ->get()
            ->filter(fn (Task $task) => $task->isOverSla());

        foreach ($tasks as $task) {
            $cacheKey = "sla_notified_task_{$task->id}";

            if (Cache::has($cacheKey)) {
                continue;
            }

            $message = "⚠️ <b>Peringatan SLA Terlampaui</b>\n";
            $message .= 'Pelanggan: '.($task->customer?->full_name ?? '-')."\n";
            $message .= "Task: {$task->task_number} ({$task->task_type->label()})\n";
            $message .= 'Batas: '.$task->slaDeadline()->format('d/m/Y H:i')."\n";
            $message .= 'Silakan segera lapor penyelesaian proses ini.';

            $telegram->sendMessage($message);
            $this->info("Notifikasi SLA dikirim untuk {$task->task_number}.");

            // 24 jam supaya tidak berulang tiap 5 menit.
            Cache::put($cacheKey, true, now()->addHours(24));
        }

        return self::SUCCESS;
    }
}
