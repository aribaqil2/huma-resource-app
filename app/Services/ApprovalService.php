<?php

namespace App\Services;

use App\Models\CompanySetting;
use App\Models\Employee;
use App\Models\EmployeeLoan;
use App\Models\LeaveRequest;
use App\Models\Reimbursement;
use App\Models\OvertimeRequest;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Approval berjenjang cuti & lembur (Fase 3).
 *
 * Alur: pengaju yang punya atasan langsung yang masih bekerja masuk
 * tahap atasan (pending_supervisor), lalu tahap HR final (pending_hr),
 * baru approved. Tanpa atasan langsung, pengajuan langsung ke HR.
 * Atasan yang mengajukan sendiri naik ke atasannya/HR karena status
 * awal dihitung dari supervisor pengaju, dan tidak ada tahap yang
 * boleh disetujui pengaju sendiri (termasuk HR).
 *
 * Saldo cuti hanya berkurang pada approved final (LeaveService hanya
 * menghitung status approved) dan lembur hanya masuk payroll pada
 * approved final (PayrollPeriodService hanya mengambil approved).
 */
class ApprovalService
{
    public function __construct(
        private LeaveService $leaveService,
        private OvertimeCalculator $overtimeCalculator,
        private WorkCalendarService $calendar,
        private AuditLogger $audit,
        private ?NotificationService $notifications = null,
    ) {}

    /** Status awal pengajuan berdasarkan atasan langsung pengaju. */
    public function initialStatus(Employee $requester): string
    {
        $supervisor = $requester->supervisor;

        return $supervisor !== null
            && $supervisor->id !== $requester->id
            && $supervisor->isWorking()
                ? LeaveRequest::STATUS_PENDING_SUPERVISOR
                : LeaveRequest::STATUS_PENDING_HR;
    }

    /**
     * Boleh memutuskan pengajuan pada tahap saat ini?
     * Tahap atasan hanya atasan langsung pengaju; tahap HR hanya HR.
     * Bila atasan sudah tidak bekerja/terhapus saat pengajuan masih di
     * tahap atasan, HR boleh mengambil alih sebagai persetujuan final
     * agar pengajuan tidak menggantung selamanya.
     */
    public function canDecide(LeaveRequest|OvertimeRequest $request, ?Employee $actor): bool
    {
        if ($actor === null || ! $request->isPending()) {
            return false;
        }

        if ($actor->id === $request->employee_id) {
            return false;
        }

        if ($request->normalizedStatus() === LeaveRequest::STATUS_PENDING_SUPERVISOR) {
            $supervisor = $request->employee?->supervisor;

            if ($supervisor !== null && $supervisor->isWorking()) {
                return $actor->id === $supervisor->id;
            }

            return $actor->isHr();
        }

        return $actor->isHr();
    }

    /** Tahap keputusan berikutnya: supervisor, hr, atau null bila selesai. */
    public function currentStage(LeaveRequest|OvertimeRequest $request): ?string
    {
        return match ($request->normalizedStatus()) {
            LeaveRequest::STATUS_PENDING_SUPERVISOR => $this->supervisorStageAvailable($request)
                ? 'supervisor' : 'hr',
            LeaveRequest::STATUS_PENDING_HR => 'hr',
            default => null,
        };
    }

    /**
     * Setujui satu tahap. Mengembalikan status sesudahnya.
     *
     * @throws ValidationException bila saldo cuti tahunan tidak cukup
     *                             pada persetujuan final
     */
    public function approve(LeaveRequest|OvertimeRequest $request, Employee $actor): string
    {
        $this->assertCanDecide($request, $actor);
        $stage = $this->currentStage($request);
        $oldStatus = $request->status;

        if ($stage === 'supervisor') {
            $request->update([
                'status' => LeaveRequest::STATUS_PENDING_HR,
                'supervisor_approved_by' => $actor->id,
                'supervisor_approved_at' => now(),
            ]);
            $this->auditApproval($request, $actor, $oldStatus,
                'disetujui atasan langsung, menunggu HR final');
            $this->notifyDecision($request, 'disetujui atasan, menunggu persetujuan HR');

            return $request->status;
        }

        if ($request instanceof LeaveRequest) {
            $this->approveLeaveFinal($request, $actor);
        } else {
            $this->approveOvertimeFinal($request, $actor);
        }

        $this->auditApproval($request, $actor, $oldStatus, 'disetujui HR (final)');
        $this->notifyDecision($request, 'disetujui (final)');

        return $request->status;
    }

