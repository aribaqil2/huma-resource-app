<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

class Bonus extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_PAID = 'paid';

    public const STATUSES = [
        self::STATUS_PENDING => 'Menunggu Persetujuan',
        self::STATUS_APPROVED => 'Disetujui',
        self::STATUS_REJECTED => 'Ditolak',
        self::STATUS_PAID => 'Dibayar',
    ];

    public const TYPES = [
        'kinerja' => 'Bonus Kinerja',
        'tahunan' => 'Bonus Tahunan',
        'proyek' => 'Bonus Proyek',
        'lainnya' => 'Bonus Lainnya',
    ];

    protected $fillable = [
        'employee_id', 'title', 'type', 'amount',
        'target_year', 'target_month', 'status',
        'created_by', 'approved_by', 'approved_at',
        'rejected_by', 'rejection_reason', 'payroll_period_id',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'float',
            'target_year' => 'integer',
            'target_month' => 'integer',
            'approved_at' => 'datetime',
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

    public function approver()
    {
        return $this->belongsTo(Employee::class, 'approved_by');
    }

    public function payrollPeriod()
    {
        return $this->belongsTo(PayrollPeriod::class);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst((string) $this->status);
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? ucfirst((string) $this->type);
    }

    public function targetLabel(): string
    {
        return Carbon::create($this->target_year, $this->target_month, 1)
            ->locale('id')->translatedFormat('F Y');
    }

    /** Nama komponen di slip gaji. */
    public function componentName(): string
    {
        return 'Bonus '.$this->title;
    }
}
