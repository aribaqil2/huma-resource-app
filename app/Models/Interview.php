<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Jadwal interview kandidat beserta hasil/catatan. */
class Interview extends Model
{
    public const STATUSES = [
        'scheduled' => 'Terjadwal',
        'completed' => 'Selesai',
        'cancelled' => 'Dibatalkan',
    ];

    protected $fillable = [
        'job_application_id', 'scheduled_at', 'interviewer_id',
        'location', 'meeting_link', 'status', 'result', 'notes',
        'created_by',
    ];

    protected $attributes = [
        'status' => 'scheduled',
    ];

    protected function casts(): array
    {
        return [
            'scheduled_at' => 'datetime',
        ];
    }

    public function application()
    {
        return $this->belongsTo(JobApplication::class, 'job_application_id');
    }

    public function interviewer()
    {
        return $this->belongsTo(Employee::class, 'interviewer_id');
    }

    public function creator()
    {
        return $this->belongsTo(Employee::class, 'created_by');
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst((string) $this->status);
    }
}
