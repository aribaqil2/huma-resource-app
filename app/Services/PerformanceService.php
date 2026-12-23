<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\OvertimeRequest;
use App\Models\PerformancePeriod;
use App\Models\PerformanceReview;
use App\Models\Presence;
use App\Models\Task;
use App\Models\TaskSubmission;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Penilaian kinerja/KPI per periode (Fase 5).
 *
 * Alur: HR membuat periode -> generate penilaian untuk karyawan yang
 * masih bekerja (penilai = atasan langsung, atau HR pertama bila
 * tidak punya atasan) -> karyawan mengisi penilaian diri -> penilai
 * memberi skor aspek 1-5 -> skor akhir dihitung -> karyawan
 * menyatakan mengetahui (acknowledge) dengan komentar opsional.
 *
 * Skor akhir gabungan berbobot (config/performance.php): tugas 40,
 * presensi 20, penilai 40. Komponen yang tidak dapat dihitung
 * (task_score null bila tidak ada tugas; attendance_score null bila
 * periode tidak punya hari kerja) bobotnya didistribusikan ulang
 * proporsional ke komponen lain, dan bobot efektifnya disimpan di
 * metrics['weights'] agar transparan.
 *
 * Otorisasi mengikuti pola Fase 3: ditentukan relasi, bukan judul
 * role. HR melihat/menilai semua; karyawan hanya penilaiannya
 * sendiri; atasan hanya bawahan langsungnya (atau penilaian yang
 * reviewer_id-nya dirinya). Izin performance.* diperiksa di
 * controller sebagai gerbang modul.
 */
class PerformanceService
{
    public function __construct(
        private WorkCalendarService $calendar,
        private AuditLogger $audit,
    ) {}

    /**
     * @param  array{name: string, starts_on: string, ends_on: string, status?: string}  $data
     *
     * @throws ValidationException
     */
    public function createPeriod(array $data, ?Employee $actor = null): PerformancePeriod
    {
        $startsOn = Carbon::parse($data['starts_on'])->startOfDay();
        $endsOn = Carbon::parse($data['ends_on'])->startOfDay();

        if ($endsOn->lessThan($startsOn)) {
            throw ValidationException::withMessages([
                'ends_on' => 'Tanggal selesai periode tidak boleh sebelum tanggal mulai.',
            ]);
        }

        $period = PerformancePeriod::create([
            'name' => $data['name'],
            'starts_on' => $startsOn->toDateString(),
            'ends_on' => $endsOn->toDateString(),
            'status' => $data['status'] ?? PerformancePeriod::STATUS_DRAFT,
        ]);

        $this->audit->log('performance_period_created', $period,
            "Periode penilaian \"{$period->name}\" dibuat ({$period->rangeLabel()})",
            null,
            ['name' => $period->name, 'status' => $period->status],
            $actor);

        return $period;
    }

    public function closePeriod(PerformancePeriod $period, ?Employee $actor = null): PerformancePeriod
    {
        $period->update(['status' => PerformancePeriod::STATUS_CLOSED]);

        $this->audit->log('performance_period_closed', $period,
            "Periode penilaian \"{$period->name}\" ditutup",
            ['status' => PerformancePeriod::STATUS_ACTIVE],
            ['status' => PerformancePeriod::STATUS_CLOSED],
            $actor);

        return $period;
    }

