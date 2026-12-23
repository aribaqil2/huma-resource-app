<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\CurrentEmployee;
use App\Models\Employee;
use App\Models\EmployeeLoan;
use App\Services\AuditLogger;
use App\Services\LoanService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Kasbon karyawan: karyawan mengajukan (approval atasan lalu HR),
 * HR dapat membuat langsung untuk karyawan lain, melunasi dipercepat,
 * dan membatalkan sebelum cair. Karyawan melihat sisa pinjamannya.
 */
class EmployeeLoanController extends Controller
{
    use CurrentEmployee;

    public function __construct(
        private LoanService $loanService,
        private AuditLogger $audit,
    ) {}

    public function index()
    {
        $loans = EmployeeLoan::with(['employee', 'installments'])
            ->when(! $this->isHr(),
                fn ($query) => $query->where('employee_id', $this->employeeId()))
            ->latest('id')
            ->get();

        // Pengajuan yang menunggu keputusan aktor saat ini.
        $awaitingDecision = $loans->filter(
            fn (EmployeeLoan $loan) => $this->loanService->canDecide($loan, $this->currentEmployee())
        )->pluck('id')->all();

        return view('loans.index', [
            'loans' => $loans,
            'isHr' => $this->isHr(),
            'currentEmployeeId' => $this->employeeId(),
            'awaitingDecision' => $awaitingDecision,
        ]);
    }

    public function create()
    {
        return view('loans.create', [
            'isHr' => $this->isHr(),
            'employees' => $this->isHr()
                ? Employee::working()->orderBy('fullname')->get()
                : collect(),
            'maxRatio' => config('payroll.loan.max_installment_ratio', 0.5),
        ]);
    }

    public function store(Request $request)
    {
        $actor = $this->currentEmployee();
        abort_unless($actor !== null, 403);

        $validated = $request->validate([
            'employee_id' => 'nullable|exists:employees,id',
            'amount' => 'required|numeric|min:1',
            'tenor_months' => 'required|integer|min:1|max:'
                .config('payroll.loan.max_tenor_months', 60),
            'reason' => 'nullable|string|max:1000',
        ]);

        // Hanya HR yang boleh membuatkan untuk karyawan lain.
        $employeeId = $this->isHr() && ! empty($validated['employee_id'])
            ? (int) $validated['employee_id']
            : $actor->id;
        $employee = Employee::findOrFail($employeeId);

        try {
            $this->loanService->assertWithinLimit(
                $employee, (float) $validated['amount'], (int) $validated['tenor_months']
            );
        } catch (ValidationException $exception) {
            return back()->withInput()
                ->withErrors($exception->validator->errors());
        }

        $createdDirectlyByHr = $this->isHr() && $employeeId !== $actor->id;

        $loan = EmployeeLoan::create([
            'employee_id' => $employeeId,
            'amount' => $validated['amount'],
            'tenor_months' => $validated['tenor_months'],
            'installment_amount' => $this->loanService->installmentAmount(
                (float) $validated['amount'], (int) $validated['tenor_months']
            ),
            'reason' => $validated['reason'] ?? null,
            'status' => $createdDirectlyByHr
                ? EmployeeLoan::STATUS_APPROVED
                : $this->loanService->initialStatus($employee),
            'created_by' => $actor->id,
        ]);

        if ($createdDirectlyByHr) {
            $this->loanService->activate($loan, $actor);
        }

        $this->audit->log('created', $loan,
            "Kasbon {$employee->fullname} dibuat".($createdDirectlyByHr ? ' langsung oleh HR' : ''),
            null, $loan->getAttributes(), $actor);

        return redirect()->route('loans.show', $loan)->with('success',
            $createdDirectlyByHr
                ? 'Kasbon dibuat dan jadwal cicilan dimulai bulan berikutnya.'
                : 'Pengajuan kasbon terkirim dan menunggu persetujuan.');
    }

    public function show(EmployeeLoan $loan)
    {
        abort_unless(
            $this->isHr() || $this->employeeId() === $loan->employee_id,
            403
        );

        $loan->load(['employee', 'creator', 'installments.payrollPeriod']);

        return view('loans.show', [
            'loan' => $loan,
            'isHr' => $this->isHr(),
            'canDecide' => $this->loanService->canDecide($loan, $this->currentEmployee()),
        ]);
    }

    public function approve(EmployeeLoan $loan)
    {
        try {
            $this->loanService->approve($loan, $this->currentEmployee());
        } catch (ValidationException $exception) {
            return back()->with('error', $exception->validator->errors()->first());
        }

        return back()->with('success', 'Kasbon disetujui pada tahap ini.');
    }

    public function reject(Request $request, EmployeeLoan $loan)
    {
        $validated = $request->validate([
            'rejection_reason' => 'required|string|max:500',
        ]);

        try {
            $this->loanService->reject(
                $loan, $this->currentEmployee(), $validated['rejection_reason']
            );
        } catch (ValidationException $exception) {
            return back()->with('error', $exception->validator->errors()->first());
        }

        return back()->with('success', 'Pengajuan kasbon ditolak.');
    }

    public function cancel(EmployeeLoan $loan)
    {
        abort_unless(
            $this->isHr() || $this->employeeId() === $loan->employee_id,
            403
        );

        try {
            $this->loanService->cancel($loan, $this->currentEmployee());
        } catch (ValidationException $exception) {
            return back()->with('error', $exception->validator->errors()->first());
        }

        return back()->with('success', 'Kasbon dibatalkan.');
    }

    public function payoff(EmployeeLoan $loan)
    {
        abort_unless($this->isHr(), 403);

        try {
            $this->loanService->payoff($loan, $this->currentEmployee());
        } catch (ValidationException $exception) {
            return back()->with('error', $exception->validator->errors()->first());
        }

        return back()->with('success', 'Kasbon dilunasi dipercepat.');
    }
}
