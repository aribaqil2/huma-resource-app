<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Role extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'title',
        'description',
        'permissions',
    ];

    protected function casts(): array
    {
        return [
            'permissions' => 'array',
        ];
    }

    /**
     * Izin efektif role ini. HR selalu semua izin; role lain memakai
     * JSON tersimpan bila HR sudah mengaturnya, selain itu bawaan
     * config/permissions.php berdasarkan judul role.
     *
     * @return list<string>
     */
    public function effectivePermissions(): array
    {
        if ($this->title === 'HR') {
            return ['*'];
        }

        if (is_array($this->permissions)) {
            return array_values(array_intersect(
                $this->permissions,
                array_keys(config('permissions.all', []))
            ));
        }

        return config("permissions.defaults.{$this->title}", [
            'organization.view', 'payroll.view_self', 'documents.view_own',
        ]);
    }

    public function hasPermission(string $permission): bool
    {
        $permissions = $this->effectivePermissions();

        return in_array('*', $permissions, true)
            || in_array($permission, $permissions, true);
    }
}
