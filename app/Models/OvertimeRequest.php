<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OvertimeRequest extends Model
{
    public const STATUS_PENDING_SUPERVISOR = 'pending_supervisor';

    public const STATUS_PENDING_HR = 'pending_hr';

    /**
     * Alias lama: pengajuan tanpa atasan langsung menunggu HR, sama
     * seperti status pending sebelum Fase 3.
     */
    public const STATUS_PENDING = self::STATUS_PENDING_HR;

    public const PENDING_STATUSES = [
        self::STATUS_PENDING_SUPERVISOR,
        self::STATUS_PENDING_HR,
    ];

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUSES = [
        self::STATUS_PENDING_SUPERVISOR => 'Menunggu Atasan',
        self::STATUS_PENDING_HR => 'Menunggu HR',
        self::STATUS_APPROVED => 'Disetujui',
        self::STATUS_REJECTED => 'Ditolak',
        self::STATUS_CANCELLED => 'Dibatalkan',
    ];

    protected $fillable = [
        'employee_id',
        'date',
        'start_time',
        'end_time',
        'hours',
        'reason',
        'status',
        'amount',
        'approved_by',
        'approved_at',
        'supervisor_approved_by',
        'supervisor_approved_at',
        'hr_approved_by',
        'hr_approved_at',
        'rejected_by',
        'rejected_stage',
        'rejection_reason',
        'payroll_period_id',
    ];

    protected $attributes = [
        'status' => self::STATUS_PENDING,
        'amount' => 0,
    ];

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'hours' => 'float',
            'amount' => 'float',
            'approved_at' => 'datetime',
            'supervisor_approved_at' => 'datetime',
            'hr_approved_at' => 'datetime',
        ];
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    /** Penyetuju final (HR); kolom lama dipertahankan. */
    public function approver()
    {
        return $this->belongsTo(Employee::class, 'approved_by');
    }

    public function supervisorApprover()
    {
        return $this->belongsTo(Employee::class, 'supervisor_approved_by');
    }

    public function hrApprover()
    {
        return $this->belongsTo(Employee::class, 'hr_approved_by');
    }

    public function rejecter()
    {
        return $this->belongsTo(Employee::class, 'rejected_by');
    }

    /** Status lama 'pending' dibaca sebagai menunggu HR. */
    public function normalizedStatus(): string
    {
        return $this->status === 'pending' ? self::STATUS_PENDING_HR : (string) $this->status;
    }

    public function isPending(): bool
    {
        return in_array($this->normalizedStatus(), self::PENDING_STATUSES, true);
    }

    public function period()
    {
        return $this->belongsTo(PayrollPeriod::class, 'payroll_period_id');
    }

    public function statusLabel(): string
    {
        $status = $this->status === 'pending' ? self::STATUS_PENDING_HR : $this->status;

        return self::STATUSES[$status] ?? ucfirst((string) $this->status);
    }
}
