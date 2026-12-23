<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Jejak audit hanya-tambah: dibuat lewat AuditLogger, tidak ada UI
 * untuk mengubah atau menghapusnya.
 */
class AuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'user_id',
        'employee_id',
        'action',
        'auditable_type',
        'auditable_id',
        'description',
        'old_values',
        'new_values',
        'ip_address',
        'user_agent',
    ];

    protected function casts(): array
    {
        return [
            'old_values' => 'array',
            'new_values' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function auditable(): MorphTo
    {
        return $this->morphTo();
    }

    public function actionLabel(): string
    {
        return match ($this->action) {
            'created' => 'Dibuat',
            'updated' => 'Diubah',
            'deleted' => 'Dihapus',
            'approved' => 'Disetujui',
            'rejected' => 'Ditolak',
            'login' => 'Login',
            'logout' => 'Logout',
            'payroll_generated' => 'Payroll Dihitung',
            'payroll_adjusted' => 'Payroll Disesuaikan',
            'payroll_approved' => 'Payroll Disetujui',
            'payroll_paid' => 'Payroll Dibayar',
            'imported' => 'Impor',
            'downloaded' => 'Diunduh',
            default => ucfirst(str_replace('_', ' ', (string) $this->action)),
        };
    }
}
