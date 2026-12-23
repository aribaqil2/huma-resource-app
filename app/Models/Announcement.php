<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Pengumuman perusahaan; department_id null berarti untuk semua
 * karyawan. Lampiran berada di disk privat.
 */
class Announcement extends Model
{
    public const CATEGORIES = [
        'umum' => 'Umum',
        'kebijakan' => 'Kebijakan',
        'acara' => 'Acara',
        'darurat' => 'Darurat',
    ];

    protected $fillable = [
        'title',
        'body',
        'category',
        'department_id',
        'pinned',
        'publish_at',
        'expire_at',
        'attachment_path',
        'attachment_name',
        'created_by',
    ];

    protected $attributes = [
        'category' => 'umum',
        'pinned' => false,
    ];

    protected function casts(): array
    {
        return [
            'pinned' => 'boolean',
            'publish_at' => 'datetime',
            'expire_at' => 'datetime',
        ];
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'created_by');
    }

    public function reads(): HasMany
    {
        return $this->hasMany(AnnouncementRead::class);
    }

    /**
     * Pengumuman yang sedang tayang untuk karyawan ini: sudah
     * diterbitkan, belum kedaluwarsa, dan ditujukan ke semua
     * departemen atau departemennya. Yang disematkan tampil dulu.
     */
    public function scopeVisibleFor(Builder $query, Employee $employee): Builder
    {
        return $query
            ->where('publish_at', '<=', now())
            ->where(fn (Builder $q) => $q
                ->whereNull('expire_at')
                ->orWhere('expire_at', '>', now()))
            ->where(fn (Builder $q) => $q
                ->whereNull('department_id')
                ->orWhere('department_id', $employee->department_id))
            ->orderByDesc('pinned')
            ->orderByDesc('publish_at');
    }

    public function isVisibleTo(Employee $employee): bool
    {
        return $this->publish_at !== null
            && $this->publish_at->lessThanOrEqualTo(now())
            && ($this->expire_at === null || $this->expire_at->greaterThan(now()))
            && ($this->department_id === null
                || (int) $this->department_id === (int) $employee->department_id);
    }

    public function isScheduled(): bool
    {
        return $this->publish_at !== null && $this->publish_at->greaterThan(now());
    }

    public function isExpired(): bool
    {
        return $this->expire_at !== null && $this->expire_at->lessThanOrEqualTo(now());
    }

    public function hasAttachment(): bool
    {
        return filled($this->attachment_path);
    }

    public function isReadBy(Employee|int $employee): bool
    {
        $employeeId = $employee instanceof Employee ? $employee->id : $employee;

        if ($this->relationLoaded('reads')) {
            return $this->reads->contains('employee_id', $employeeId);
        }

        return $this->reads()->where('employee_id', $employeeId)->exists();
    }

    public function categoryLabel(): string
    {
        return self::CATEGORIES[$this->category] ?? ucfirst((string) $this->category);
    }

    public function categoryBadgeClass(): string
    {
        return match ($this->category) {
            'kebijakan' => 'bg-primary',
            'acara' => 'bg-info',
            'darurat' => 'bg-danger',
            default => 'bg-secondary',
        };
    }

    /** Label sasaran: nama departemen atau "Semua Departemen". */
    public function targetLabel(): string
    {
        return $this->department?->name ?? 'Semua Departemen';
    }
}