    /** Tolak pada tahap saat ini; pengajuan berhenti dan tidak naik tahap. */
    public function reject(
        LeaveRequest|OvertimeRequest $request,
        Employee $actor,
        string $reason,
    ): string {
        $this->assertCanDecide($request, $actor);
        $stage = $this->currentStage($request);
        $oldStatus = $request->status;

        $request->update([
            'status' => LeaveRequest::STATUS_REJECTED,
            'rejection_reason' => $reason,
            'rejected_by' => $actor->id,
            'rejected_stage' => $stage,
        ]);

        $label = $request instanceof LeaveRequest ? 'cuti' : 'lembur';
        $stageLabel = $stage === 'supervisor' ? 'atasan langsung' : 'HR';
        $this->audit->log('rejected', $request,
            "Pengajuan {$label} {$request->employee?->fullname} ditolak pada tahap {$stageLabel}",
            ['status' => $oldStatus],
            ['status' => $request->status, 'rejected_stage' => $stage,
                'rejection_reason' => $reason],
            $actor);
        $this->notifyDecision($request, "ditolak pada tahap {$stageLabel}");

        return $request->status;
    }

    /** Beri tahu pengaju hasil keputusan persetujuannya. */
    private function notifyDecision(LeaveRequest|OvertimeRequest $request, string $result): void
    {
        $label = $request instanceof LeaveRequest ? 'cuti' : 'lembur';
        $url = $request instanceof LeaveRequest ? '/leave-requests' : '/overtime';
        ($this->notifications ?? app(NotificationService::class))->notify(
            $request->employee_id, 'approval_decision',
            'Keputusan pengajuan '.$label,
            "Pengajuan {$label} Anda {$result}.", $url);
    }

    /**
     * Kotak Persetujuan: cuti & lembur yang menunggu keputusan aktor.
     * Atasan melihat tahap atasan bawahannya langsung; HR melihat tahap
     * HR (plus tahap atasan yang atasannya sudah tidak bekerja).
     * Pengajuan aktor sendiri tidak pernah masuk kotak ini.
     *
     * @return array{leaveRequests: Collection, overtimeRequests: Collection}
     */
    public function pendingFor(Employee $actor): array
    {
        return [
            'leaveRequests' => $this->pendingQuery(LeaveRequest::class, $actor),
            'overtimeRequests' => $this->pendingQuery(OvertimeRequest::class, $actor),
            // Fase 5: kasbon & reimbursement ikut kotak Persetujuan.
            'loans' => $this->pendingGeneric(EmployeeLoan::class, $actor),
            'reimbursements' => app(ReimbursementService::class)->pendingFor($actor),
        ];
    }

    public function pendingCountFor(Employee $actor): int
    {
        $pending = $this->pendingFor($actor);

        return $pending['leaveRequests']->count() + $pending['overtimeRequests']->count()
            + $pending['loans']->count() + $pending['reimbursements']->count();
    }

    /** Antrian tahap atasan/HR untuk model berstatus pending_* lain. */
    private function pendingGeneric(string $modelClass, Employee $actor): Collection
    {
        return $modelClass::query()
            ->with(['employee.supervisor'])
            ->where('employee_id', '!=', $actor->id)
            ->where(function ($query) use ($actor) {
                $query->where(function ($stage) use ($actor) {
                    $stage->where('status', 'pending_supervisor')
                        ->whereHas('employee', fn ($employee) => $employee
                            ->where('supervisor_id', $actor->id));
                });
                if ($actor->isHr()) {
                    $query->orWhere('status', 'pending_hr');
                    $query->orWhere(function ($stage) {
                        $stage->where('status', 'pending_supervisor')
                            ->whereDoesntHave('employee.supervisor',
                                fn ($supervisor) => $supervisor
                                    ->whereIn('status', Employee::WORKING_STATUSES));
                    });
                }
            })
            ->orderBy('created_at')
            ->get();
    }

