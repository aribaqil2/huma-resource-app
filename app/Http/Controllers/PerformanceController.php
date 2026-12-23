<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\CurrentEmployee;
use App\Models\PerformancePeriod;
use App\Models\PerformanceReview;
use App\Services\PerformanceService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Penilaian kinerja/KPI (Fase 5). Izin performance.* adalah gerbang
 * modul; lingkup baris (pemilik/atasan/HR) ditegakkan
 * PerformanceService. Route didaftarkan terpisah, lihat laporan
 * integrasi Fase 5.
 */
class PerformanceController extends Controller
{
    use CurrentEmployee;

    public function __construct(private PerformanceService $performance) {}

    public function index(Request $request)
    {
        $employee = $this->currentEmployee();
        abort_unless($employee !== null && (
            $employee->isHr()
            || $employee->hasPermission('performance.view_self')
            || $employee->hasPermission('performance.review')
            || $employee->hasPermission('performance.manage')
        ), 403);

        $periods = PerformancePeriod::orderByDesc('starts_on')->get();
        $period = $request->filled('period_id')
            ? $periods->firstWhere('id', (int) $request->period_id)
            : $periods->first();

        $reviews = $period
            ? $this->performance->visibleReviewsFor($employee, $period)->get()
            : collect();

        return view('performance.index', [
            'periods' => $periods,
            'period' => $period,
            'reviews' => $reviews,
            'employee' => $employee,
            'canManage' => $this->canManage(),
        ]);
    }

    public function storePeriod(Request $request)
    {
        abort_unless($this->canManage(), 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date', 'after_or_equal:starts_on'],
        ], [
            'ends_on.after_or_equal' => 'Tanggal selesai tidak boleh sebelum tanggal mulai.',
        ]);

        $period = $this->performance->createPeriod($validated, $this->currentEmployee());

        return redirect()->route('performance.index', ['period_id' => $period->id])
            ->with('success', "Periode \"{$period->name}\" dibuat. Klik Generate Penilaian untuk membuat penilaian karyawan.");
    }

    public function generateReviews(PerformancePeriod $period)
    {
        abort_unless($this->canManage(), 403);

        $created = $this->performance->generateReviews($period, $this->currentEmployee());

        return redirect()->route('performance.index', ['period_id' => $period->id])
            ->with('success', $created > 0
                ? "{$created} penilaian baru dibuat untuk periode \"{$period->name}\"."
                : "Penilaian periode \"{$period->name}\" sudah lengkap, metrik diperbarui.");
    }

    public function closePeriod(PerformancePeriod $period)
    {
        abort_unless($this->canManage(), 403);

        $this->performance->closePeriod($period, $this->currentEmployee());

        return redirect()->route('performance.index', ['period_id' => $period->id])
            ->with('success', "Periode \"{$period->name}\" ditutup.");
    }

    public function showReview(PerformanceReview $review)
    {
        $employee = $this->currentEmployee();
        abort_unless($employee !== null
            && $this->performance->canView($employee, $review), 403);

        $review->load(['period', 'employee.department', 'reviewer']);

        // Metrik segar selama belum dinilai, agar karyawan/atasan
        // melihat angka tugas & presensi terkini.
        if (in_array($review->status, [
            PerformanceReview::STATUS_DRAFT,
            PerformanceReview::STATUS_SUBMITTED,
        ], true) && ! $review->period->isClosed()) {
            $this->performance->computeMetrics($review);
            $review->refresh()->load(['period', 'employee.department', 'reviewer']);
        }

        return view('performance.show', [
            'review' => $review,
            'employee' => $employee,
            'isOwner' => $review->employee_id === $employee->id,
            'canReview' => $this->performance->canReview($employee, $review)
                && ($employee->isHr() || $employee->hasPermission('performance.review')),
            'scoreFields' => PerformanceReview::SCORE_FIELDS,
            'weights' => config('performance.weights'),
        ]);
    }

    public function submitSelfAssessment(Request $request, PerformanceReview $review)
    {
        $employee = $this->currentEmployee();
        abort_unless($employee !== null && (
            $employee->isHr() || $employee->hasPermission('performance.view_self')
        ), 403);

        $validated = $request->validate([
            'self_assessment' => ['required', 'string', 'max:5000'],
        ]);

        $this->performance->submitSelfAssessment(
            $employee,
            $review,
            $validated['self_assessment']
        );

        return redirect()->route('performance.reviews.show', $review)
            ->with('success', 'Penilaian diri berhasil dikirim.');
    }

    public function submitReview(Request $request, PerformanceReview $review)
    {
        $employee = $this->currentEmployee();
        abort_unless($employee !== null && (
            $employee->isHr() || $employee->hasPermission('performance.review')
        ), 403);

        $rules = ['reviewer_notes' => ['nullable', 'string', 'max:5000']];
        foreach (array_keys(PerformanceReview::SCORE_FIELDS) as $field) {
            $rules[$field] = ['required', 'integer', Rule::in([1, 2, 3, 4, 5])];
        }
        $validated = $request->validate($rules);

        $this->performance->review(
            $employee,
            $review,
            array_intersect_key($validated, PerformanceReview::SCORE_FIELDS),
            $validated['reviewer_notes'] ?? null
        );

        return redirect()->route('performance.reviews.show', $review)
            ->with('success', 'Penilaian berhasil disimpan dan skor akhir dihitung.');
    }

    public function acknowledge(Request $request, PerformanceReview $review)
    {
        $employee = $this->currentEmployee();
        abort_unless($employee !== null && (
            $employee->isHr() || $employee->hasPermission('performance.view_self')
        ), 403);

        $validated = $request->validate([
            'employee_comment' => ['nullable', 'string', 'max:5000'],
        ]);

        $this->performance->acknowledge(
            $employee,
            $review,
            $validated['employee_comment'] ?? null
        );

        return redirect()->route('performance.reviews.show', $review)
            ->with('success', 'Terima kasih, penilaian ditandai sudah diketahui.');
    }

    public function recap(Request $request)
    {
        abort_unless($this->canManage(), 403);

        $periods = PerformancePeriod::orderByDesc('starts_on')->get();
        $period = $request->filled('period_id')
            ? $periods->firstWhere('id', (int) $request->period_id)
            : $periods->first();

        return view('performance.recap', [
            'periods' => $periods,
            'period' => $period,
            'recap' => $period
                ? $this->performance->departmentRecap($period)
                : collect(),
        ]);
    }

    public function exportRecap(Request $request)
    {
        abort_unless($this->canManage(), 403);

        $period = PerformancePeriod::findOrFail($request->integer('period_id'));

        return response($this->performance->recapCsv($period), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="rekap-kinerja-'
                .str($period->name)->slug().'.csv"',
        ]);
    }

    private function canManage(): bool
    {
        $employee = $this->currentEmployee();

        return $employee !== null && (
            $employee->isHr() || $employee->hasPermission('performance.manage')
        );
    }
}
