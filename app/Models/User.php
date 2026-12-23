<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'employee_id',
        'is_active',
    ];

    protected $attributes = [
        'is_active' => true,
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    public function loginHistories()
    {
        return $this->hasMany(LoginHistory::class);
    }

    /** 2FA aktif hanya setelah secret dikonfirmasi dengan kode TOTP. */
    public function hasTwoFactorEnabled(): bool
    {
        return $this->two_factor_secret !== null
            && $this->two_factor_confirmed_at !== null;
    }

    public function isHr(): bool
    {
        return (bool) $this->employee?->isHr();
    }

    public function hasPermission(string $permission): bool
    {
        return (bool) $this->employee?->hasPermission($permission);
    }

    /** @return list<int> id bawahan langsung dan tidak langsung */
    public function teamMemberIds(): array
    {
        return $this->employee?->teamMemberIds() ?? [];
    }

    public function canViewEmployee(Employee|int $employee): bool
    {
        return (bool) $this->employee?->canViewEmployee($employee);
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            // Akun karyawan resign/terminated dinonaktifkan (Fase 6B).
            'is_active' => 'boolean',
            // Secret & hash recovery codes 2FA terenkripsi di database.
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }
}
