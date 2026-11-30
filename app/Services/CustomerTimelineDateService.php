<?php

namespace App\Services;

use App\Enums\WorkflowTransition;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\CustomerInstallation;
use App\Models\CustomerSurvey;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Koreksi Tanggal Tahapan (ADHOC-342).
 *
 * Tabel "Ringkasan Waktu & Penanggung Jawab" di Detail Pelanggan TIDAK
 * menyimpan tanggalnya sendiri — tiap baris diturunkan dari record asal
 * (CustomerController::show()). Data migrasi legacy banyak yang tanggalnya
 * tidak cocok dengan Excel resmi, jadi koreksinya WAJIB ditulis ke record
 * asal itu juga, bukan ke kolom "override" baru: kolom override = dua sumber
 * kebenaran, dan tab Survey/Pemasangan/Billing tetap menampilkan tanggal
 * lama yang salah.
 *
 * Pemetaan tahap → kolom:
 *  1. Registrasi      → customers.registration_date
 *  2. Survey          → customer_surveys.assigned_at (+ survey_date, end_date)
 *  3. Review Admin    → customer_services.admin_filter_at (+ admin_filter_by_name)
 *  4. Pemasangan      → customer_installations.assigned_at (+ scheduled_date, finished_date)
 *  5. Aktivasi        → customer_services.activation_date + activation_time
 *
 * Tagihan yang sudah terbit SENGAJA tidak disentuh. Ini koreksi catatan;
 * GenerateMonthlyInvoicesCommand sudah menolak tagihan kedua di periode
 * yang sama apa pun tipenya, jadi menggeser activation_date tidak membuka
 * dobel tagih. Yang bisa bergeser cuma bulan mana yang dilewati penerbitan
 * berikutnya — karena itu aktivasi ke masa depan ditolak.
 *
 * Setiap perubahan tetap tercatat per-kolom oleh RecordsAuditLogs di tiap
 * model, ditambah SATU baris ringkasan berisi alasan koreksi supaya Riwayat
 * Perubahan bisa menjawab "kenapa tanggal ini diubah".
 */
class CustomerTimelineDateService
{
    /**
     * Status yang berarti pelanggan sudah melewati tahap survey — hanya di
     * status ini record survey "selesai" boleh dibuat dari nol (pelanggan
     * legacy yang diimpor tanpa baris survey).
     *
     * @var array<int, string>
     */
    private const PRE_SURVEY_STATUSES = [
        WorkflowTransition::REGISTERED->value,
        WorkflowTransition::WAITING_SURVEY->value,
        WorkflowTransition::SURVEY_IN_PROGRESS->value,
        WorkflowTransition::REJECTED->value,
    ];

    /**
     * Status sebelum pemasangan dimulai — record pemasangan tidak boleh
     * dikarang untuk pelanggan yang belum dipasang.
     *
     * @var array<int, string>
     */
    private const PRE_INSTALLATION_STATUSES = [
        WorkflowTransition::REGISTERED->value,
        WorkflowTransition::WAITING_SURVEY->value,
        WorkflowTransition::SURVEY_IN_PROGRESS->value,
        WorkflowTransition::SURVEYED->value,
        WorkflowTransition::WAITING_ACC->value,
        WorkflowTransition::WAITING_INSTALLATION->value,
        WorkflowTransition::REJECTED->value,
    ];

    /**
     * Tanggal aktivasi hanya bermakna setelah Verifikasi Final. Sebelum itu
     * kolomnya masih berisi registration_date (diisi saat pendaftaran) dan
     * akan DITIMPA oleh finalVerify() — mengoreksinya di sini sia-sia.
     *
     * @var array<int, string>
     */
    private const ACTIVATED_STATUSES = [
        WorkflowTransition::ACTIVE->value,
        WorkflowTransition::SUSPENDED->value,
        WorkflowTransition::TERMINATED->value,
        WorkflowTransition::WAITING_BUSINESS_DEVELOPMENT_VERIFICATION->value,
    ];

