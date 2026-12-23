<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

class ThrPayment extends Model
{
    public const STATUS_DRAFT = 'draft';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_PAID = 'paid';

    public const STATUSES = [
        self::STATUS_DRAFT => 'Draft',
        self::STATUS_APPROVED => 'Disetujui',
        self::STATUS_PAID => 'Dibayar',
    ];

    protected $fillable = [
        'holiday_name', 'holiday_date', 'pay_date', 'status', 'notes',
        'created_by', 'approved_by', 'approved_at', 'paid_at',
    ];

    protected function casts(): array
    {
        return [
            'holiday_date' => 'date',
            'pay_date' => 'date',
            'approved_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    public function items()
    {
        return $this->hasMany(ThrPaymentItem::class)->orderBy('employee_name');
    }

    public function creator()
    {
        return $this->belongsTo(Employee::class, 'created_by');
    }

    public function approver()
    {
        return $this->belongsTo(Employee::class, 'approved_by');
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst((string) $this->status);
    }

    /** Batas akhir pembayaran THR: H-7 sebelum hari raya. */
    public function payDeadline(): Carbon
    {
        return $this->holiday_date->copy()
            ->subDays((int) config('payroll.thr.pay_days_before_holiday', 7));
    }

    /** Tanggal bayar direncanakan melewati batas H-7? */
    public function isLatePlanned(): bool
    {
        return $this->pay_date->gt($this->payDeadline());
    }
}