    /**
     * Buat penilaian untuk semua karyawan yang masih bekerja yang
     * belum punya penilaian pada periode ini (idempoten; menjalankan
     * ulang hanya menambah karyawan baru). Metrik tugas/presensi
     * dihitung untuk penilaian yang belum dinilai. Periode draf
     * menjadi aktif.
     *
     * @return int jumlah penilaian baru yang dibuat
     *
     * @throws ValidationException bila periode sudah ditutup
     */
    public function generateReviews(PerformancePeriod $period, ?Employee $actor = null): int
    {
        if ($period->isClosed()) {
            throw ValidationException::withMessages([
                'status' => 'Periode sudah ditutup, penilaian tidak dapat dibuat lagi.',
            ]);
        }

        $employees = Employee::working()->with(['role', 'supervisor.role'])->get();
        $firstHr = $employees->first(fn (Employee $employee) => $employee->isHr());
        $created = 0;

        DB::transaction(function () use ($period, $employees, $firstHr, &$created) {
            foreach ($employees as $employee) {
                $review = PerformanceReview::firstOrCreate(
                    ['period_id' => $period->id, 'employee_id' => $employee->id],
                    ['reviewer_id' => $this->resolveReviewerId($employee, $firstHr)]
                );

                if ($review->wasRecentlyCreated) {
                    $created++;
                }

                // Snapshot metrik hanya untuk yang belum dinilai, agar
                // skor akhir yang sudah terbit tidak bergeser diam-diam.
                if (in_array($review->status, [
                    PerformanceReview::STATUS_DRAFT,
                    PerformanceReview::STATUS_SUBMITTED,
                ], true)) {
                    $this->computeMetrics($review);
                }
            }

            if ($period->status === PerformancePeriod::STATUS_DRAFT) {
                $period->update(['status' => PerformancePeriod::STATUS_ACTIVE]);
            }
        });

        $this->audit->log('performance_reviews_generated', $period,
            "Penilaian periode \"{$period->name}\" dibuat untuk {$employees->count()} karyawan ({$created} baru)",
            null,
            ['employees' => $employees->count(), 'created' => $created],
            $actor);

        return $created;
    }

    /** Penilai: atasan langsung yang masih bekerja, selain itu HR pertama (bukan diri sendiri). */
    private function resolveReviewerId(Employee $employee, ?Employee $firstHr): ?int
    {
        $supervisor = $employee->supervisor;
        if ($supervisor !== null
            && $supervisor->id !== $employee->id
            && $supervisor->isWorking()) {
            return $supervisor->id;
        }

        return $firstHr !== null && $firstHr->id !== $employee->id
            ? $firstHr->id
            : null;
    }

    /**
     * Hitung dan simpan metrik + skor tugas/presensi satu penilaian.
     *
     * Tugas yang dihitung: tugas untuk karyawan ini yang jatuh tempo
     * pada periode atau selesai pada periode. Tepat waktu bila
     * completed_at <= akhir hari due_date (tugas selesai tanpa
     * tenggat dihitung tepat waktu). Revisi adalah jumlah submission
     * berstatus revision_requested pada tugas-tugas tersebut.
     *
     * task_score = selesai/total*70 + tepat waktu/selesai*30
     *              - revisi*penalti, dibatasi 0-100; null bila total 0.
     * attendance_score = hadir/hari kerja*100 - terlambat*penalti,
     *              dibatasi 0-100; null bila hari kerja 0. Hadir =
     *              presensi present + late pada periode; hari kerja
     *              dari WorkCalendarService (akhir pekan + hari libur).
     *
     * Lembur approved (jam) dan cuti tanpa gaji approved (hari,
     * total_days pengajuan yang tumpang tindih periode) hanya
     * ditampilkan sebagai konteks, tidak masuk rumus skor.
     *
     * Batas rentang memakai datetime awal/akhir hari agar baris
     * bertanggal hari terakhir periode ikut terhitung di semua
     * driver database (kolom date dapat tersimpan sebagai datetime).
     *
     * @return array<string, mixed> metrik yang disimpan
     */
    public function computeMetrics(PerformanceReview $review): array
    {
        $period = $review->period;
        $startsOn = $period->starts_on->copy()->startOfDay();
        $endsOn = $period->ends_on->copy()->endOfDay();

        $tasks = Task::query()
            ->where('assigned_to', $review->employee_id)
            ->where(fn (Builder $query) => $query
                ->whereBetween('due_date', [$startsOn, $endsOn])
                ->orWhereBetween('completed_at', [$startsOn, $endsOn]))
            ->get();

        $completed = $tasks->where('status', Task::STATUS_DONE);
        $onTime = $completed->filter(fn (Task $task) => $task->due_date === null
            || ($task->completed_at !== null
                && $task->completed_at->lessThanOrEqualTo($task->due_date->copy()->endOfDay())));
        $revisions = $tasks->isEmpty() ? 0 : TaskSubmission::query()
            ->whereIn('task_id', $tasks->pluck('id'))
            ->where('status', TaskSubmission::STATUS_REVISION_REQUESTED)
            ->count();

        $taskScore = $tasks->isEmpty() ? null : $this->clampScore(
            $completed->count() / $tasks->count() * 70
            + ($completed->isEmpty() ? 0 : $onTime->count() / $completed->count() * 30)
            - $revisions * (float) config('performance.revision_penalty', 2)
        );

        $presences = Presence::query()
            ->where('employee_id', $review->employee_id)
            ->whereBetween('date', [$startsOn, $endsOn])
            ->get();
        $presentDays = $presences
            ->whereIn('status', [Presence::STATUS_PRESENT, Presence::STATUS_LATE])
            ->count();
        $lateDays = $presences->where('status', Presence::STATUS_LATE)->count();
        $workdays = $this->calendar->countWorkdays($startsOn, $endsOn);

        $attendanceScore = $workdays === 0 ? null : $this->clampScore(
            $presentDays / $workdays * 100
            - $lateDays * (float) config('performance.late_penalty', 2)
        );

        $metrics = array_merge($review->metrics ?? [], [
            'task_total' => $tasks->count(),
            'task_completed' => $completed->count(),
            'task_on_time' => $onTime->count(),
            'task_revisions' => $revisions,
            'workdays' => $workdays,
            'present_days' => $presentDays,
            'late_days' => $lateDays,
            'late_minutes' => (int) $presences->sum('late_minutes'),
            'overtime_hours' => (float) OvertimeRequest::query()
                ->where('employee_id', $review->employee_id)
                ->where('status', OvertimeRequest::STATUS_APPROVED)
                ->whereBetween('date', [$startsOn, $endsOn])
                ->sum('hours'),
            'unpaid_leave_days' => (int) LeaveRequest::query()
                ->where('employee_id', $review->employee_id)
                ->where('leave_type', LeaveRequest::TYPE_UNPAID)
                ->where('status', LeaveRequest::STATUS_APPROVED)
                ->where('start_date', '<=', $endsOn)
                ->where('end_date', '>=', $startsOn)
                ->sum('total_days'),
            'task_score' => $taskScore,
            'attendance_score' => $attendanceScore,
            'computed_at' => now()->toDateTimeString(),
        ]);

        $review->update([
            'metrics' => $metrics,
            'task_score' => $taskScore,
            'attendance_score' => $attendanceScore,
        ]);

        return $metrics;
    }

