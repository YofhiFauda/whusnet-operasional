<?php

namespace App\Http\Controllers;

use App\Enums\TechnicianRecommendationStatus;
use App\Models\FopTask;
use App\Models\User;
use App\Services\EffectiveAccessService;
use App\Services\FopTaskRecommendationService;
use App\Support\IndonesianDate;
use App\Support\ReasonValidationRule;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Halaman tinjau rekomendasi teknisi dari NOC
 * (docs/plan/fop/rancangan-rekomendasi-teknisi-noc.md §5.3).
 *
 * Halaman tersendiri, bukan modal di papan FOP — aksi ini mutasi data
 * (menjadwalkan task), dan back()->withErrors() dari modal di atas List
 * menutup modal tanpa pesan (konvensi "3 pola aksi" di CLAUDE.md).
 */
class FopTaskRecommendationController extends Controller
{
    public function __construct(private FopTaskRecommendationService $recommendations) {}

    /**
     * Dua wajah, satu data: HTML = halaman penuh (tautan notifikasi / Riwayat
     * FOP), JSON = isi drawer tinjau di papan /fop-tasks. Drawer memakai fetch
     * JSON — bukan form POST + redirect — supaya error validasi tampil di dalam
     * drawer, bukan hilang bersama drawer yang tertutup karena back()
     * (alasan aturan "mutasi data → halaman sendiri" di CLAUDE.md).
     */
    public function show(Request $request, FopTask $fopTask): View|JsonResponse
    {
        $this->authorizeScope($fopTask);
        abort_if($fopTask->recommendation_status === null, 404, 'Task FOP ini tidak membawa rekomendasi teknisi.');

        $fopTask->load(['ticket', 'customer', 'pop', 'village', 'recommender', 'recommendationReviewer', 'technicians']);

        // Tanggal yang sedang dipertimbangkan FOP (koreksi lewat ?date=) —
        // dipakai untuk menghitung ketersediaan teknisi usulan.
        $reviewDate = $this->reviewDate($request, $fopTask);
        $workload = $this->recommendations->technicianWorkload($reviewDate, $fopTask->id)->keyBy('id');
        $recommendedTechnicians = $fopTask->recommendedTechnicians();
        $canReview = $request->user()->hasPermission(FopTaskRecommendationService::PERMISSION_REVIEW)
            && $fopTask->hasPendingRecommendation();

        if ($request->wantsJson()) {
            return response()->json($this->drawerPayload($fopTask, $reviewDate, $recommendedTechnicians, $workload, $canReview));
        }

        return view('fop_tasks.recommendation', [
            'fopTask' => $fopTask,
            'reviewDate' => $reviewDate,
            'recommendedTechnicians' => $recommendedTechnicians,
            'workload' => $workload,
            'canReview' => $canReview,
        ]);
    }

    public function approve(Request $request, FopTask $fopTask): RedirectResponse|JsonResponse
    {
        $this->authorizeScope($fopTask);

        $validated = $request->validate([
            'task_date' => ['required', 'date', 'after_or_equal:today'],
        ], [
            'task_date.after_or_equal' => 'Tanggal jadwal tidak boleh sebelum hari ini.',
        ]);

        try {
            $conflicts = $this->recommendations->approve($fopTask, $request->user(), $validated['task_date']);
        } catch (ValidationException $e) {
            // JSON: biarkan Laravel merender 422 + errors → tampil di drawer.
            throw_if($request->wantsJson(), $e);

            return back()->withErrors($e->errors())->withInput();
        }

        $message = "Rekomendasi disetujui — Task FOP {$fopTask->task_number} terjadwal.";

        if ($request->wantsJson()) {
            return $this->decisionResponse($fopTask, $message, $conflicts);
        }

        $redirect = redirect()->route('fop-tasks.recommendation.show', $fopTask)->with('success', $message);

        return $conflicts !== [] ? $redirect->with('fop_team_conflicts', $conflicts) : $redirect;
    }

    public function reject(Request $request, FopTask $fopTask): RedirectResponse|JsonResponse
    {
        $this->authorizeScope($fopTask);

        $validated = $request->validate([
            'reason' => ReasonValidationRule::required(500),
        ], [
            'reason.required' => 'Alasan penolakan wajib diisi.',
        ]);

        try {
            $this->recommendations->reject($fopTask, $request->user(), $validated['reason']);
        } catch (ValidationException $e) {
            throw_if($request->wantsJson(), $e);

            return back()->withErrors($e->errors())->withInput();
        }

        $message = "Rekomendasi ditolak. Silakan assign teknisi untuk {$fopTask->task_number} dari papan Task FOP.";

        if ($request->wantsJson()) {
            return $this->decisionResponse($fopTask, $message, []);
        }

        return redirect()->route('fop-tasks.recommendation.show', $fopTask)->with('success', $message);
    }

