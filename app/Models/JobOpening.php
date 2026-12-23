<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Lowongan kerja (Fase 6A). Hanya status published yang tampil publik. */
class JobOpening extends Model
{
    use SoftDeletes;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_PUBLISHED = 'published';

    public const STATUS_CLOSED = 'closed';

    public const STATUSES = [
        self::STATUS_DRAFT => 'Draft',
        self::STATUS_PUBLISHED => 'Terbit',
        self::STATUS_CLOSED => 'Ditutup',
    ];

    public const EMPLOYMENT_TYPES = [
        'full-time' => 'Full-time',
        'part-time' => 'Part-time',
        'kontrak' => 'Kontrak',
        'magang' => 'Magang',
    ];

    protected $fillable = [
        'title', 'department_id', 'location', 'employment_type',
        'description', 'qualifications', 'salary_min', 'salary_max',
        'show_salary', 'quota', 'closing_date', 'status', 'created_by',
    ];

    protected $attributes = [
        'employment_type' => 'full-time',
        'show_salary' => false,
        'quota' => 1,
        'status' => self::STATUS_DRAFT,
    ];

    protected function casts(): array
    {
        return [
            'salary_min' => 'float',
            'salary_max' => 'float',
            'show_salary' => 'boolean',
            'quota' => 'integer',
            'closing_date' => 'date',
        ];
    }

    public function department()
    {
        return $this->belongsTo(Department::class);
    }

    public function creator()
    {
        return $this->belongsTo(Employee::class, 'created_by');
    }

    public function applications()
    {
        return $this->hasMany(JobApplication::class)->latest('id');
    }

    /** Lowongan yang boleh dilihat publik: terbit dan belum lewat tanggal tutup. */
    public function scopePubliclyVisible($query)
    {
        return $query->where('status', self::STATUS_PUBLISHED)
            ->where(function ($query) {
                $query->whereNull('closing_date')
                    ->orWhereDate('closing_date', '>=', now()->toDateString());
            });
    }

    public function isPubliclyVisible(): bool
    {
        return $this->status === self::STATUS_PUBLISHED
            && ($this->closing_date === null
                || $this->closing_date->gte(now()->startOfDay()));
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst((string) $this->status);
    }

    public function employmentTypeLabel(): string
    {
        return self::EMPLOYMENT_TYPES[$this->employment_type]
            ?? ucfirst((string) $this->employment_type);
    }

    /** Rentang gaji untuk publik; null bila flag tampil mati/kosong. */
    public function publicSalaryRange(): ?string
    {
        if (! $this->show_salary
            || ($this->salary_min === null && $this->salary_max === null)) {
            return null;
        }

        $format = fn (?float $value) => $value === null
            ? null
            : 'Rp'.number_format($value, 0, ',', '.');

        if ($this->salary_min !== null && $this->salary_max !== null) {
            return $format($this->salary_min).' - '.$format($this->salary_max);
        }

        return $format($this->salary_min ?? $this->salary_max);
    }
}
