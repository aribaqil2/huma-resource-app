<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Employee extends Model
{
    use HasFactory, SoftDeletes;

    public const TAX_STATUSES = ['TK/0', 'TK/1', 'TK/2', 'TK/3', 'K/0', 'K/1', 'K/2', 'K/3'];

    protected $fillable = [
        'fullname',
        'employee_number',
        'email',
        'phone_number',
        'address',
        'birth_date',
        'hire_date',
        'department_id',
        'role_id',
        'position',
        'employment_type',
        'status',
        'salary',
        'position_allowance',
        'transport_allowance',
        'meal_allowance',
        'tax_status',
        'bank_name',
        'bank_account_number',
        'bank_account_name',
        'bpjs_health_number',
        'bpjs_employment_number',
        'annual_leave_quota',
    ];

    protected $attributes = [
        'annual_leave_quota' => 12,
    ];

    protected function casts(): array
    {
        return [
            'salary' => 'float',
            'position_allowance' => 'float',
            'transport_allowance' => 'float',
            'meal_allowance' => 'float',
            'annual_leave_quota' => 'integer',
        ];
    }

    public function department()
    {
        return $this->belongsTo(Department::class);
    }

    public function role()
    {
        return $this->belongsTo(Role::class);
    }

    public function payrolls()
    {
        return $this->hasMany(Payroll::class);
    }

    public function presences()
    {
        return $this->hasMany(Presence::class);
    }

    public function leaveRequests()
    {
        return $this->hasMany(LeaveRequest::class);
    }

    public function overtimeRequests()
    {
        return $this->hasMany(OvertimeRequest::class);
    }

    /** Total tunjangan tetap per bulan. */
    public function fixedAllowanceTotal(): float
    {
        return array_sum($this->fixedAllowances());
    }

    /** Dasar iuran BPJS: gaji pokok + tunjangan tetap. */
    public function bpjsBase(): float
    {
        return (float) $this->salary + $this->fixedAllowanceTotal();
    }

    /** Komponen tunjangan tetap yang masuk dasar iuran BPJS. */
    public function fixedAllowances(): array
    {
        return [
            'Tunjangan Jabatan' => (float) $this->position_allowance,
            'Tunjangan Transport' => (float) $this->transport_allowance,
            'Tunjangan Makan' => (float) $this->meal_allowance,
        ];
    }
}