    /**
     * URL aksi ikut dikirim dari server (route()) — klien tidak merakit path
     * (aturan PostTargetRenderedServerSideTest).
     *
     * @param  Collection<int, User>  $recommendedTechnicians
     * @param  Collection<int, array{id: int, name: string, task_count: int, task_numbers: list<string>}>  $workload
     * @return array<string, mixed>
     */
    private function drawerPayload(FopTask $fopTask, string $reviewDate, Collection $recommendedTechnicians, Collection $workload, bool $canReview): array
    {
        return [
            'id' => $fopTask->id,
            'task_number' => $fopTask->task_number,
            'tugas' => $fopTask->tugas,
            'ticket_number' => $fopTask->ticket?->ticket_number,
            'pop' => $fopTask->pop?->name,
            'issue' => $fopTask->issue,
            'status' => $fopTask->recommendation_status->value,
            'status_label' => $fopTask->recommendation_status->label(),
            'recommender' => $fopTask->recommender?->name,
            'recommended_at' => $fopTask->recommended_at?->format('d/m/Y H:i'),
            'recommended_date' => $fopTask->recommended_task_date?->toDateString(),
            'recommended_date_label' => $fopTask->recommended_task_date ? IndonesianDate::date($fopTask->recommended_task_date) : null,
            'reviewer' => $fopTask->recommendationReviewer?->name,
            'reviewed_at' => $fopTask->recommendation_reviewed_at?->format('d/m/Y H:i'),
            'reject_reason' => $fopTask->recommendation_reject_reason,
            'review_date' => $reviewDate,
            'review_date_label' => IndonesianDate::date($reviewDate),
            'min_date' => now()->toDateString(),
            'can_review' => $canReview,
            'technicians' => $recommendedTechnicians->map(fn (User $technician) => [
                'id' => $technician->id,
                'name' => $technician->name,
                // null = sudah nonaktif / bukan teknisi lagi → Setujui pasti ditolak server.
                'task_count' => $workload->get($technician->id)['task_count'] ?? null,
                'task_numbers' => $workload->get($technician->id)['task_numbers'] ?? [],
            ])->values(),
            'urls' => [
                'show' => route('fop-tasks.recommendation.show', $fopTask),
                'page' => route('fop-tasks.recommendation.show', $fopTask),
                'history' => route('fop-tasks.history.show', $fopTask),
                'approve' => $canReview ? route('fop-tasks.recommendation.approve', $fopTask) : null,
                'reject' => $canReview ? route('fop-tasks.recommendation.reject', $fopTask) : null,
            ],
        ];
    }

    /**
     * @param  list<mixed>  $conflicts
     */
    private function decisionResponse(FopTask $fopTask, string $message, array $conflicts): JsonResponse
    {
        return response()->json([
            'message' => $message,
            'fop_task_id' => $fopTask->id,
            'team_conflicts' => $conflicts,
            // Angka chip "Rekomendasi NOC menunggu tinjauan" di header papan.
            'pending_count' => FopTask::applyUserScope()
                ->where('recommendation_status', TechnicianRecommendationStatus::MENUNGGU->value)
                ->count(),
        ]);
    }

    /**
     * Sama dengan FopTaskController::authorizeFopTaskScope() — lewat
     * EffectiveAccessService (paham pop_tree), deny-by-default.
     */
    private function authorizeScope(FopTask $fopTask): void
    {
        $user = request()->user();
        if ($user->hasRole('owner', 'atasan') || $user->hasFullAccess()) {
            return;
        }

        $access = app(EffectiveAccessService::class);
        if ($access->hasAllPopAccess($user)) {
            return;
        }

        abort_unless(
            in_array((int) $fopTask->pop_id, $access->getAllowedPopIds($user), true),
            403,
            'Anda tidak memiliki akses ke Task FOP di Region ini.'
        );
    }

    private function reviewDate(Request $request, FopTask $fopTask): string
    {
        $fallback = ($fopTask->recommended_task_date ?? now())->toDateString();

        try {
            return $request->filled('date') ? Carbon::parse($request->input('date'))->toDateString() : $fallback;
        } catch (\Throwable) {
            return $fallback;
        }
    }
}
