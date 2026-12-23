<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\CurrentEmployee;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Role;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\EmployeeHistoryRecorder;
use App\Services\OnboardingService;
use App\Services\OrganizationService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Data karyawan dengan lingkup Fase 3:
 * HR melihat/mengelola semua; Manager melihat tim + dirinya;
 * karyawan biasa hanya dirinya di daftar ini (nama rekan lain ada di
 * Struktur Organisasi tanpa data sensitif). Gaji/bank/BPJS hanya
 * ditampilkan ke HR.
 */
class EmployeeController extends Controller
{
    use CurrentEmployee;

    public function __construct(
        private OrganizationService $organization,
        private EmployeeHistoryRecorder $historyRecorder,
        private AuditLogger $audit,
        private OnboardingService $onboarding,
    ) {}

    public function index()
    {
        $visibleIds = $this->visibleEmployeeIds();

        $employees = Employee::query()
            ->with(['department', 'role', 'supervisor'])
            ->when($visibleIds !== null,
                fn ($query) => $query->whereIn('id', $visibleIds))
            ->orderBy('fullname')
            ->get();

        return view('employees.index', [
            'employees' => $employees,
            'isHr' => $this->isHr(),
            'currentEmployeeId' => $this->employeeId(),
        ]);
    }

    public function create()
    {
        abort_unless($this->hasPermission('employees.manage'), 403);

        return view('employees.create', [
            'departments' => Department::orderBy('name')->get(),
            'roles' => Role::orderBy('title')->get(),
            'supervisors' => $this->supervisorOptions(),
            'statuses' => Employee::STATUSES,
        ]);
    }

    public function store(Request $request)
    {
        abort_unless($this->hasPermission('employees.manage'), 403);

        $employee = Employee::create($this->validatedData($request));

        $this->audit->log('created', $employee,
            "Karyawan {$employee->fullname} dibuat",
            null, $employee->getAttributes(), $this->currentEmployee());

        // Karyawan baru manual langsung mendapat checklist onboarding
        // (Fase 6B), sama seperti hasil konversi kandidat.
        if ($employee->isWorking()) {
            $this->onboarding->startOnboarding($employee, $this->currentEmployee());
        }

        return redirect()->route('employees.index')->with('success', 'Employee created successfully.');
    }

    public function show(int $id)
    {
        $employee = Employee::with(['department', 'role', 'supervisor'])
            ->findOrFail($id);

        abort_unless($this->canViewEmployee($employee), 403);

        $isOwnerOrHr = $this->isHr() || $this->employeeId() === $employee->id;

        return view('employees.show', [
            'employee' => $employee,
            'isHr' => $this->isHr(),
            // Riwayat (termasuk gaji) dan dokumen hanya HR/pemilik.
            'histories' => $isOwnerOrHr
                ? $employee->histories()->with('changer')->get()
                : collect(),
            'documents' => $isOwnerOrHr
                ? $employee->documents()->with('uploader')->get()
                : collect(),
            'canManageDocuments' => $isOwnerOrHr,
            'employeeUser' => User::query()
                ->where('employee_id', $employee->id)->first(),
        ]);
    }

    public function edit(int $id)
    {
        abort_unless($this->hasPermission('employees.manage'), 403);

        $employee = Employee::findOrFail($id);

        return view('employees.edit', [
            'employee' => $employee,
            'departments' => Department::orderBy('name')->get(),
            'roles' => Role::orderBy('title')->get(),
            'supervisors' => $this->supervisorOptions($employee),
            'statuses' => Employee::STATUSES,
        ]);
    }

    public function update(Request $request, int $id)
    {
        abort_unless($this->hasPermission('employees.manage'), 403);

        $employee = Employee::findOrFail($id);
        $oldAttributes = $employee->getAttributes();
        $oldStatus = $employee->status;

        $employee->update($this->validatedData($request, $employee));

        $this->historyRecorder->recordChanges(
            $employee, $oldAttributes, $this->currentEmployee());
        $this->audit->logModelChange('updated', $employee, $oldAttributes,
            "Data karyawan {$employee->fullname} diubah", $this->currentEmployee());

        // Fase 6B: masuk status resign/terminated memulai offboarding
        // (checklist + akun login dinonaktifkan); kembali bekerja
        // mengaktifkan akun lagi.
        if ($oldStatus !== $employee->status) {
            if (in_array($employee->status,
                [Employee::STATUS_RESIGNED, Employee::STATUS_TERMINATED], true)) {
                $this->onboarding->startOffboarding($employee, $this->currentEmployee());
            } elseif ($employee->isWorking()) {
                $this->onboarding->reactivateUser($employee, $this->currentEmployee());
            }
        }

        return redirect()->route('employees.index')->with('success', 'Employee updated successfully.');
    }

