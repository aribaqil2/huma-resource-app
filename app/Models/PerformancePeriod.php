<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Periode penilaian kinerja, mis. "Kinerja Q4 2026". */
class PerformancePeriod extends Model
{
    public const STATUS_DRAFT = 'draft';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_CLOSED = 'closed';

    public const STATUSES = [
        self::STATUS_DRAFT => 'Draf',
        self::STATUS_ACTIVE => 'Aktif',
        self::STATUS_CLOSED => 'Ditutup',
    ];

    protected $fillable = [
        'name',
        'starts_on',
        'ends_on',
        'status',
    ];

    protected $attributes = [
        'status' => self::STATUS_DRAFT,
    ];

    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'ends_on' => 'date',
        ];
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(PerformanceReview::class, 'period_id');
    }

    public function isClosed(): bool
    {
        return $this->status === self::STATUS_CLOSED;
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst((string) $this->status);
    }

    public function statusBadgeClass(): string
    {
        return match ($this->status) {
            self::STATUS_DRAFT => 'bg-secondary',
            self::STATUS_ACTIVE => 'bg-success',
            self::STATUS_CLOSED => 'bg-dark',
            default => 'bg-secondary',
        };
    }

    /** Rentang tanggal terbaca, mis. 07-12-2026 s.d. 18-12-2026. */
    public function rangeLabel(): string
    {
        return $this->starts_on?->format('d-m-Y').' s.d. '.$this->ends_on?->format('d-m-Y');
    }
}
