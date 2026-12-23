<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Dokumen perusahaan (SOP/kebijakan/formulir) di disk privat.
 * Mengunggah versi baru mengarsipkan versi sebelumnya lewat
 * previous_document_id, sehingga riwayat versi tetap terlacak.
 */
class CompanyDocument extends Model
{
    public const CATEGORIES = [
        'sop' => 'SOP',
        'kebijakan' => 'Kebijakan',
        'formulir' => 'Formulir',
        'lainnya' => 'Lainnya',
    ];

    public const STATUS_ACTIVE = 'aktif';

    public const STATUS_ARCHIVED = 'arsip';

    public const STATUSES = [
        self::STATUS_ACTIVE => 'Aktif',
        self::STATUS_ARCHIVED => 'Arsip',
    ];

    protected $fillable = [
        'title',
        'category',
        'version',
        'description',
        'file_path',
        'file_name',
        'file_size',
        'status',
        'previous_document_id',
        'uploaded_by',
    ];

    protected $attributes = [
        'category' => 'sop',
        'version' => '1',
        'status' => self::STATUS_ACTIVE,
    ];

    protected function casts(): array
    {
        return [
            'file_size' => 'integer',
        ];
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'uploaded_by');
    }

    public function previousDocument(): BelongsTo
    {
        return $this->belongsTo(CompanyDocument::class, 'previous_document_id');
    }

    public function newerVersions(): HasMany
    {
        return $this->hasMany(CompanyDocument::class, 'previous_document_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function categoryLabel(): string
    {
        return self::CATEGORIES[$this->category] ?? ucfirst((string) $this->category);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst((string) $this->status);
    }

    public function statusBadgeClass(): string
    {
        return $this->isActive() ? 'bg-success' : 'bg-secondary';
    }

    /** Ukuran berkas terbaca, mis. 1,2 MB. */
    public function fileSizeLabel(): string
    {
        $bytes = (int) $this->file_size;

        if ($bytes <= 0) {
            return '-';
        }

        if ($bytes < 1024) {
            return $bytes.' B';
        }

        if ($bytes < 1024 * 1024) {
            return number_format($bytes / 1024, 1, ',', '.').' KB';
        }

        return number_format($bytes / (1024 * 1024), 1, ',', '.').' MB';
    }
}
