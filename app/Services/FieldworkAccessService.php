<?php

namespace App\Services;

use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Models\Customer;
use App\Models\Task;
use App\Models\User;

/**
 * Siapa yang BOLEH melihat tombol Mulai / Lapor di antrean Survey & Pemasangan, dan
 * ke mana ikon mata mengarah.
 *
 * Tombol Mulai & Lapor hanya untuk orang yang benar-benar mengerjakan (anggota tim
 * task). Izin `*.update` saja tidak cukup — CS/FOP/NOC yang punya izin itu tidak
 * melihat tombolnya, karena server (CustomerSurveyController::start/report dan
 * CustomerInstallationController::start/report) juga menolaknya.
 *
 * Semua pengecekan di sini harus sejalan dengan guard controller. Owner/Admin
 * (hasFullAccess) tetap boleh, sama seperti di server.
 */
class FieldworkAccessService
{
    /** Status task yang masih berarti "sedang/akan dikerjakan tim". */
    private const ACTIVE_TASK_STATUSES = [TaskStatus::TERJADWAL, TaskStatus::IN_PROGRESS];

    public function canStartSurvey(Customer $customer, User $user): bool
    {
        return $user->hasPermission('customers.detail.survey.update')
            && $customer->status === 'waiting_survey'
            && $this->isTeamMember($customer, $user, TaskType::SURVEY);
    }

    public function canReportSurvey(Customer $customer, User $user): bool
    {
        return $user->hasPermission('customers.detail.survey.update')
            && $customer->status === 'survey_in_progress'
            && $this->isTeamMember($customer, $user, TaskType::SURVEY);
    }

    public function canStartInstallation(Customer $customer, User $user): bool
    {
        return $user->hasPermission('customers.detail.installation.update')
            && $customer->status === 'waiting_installation'
            && $this->isTeamMember($customer, $user, TaskType::PEMASANGAN);
    }

    public function canReportInstallation(Customer $customer, User $user): bool
    {
        return $user->hasPermission('customers.detail.installation.update')
            && in_array($customer->status, ['installation_in_progress', 'revision_installation'], true)
            && $this->isTeamMember($customer, $user, TaskType::PEMASANGAN);
    }

    /**
     * Tujuan ikon mata di antrean. Urutan = prioritas: validasi dulu, lalu halaman kerja
     * (hanya untuk anggota tim), lalu detail penuh (kalau memang punya izinnya), lalu
     * detail baca-saja Survey/Pemasangan sebagai jalan aman untuk role lain.
     *
     * @param  ?string  $returnTo  dipakai halaman laporan (lihat SafeUrl::resolveReturnTo)
     */
    public function detailUrlFor(Customer $customer, User $user, ?string $returnTo = null): ?string
    {
        $withReturn = fn (string $name) => route(
            $name,
            array_filter(['customer' => $customer, 'return_to' => $returnTo])
        );

        if ($user->hasPermission('customers.detail.installation.validate') || $user->hasFullAccess()) {
            return route('customers.verification.admin', $customer);
        }

        if ($this->canReportSurvey($customer, $user)) {
            return $withReturn('customers.survey.report');
        }

        if ($this->canReportInstallation($customer, $user)) {
            return $withReturn('customers.installation.report');
        }

        if ($user->hasPermission('customers.detail.view')) {
            return route('customers.show', $customer);
        }

        // Bukan customers.fieldwork: halaman itu punya form edit perangkat. Ikon mata untuk
        // yang bukan tim harus baca-saja; yang butuh edit lewat laporan (anggota tim).
        if ($user->hasPermission('customers.detail.survey.view')
            || $user->hasPermission('customers.detail.installation.view')
            || $user->hasPermission('customers.detail.devices.view')) {
            return route('customers.field-detail', $customer);
        }

        return null;
    }

    /**
     * Akses penuh (Owner/Admin) selalu lolos, sama seperti guard controller. Selain itu
     * user harus ada di tim task bertipe itu yang masih aktif.
     */
    private function isTeamMember(Customer $customer, User $user, TaskType $type): bool
    {
        if ($user->hasFullAccess()) {
            return true;
        }

        return Task::query()
            ->where('customer_id', $customer->id)
            ->where('task_type', $type->value)
            ->whereIn('status', array_map(fn (TaskStatus $status) => $status->value, self::ACTIVE_TASK_STATUSES))
            ->whereHas('teamMembers', fn ($query) => $query->where('user_id', $user->id))
            ->exists();
    }
}
