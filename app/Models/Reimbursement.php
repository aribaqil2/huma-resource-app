<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Klaim reimbursement karyawan (Fase 5E).
 *
 * Approval mengikuti pola Fase 3: atasan langsung dulu
 * (pending_supervisor), lalu HR final (pending_hr) yang menetapkan
 * cara bayar: lewat payroll atau transfer terpisah.
 */
class Reimbursement extends Model
{
    public const CATEGORIES = [
        'transport' => 'Transport',
        'makan' => 'Makan',
        'penginapan' => 'Penginapan',
        'peralatan' => 'Peralatan',
        'lainnya' => 'Lainnya',
    ];

    public const STATUS_PENDING_SUPERVISOR = 'pending_supervisor';

    public const STATUS_PENDING_HR = 'pending_hr';

    public const PENDING_STATUSES = [
        self::STATUS_PENDING_SUPERVISOR,
        self::STATUS_PENDING_HR,
    ];

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_PAID = 'paid';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUSES = [
        self::STATUS_PENDING_SUPERVISOR => 'Menunggu Atasan',
        self::STATUS_PENDING_HR => 'Menunggu HR',
        self::STATUS_APPROVED => 'Disetujui',
        self::STATUS_REJECTED => 'Ditolak',
        self::STATUS_PAID => 'Sudah Dibayar',
        self::STATUS_CANCELLED => 'Dibatalkan',
    ];

    public const PAYMENT_PAYROLL = 'payroll';

    public const PAYMENT_TRANSFER = 'transfer';

    public const PAYMENT_METHODS = [
        self::PAYMENT_PAYROLL => 'Lewat Payroll',
        self::PAYMENT_TRANSFER => 'Transfer Terpisah',
    ];

    protected $fillable = [
        'employee_id', 'category', 'expense_date', 'amount', 'description',
        'receipt_path', 'receipt_name', 'status', 'payment_method',
        'supervisor_approved_by', 'supervisor_approved_at',
        'hr_approved_by', 'hr_approved_at',
        'rejected_by', 'rejected_stage', 'rejection_reason',
        'payroll_period_id', 'paid_at',
    ];

    protected $attributes = [
        'category' => 'lainnya',
        'status' => self::STATUS_PENDING_HR,
    ];

    protected function casts(): array
    {
        return [
            'expense_date' => 'date',
            'amount' => 'float',
            'supervisor_approved_at' => 'datetime',
            'hr_approved_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class);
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

    public function payrollPeriod()
    {
        return $this->belongsTo(PayrollPeriod::class);
    }

    public function isPending(): bool
    {
        return in_array($this->status, self::PENDING_STATUSES, true);
    }

    public function categoryLabel(): string
    {
        return self::CATEGORIES[$this->category] ?? ucfirst((string) $this->category);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst((string) $this->status);
    }

    public function statusBadgeClass(): string
    {
        return match ($this->status) {
            self::STATUS_PENDING_SUPERVISOR, self::STATUS_PENDING_HR => 'bg-warning',
            self::STATUS_APPROVED => 'bg-primary',
            self::STATUS_PAID => 'bg-success',
            self::STATUS_REJECTED => 'bg-danger',
            default => 'bg-secondary',
        };
    }

    public function paymentMethodLabel(): ?string
    {
        return $this->payment_method === null
            ? null
            : (self::PAYMENT_METHODS[$this->payment_method]
                ?? ucfirst($this->payment_method));
    }
}
