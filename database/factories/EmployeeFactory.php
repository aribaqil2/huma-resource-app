<?php

namespace Database\Factories;

use App\Models\Department;
use App\Models\Employee;
use App\Models\Role;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Employee> */
class EmployeeFactory extends Factory
{
    public function definition(): array
    {
        return [
            'fullname' => fake()->name(),
            'employee_number' => fake()->unique()->numerify('EMP-####'),
            'email' => fake()->unique()->safeEmail(),
            'phone_number' => fake()->numerify('08##########'),
            'address' => fake()->address(),
            'birth_date' => fake()->dateTimeBetween('-45 years', '-22 years'),
            'hire_date' => fake()->dateTimeBetween('-5 years', 'now'),
            'department_id' => Department::factory(),
            'role_id' => Role::factory(),
            'position' => fake()->jobTitle(),
            'employment_type' => 'PKWTT',
            'status' => 'active',
            'salary' => 10_000_000,
            'position_allowance' => 0,
            'transport_allowance' => 0,
            'meal_allowance' => 0,
            'tax_status' => 'TK/0',
            'bank_name' => 'BCA',
            'bank_account_number' => fake()->numerify('##########'),
            'bank_account_name' => fake()->name(),
        ];
    }
}
