<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Task extends Model
{
    use HasFactory, SoftDeletes;

    public const STATUS_PENDING = 'pending';

    public const STATUS_ON_PROGRESS = 'on_progress';

    public const STATUS_SUBMITTED = 'submitted';

    public const STATUS_REVISION = 'revision';

    public const STATUS_DONE = 'done';

    public const STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_ON_PROGRESS,
        self::STATUS_SUBMITTED,
        self::STATUS_REVISION,
        self::STATUS_DONE,
    ];

    public const PRIORITIES = ['low', 'medium', 'high', 'urgent'];

    public const SUBMISSION_TYPES = ['none', 'file', 'link', 'text', 'file_or_link'];

    protected $fillable = [
        'title',
        'description',
        'assigned_to',
        'created_by',
        'due_date',
        'status',
        'priority',
        'submission_type',
        'submission_instruction',
        'requires_review',
        'started_at',
        'submitted_at',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'due_date' => 'date',
            'requires_review' => 'boolean',
            'started_at' => 'datetime',
            'submitted_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    /** Penerima tugas (nama relasi lama dipertahankan untuk view yang sudah ada). */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'assigned_to');
    }

    public function assignee(): BelongsTo
    {
        return $this->employee();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'created_by');
    }

    public function submissions(): HasMany
    {
        return $this->hasMany(TaskSubmission::class)->orderBy('version');
    }

    public function latestSubmission(): HasOne
    {
        return $this->hasOne(TaskSubmission::class)->latestOfMany('version');
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_PENDING => 'Pending',
            self::STATUS_ON_PROGRESS => 'Sedang Dikerjakan',
            self::STATUS_SUBMITTED => 'Menunggu Review',
            self::STATUS_REVISION => 'Perlu Revisi',
            self::STATUS_DONE => 'Selesai',
            default => ucfirst(str_replace('_', ' ', (string) $this->status)),
        };
    }

    public function statusBadgeClass(): string
    {
        return match ($this->status) {
            self::STATUS_PENDING => 'bg-warning',
            self::STATUS_ON_PROGRESS => 'bg-info',
            self::STATUS_SUBMITTED => 'bg-primary',
            self::STATUS_REVISION => 'bg-danger',
            self::STATUS_DONE => 'bg-success',
            default => 'bg-secondary',
        };
    }

    public function priorityLabel(): string
    {
        return match ($this->priority) {
            'low' => 'Rendah',
            'medium' => 'Sedang',
            'high' => 'Tinggi',
            'urgent' => 'Mendesak',
            default => ucfirst((string) $this->priority),
        };
    }

    public function priorityBadgeClass(): string
    {
        return match ($this->priority) {
            'low' => 'bg-secondary',
            'medium' => 'bg-info',
            'high' => 'bg-warning',
            'urgent' => 'bg-danger',
            default => 'bg-secondary',
        };
    }

    public function submissionTypeLabel(): string
    {
        return match ($this->submission_type) {
            'none' => 'Tanpa Bukti',
            'file' => 'File / Dokumen',
            'link' => 'Link',
            'text' => 'Teks / Laporan',
            'file_or_link' => 'File atau Link',
            default => ucfirst(str_replace('_', ' ', (string) $this->submission_type)),
        };
    }

    public function isOverdue(): bool
    {
        return $this->status !== self::STATUS_DONE
            && $this->due_date !== null
            && $this->due_date->lt(now()->startOfDay());
    }

    public function isVisibleTo(?int $employeeId, bool $isHr): bool
    {
        return $isHr
            || ($employeeId !== null && in_array($employeeId, [$this->assigned_to, $this->created_by], true));
    }

    public function isManageableBy(?int $employeeId, bool $isHr): bool
    {
        if ($this->status === self::STATUS_DONE && ! $isHr) {
            return false;
        }

        return $isHr || ($employeeId !== null && $employeeId === $this->created_by);
    }
}
