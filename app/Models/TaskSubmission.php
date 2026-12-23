<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TaskSubmission extends Model
{
    public const STATUS_SUBMITTED = 'submitted';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REVISION_REQUESTED = 'revision_requested';

    protected $fillable = [
        'task_id',
        'submitted_by',
        'version',
        'notes',
        'link_url',
        'file_path',
        'original_filename',
        'mime_type',
        'file_size',
        'status',
        'reviewed_by',
        'review_comment',
        'submitted_at',
        'reviewed_at',
    ];

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'file_size' => 'integer',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'submitted_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'reviewed_by');
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_SUBMITTED => 'Menunggu Review',
            self::STATUS_APPROVED => 'Disetujui',
            self::STATUS_REVISION_REQUESTED => 'Perlu Revisi',
            default => ucfirst(str_replace('_', ' ', (string) $this->status)),
        };
    }

    public function statusBadgeClass(): string
    {
        return match ($this->status) {
            self::STATUS_SUBMITTED => 'bg-primary',
            self::STATUS_APPROVED => 'bg-success',
            self::STATUS_REVISION_REQUESTED => 'bg-danger',
            default => 'bg-secondary',
        };
    }
}
