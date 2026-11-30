<?php

namespace App\Services;

use App\Enums\TaskType;
use App\Models\FopTask;
use App\Models\InfrastructureCable;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Rencana kerja FOP → laporan teknisi (ADHOC-330,
 * docs/plan/infrastruktur/rancangan-rencana-kerja-fop-ke-laporan-teknisi.md).
 *
 * Kenapa ada: FOP dulu cuma bisa menyebut DI MANA (titik/kabel). APA yang
 * dikerjakan putus di teks bebas `issue`, sehingga laporan teknisi harus
 * menawarkan 9 jenis tindakan + semua mode dari nol. Rencana ini cuma
 * PENGISI awal laporan — teknisi tetap boleh mengubah, menghapus, atau
 * menambah tindakan lain. Server laporan tidak pernah menolak laporan
 * karena beda dengan rencana.
 *
 * Mode diturunkan dari kolom yang terisi (tindakan tunggal / belum pasti)
 * — tidak disimpan terpisah supaya tidak ada kombinasi bertentangan.
 *
 * Dulu ada mode ketiga "Pakai paket" (Paket Aksi, ADHOC-329). Dibuang
 * 2026-11-26 atas keputusan user: FOP harus menyusun Master Paket dulu
 * sebelum bisa menjadwalkan — ribet untuk satu task. Satu tindakan + bebas
 * menambah di laporan sudah cukup; jangan dihidupkan sebagian.
 */
class FopTaskInfrastructurePlanService
{
    public const MODE_SINGLE_ACTION = 'single_action';

    public const MODE_UNDECIDED = 'undecided';

    /**
     * Hanya INFR REQ — O-REQ tidak punya baris tindakan di laporan, jadi
     * rencana tindakan tidak bermakna di sana.
     */
    public static function supportsCategory(TaskType|string|null $category): bool
    {
        $value = $category instanceof TaskType ? $category->value : $category;

        return $value === TaskType::INFR->value;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'infra_plan_mode' => ['nullable', 'string', Rule::in([self::MODE_SINGLE_ACTION, self::MODE_UNDECIDED])],
            'infra_plan_action_type' => ['nullable', 'string', 'required_if:infra_plan_mode,'.self::MODE_SINGLE_ACTION, Rule::in(array_keys(TaskInfrastructureActionService::ACTION_LABELS))],
        ];
    }

    /**
     * Simpan rencana ke model (belum di-save). Kategori lain → rencana
     * dikosongkan, supaya rencana tidak "nyangkut" saat tipe task diubah.
     * Request tanpa `infra_plan_mode` (edit parsial) tidak mengubah apa pun.
     *
     * @param  array<string, mixed>  $validated
     */
    public function apply(FopTask $fopTask, array $validated): void
    {
        if (! self::supportsCategory($fopTask->category)) {
            $fopTask->infra_plan_action_type = null;

            return;
        }

        if (! array_key_exists('infra_plan_mode', $validated)) {
            return;
        }

        $mode = $validated['infra_plan_mode'] ?? self::MODE_UNDECIDED;
        $actionType = $mode === self::MODE_SINGLE_ACTION ? $validated['infra_plan_action_type'] : null;
        $this->assertCableCanBeRepaired($fopTask, $actionType, $validated);

        $fopTask->infra_plan_action_type = $actionType;
    }

    /**
     * "Perbaikan kabel" pada kabel yang belum terpasang pasti ditolak saat
     * teknisi mengirim laporan (InfrastructureCableService::repair()). Tolak
     * di FOP — teknisi tidak boleh jadi orang pertama yang tahu rencananya
     * mustahil, setelah sampai di lapangan.
     *
     * @param  array<string, mixed>  $validated
     */
    private function assertCableCanBeRepaired(FopTask $fopTask, ?string $actionType, array $validated): void
    {
        if ($actionType !== 'cable_repair') {
            return;
        }

        $cableId = array_key_exists(FopTaskInfrastructureScopeService::CABLE_INPUT, $validated)
            ? $validated[FopTaskInfrastructureScopeService::CABLE_INPUT]
            : $fopTask->scope_infrastructure_cable_id;
        $cable = $cableId ? InfrastructureCable::query()->find($cableId) : null;

        if ($cable !== null && ! $cable->status->isInstalled()) {
            throw ValidationException::withMessages([
                'infra_plan_action_type' => "Kabel {$cable->code} berstatus {$cable->status->label()} — belum terpasang, jadi tidak bisa diperbaiki. Pilih «Pasang kabel».",
            ]);
        }
    }

    public function mode(FopTask $fopTask): string
    {
        return $fopTask->infra_plan_action_type !== null ? self::MODE_SINGLE_ACTION : self::MODE_UNDECIDED;
    }

    /**
     * Nama rencana yang dibaca manusia, mis. "Pasang kabel". Null = belum pasti.
     */
    public function label(FopTask $fopTask): ?string
    {
        return $fopTask->infra_plan_action_type !== null
            ? (TaskInfrastructureActionService::ACTION_LABELS[$fopTask->infra_plan_action_type] ?? null)
            : null;
    }

    /**
     * Judul tugas otomatis untuk INFR saat FOP mengosongkan "Judul tugas":
     * "{rencana} · {kabel atau titik}", mis. "Pasang barang jaringan · ODP-A".
     * Dipanggil SETELAH scope diterapkan (butuh scope_snapshot/kabel).
     */
    public function defaultTitle(FopTask $fopTask): string
    {
        $cable = $fopTask->scope_infrastructure_cable_id !== null ? $fopTask->scopeCable()->first() : null;
        $ancestors = $fopTask->scope_snapshot['ancestors'] ?? [];
        $location = match (true) {
            $cable !== null => 'kabel '.$cable->code,
            $ancestors !== [] => (string) ($ancestors[array_key_last($ancestors)]['label'] ?? ''),
            default => (string) $fopTask->pop()->value('name'),
        };

        $title = trim(($this->label($fopTask) ?? 'Pekerjaan jaringan').($location !== '' ? ' · '.$location : ''));

        return mb_substr($title, 0, 255);
    }

    /**
     * Rencana untuk laporan teknisi; null = tidak ada rencana (laporan
     * berperilaku seperti dulu).
     *
     * @return array{mode: string, action_type: ?string, label: ?string}|null
     */
    public function reportPayload(?FopTask $fopTask): ?array
    {
        if ($fopTask === null || ! self::supportsCategory($fopTask->category)) {
            return null;
        }

        $mode = $this->mode($fopTask);
        if ($mode === self::MODE_UNDECIDED) {
            return null;
        }

        return [
            'mode' => $mode,
            'action_type' => $fopTask->infra_plan_action_type,
            'label' => $this->label($fopTask),
        ];
    }

    /**
     * Pilihan untuk form Task FOP.
     *
     * @return array{actions: list<array{value: string, label: string}>}
     */
    public function formOptions(): array
    {
        return [
            'actions' => collect(TaskInfrastructureActionService::ACTION_LABELS)
                ->map(fn (string $label, string $value) => ['value' => $value, 'label' => $label])
                ->values()->all(),
        ];
    }
}
