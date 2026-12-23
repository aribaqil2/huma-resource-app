<?php

namespace Database\Factories;

use App\Models\Employee;
use App\Models\Task;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Task> */
class TaskFactory extends Factory
{
    public function definition(): array
    {
        return [
            'title' => fake()->sentence(4),
            'description' => fake()->paragraph(),
            'assigned_to' => Employee::factory(),
            'created_by' => Employee::factory(),
            'due_date' => now()->addWeek()->toDateString(),
            'status' => Task::STATUS_PENDING,
            'priority' => 'medium',
            'submission_type' => 'file_or_link',
            'submission_instruction' => 'Unggah file atau tautan hasil kerja.',
            'requires_review' => true,
        ];
    }
}
