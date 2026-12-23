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
        'pending' => self::STATUS_PENDING_HR,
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
        'supervisor_approved_by',
        'supervisor_approved_at',
        'hr_approved_by',
        'hr_approved_at',
        'rejected_by',
        'rejected_stage',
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
            'supervisor_approved_at' => 'datetime',
            'hr_approved_at' => 'datetime',
            'total_days' => 'integer',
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