    public function destroy(int $id)
    {
        abort_unless($this->hasPermission('employees.manage'), 403);

        $employee = Employee::findOrFail($id);
        $this->audit->log('deleted', $employee,
            "Karyawan {$employee->fullname} dihapus",
            $employee->getAttributes(), null, $this->currentEmployee());
        $employee->delete();

        return redirect()->route('employees.index')->with('success', 'Employee deleted successfully.');
    }

    /** Pilihan atasan: karyawan yang masih bekerja, selain dirinya. */
    private function supervisorOptions(?Employee $employee = null)
    {
        return Employee::query()
            ->working()
            ->when($employee, fn ($query) => $query->whereKeyNot($employee->id))
            ->orderBy('fullname')
            ->get(['id', 'fullname', 'position']);
    }

    private function validatedData(Request $request, ?Employee $employee = null): array
    {
        $validated = $request->validate([
            'fullname' => 'required|string|max:255',
            'employee_number' => [
                'nullable', 'string', 'max:50',
                Rule::unique('employees', 'employee_number')->ignore($employee?->id),
            ],
            'email' => [
                'required', 'email',
                Rule::unique('employees', 'email')->ignore($employee?->id),
            ],
            'phone_number' => 'nullable|string|max:20',
            'address' => 'nullable|string|max:500',
            'birth_date' => 'nullable|date',
            'hire_date' => 'required|date',
            'department_id' => 'required|exists:departments,id',
            'role_id' => 'required|exists:roles,id',
            'supervisor_id' => 'nullable|integer|exists:employees,id',
            'branch' => 'nullable|string|max:100',
            'position' => 'nullable|string|max:100',
            'employment_type' => 'nullable|in:PKWT,PKWTT',
            'status' => ['required', Rule::in(array_keys(Employee::STATUSES))],
            'contract_end_date' => 'nullable|date|after_or_equal:hire_date',
            'probation_end_date' => 'nullable|date|after_or_equal:hire_date',
            'resign_date' => 'nullable|date',
            'annual_leave_quota' => 'nullable|integer|min:0|max:365',
            'salary' => 'required|numeric|min:0',
            'position_allowance' => 'nullable|numeric|min:0',
            'transport_allowance' => 'nullable|numeric|min:0',
            'meal_allowance' => 'nullable|numeric|min:0',
            'tax_status' => ['nullable', Rule::in(Employee::TAX_STATUSES)],
            'bank_name' => 'nullable|string|max:100',
            'bank_account_number' => 'nullable|string|max:50',
            'bank_account_name' => 'nullable|string|max:100',
            'bpjs_health_number' => 'nullable|string|max:50',
            'bpjs_employment_number' => 'nullable|string|max:50',
            'tax_id' => 'nullable|string|max:30',
            'whatsapp_number' => 'nullable|string|max:20',
        ]);

        $this->organization->assertValidSupervisor(
            $employee?->id,
            isset($validated['supervisor_id']) ? (int) $validated['supervisor_id'] : null,
        );

        // Nilai null dipertahankan agar atasan/cabang/tanggal kontrak
        // bisa dikosongkan lagi; bawaan hanya untuk kolom berdefault.
        return array_merge([
            'employment_type' => 'PKWTT',
            'tax_status' => 'TK/0',
            'position_allowance' => 0,
            'transport_allowance' => 0,
            'meal_allowance' => 0,
            'annual_leave_quota' => 12,
        ], array_filter($validated, fn ($value) => $value !== null), [
            'supervisor_id' => $validated['supervisor_id'] ?? null,
            'branch' => $validated['branch'] ?? null,
            'contract_end_date' => $validated['contract_end_date'] ?? null,
            'probation_end_date' => $validated['probation_end_date'] ?? null,
            'resign_date' => $validated['resign_date'] ?? null,
            'tax_id' => $validated['tax_id'] ?? null,
            'whatsapp_number' => $validated['whatsapp_number'] ?? null,
        ]);
    }
}
