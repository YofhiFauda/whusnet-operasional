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
 * menawarkan 9 jenis tindakan dari nol.
 *
 * Keputusan user 2026-12-08: tindakan INFR DITETAPKAN FOP — wajib, tepat
 * satu, tidak ada lagi "Belum pasti". Laporan teknisi cuma mengisi detailnya
 * (atau menandai "tidak dikerjakan"); server menolak jenis lain. Task lama
 * tanpa tindakan tetap bisa dilaporkan (ringkasan + foto).
 *
 * Dulu ada mode "Pakai paket" (Paket Aksi, ADHOC-329). Dibuang 2026-11-26:
 * FOP harus menyusun Master Paket dulu — ribet untuk satu task.
 */
class FopTaskInfrastructurePlanService
{
    public const MODE_SINGLE_ACTION = 'single_action';

    /**
     * Bukan jenis baris tindakan: laporan membuka form koreksi/cabut material
     * qty & roll (user setuju 2026-12-08, hanya bila FOP yang menetapkan).
     * Kolomnya string(20) — jangan diperpanjang tanpa migrasi.
     */
    public const MATERIAL_CORRECTION = 'material_correction';

    /** @return array<string, string> */
    public static function planLabels(): array
    {
        return [...TaskInfrastructureActionService::ACTION_LABELS, self::MATERIAL_CORRECTION => 'Koreksi / cabut material'];
    }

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
     * @param  bool  $partial  edit parsial: field yang tidak dikirim tidak
     *                         divalidasi, tapi tidak boleh dikirim kosong.
     * @return array<string, array<int, mixed>>
     */
    public static function rules(TaskType|string|null $category, bool $partial = false): array
    {
        return [
            'infra_plan_action_type' => [
                ...($partial ? ['sometimes'] : []),
                Rule::requiredIf(self::supportsCategory($category)),
                'nullable', 'string', Rule::in(array_keys(self::planLabels())),
            ],
        ];
    }

    /**
     * Simpan rencana ke model (belum di-save). Kategori lain → rencana
     * dikosongkan, supaya rencana tidak "nyangkut" saat tipe task diubah.
     *
     * @param  array<string, mixed>  $validated
     */
    public function apply(FopTask $fopTask, array $validated): void
    {
        if (! self::supportsCategory($fopTask->category)) {
            $fopTask->infra_plan_action_type = null;

            return;
        }

        if (! array_key_exists('infra_plan_action_type', $validated)) {
            return;
        }

        $this->assertCableCanBeRepaired($fopTask, $validated['infra_plan_action_type'], $validated);
        $fopTask->infra_plan_action_type = $validated['infra_plan_action_type'];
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

    /**
     * Nama rencana yang dibaca manusia, mis. "Pasang kabel". Null = task lama tanpa tindakan.
     */
    public function label(FopTask $fopTask): ?string
    {
        return $fopTask->infra_plan_action_type !== null
            ? (self::planLabels()[$fopTask->infra_plan_action_type] ?? null)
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

        if ($fopTask->infra_plan_action_type === null) {
            return null;
        }

        return [
            'mode' => self::MODE_SINGLE_ACTION,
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
            'actions' => collect(self::planLabels())
                ->map(fn (string $label, string $value) => ['value' => $value, 'label' => $label])
                ->values()->all(),
        ];
    }
}
