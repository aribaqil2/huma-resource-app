<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Template item checklist onboarding/offboarding yang dikelola HR. */
class OnboardingTemplate extends Model
{
    public const TYPE_ONBOARDING = 'onboarding';

    public const TYPE_OFFBOARDING = 'offboarding';

    public const TYPES = [
        self::TYPE_ONBOARDING => 'Onboarding',
        self::TYPE_OFFBOARDING => 'Offboarding',
    ];

    public const RESPONSIBLE_ROLES = [
        'hr' => 'HR',
        'supervisor' => 'Atasan',
        'employee' => 'Karyawan',
        'it' => 'IT',
    ];

    protected $fillable = [
        'type', 'title', 'description', 'responsible_role',
        'sort_order', 'is_active',
    ];

    protected $attributes = [
        'type' => self::TYPE_ONBOARDING,
        'responsible_role' => 'hr',
        'sort_order' => 0,
        'is_active' => true,
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? ucfirst((string) $this->type);
    }

    public function responsibleLabel(): string
    {
        return self::RESPONSIBLE_ROLES[$this->responsible_role]
            ?? ucfirst((string) $this->responsible_role);
    }
}
