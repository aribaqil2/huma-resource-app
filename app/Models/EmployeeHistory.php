<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Riwayat perubahan jabatan/gaji/departemen/atasan karyawan. */
class EmployeeHistory extends Model
{
    public const FIELDS = [
        'position' => 'Jabatan',
        'salary' => 'Gaji Pokok',
        'department_id' => 'Departemen',
        'supervisor_id' => 'Atasan Langsung',
    ];

    protected $fillable = [
        'employee_id',
        'field',
        'old_value',
        'new_value',
        'changed_by',
        'effective_date',
        'note',
    ];

    protected function casts(): array
    {
        return [
            'effective_date' => 'date',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function changer(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'changed_by');
    }

    public function fieldLabel(): string
    {
        return self::FIELDS[$this->field] ?? ucfirst(str_replace('_', ' ', (string) $this->field));
    }
}
