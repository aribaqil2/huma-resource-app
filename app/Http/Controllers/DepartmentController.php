<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\CurrentEmployee;
use App\Models\Department;
use App\Models\Employee;
use App\Services\AuditLogger;
use App\Services\OrganizationService;
use Illuminate\Http\Request;

class DepartmentController extends Controller
{
    use CurrentEmployee;

    public function __construct(
        private OrganizationService $organization,
        private AuditLogger $audit,
    ) {}

    public function index()
    {
        $departments = Department::with('head')->orderBy('name')->get();

        return view('departments.index', compact('departments'));
    }

    public function create()
    {
        return view('departments.create', [
            'employees' => $this->headOptions(),
        ]);
    }

    public function store(Request $request)
    {
        $department = Department::create($this->validatedData($request));

        $this->audit->log('created', $department,
            "Departemen {$department->name} dibuat",
            null, $department->getAttributes(), $this->currentEmployee());

        return redirect()->route('departments.index')->with('success', 'Department created successfully.');
    }

    public function edit(int $id)
    {
        $department = Department::findOrFail($id);

        return view('departments.edit', [
            'department' => $department,
            'employees' => $this->headOptions(),
        ]);
    }

    public function update(Request $request, int $id)
    {
        $department = Department::findOrFail($id);
        $oldAttributes = $department->getAttributes();
        $department->update($this->validatedData($request));

        $this->audit->logModelChange('updated', $department, $oldAttributes,
            "Departemen {$department->name} diubah", $this->currentEmployee());

        return redirect()->route('departments.index')->with('success', 'Department updated successfully.');
    }

    public function destroy(int $id)
    {
        $department = Department::findOrFail($id);

        if ($department->employees()->exists()) {
            return redirect()->route('departments.index')
                ->with('error', 'Departemen masih memiliki karyawan dan tidak bisa dihapus.');
        }

        $this->audit->log('deleted', $department,
            "Departemen {$department->name} dihapus",
            $department->getAttributes(), null, $this->currentEmployee());
        $department->delete();

        return redirect()->route('departments.index')->with('success', 'Department deleted successfully.');
    }

    /** Pilihan kepala departemen: karyawan yang masih bekerja. */
    private function headOptions()
    {
        return Employee::working()->orderBy('fullname')
            ->get(['id', 'fullname', 'position']);
    }

    private function validatedData(Request $request): array
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'status' => 'required|string|max:50',
            'head_employee_id' => 'nullable|integer|exists:employees,id',
        ]);

        $this->organization->assertValidDepartmentHead(
            isset($validated['head_employee_id'])
                ? (int) $validated['head_employee_id'] : null
        );

        return [
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'status' => $validated['status'],
            'head_employee_id' => $validated['head_employee_id'] ?? null,
        ];
    }
}
