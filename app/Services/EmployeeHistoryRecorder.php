<?php

namespace App\Services;

use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeHistory;

/**
 * Mencatat riwayat perubahan jabatan, gaji pokok, departemen, dan
 * atasan langsung setiap kali HR mengubah data karyawan.
 * Nilai departemen/atasan disimpan sebagai nama agar riwayat tetap
 * terbaca walau data asalnya berubah/terhapus.
 */
class EmployeeHistoryRecorder
{
    /**
     * @param  array<string, mixed>  $oldAttributes  atribut sebelum update
     */
    public function recordChanges(Employee $employee, array $oldAttributes, ?Employee $changedBy): void
    {
        foreach (array_keys(EmployeeHistory::FIELDS) as $field) {
            $oldValue = $oldAttributes[$field] ?? null;
            $newValue = $employee->{$field};

            if ($this->valuesEqual($field, $oldValue, $newValue)) {
                continue;
            }

            EmployeeHistory::create([
                'employee_id' => $employee->id,
                'field' => $field,
                'old_value' => $this->displayValue($field, $oldValue),
                'new_value' => $this->displayValue($field, $newValue),
                'changed_by' => $changedBy?->id,
                'effective_date' => now()->toDateString(),
            ]);
        }
    }

    private function valuesEqual(string $field, mixed $old, mixed $new): bool
    {
        if ($field === 'salary') {
            return (float) ($old ?? 0) === (float) ($new ?? 0);
        }

        return (string) ($old ?? '') === (string) ($new ?? '');
    }

    private function displayValue(string $field, mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return match ($field) {
            'salary' => 'Rp'.number_format((float) $value, 0, ',', '.'),
            'department_id' => Department::withTrashed()->find($value)?->name
                ?? "Departemen #{$value}",
            'supervisor_id' => Employee::withTrashed()->find($value)?->fullname
                ?? "Karyawan #{$value}",
            default => (string) $value,
        };
    }
}
