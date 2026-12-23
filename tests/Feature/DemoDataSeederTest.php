<?php

use App\Models\Announcement;
use App\Models\Asset;
use App\Models\Employee;
use App\Models\JobApplication;
use App\Models\JobOpening;
use App\Models\LeaveRequest;
use App\Models\OvertimeRequest;
use App\Models\Presence;
use App\Models\Reimbursement;
use App\Models\Task;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

test('demo seeder creates at least ten employees with linked users and related data', function () {
    $this->seed(DemoDataSeeder::class);

    $demo = Employee::where('employee_number', 'like', 'DEMO-%')->get();
    expect($demo)->toHaveCount(12)
        ->and($demo->pluck('department_id')->unique())->toHaveCount(5)
        ->and($demo->whereNotNull('supervisor_id'))->not->toBeEmpty();

    foreach ($demo as $employee) {
        $user = User::where('email', $employee->email)->first();
        expect($user)->not->toBeNull()
            ->and((int) $user->employee_id)->toBe($employee->id)
            ->and(Hash::check('password', $user->password))->toBeTrue();
    }

    expect(Presence::whereIn('employee_id', $demo->pluck('id'))->count())->toBe(60)
        ->and(Task::where('title', 'like', '[Demo]%')->count())->toBeGreaterThanOrEqual(5)
        ->and(LeaveRequest::whereIn('employee_id', $demo->pluck('id'))->count())->toBe(3)
        ->and(OvertimeRequest::whereIn('employee_id', $demo->pluck('id'))->where('status', 'approved')->count())->toBe(2)
        ->and(Announcement::where('title', 'like', '[Demo]%')->exists())->toBeTrue()
        ->and(Asset::where('code', 'like', 'DEMO-%')->count())->toBe(4)
        ->and(Reimbursement::whereIn('employee_id', $demo->pluck('id'))->count())->toBe(2)
        ->and(JobOpening::where('title', 'like', '[Demo]%')->where('status', 'published')->exists())->toBeTrue()
        ->and(JobApplication::count())->toBe(3);
});

test('demo seeder is idempotent and does not overwrite changed passwords', function () {
    $this->seed(DemoDataSeeder::class);
    User::where('email', 'budi.santoso@cereaktive.test')
        ->update(['password' => Hash::make('password-baru-saya')]);

    $this->seed(DemoDataSeeder::class);

    expect(Employee::where('employee_number', 'like', 'DEMO-%')->count())->toBe(12)
        ->and(Presence::count())->toBe(60)
        ->and(Task::where('title', 'like', '[Demo]%')->count())->toBe(6)
        ->and(Hash::check('password-baru-saya', User::where('email', 'budi.santoso@cereaktive.test')->value('password')))->toBeTrue();
});

test('database seeder does not create demo data and demo clear removes it', function () {
    $this->seed(DatabaseSeeder::class);
    expect(Employee::where('employee_number', 'like', 'DEMO-%')->count())->toBe(0);

    $this->seed(DemoDataSeeder::class);
    $this->artisan('demo:clear', ['--force' => true])->assertSuccessful();

    expect(Employee::withTrashed()->where('employee_number', 'like', 'DEMO-%')->count())->toBe(0)
        ->and(User::where('email', 'budi.santoso@cereaktive.test')->exists())->toBeFalse()
        ->and(Asset::where('code', 'like', 'DEMO-%')->count())->toBe(0)
        ->and(Employee::where('email', 'hr@cereaktive.test')->exists())->toBeTrue();
});
