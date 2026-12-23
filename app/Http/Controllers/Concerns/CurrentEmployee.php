<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Employee;

/**
 * Karyawan yang sedang login beserta helper izin/lingkup timnya.
 * Middleware CheckRole tetap gerbang kasar per role; trait ini yang
 * dipakai controller untuk lingkup data (Fase 3).
 */
trait CurrentEmployee
{
    protected function currentEmployee(): ?Employee
    {
        // Sengaja tanpa cache: instance controller dapat dipakai ulang
        // antar-request dalam satu proses (mis. test), dan izin role
        // bisa berubah di tengah proses.
        $employeeId = auth()->user()?->employee_id ?? session('employee_id');

        return $employeeId
            ? Employee::with('role')->find((int) $employeeId)
            : null;
    }

    protected function employeeId(): ?int
    {
        return $this->currentEmployee()?->id;
    }

    protected function isHr(): bool
    {
        return (bool) $this->currentEmployee()?->isHr();
    }

    protected function hasPermission(string $permission): bool
    {
        return (bool) $this->currentEmployee()?->hasPermission($permission);
    }

    /** @return list<int>|null null berarti semua karyawan (HR) */
    protected function visibleEmployeeIds(string $teamPermission = 'employees.view_team'): ?array
    {
        $employee = $this->currentEmployee();

        // null dari Employee berarti semua karyawan (HR); hanya
        // pengguna tanpa karyawan yang lingkupnya kosong.
        return $employee === null
            ? []
            : $employee->visibleEmployeeIdsFor($teamPermission);
    }

    protected function canViewEmployee(Employee|int $employee): bool
    {
        return (bool) $this->currentEmployee()?->canViewEmployee($employee);
    }
}