    /**
     * Karyawan mengisi/memperbarui penilaian dirinya sebelum dinilai.
     *
     * @throws AuthorizationException|ValidationException
     */
    public function submitSelfAssessment(
        Employee $employee,
        PerformanceReview $review,
        string $text,
    ): PerformanceReview {
        if ($review->employee_id !== $employee->id) {
            throw new AuthorizationException('Penilaian diri hanya dapat diisi pemiliknya.');
        }

        $this->assertPeriodOpen($review);
        if (! in_array($review->status, [
            PerformanceReview::STATUS_DRAFT,
            PerformanceReview::STATUS_SUBMITTED,
        ], true)) {
            throw ValidationException::withMessages([
                'self_assessment' => 'Penilaian sudah dinilai atasan/HR dan tidak dapat diubah lagi.',
            ]);
        }

        $this->computeMetrics($review);
        $review->update([
            'self_assessment' => $text,
            'status' => PerformanceReview::STATUS_SUBMITTED,
            'submitted_at' => now(),
        ]);

        $this->audit->log('performance_self_assessment', $review,
            "Penilaian diri {$employee->fullname} untuk periode \"{$review->period->name}\" dikirim",
            null, ['status' => PerformanceReview::STATUS_SUBMITTED], $employee);

        return $review->refresh();
    }

