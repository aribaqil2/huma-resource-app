<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class LeaveRequest extends Model
{
    use HasFactory, SoftDeletes;

    public const TYPE_ANNUAL = 'annual';

    public const TYPE_SICK = 'sick';

    public const TYPE_PERMISSION = 'permission';

    public const TYPE_UNPAID = 'unpaid';

    public const TYPES = [
        self::TYPE_ANNUAL => 'Cuti Tahunan',
        self::TYPE_SICK => 'Sakit',
        self::TYPE_PERMISSION => 'Izin',
        self::TYPE_UNPAID => 'Cuti Tanpa Gaji',
    ];

    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUSES = [
        self::STATUS_PENDING => 'Menunggu Persetujuan',
        self::STATUS_APPROVED => 'Disetujui',
        self::STATUS_REJECTED => 'Ditolak',
        self::STATUS_CANCELLED => 'Dibatalkan',
    ];

    /**
     * Nilai lama sebelum normalisasi Fase 2, dipetakan agar label tetap
     * benar selama UI cuti lama belum diganti.
     */
    private const LEGACY_TYPES = [
        'vacation' => self::TYPE_ANNUAL,
        'sick leave' => self::TYPE_SICK,
        'birth leave' => self::TYPE_PERMISSION,
    ];

    private const LEGACY_STATUSES = [
        'confirm' => self::STATUS_APPROVED,
        'reject' => self::STATUS_REJECTED,
    ];

    protected $fillable = [
        'employee_id',
        'leave_type',
        'start_date',
        'end_date',
        'status',
        'reason',
        'attachment_path',
        'attachment_original_name',
        'approved_by',
        'approved_at',
        'rejection_reason',
        'total_days',
    ];

    protected $attributes = [
        'status' => self::STATUS_PENDING,
        'total_days' => 0,
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'approved_at' => 'datetime',
            'total_days' => 'integer',
        ];
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    public function approver()
    {
        return $this->belongsTo(Employee::class, 'approved_by');
    }

    public function typeLabel(): string
    {
        $type = self::LEGACY_TYPES[$this->leave_type] ?? $this->leave_type;

        return self::TYPES[$type] ?? ucfirst((string) $this->leave_type);
    }

    public function statusLabel(): string
    {
        $status = self::LEGACY_STATUSES[$this->status] ?? $this->status;

        return self::STATUSES[$status] ?? ucfirst((string) $this->status);
    }
}
