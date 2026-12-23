<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Penilaian kinerja satu karyawan pada satu periode: penilaian diri,
 * skor atasan/HR (skala 1-5), dan skor akhir gabungan tugas +
 * presensi + penilai (lihat config/performance.php).
 */
class PerformanceReview extends Model
{
    public const STATUS_DRAFT = 'draft';

    public const STATUS_SUBMITTED = 'submitted';

    public const STATUS_REVIEWED = 'reviewed';

    public const STATUS_ACKNOWLEDGED = 'acknowledged';

    public const STATUSES = [
        self::STATUS_DRAFT => 'Belum Diisi',
        self::STATUS_SUBMITTED => 'Penilaian Diri Terkirim',
        self::STATUS_REVIEWED => 'Sudah Dinilai',
        self::STATUS_ACKNOWLEDGED => 'Diketahui Karyawan',
    ];

    /** Aspek penilaian atasan/HR beserta label UI-nya. */
    public const SCORE_FIELDS = [
        'quality' => 'Kualitas Kerja',
        'responsibility' => 'Tanggung Jawab',
        'teamwork' => 'Kerja Sama',
        'initiative' => 'Inisiatif',
    ];

    protected $fillable = [
        'period_id',
        'employee_id',
        'reviewer_id',
        'status',
        'self_assessment',
        'quality',
        'responsibility',
        'teamwork',
        'initiative',
        'reviewer_notes',
        'employee_comment',
        'metrics',
        'task_score',
        'attendance_score',
        'reviewer_score',
        'final_score',
        'category',
        'submitted_at',
        'reviewed_at',
        'acknowledged_at',
    ];

    protected $attributes = [
        'status' => self::STATUS_DRAFT,
    ];

    protected function casts(): array
    {
        return [
            'quality' => 'integer',
            'responsibility' => 'integer',
            'teamwork' => 'integer',
            'initiative' => 'integer',
            'metrics' => 'array',
            'task_score' => 'float',
            'attendance_score' => 'float',
            'reviewer_score' => 'float',
            'final_score' => 'float',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'acknowledged_at' => 'datetime',
        ];
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(PerformancePeriod::class, 'period_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'reviewer_id');
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst((string) $this->status);
    }

    public function statusBadgeClass(): string
    {
        return match ($this->status) {
            self::STATUS_DRAFT => 'bg-secondary',
            self::STATUS_SUBMITTED => 'bg-warning',
            self::STATUS_REVIEWED => 'bg-primary',
            self::STATUS_ACKNOWLEDGED => 'bg-success',
            default => 'bg-secondary',
        };
    }

    public function categoryBadgeClass(): string
    {
        return match ($this->category) {
            'Sangat Baik' => 'bg-success',
            'Baik' => 'bg-primary',
            'Cukup' => 'bg-warning',
            'Perlu Perbaikan' => 'bg-danger',
            default => 'bg-secondary',
        };
    }

    /** Skor terbaca dua desimal gaya Indonesia, "-" bila belum ada. */
    public static function scoreLabel(float|int|null $score): string
    {
        return $score === null ? '-' : number_format((float) $score, 2, ',', '.');
    }
}
