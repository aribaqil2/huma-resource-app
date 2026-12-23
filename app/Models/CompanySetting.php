<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CompanySetting extends Model
{
    protected $fillable = [
        'name', 'address', 'city', 'phone', 'email', 'website',
        'tax_id', 'logo_path', 'jkk_rate', 'pay_day',
        'work_start_time', 'work_end_time',
        'late_tolerance_minutes', 'work_days_per_week',
        'allow_single_hr_maker_checker_bypass',
        'require_two_factor_for_hr',
    ];

    protected $attributes = [
        'work_start_time' => '08:00:00',
        'work_end_time' => '17:00:00',
        'late_tolerance_minutes' => 5,
        'work_days_per_week' => 5,
    ];

    protected function casts(): array
    {
        return [
            'jkk_rate' => 'float',
            'pay_day' => 'integer',
            'late_tolerance_minutes' => 'integer',
            'work_days_per_week' => 'integer',
            'allow_single_hr_maker_checker_bypass' => 'boolean',
            'require_two_factor_for_hr' => 'boolean',
        ];
    }

    /** Jam mulai kerja format H:i, mis. 08:00. */
    public function workStartTime(): string
    {
        return substr((string) ($this->work_start_time ?: '08:00:00'), 0, 5);
    }

    /** Jam selesai kerja format H:i, mis. 17:00. */
    public function workEndTime(): string
    {
        return substr((string) ($this->work_end_time ?: '17:00:00'), 0, 5);
    }

    /** Profil perusahaan tunggal; dibuat dengan nilai contoh bila belum ada. */
    public static function current(): self
    {
        return static::firstOrCreate([], [
            'name' => 'PT. CEREAKTIVE',
            'website' => 'cereaktive.online',
            'jkk_rate' => config('payroll.bpjs.jkk.default_employer_rate'),
            'pay_day' => 25,
            'work_start_time' => '08:00:00',
            'work_end_time' => '17:00:00',
            'late_tolerance_minutes' => 5,
            'work_days_per_week' => 5,
        ]);
    }
}
