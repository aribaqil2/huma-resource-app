<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Presence extends Model
{
    use HasFactory, SoftDeletes;

    public const STATUS_PRESENT = 'present';

    public const STATUS_LATE = 'late';

    public const STATUS_ABSENT = 'absent';

    public const STATUS_LEAVE = 'leave';

    public const STATUSES = [
        self::STATUS_PRESENT => 'Hadir',
        self::STATUS_LATE => 'Terlambat',
        self::STATUS_ABSENT => 'Tidak Hadir',
        self::STATUS_LEAVE => 'Cuti/Izin',
    ];

    public const LOCATION_OFFICE = 'office';

    public const LOCATION_WFH = 'wfh';

    public const LOCATIONS = [
        self::LOCATION_OFFICE => 'Kantor',
        self::LOCATION_WFH => 'WFH',
    ];

    protected $fillable = [
        'employee_id',
        'check_in',
        'check_out',
        'date',
        'status',
        'checked_in_at',
        'checked_out_at',
        'late_minutes',
        'work_minutes',
        'notes',
        'location_type',
        'latitude',
        'longitude',
    ];

    protected $attributes = [
        'late_minutes' => 0,
        'work_minutes' => 0,
        'location_type' => self::LOCATION_OFFICE,
    ];

    protected function casts(): array
    {
        return [
            'check_in' => 'date',
            'check_out' => 'date',
            'date' => 'date',
            'checked_in_at' => 'datetime',
            'checked_out_at' => 'datetime',
            'late_minutes' => 'integer',
            'work_minutes' => 'integer',
        ];
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst((string) $this->status);
    }

    public function locationLabel(): string
    {
        return self::LOCATIONS[$this->location_type] ?? ucfirst((string) $this->location_type);
    }

    /** Durasi kerja terbaca manusia, mis. 8j 30m. */
    public function workDurationLabel(): string
    {
        $minutes = (int) $this->work_minutes;

        if ($minutes <= 0) {
            return '-';
        }

        return intdiv($minutes, 60).'j '.($minutes % 60).'m';
    }
}
