<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Checklist onboarding/offboarding per karyawan (instance dari
 * template). Status completed tercapai bila semua item selesai.
 */
class OnboardingChecklist extends Model
{
    public const STATUS_IN_PROGRESS = 'in_progress';

    public const STATUS_COMPLETED = 'completed';

    protected $fillable = [
        'employee_id', 'type', 'status', 'started_at',
        'completed_at', 'created_by',
    ];

    protected $attributes = [
        'type' => OnboardingTemplate::TYPE_ONBOARDING,
        'status' => self::STATUS_IN_PROGRESS,
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'date',
            'completed_at' => 'datetime',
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

    public function items()
    {
        return $this->hasMany(OnboardingChecklistItem::class)
            ->orderBy('sort_order')->orderBy('id');
    }

    public function typeLabel(): string
    {
        return OnboardingTemplate::TYPES[$this->type] ?? ucfirst((string) $this->type);
    }

    public function isOffboarding(): bool
    {
        return $this->type === OnboardingTemplate::TYPE_OFFBOARDING;
    }

    /** Progres selesai dalam persen (0-100, dibulatkan). */
    public function progressPercent(): int
    {
        $items = $this->relationLoaded('items') ? $this->items : $this->items()->get();

        if ($items->isEmpty()) {
            return 100;
        }

        $done = $items->whereNotNull('completed_at')->count();

        return (int) round($done / $items->count() * 100);
    }
}
