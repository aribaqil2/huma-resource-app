<?php

namespace App\Services;

use App\Models\Employee;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Aturan struktur organisasi: atasan langsung dan kepala departemen
 * harus karyawan yang masih bekerja, atasan tidak boleh diri sendiri
 * dan tidak boleh membentuk lingkaran rantai pelaporan.
 */
class OrganizationService
{
    /**
     * @throws ValidationException berkunci "supervisor_id"
     */
    public function assertValidSupervisor(?int $employeeId, ?int $supervisorId): void
    {
        if ($supervisorId === null) {
            return;
        }

        if ($employeeId !== null && $supervisorId === $employeeId) {
            throw ValidationException::withMessages([
                'supervisor_id' => 'Karyawan tidak bisa menjadi atasan dirinya sendiri.',
            ]);
        }

        $supervisor = Employee::find($supervisorId);

        if (! $supervisor || ! $supervisor->isWorking()) {
            throw ValidationException::withMessages([
                'supervisor_id' => 'Atasan harus karyawan yang masih bekerja (aktif/masa percobaan).',
            ]);
        }

        // Lingkaran: karyawan tidak boleh muncul di rantai atasan calon
        // atasannya (mis. A melapor ke B, B tidak boleh melapor ke A,
        // begitu pula rantai yang lebih panjang).
        if ($employeeId !== null
            && in_array($employeeId, $supervisor->ancestorIds(), true)) {
            throw ValidationException::withMessages([
                'supervisor_id' => 'Atasan tersebut membentuk lingkaran struktur organisasi.',
            ]);
        }
    }

    /**
     * @throws ValidationException berkunci "head_employee_id"
     */
    public function assertValidDepartmentHead(?int $headEmployeeId): void
    {
        if ($headEmployeeId === null) {
            return;
        }

        $head = Employee::find($headEmployeeId);

        if (! $head || ! $head->isWorking()) {
            throw ValidationException::withMessages([
                'head_employee_id' => 'Kepala departemen harus karyawan yang masih bekerja (aktif/masa percobaan).',
            ]);
        }
    }

    /**
     * Pohon struktur organisasi karyawan yang masih bekerja.
     * Karyawan yang atasannya kosong/tidak lagi bekerja menjadi akar.
     * Hanya relasi nama/jabatan/departemen/cabang yang dimuat agar
     * halaman ini aman dilihat semua karyawan login.
     *
     * @return Collection<int, array{employee: Employee, children: Collection}>
     */
    public function tree(): Collection
    {
        $employees = Employee::query()
            ->working()
            ->with('department:id,name')
            ->orderBy('fullname')
            ->get(['id', 'fullname', 'position', 'department_id', 'supervisor_id', 'branch']);

        $ids = $employees->pluck('id')->all();
        $childrenBySupervisor = $employees
            ->filter(fn (Employee $employee) => $employee->supervisor_id !== null
                && in_array($employee->supervisor_id, $ids, true)
                && $employee->supervisor_id !== $employee->id)
            ->groupBy('supervisor_id');

        $build = function (Employee $employee, array $visited) use (&$build, $childrenBySupervisor) {
            $visited[$employee->id] = true;
            $children = ($childrenBySupervisor->get($employee->id) ?? collect())
                ->reject(fn (Employee $child) => isset($visited[$child->id]))
                ->map(fn (Employee $child) => $build($child, $visited))
                ->values();

            return ['employee' => $employee, 'children' => $children];
        };

        return $employees
            ->filter(fn (Employee $employee) => $employee->supervisor_id === null
                || ! in_array($employee->supervisor_id, $ids, true)
                || $employee->supervisor_id === $employee->id)
            ->map(fn (Employee $employee) => $build($employee, []))
            ->values();
    }
}