    /**
     * Atasan/HR memberi skor aspek 1-5; skor akhir dan kategori
     * dihitung di sini. Boleh dikoreksi sebelum karyawan acknowledge.
     *
     * @param  array{quality: int, responsibility: int, teamwork: int, initiative: int}  $scores
     *
     * @throws AuthorizationException|ValidationException
     */
    public function review(
        Employee $reviewer,
        PerformanceReview $review,
        array $scores,
        ?string $notes = null,
    ): PerformanceReview {
        if (! $this->canReview($reviewer, $review)) {
            throw new AuthorizationException(
                'Hanya atasan langsung, penilai yang ditunjuk, atau HR yang dapat menilai karyawan ini.'
            );
        }

        $this->assertPeriodOpen($review);
        if ($review->status === PerformanceReview::STATUS_ACKNOWLEDGED) {
            throw ValidationException::withMessages([
                'status' => 'Penilaian sudah diketahui karyawan dan tidak dapat diubah lagi.',
            ]);
        }

        foreach (array_keys(PerformanceReview::SCORE_FIELDS) as $field) {
            $value = $scores[$field] ?? null;
            if (! is_numeric($value) || (int) $value < 1 || (int) $value > 5) {
                throw ValidationException::withMessages([
                    $field => 'Skor '.PerformanceReview::SCORE_FIELDS[$field].' harus antara 1 sampai 5.',
                ]);
            }
            $scores[$field] = (int) $value;
        }

        $this->computeMetrics($review);
        $reviewerScore = round(
            array_sum($scores) / count($scores) / 5 * 100,
            2
        );
        [$finalScore, $effectiveWeights] = $this->combineScores([
            'task' => $review->task_score,
            'attendance' => $review->attendance_score,
            'reviewer' => $reviewerScore,
        ]);

        $review->update(array_merge($scores, [
            'reviewer_notes' => $notes,
            'metrics' => array_merge($review->metrics ?? [], [
                'reviewer_score' => $reviewerScore,
                'weights' => $effectiveWeights,
            ]),
            'reviewer_score' => $reviewerScore,
            'final_score' => $finalScore,
            'category' => $this->categoryFor($finalScore),
            'status' => PerformanceReview::STATUS_REVIEWED,
            'reviewed_at' => now(),
        ]));

        $this->audit->log('performance_reviewed', $review,
            "Penilaian {$review->employee?->fullname} periode \"{$review->period->name}\" "
                ."dinilai {$reviewer->fullname}: skor akhir {$finalScore} ({$review->category})",
            null,
            ['final_score' => $finalScore, 'category' => $review->category],
            $reviewer);

        return $review->refresh();
    }

    /**
     * Karyawan menyatakan mengetahui hasil penilaian, dengan komentar
     * opsional. Setelah ini penilaian terkunci.
     *
     * @throws AuthorizationException|ValidationException
     */
    public function acknowledge(
        Employee $employee,
        PerformanceReview $review,
        ?string $comment = null,
    ): PerformanceReview {
        if ($review->employee_id !== $employee->id) {
            throw new AuthorizationException('Hanya pemilik penilaian yang dapat menyatakan mengetahui.');
        }

        if ($review->status !== PerformanceReview::STATUS_REVIEWED) {
            throw ValidationException::withMessages([
                'status' => 'Penilaian belum dinilai atasan/HR, belum dapat dinyatakan diketahui.',
            ]);
        }

        $review->update([
            'employee_comment' => $comment,
            'status' => PerformanceReview::STATUS_ACKNOWLEDGED,
            'acknowledged_at' => now(),
        ]);

        $this->audit->log('performance_acknowledged', $review,
            "Penilaian periode \"{$review->period->name}\" diketahui oleh {$employee->fullname}",
            ['status' => PerformanceReview::STATUS_REVIEWED],
            ['status' => PerformanceReview::STATUS_ACKNOWLEDGED],
            $employee);

        return $review->refresh();
    }

    /** HR semua; pemilik dirinya; penilai/atasan langsung bawahannya. */
    public function canView(Employee $actor, PerformanceReview $review): bool
    {
        return $actor->isHr()
            || $review->employee_id === $actor->id
            || $review->reviewer_id === $actor->id
            || (int) $review->employee?->supervisor_id === $actor->id;
    }

    /** Menilai tidak boleh untuk diri sendiri, termasuk HR menilai dirinya. */
    public function canReview(Employee $actor, PerformanceReview $review): bool
    {
        if ($review->employee_id === $actor->id) {
            return false;
        }

        return $actor->isHr()
            || $review->reviewer_id === $actor->id
            || (int) $review->employee?->supervisor_id === $actor->id;
    }

    /**
     * Query penilaian yang boleh dilihat aktor (HR: semua; selain itu
     * milik sendiri + bawahan langsung + yang ia nilai).
     */
    public function visibleReviewsFor(Employee $actor, ?PerformancePeriod $period = null): Builder
    {
        $query = PerformanceReview::query()
            ->with(['period', 'employee.department', 'reviewer'])
            ->when($period, fn (Builder $q) => $q->where('period_id', $period->id));

        if (! $actor->isHr()) {
            $query->where(fn (Builder $q) => $q
                ->where('employee_id', $actor->id)
                ->orWhere('reviewer_id', $actor->id)
                ->orWhereHas('employee', fn (Builder $employee) => $employee
                    ->where('supervisor_id', $actor->id)));
        }

        return $query->orderByDesc('period_id')->orderBy('employee_id');
    }

