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
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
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
        ];
    }
}
