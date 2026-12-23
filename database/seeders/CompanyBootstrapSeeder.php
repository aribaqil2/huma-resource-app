<?php

namespace Database\Seeders;

use App\Models\Department;
use App\Models\Employee;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Data awal minimum agar aplikasi langsung bisa dipakai setelah migrate --seed.
 *
 * Idempotent: aman dijalankan berulang. User HR hanya dibuat bila belum ada,
 * sehingga password yang sudah diganti tidak tertimpa. Bila user HR sudah ada
 * tetapi belum terhubung ke karyawan, hanya tautan employee_id yang dilengkapi.
 */
class CompanyBootstrapSeeder extends Seeder
{
    public function run(): void
    {
        $departments = collect([
            'IT' => 'Department responsible for information technology',
            'HR' => 'Human Resources Department',
        ])->mapWithKeys(fn (string $description, string $name) => [
            $name => $this->firstOrCreateRestoring(Department::class, ['name' => $name], [
                'description' => $description,
                'status' => 'active',
            ]),
        ]);

        $roles = collect([
            'HR' => 'Handles recruitment, employee relations, and other HR functions',
            'Manager' => 'Manages the team and oversees operations',
            'Developer' => 'Responsible for software development and maintenance',
            'Data Entry' => 'Responsible for accurate data entry and administration',
        ])->mapWithKeys(fn (string $description, string $title) => [
            $title => $this->firstOrCreateRestoring(Role::class, ['title' => $title], [
                'description' => $description,
            ]),
        ]);

        // Izin bawaan per role (Fase 3). Hanya diisi bila masih null,
        // agar matriks izin yang sudah diubah HR tidak tertimpa seed ulang.
        foreach ($roles as $title => $role) {
            if ($role->permissions === null && $title !== 'HR') {
                $role->update([
                    'permissions' => config("permissions.defaults.{$title}", []),
                ]);
            }
        }

        $hrAdmin = $this->firstOrCreateRestoring(Employee::class, ['email' => 'hr@cereaktive.test'], [
            'fullname' => 'HR Admin',
            'employee_number' => 'EMP-0001',
            'phone_number' => '-',
            'address' => '-',
            'birth_date' => '1990-01-01',
            'hire_date' => now()->toDateString(),
            'department_id' => $departments['HR']->id,
            'role_id' => $roles['HR']->id,
            'position' => 'HR Admin',
            'employment_type' => 'PKWTT',
            'status' => 'active',
            'salary' => 0,
            'tax_status' => 'TK/0',
            'annual_leave_quota' => 12,
        ]);

        $user = User::where('email', 'hr@cereaktive.test')->first();

        if (! $user) {
            $user = User::create([
                'name' => 'HR Admin',
                'email' => 'hr@cereaktive.test',
                'password' => 'password',
                'employee_id' => $hrAdmin->id,
            ]);
            $user->forceFill(['email_verified_at' => now()])->save();
        } elseif (! $user->employee_id) {
            $user->update(['employee_id' => $hrAdmin->id]);
        }
    }

    /**
     * firstOrCreate yang juga menemukan data soft-deleted lalu memulihkannya,
     * agar seed ulang tidak menggandakan departemen/role/karyawan awal.
     */
    private function firstOrCreateRestoring(string $modelClass, array $attributes, array $values)
    {
        $model = $modelClass::withTrashed()->firstOrCreate($attributes, $values);

        if ($model->trashed()) {
            $model->restore();
        }

        return $model;
    }
}
