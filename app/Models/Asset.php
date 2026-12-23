<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Aset perusahaan yang dipinjamkan ke karyawan (Fase 5D). */
class Asset extends Model
{
    public const CATEGORIES = [
        'laptop' => 'Laptop',
        'hp' => 'HP / Telepon',
        'kendaraan' => 'Kendaraan',
        'peralatan' => 'Peralatan',
        'lainnya' => 'Lainnya',
    ];

    public const CONDITIONS = [
        'baik' => 'Baik',
        'rusak' => 'Rusak',
        'perbaikan' => 'Dalam Perbaikan',
        'hilang' => 'Hilang',
    ];

    public const STATUS_TERSEDIA = 'tersedia';

    public const STATUS_DIPINJAM = 'dipinjam';

    public const STATUS_PERBAIKAN = 'perbaikan';

    public const STATUS_DIHAPUSKAN = 'dihapuskan';

    public const STATUSES = [
        self::STATUS_TERSEDIA => 'Tersedia',
        self::STATUS_DIPINJAM => 'Dipinjam',
        self::STATUS_PERBAIKAN => 'Perbaikan',
        self::STATUS_DIHAPUSKAN => 'Dihapuskan',
    ];

    protected $fillable = [
        'code', 'name', 'category', 'brand', 'model', 'serial_number',
        'purchased_at', 'purchase_price', 'condition', 'status',
        'branch', 'notes',
    ];

    protected $attributes = [
        'category' => 'lainnya',
        'condition' => 'baik',
        'status' => self::STATUS_TERSEDIA,
        'purchase_price' => 0,
    ];

    protected function casts(): array
    {
        return [
            'purchased_at' => 'date',
            'purchase_price' => 'float',
        ];
    }

    public function assignments()
    {
        return $this->hasMany(AssetAssignment::class)
            ->orderByDesc('assigned_at')->orderByDesc('id');
    }

    /** Peminjaman aktif (belum kembali), bila ada. */
    public function activeAssignment()
    {
        return $this->hasOne(AssetAssignment::class)
            ->whereNull('returned_at')->latest('assigned_at');
    }

    public function categoryLabel(): string
    {
        return self::CATEGORIES[$this->category] ?? ucfirst((string) $this->category);
    }

    public function conditionLabel(): string
    {
        return self::CONDITIONS[$this->condition] ?? ucfirst((string) $this->condition);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst((string) $this->status);
    }

    public function statusBadgeClass(): string
    {
        return match ($this->status) {
            self::STATUS_TERSEDIA => 'bg-success',
            self::STATUS_DIPINJAM => 'bg-primary',
            self::STATUS_PERBAIKAN => 'bg-warning',
            self::STATUS_DIHAPUSKAN => 'bg-secondary',
            default => 'bg-secondary',
        };
    }

    public function isAvailable(): bool
    {
        return $this->status === self::STATUS_TERSEDIA;
    }
}