    /**
     * Rekap per departemen untuk satu periode: jumlah karyawan,
     * rata-rata skor komponen & akhir (yang sudah dinilai), dan
     * sebaran kategori.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function departmentRecap(PerformancePeriod $period): Collection
    {
        return $period->reviews()
            ->with('employee.department')
            ->get()
            ->groupBy(fn (PerformanceReview $review) => $review->employee?->department?->name ?? 'Tanpa Departemen')
            ->map(function (Collection $reviews, string $department) {
                $scored = $reviews->whereNotNull('final_score');

                return [
                    'department' => $department,
                    'total' => $reviews->count(),
                    'scored' => $scored->count(),
                    'avg_task_score' => $this->average($reviews, 'task_score'),
                    'avg_attendance_score' => $this->average($reviews, 'attendance_score'),
                    'avg_reviewer_score' => $this->average($reviews, 'reviewer_score'),
                    'avg_final_score' => $this->average($scored, 'final_score'),
                    'categories' => $scored->countBy('category')->all(),
                ];
            })
            ->sortBy('department')
            ->values();
    }

    /** Isi CSV rekap satu periode (satu baris per karyawan). */
    public function recapCsv(PerformancePeriod $period): string
    {
        $handle = fopen('php://temp', 'r+');
        // BOM agar Excel membaca UTF-8 (nama karyawan) dengan benar.
        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, [
            'Periode', 'Karyawan', 'Departemen', 'Penilai', 'Status',
            'Skor Tugas', 'Skor Presensi', 'Skor Penilai',
            'Skor Akhir', 'Kategori',
        ]);

        $period->reviews()
            ->with(['employee.department', 'reviewer'])
            ->get()
            ->sortBy(fn (PerformanceReview $review) => $review->employee?->fullname)
            ->each(function (PerformanceReview $review) use ($handle, $period) {
                fputcsv($handle, [
                    $period->name,
                    $review->employee?->fullname,
                    $review->employee?->department?->name ?? 'Tanpa Departemen',
                    $review->reviewer?->fullname ?? '-',
                    $review->statusLabel(),
                    $this->csvScore($review->task_score),
                    $this->csvScore($review->attendance_score),
                    $this->csvScore($review->reviewer_score),
                    $this->csvScore($review->final_score),
                    $review->category ?? '-',
                ]);
            });

        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        return $csv;
    }

    /**
     * Gabungkan skor komponen berbobot; komponen null dikeluarkan dan
     * bobotnya didistribusikan ulang proporsional.
     *
     * @param  array<string, float|null>  $scores
     * @return array{0: float, 1: array<string, float>} skor akhir & bobot efektif (%)
     */
    private function combineScores(array $scores): array
    {
        $weights = config('performance.weights', [
            'task' => 40, 'attendance' => 20, 'reviewer' => 40,
        ]);

        $available = array_filter($scores, fn ($score) => $score !== null);
        $totalWeight = array_sum(array_intersect_key($weights, $available));

        if ($available === [] || $totalWeight <= 0) {
            return [0.0, []];
        }

        $final = 0.0;
        $effective = [];
        foreach ($available as $component => $score) {
            $effective[$component] = round($weights[$component] / $totalWeight * 100, 2);
            $final += $score * $weights[$component] / $totalWeight;
        }

        return [round($final, 2), $effective];
    }

    private function categoryFor(float $finalScore): string
    {
        foreach (config('performance.categories', []) as $category) {
            if ($finalScore >= (float) $category['min']) {
                return $category['label'];
            }
        }

        return 'Perlu Perbaikan';
    }

    private function clampScore(float $score): float
    {
        return round(max(0.0, min(100.0, $score)), 2);
    }

    private function average(Collection $reviews, string $field): ?float
    {
        $values = $reviews->pluck($field)->filter(fn ($value) => $value !== null);

        return $values->isEmpty() ? null : round($values->avg(), 2);
    }

    private function csvScore(float|int|null $score): string
    {
        return $score === null ? '' : number_format((float) $score, 2, '.', '');
    }

    /** @throws ValidationException */
    private function assertPeriodOpen(PerformanceReview $review): void
    {
        if ($review->period->isClosed()) {
            throw ValidationException::withMessages([
                'status' => 'Periode penilaian sudah ditutup.',
            ]);
        }
    }
}