    /**
     * @param  array{registration_at?: ?string, survey_at?: ?string, admin_filter_at?: ?string, installation_at?: ?string, activation_at?: ?string}  $dates
     * @return array<int, string> label tahap yang benar-benar berubah
     */
    public function update(Customer $customer, array $dates, string $reason, User $actor): array
    {
        $dates = array_filter($dates, fn ($value) => $value !== null && $value !== '');

        if ($dates === []) {
            throw ValidationException::withMessages([
                'timeline' => 'Isi minimal satu tanggal yang ingin dikoreksi.',
            ]);
        }

        $this->guard($customer, $dates);

        return DB::transaction(function () use ($customer, $dates, $reason, $actor): array {
            $changed = [];
            $oldValues = [];
            $newValues = [];

            $record = function (string $label, string $key, mixed $old, Carbon $new) use (&$changed, &$oldValues, &$newValues): void {
                $changed[] = $label;
                $oldValues[$key] = $old instanceof \DateTimeInterface ? Carbon::instance($old)->format('Y-m-d H:i:s') : $old;
                $newValues[$key] = $new->format('Y-m-d H:i:s');
            };

            if (isset($dates['registration_at'])) {
                $at = Carbon::parse($dates['registration_at']);
                if (! $customer->registration_date?->equalTo($at)) {
                    $record('Registrasi', 'registration_date', $customer->registration_date, $at);
                    $customer->update(['registration_date' => $at]);
                }
            }

            if (isset($dates['survey_at'])) {
                $at = Carbon::parse($dates['survey_at']);
                $survey = $customer->surveys()->latest('id')->first();

                if (! $survey) {
                    $survey = CustomerSurvey::create([
                        'customer_id' => $customer->id,
                        'survey_status' => 'completed',
                        'survey_note' => 'Dibuat dari Koreksi Tanggal Tahapan (data legacy tanpa record survey).',
                    ]);
                }

                if (! $survey->assigned_at?->equalTo($at)) {
                    $record('Survey Lokasi', 'survey_assigned_at', $survey->assigned_at, $at);

                    // Data resmi (Excel) cuma punya satu tanggal survey —
                    // tanggal mulai & selesai ikut disamakan supaya kartu
                    // Timeline Proses dan tab Survey tidak menampilkan tanggal
                    // lama yang bertentangan dengan Ringkasan Waktu.
                    $survey->update([
                        'assigned_at' => $at,
                        'survey_date' => $at->toDateString(),
                        'end_date' => $survey->survey_status === 'completed' ? $at->toDateString() : $survey->end_date,
                    ]);
                }
            }

            $service = $customer->customerService;

            if (isset($dates['admin_filter_at'])) {
                $at = Carbon::parse($dates['admin_filter_at']);
                if (! $service->admin_filter_at?->equalTo($at)) {
                    $record('Review & Filter Admin', 'admin_filter_at', $service->admin_filter_at, $at);
                    $service->update([
                        'admin_filter_at' => $at,
                        // PIC dibiarkan kalau sudah ada; data legacy yang
                        // kosong diisi korektor supaya baris tidak "Belum ada PIC"
                        // padahal tanggalnya sudah tercatat.
                        'admin_filter_by_name' => $service->admin_filter_by_name ?? $actor->name,
                    ]);
                }
            }

            if (isset($dates['installation_at'])) {
                $at = Carbon::parse($dates['installation_at']);
                $installation = $customer->installations()->latest('id')->first();

                if (! $installation) {
                    $installation = CustomerInstallation::create([
                        'customer_id' => $customer->id,
                        'installation_status' => 'completed',
                        'installation_note' => 'Dibuat dari Koreksi Tanggal Tahapan (data legacy tanpa record pemasangan).',
                    ]);
                }

                if (! $installation->assigned_at?->equalTo($at)) {
                    $record('Pemasangan Perangkat', 'installation_assigned_at', $installation->assigned_at, $at);
                    $installation->update([
                        'assigned_at' => $at,
                        'scheduled_date' => $at->toDateString(),
                        'finished_date' => $installation->installation_status === 'completed' ? $at->toDateString() : $installation->finished_date,
                    ]);
                }
            }

            if (isset($dates['activation_at'])) {
                $at = Carbon::parse($dates['activation_at']);
                $current = $service->activation_date
                    ? Carbon::parse($service->activation_date->format('Y-m-d').' '.($service->activation_time ?? '00:00:00'))
                    : null;

                if (! $current?->equalTo($at)) {
                    $record('Aktivasi Layanan', 'activation_date', $current, $at);
                    $service->update([
                        'activation_date' => $at->toDateString(),
                        'activation_time' => $at->format('H:i:s'),
                    ]);
                }
            }

            if ($changed !== []) {
                AuditLog::create([
                    'user_id' => $actor->id,
                    'module' => 'Data Pelanggan',
                    'action' => 'koreksi_tanggal_tahapan',
                    'auditable_type' => Customer::class,
                    'auditable_id' => $customer->id,
                    'old_values' => $oldValues,
                    'new_values' => $newValues + ['alasan' => $reason],
                    'ip_address' => request()?->ip(),
                    'user_agent' => request()?->userAgent(),
                    'created_at' => now(),
                ]);
            }

            return $changed;
        });
    }

    /**
     * @param  array<string, string>  $dates
     */
    private function guard(Customer $customer, array $dates): void
    {
        $errors = [];
        $status = (string) $customer->status;
        $service = $customer->customerService;

        foreach ($dates as $key => $value) {
            if (Carbon::parse($value)->isFuture()) {
                $errors[$key] = 'Tanggal koreksi tidak boleh di masa depan.';
            }
        }

        if (isset($dates['survey_at']) && ! $customer->surveys()->exists() && in_array($status, self::PRE_SURVEY_STATUSES, true)) {
            $errors['survey_at'] = 'Pelanggan belum melewati tahap survey; jadwalkan lewat alur survey, bukan koreksi tanggal.';
        }

        if (isset($dates['installation_at']) && ! $customer->installations()->exists() && in_array($status, self::PRE_INSTALLATION_STATUSES, true)) {
            $errors['installation_at'] = 'Pelanggan belum masuk tahap pemasangan; tanggal pemasangan belum bisa dikoreksi.';
        }

        if ((isset($dates['admin_filter_at']) || isset($dates['activation_at'])) && ! $service) {
            $errors['admin_filter_at'] = 'Pelanggan belum punya data layanan.';
        }

        if (isset($dates['activation_at']) && ! in_array($status, self::ACTIVATED_STATUSES, true)) {
            $errors['activation_at'] = 'Tanggal aktivasi baru bisa dikoreksi setelah Verifikasi Final.';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }
}