    private function pendingQuery(string $modelClass, Employee $actor): Collection
    {
        return $modelClass::query()
            ->with(['employee.supervisor', 'supervisorApprover'])
            ->where('employee_id', '!=', $actor->id)
            ->where(function ($query) use ($actor) {
                // Tahap atasan: bawahan langsung aktor.
                $query->where(function ($stage) use ($actor) {
                    $stage->where('status', LeaveRequest::STATUS_PENDING_SUPERVISOR)
                        ->whereHas('employee', fn ($employee) => $employee
                            ->where('supervisor_id', $actor->id));
                });

                if ($actor->isHr()) {
                    // Tahap HR final.
                    $query->orWhere('status', LeaveRequest::STATUS_PENDING_HR);
                    // Tahap atasan yang atasannya hilang/tidak bekerja.
                    $query->orWhere(function ($stage) {
                        $stage->where('status', LeaveRequest::STATUS_PENDING_SUPERVISOR)
                            ->whereDoesntHave('employee.supervisor',
                                fn ($supervisor) => $supervisor
                                    ->whereIn('status', Employee::WORKING_STATUSES));
                    });
                }
            })
            ->orderBy('created_at')
            ->get()
            ->filter(fn ($request) => $this->canDecide($request, $actor))
            ->values();
    }

    private function supervisorStageAvailable(LeaveRequest|OvertimeRequest $request): bool
    {
        $supervisor = $request->employee?->supervisor;

        return $supervisor !== null && $supervisor->isWorking();
    }

    private function assertCanDecide(LeaveRequest|OvertimeRequest $request, Employee $actor): void
    {
        if (! $request->isPending()) {
            throw ValidationException::withMessages([
                'status' => 'Pengajuan ini sudah tidak menunggu persetujuan.',
            ]);
        }

        if ($actor->id === $request->employee_id) {
            throw ValidationException::withMessages([
                'status' => 'Anda tidak bisa menyetujui/menolak pengajuan Anda sendiri.',
            ]);
        }

        if (! $this->canDecide($request, $actor)) {
            throw ValidationException::withMessages([
                'status' => $request->normalizedStatus() === LeaveRequest::STATUS_PENDING_SUPERVISOR
                    ? 'Pengajuan ini menunggu persetujuan atasan langsung pengaju.'
                    : 'Pengajuan ini menunggu persetujuan HR.',
            ]);
        }
    }

    private function approveLeaveFinal(LeaveRequest $leaveRequest, Employee $actor): void
    {
        // Saldo diperiksa ulang pada persetujuan final, karena pengajuan
        // lain mungkin sudah disetujui setelah pengajuan ini dibuat.
        if ($leaveRequest->leave_type === LeaveRequest::TYPE_ANNUAL) {
            $this->leaveService->assertBalance(
                $leaveRequest->employee,
                $leaveRequest->start_date,
                $leaveRequest->end_date,
                $leaveRequest->id,
            );
        }

        $leaveRequest->update([
            'status' => LeaveRequest::STATUS_APPROVED,
            'approved_by' => $actor->id,
            'approved_at' => now(),
            'hr_approved_by' => $actor->id,
            'hr_approved_at' => now(),
            'rejection_reason' => null,
            'rejected_by' => null,
            'rejected_stage' => null,
            'total_days' => $this->leaveService->totalDays(
                $leaveRequest->start_date, $leaveRequest->end_date),
        ]);
    }

    private function approveOvertimeFinal(OvertimeRequest $overtime, Employee $actor): void
    {
        $company = CompanySetting::current();
        $employee = $overtime->employee;

        $overtime->update([
            'status' => OvertimeRequest::STATUS_APPROVED,
            'amount' => $this->overtimeCalculator->calculate(
                monthlyWageBase: $employee->bpjsBase(),
                hours: (float) $overtime->hours,
                isHolidayOrRestDay: ! $this->calendar->isWorkday($overtime->date, $company),
                workDaysPerWeek: (int) $company->work_days_per_week,
            ),
            'approved_by' => $actor->id,
            'approved_at' => now(),
            'hr_approved_by' => $actor->id,
            'hr_approved_at' => now(),
            'rejection_reason' => null,
            'rejected_by' => null,
            'rejected_stage' => null,
        ]);
    }

    private function auditApproval(
        LeaveRequest|OvertimeRequest $request,
        Employee $actor,
        string $oldStatus,
        string $stageDescription,
    ): void {
        $label = $request instanceof LeaveRequest ? 'cuti' : 'lembur';

        $this->audit->log('approved', $request,
            "Pengajuan {$label} {$request->employee?->fullname} {$stageDescription}",
            ['status' => $oldStatus],
            ['status' => $request->status],
            $actor);
    }
}
