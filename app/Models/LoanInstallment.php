<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

class LoanInstallment extends Model
{
    public const STATUS_SCHEDULED = 'scheduled';
    public const STATUS_CLAIMED = 'claimed';
    public const STATUS_PAID = 'paid';
    public const STATUS_CANCELLED = 'cancelled';

    public const STATUSES = [
        self::STATUS_SCHEDULED => 'Terjadwal',
        self::STATUS_CLAIMED => 'Masuk Payroll',
        self::STATUS_PAID => 'Terbayar',
        self::STATUS_CANCELLED => 'Dibatalkan',
    ];

    protected $fillable = [
        'employee_loan_id', 'sequence', 'due_year', 'due_month',
        'amount', 'status', 'payroll_period_id', 'paid_at', 'paid_via',
    ];

    protected function casts(): array
    {
        return [
            'sequence' => 'integer',
            'due_year' => 'integer',
            'due_month' => 'integer',
            'amount' => 'float',
            'paid_at' => 'datetime',
        ];
    }

    public function loan()
    {
        return $this->belongsTo(EmployeeLoan::class, 'employee_loan_id');
    }

    public function payrollPeriod()
    {
        return $this->belongsTo(PayrollPeriod::class);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst((string) $this->status);
    }

    public function dueLabel(): string
    {
        return Carbon::create($this->due_year, $this->due_month, 1)
            ->locale('id')->translatedFormat('F Y');
    }
}
