<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CompanySetting extends Model
{
    protected $fillable = [
        'name', 'address', 'city', 'phone', 'email', 'website',
        'tax_id', 'logo_path', 'jkk_rate', 'pay_day',
    ];

    protected function casts(): array
    {
        return [
            'jkk_rate' => 'float',
            'pay_day' => 'integer',
        ];
    }

    /** Profil perusahaan tunggal; dibuat dengan nilai contoh bila belum ada. */
    public static function current(): self
    {
        return static::firstOrCreate([], [
            'name' => 'PT. CEREAKTIVE',
            'website' => 'cereaktive.online',
            'jkk_rate' => config('payroll.bpjs.jkk.default_employer_rate'),
            'pay_day' => 25,
        ]);
    }
}
