<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Lamaran kandidat pada satu lowongan (Fase 6A). CV di disk private. */
class JobApplication extends Model
{
    public const STAGE_APPLIED = 'applied';

    public const STAGE_SCREENING = 'screening';

    public const STAGE_INTERVIEW = 'interview';

    public const STAGE_OFFERING = 'offering';

    public const STAGE_HIRED = 'hired';

    public const STAGE_REJECTED = 'rejected';

    public const STAGES = [
        self::STAGE_APPLIED => 'Lamaran Masuk',
        self::STAGE_SCREENING => 'Screening',
        self::STAGE_INTERVIEW => 'Interview',
        self::STAGE_OFFERING => 'Offering',
        self::STAGE_HIRED => 'Diterima (Hired)',
        self::STAGE_REJECTED => 'Ditolak',
    ];

    protected $fillable = [
        'job_opening_id', 'name', 'email', 'phone', 'cv_path',
        'cv_original_name', 'cover_letter', 'portfolio_url',
        'privacy_consent_at', 'stage', 'rating',
        'employee_id', 'converted_at', 'converted_by',
    ];

    protected $attributes = [
        'stage' => self::STAGE_APPLIED,
    ];

    protected function casts(): array
    {
        return [
            'privacy_consent_at' => 'datetime',
            'rating' => 'integer',
            'converted_at' => 'datetime',
        ];
    }

    public function opening()
    {
        return $this->belongsTo(JobOpening::class, 'job_opening_id');
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    public function converter()
    {
        return $this->belongsTo(Employee::class, 'converted_by');
    }

    public function stageHistories()
    {
        return $this->hasMany(ApplicationStageHistory::class)
            ->orderBy('created_at')->orderBy('id');
    }

    public function notes()
    {
        return $this->hasMany(ApplicationNote::class)->latest('id');
    }

    public function interviews()
    {
        return $this->hasMany(Interview::class)->orderBy('scheduled_at');
    }

    public function stageLabel(): string
    {
        return self::STAGES[$this->stage] ?? ucfirst((string) $this->stage);
    }

    public function isConverted(): bool
    {
        return $this->employee_id !== null;
    }
}
