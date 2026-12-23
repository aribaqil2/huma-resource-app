<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Dokumen pribadi karyawan di disk privat. Nomor identitas (NIK dll.)
 * sengaja tidak disimpan sebagai kolom; berkas hanya diunduh lewat
 * controller yang memeriksa HR/pemilik.
 */
class EmployeeDocument extends Model
{
    public const TYPES = [
        'ktp' => 'KTP',
        'kk' => 'Kartu Keluarga',
        'ijazah' => 'Ijazah',
        'kontrak' => 'Kontrak Kerja',
        'lainnya' => 'Lainnya',
    ];

    protected $fillable = [
        'employee_id',
        'type',
        'title',
        'file_path',
        'original_filename',
        'mime_type',
        'file_size',
        'uploaded_by',
    ];

    protected function casts(): array
    {
        return [
            'file_size' => 'integer',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'uploaded_by');
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? ucfirst((string) $this->type);
    }
}
