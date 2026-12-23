<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Riwayat login hanya-tambah: sukses, gagal (termasuk email tak
 * dikenal dan gagal tantangan 2FA), dan logout.
 */
class LoginHistory extends Model
{
    public const UPDATED_AT = null;

    public const STATUS_SUCCESS = 'success';

    public const STATUS_FAILED = 'failed';

    public const STATUS_LOGOUT = 'logout';

    protected $fillable = [
        'user_id',
        'email',
        'status',
        'two_factor',
        'ip_address',
        'user_agent',
    ];

    protected function casts(): array
    {
        return [
            'two_factor' => 'boolean',
            'created_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_SUCCESS => 'Berhasil',
            self::STATUS_FAILED => 'Gagal',
            self::STATUS_LOGOUT => 'Logout',
            default => ucfirst((string) $this->status),
        };
    }

    /** Jumlah login gagal untuk email ini dalam satu jam terakhir. */
    public static function recentFailedCount(string $email): int
    {
        return static::query()
            ->where('email', $email)
            ->where('status', self::STATUS_FAILED)
            ->where('created_at', '>=', now()->subHour())
            ->count();
    }
}
