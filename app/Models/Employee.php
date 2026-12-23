<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Employee extends Model
{
    use HasFactory, SoftDeletes;

    public const TAX_STATUSES = ['TK/0', 'TK/1', 'TK/2', 'TK/3', 'K/0', 'K/1', 'K/2', 'K/3'];

    public const STATUS_ACTIVE = 'active';

    public const STATUS_PROBATION = 'probation';

    public const STATUS_RESIGNED = 'resigned';

    public const STATUS_TERMINATED = 'terminated';

    public const STATUSES = [
        self::STATUS_ACTIVE => 'Aktif',
        self::STATUS_PROBATION => 'Masa Percobaan',
        self::STATUS_RESIGNED => 'Resign',
        self::STATUS_TERMINATED => 'Diberhentikan',
    ];

    /** Status yang masih bekerja (termasuk masa percobaan). */
    public const WORKING_STATUSES = [self::STATUS_ACTIVE, self::STATUS_PROBATION];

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
        'tax_id',
        'whatsapp_number',
        'annual_leave_quota',
        'supervisor_id',
        'branch',
        'contract_end_date',
        'probation_end_date',
        'resign_date',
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
            'birth_date' => 'date',
            'hire_date' => 'date',
            'contract_end_date' => 'date',
            'probation_end_date' => 'date',
            'resign_date' => 'date',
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

    /** Atasan langsung dalam struktur organisasi. */
    public function supervisor()
    {
        return $this->belongsTo(Employee::class, 'supervisor_id');
    }

    /** Bawahan langsung. */
    public function subordinates()
    {
        return $this->hasMany(Employee::class, 'supervisor_id');
    }

    public function histories()
    {
        return $this->hasMany(EmployeeHistory::class)
            ->orderByDesc('effective_date')->orderByDesc('id');
    }

    public function documents()
    {
        return $this->hasMany(EmployeeDocument::class)->latest();
    }

    public function headedDepartments()
    {
        return $this->hasMany(Department::class, 'head_employee_id');
    }

    /** Karyawan yang masih bekerja: aktif atau masa percobaan. */
    public function scopeWorking($query)
    {
        return $query->whereIn('status', self::WORKING_STATUSES);
    }

    public function isWorking(): bool
    {
        return in_array(strtolower((string) $this->status), self::WORKING_STATUSES, true);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[strtolower((string) $this->status)]
            ?? ucfirst((string) $this->status);
    }

    public function isHr(): bool
    {
        return $this->role?->title === 'HR';
    }

    public function hasPermission(string $permission): bool
    {
        return $this->isHr() || (bool) $this->role?->hasPermission($permission);
    }

    /** @return list<string> */
    public function permissions(): array
    {
        return $this->role?->effectivePermissions() ?? [];
    }

    /**
     * Id seluruh bawahan langsung dan tidak langsung (rekursif).
     * Set yang sudah dikunjungi mencegah lingkaran data lama membuat
     * perulangan tak berujung.
     *
     * @return list<int>
     */
    public function teamMemberIds(): array
    {
        $ids = [];
        $queue = [$this->id];
        $visited = [$this->id => true];

        while ($queue !== []) {
            $currentIds = array_splice($queue, 0);
            $childIds = Employee::query()
                ->whereIn('supervisor_id', $currentIds)
                ->pluck('id')
                ->all();

            foreach ($childIds as $childId) {
                if (! isset($visited[$childId])) {
                    $visited[$childId] = true;
                    $ids[] = (int) $childId;
                    $queue[] = (int) $childId;
                }
            }
        }

        return $ids;
    }

    /**
     * Id rantai atasan ke atas (atasan langsung, atasannya, dst.).
     *
     * @return list<int>
     */
    public function ancestorIds(): array
    {
        $ids = [];
        $visited = [$this->id => true];
        $supervisorId = $this->supervisor_id;

        while ($supervisorId !== null && ! isset($visited[$supervisorId])) {
            $visited[$supervisorId] = true;
            $ids[] = (int) $supervisorId;
            $supervisorId = Employee::query()->whereKey($supervisorId)
                ->value('supervisor_id');
        }

        return $ids;
    }

    /**
     * Boleh melihat data karyawan lain (di luar struktur organisasi
     * yang hanya menampilkan nama/jabatan/departemen): HR semua,
     * pemilik izin tim hanya bawahannya, selain itu hanya diri sendiri.
     */
    public function canViewEmployee(Employee|int $employee): bool
    {
        $employeeId = $employee instanceof Employee ? $employee->id : $employee;

        if ($this->isHr() || $employeeId === $this->id) {
            return true;
        }

        return $this->hasPermission('employees.view_team')
            && in_array($employeeId, $this->teamMemberIds(), true);
    }

    /**
     * Lingkup id karyawan yang datanya boleh dilihat; null berarti
     * semua karyawan (HR).
     *
     * @return list<int>|null
     */
    public function visibleEmployeeIds(): ?array
    {
        return $this->visibleEmployeeIdsFor('employees.view_team');
    }

    /**
     * Lingkup id karyawan untuk satu modul berdasarkan izin tim modul
     * tersebut (mis. leave.view_team); null berarti semua (HR).
     * Mencabut izin satu modul tidak membuka modul lain.
     *
     * @return list<int>|null
     */
    public function visibleEmployeeIdsFor(string $teamPermission): ?array
    {
        if ($this->isHr()) {
            return null;
        }

        if ($this->hasPermission($teamPermission)) {
            return [$this->id, ...$this->teamMemberIds()];
        }

        return [$this->id];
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

    public function bonuses()
    {
        return $this->hasMany(Bonus::class);
    }

    public function loans()
    {
        return $this->hasMany(EmployeeLoan::class);
    }

    public function thrItems()
    {
        return $this->hasMany(ThrPaymentItem::class);
    }

    public function priorTaxData()
    {
        return $this->hasMany(EmployeePriorTaxData::class);
    }

    public function onboardingChecklists()
    {
        return $this->hasMany(OnboardingChecklist::class)->latest('id');
    }

    public function assetAssignments()
    {
        return $this->hasMany(AssetAssignment::class)->latest('id');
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
