<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\Employee;
use App\Models\Role;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class EmployeeController extends Controller
{
    public function index()
    {
        $employees = Employee::all();

        return view('employees.index', compact('employees'));
    }

    public function create()
    {
        $departments = Department::all();
        $roles = Role::all();

        return view('employees.create', compact('departments', 'roles'));
    }

    public function store(Request $request)
    {
        Employee::create($this->validatedData($request));

        return redirect()->route('employees.index')->with('success', 'Employee created successfully.');
    }

    public function show(int $id)
    {
        $employee = Employee::findOrFail($id);

        return view('employees.show', compact('employee'));
    }

    public function edit(int $id)
    {
        $employee = Employee::find($id);
        $departments = Department::all();
        $roles = Role::all();

        return view('employees.edit', compact('employee', 'departments', 'roles'));
    }

    public function update(Request $request, int $id)
    {
        $employee = Employee::findOrFail($id);
        $employee->update($this->validatedData($request, $employee));

        return redirect()->route('employees.index')->with('success', 'Employee updated successfully.');
    }

    public function destroy(int $id)
    {
        $employee = Employee::findOrFail($id);
        $employee->delete();

        return redirect()->route('employees.index')->with('success', 'Employee deleted successfully.');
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
            'phone_number' => 'required|string|max:15',
            'address' => 'required',
            'birth_date' => 'required|date',
            'hire_date' => 'required|date',
            'department_id' => 'required|exists:departments,id',
            'role_id' => 'required|exists:roles,id',
            'position' => 'nullable|string|max:100',
            'employment_type' => 'nullable|in:PKWT,PKWTT',
            'status' => 'required|string',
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
        ]);

        return array_merge([
            'employment_type' => 'PKWTT',
            'tax_status' => 'TK/0',
            'position_allowance' => 0,
            'transport_allowance' => 0,
            'meal_allowance' => 0,
        ], array_filter($validated, fn ($value) => $value !== null));
    }
}
