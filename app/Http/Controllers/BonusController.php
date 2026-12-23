<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\CurrentEmployee;
use App\Models\Bonus;
use App\Models\Employee;
use App\Services\AuditLogger;
use App\Services\BonusService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Bonus terstruktur: HR membuat & menyetujui (maker-checker), karyawan melihat miliknya. */
class BonusController extends Controller
{
    use CurrentEmployee;

    public function __construct(
        private BonusService $bonusService,
        private AuditLogger $audit,
    ) {}

    public function index()
    {
        $bonuses = Bonus::with(['employee', 'creator', 'approver'])
            ->when(! $this->isHr(),
                fn ($query) => $query->where('employee_id', $this->employeeId()))
            ->orderByDesc('target_year')->orderByDesc('target_month')
            ->latest('id')
            ->get();

        return view('bonuses.index', [
            'bonuses' => $bonuses,
            'isHr' => $this->isHr(),
            'currentEmployeeId' => $this->employeeId(),
        ]);
    }

    public function create()
    {
        abort_unless($this->isHr(), 403);

        return view('bonuses.create', [
            'employees' => Employee::working()->orderBy('fullname')->get(),
            'types' => Bonus::TYPES,
        ]);
    }

    public function store(Request $request)
    {
        abort_unless($this->isHr(), 403);

        $validated = $request->validate([
            'employee_id' => 'required|exists:employees,id',
            'title' => 'required|string|max:150',
            'type' => ['required', Rule::in(array_keys(Bonus::TYPES))],
            'amount' => 'required|numeric|min:1',
            'target_year' => 'required|integer|min:2020|max:2100',
            'target_month' => 'required|integer|min:1|max:12',
        ]);

        $bonus = Bonus::create($validated + [
            'status' => Bonus::STATUS_PENDING,
            'created_by' => $this->employeeId(),
        ]);

        $this->audit->log('created', $bonus,
            "Bonus {$bonus->title} untuk {$bonus->employee?->fullname} dibuat",
            null, $bonus->getAttributes(), $this->currentEmployee());

        return redirect()->route('bonuses.index')
            ->with('success', 'Bonus dibuat dan menunggu persetujuan HR lain.');
    }

    public function approve(Bonus $bonus)
    {
        abort_unless($this->isHr(), 403);

        try {
            $this->bonusService->approve($bonus, $this->currentEmployee());
        } catch (ValidationException $exception) {
            return back()->with('error', $exception->validator->errors()->first());
        }

        return back()->with('success', 'Bonus disetujui dan akan masuk payroll periode target.');
    }

    public function reject(Request $request, Bonus $bonus)
    {
        abort_unless($this->isHr(), 403);

        $validated = $request->validate([
            'rejection_reason' => 'required|string|max:500',
        ]);

        try {
            $this->bonusService->reject(
                $bonus, $this->currentEmployee(), $validated['rejection_reason']
            );
        } catch (ValidationException $exception) {
            return back()->with('error', $exception->validator->errors()->first());
        }

        return back()->with('success', 'Bonus ditolak.');
    }
}
