<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmployeeLoan extends Model
{
    public const STATUS_PENDING_SUPERVISOR = 'pending_supervisor';

    public const STATUS_PENDING_HR = 'pending_hr';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_PAID_OFF = 'paid_off';

    public const PENDING_STATUSES = [
        self::STATUS_PENDING_SUPERVISOR,
        self::STATUS_PENDING_HR,
    ];

    public const STATUSES = [
        self::STATUS_PENDING_SUPERVISOR => 'Menunggu Atasan',
        self::STATUS_PENDING_HR => 'Menunggu HR',
        self::STATUS_APPROVED => 'Berjalan',
        self::STATUS_REJECTED => 'Ditolak',
        self::STATUS_CANCELLED => 'Dibatalkan',
        self::STATUS_PAID_OFF => 'Lunas',
    ];

    protected $fillable = [
        'employee_id', 'amount', 'tenor_months', 'installment_amount',
        'reason', 'status', 'created_by',
        'supervisor_approved_by', 'supervisor_approved_at',
        'hr_approved_by', 'hr_approved_at', 'approved_at',
        'rejected_by', 'rejection_reason', 'paid_off_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'float',
            'tenor_months' => 'integer',
            'installment_amount' => 'float',
            'supervisor_approved_at' => 'datetime',
            'hr_approved_at' => 'datetime',
            'approved_at' => 'datetime',
            'paid_off_at' => 'datetime',
        ];
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    public function creator()
    {
        return $this->belongsTo(Employee::class, 'created_by');
    }

    public function installments()
    {
        return $this->hasMany(LoanInstallment::class)->orderBy('sequence');
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst((string) $this->status);
    }

    public function isPending(): bool
    {
        return in_array($this->status, self::PENDING_STATUSES, true);
    }

    /** Total cicilan yang sudah benar-benar terbayar. */
    public function paidTotal(): float
    {
        return (float) $this->installments
            ->where('status', LoanInstallment::STATUS_PAID)
            ->sum('amount');
    }

    /** Sisa pinjaman: berkurang saat cicilan terbayar (payroll paid). */
    public function outstandingBalance(): float
    {
        if (in_array($this->status, [self::STATUS_REJECTED, self::STATUS_CANCELLED], true)
            || $this->isPending()) {
            return 0.0;
        }

        return max(0.0, (float) $this->amount - $this->paidTotal());
    }
}
