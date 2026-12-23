<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Notifikasi dalam aplikasi (Fase 5F). Nama tabel app_notifications
 * agar tidak bentrok dengan notifications bawaan Laravel.
 */
class AppNotification extends Model
{
    protected $table = 'app_notifications';

    /** Tipe yang dikenal; tipe lain tetap boleh dibuat service. */
    public const TYPES = [
        'approval_request' => 'Permintaan Persetujuan',
        'approval_result' => 'Hasil Persetujuan',
        'announcement' => 'Pengumuman',
        'task_deadline' => 'Tenggat Tugas',
        'task_overdue' => 'Tugas Terlambat',
        'contract_expiry' => 'Kontrak Berakhir',
        'probation_expiry' => 'Masa Percobaan Berakhir',
        'asset_assigned' => 'Aset Dipinjamkan',
        'asset_returned' => 'Aset Dikembalikan',
        'asset_due_soon' => 'Aset Segera Jatuh Tempo',
        'asset_overdue' => 'Aset Terlambat Kembali',
        'reimbursement_paid' => 'Reimbursement Dibayar',
    ];

    protected $fillable = [
        'employee_id', 'type', 'title', 'message', 'url', 'read_at', 'data',
    ];

    protected function casts(): array
    {
        return [
            'read_at' => 'datetime',
            'data' => 'array',
        ];
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    public function isRead(): bool
    {
        return $this->read_at !== null;
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? ucfirst(str_replace('_', ' ', (string) $this->type));
    }
}
