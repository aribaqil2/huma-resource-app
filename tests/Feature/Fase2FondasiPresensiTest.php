<?php

use App\Models\CompanySetting;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\Presence;
use App\Models\Role;
use App\Models\User;
use App\Services\WorkCalendarService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

function makeFase2User(string $roleTitle, array $employeeAttributes = []): array
{
    $employee = Employee::factory()->create(array_merge([
        'department_id' => Department::factory()->create()->id,
        'role_id' => Role::factory()->create(['title' => $roleTitle])->id,
    ], $employeeAttributes));

    $user = User::factory()->create(['employee_id' => $employee->id]);

    return [$user, $employee];
}

test('seeder is idempotent and HR account can open dashboard', function () {
    $this->seed();
    $this->seed();

    expect(User::where('email', 'hr@cereaktive.test')->count())->toBe(1)
        ->and(Employee::where('email', 'hr@cereaktive.test')->count())->toBe(1)
        ->and(Department::count())->toBe(2)
        ->and(Role::count())->toBe(4);

    $hr = User::where('email', 'hr@cereaktive.test')->first();
    expect($hr->employee)->not->toBeNull()
        ->and($hr->employee->role->title)->toBe('HR')
        ->and(Hash::check('password', $hr->password))->toBeTrue();

    // Password yang sudah diganti tidak tertimpa seed ulang.
    $hr->update(['password' => 'password-baru-yang-aman']);
    $this->seed();

    expect(Hash::check('password-baru-yang-aman', $hr->fresh()->password))->toBeTrue()
        ->and(User::where('email', 'hr@cereaktive.test')->count())->toBe(1);

    $this->actingAs($hr)->get(route('dashboard'))->assertOk();
});

test('user without employee gets 403 instead of 500', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertForbidden()
        ->assertSee('belum terhubung ke data karyawan');
});

test('late check in is calculated from company work start', function () {
    [$user, $employee] = makeFase2User('Developer');
    $this->travelTo(Carbon::create(2026, 12, 23, 8, 30));

    $this->actingAs($user)
        ->post(route('presences.check-in'), [
            'location_type' => 'wfh',
            'notes' => 'Kerja dari rumah',
        ])
        ->assertRedirect(route('presences.index'));

    $presence = Presence::where('employee_id', $employee->id)->first();
    expect($presence->status)->toBe(Presence::STATUS_LATE)
        ->and($presence->late_minutes)->toBe(30)
        ->and($presence->location_type)->toBe('wfh')
        ->and($presence->checked_in_at->format('Y-m-d H:i'))->toBe('2026-12-23 08:30')
        ->and($presence->check_in->format('Y-m-d'))->toBe('2026-12-23')
        ->and($presence->date->format('Y-m-d'))->toBe('2026-12-23');
});

test('check in within tolerance stays present', function () {
    [$user, $employee] = makeFase2User('Developer');
    $this->travelTo(Carbon::create(2026, 12, 23, 8, 4));

    $this->actingAs($user)->post(route('presences.check-in'));

    $presence = Presence::where('employee_id', $employee->id)->first();
    expect($presence->status)->toBe(Presence::STATUS_PRESENT)
        ->and($presence->late_minutes)->toBe(4);
});

test('double check in on same day is rejected', function () {
    [$user, $employee] = makeFase2User('Developer');
    $this->travelTo(Carbon::create(2026, 12, 23, 8, 0));

    $this->actingAs($user)->post(route('presences.check-in'))
        ->assertRedirect(route('presences.index'));

    $this->travelTo(Carbon::create(2026, 12, 23, 9, 0));
    $this->actingAs($user)->post(route('presences.check-in'))
        ->assertSessionHasErrors('check_in');

    expect(Presence::where('employee_id', $employee->id)->count())->toBe(1);
});

test('check out records work minutes', function () {
    [$user, $employee] = makeFase2User('Developer');
    $this->travelTo(Carbon::create(2026, 12, 23, 8, 0));
    $this->actingAs($user)->post(route('presences.check-in'));

    $this->travelTo(Carbon::create(2026, 12, 23, 17, 0));
    $this->actingAs($user)->post(route('presences.check-out'))
        ->assertRedirect(route('presences.index'));

    $presence = Presence::where('employee_id', $employee->id)->first();
    expect($presence->checked_out_at->format('H:i'))->toBe('17:00')
        ->and($presence->work_minutes)->toBe(540)
        ->and($presence->check_out->format('Y-m-d'))->toBe('2026-12-23');
});

test('check out without check in is rejected', function () {
    [$user] = makeFase2User('Developer');
    $this->travelTo(Carbon::create(2026, 12, 23, 17, 0));

    $this->actingAs($user)->post(route('presences.check-out'))
        ->assertSessionHasErrors('check_out');

    expect(Presence::count())->toBe(0);
});

test('work calendar excludes weekends and holidays', function () {
    // Senin 21 - Minggu 27 Desember 2026, Jumat 25 hari libur.
    Holiday::create(['date' => '2026-12-25', 'name' => 'Hari Libur Contoh']);
    $calendar = app(WorkCalendarService::class);

    expect($calendar->isWeekend('2026-12-26', 5))->toBeTrue()
        ->and($calendar->isWeekend('2026-12-26', 6))->toBeFalse()
        ->and($calendar->isWeekend('2026-12-27', 6))->toBeTrue()
        ->and($calendar->isHoliday('2026-12-25'))->toBeTrue()
        ->and($calendar->isWorkday('2026-12-24'))->toBeTrue()
        ->and($calendar->isWorkday('2026-12-25'))->toBeFalse()
        ->and($calendar->countWorkdays('2026-12-21', '2026-12-27'))->toBe(4)
        ->and($calendar->workdaysInMonth(2026, 12))->toBe(22);

    CompanySetting::current()->update(['work_days_per_week' => 6]);

    // 6 hari kerja: Sabtu ikut dihitung, Jumat libur tetap dikecualikan.
    expect($calendar->countWorkdays('2026-12-21', '2026-12-27'))->toBe(5);
});

test('HR can manage holidays and manual presence, non HR cannot', function () {
    [$hr] = makeFase2User('HR');
    [$developer, $employee] = makeFase2User('Developer');

    $this->actingAs($developer)->get(route('holidays.index'))->assertForbidden();
    $this->actingAs($developer)->get(route('presences.create'))
        ->assertRedirect(route('presences.index'));

    $this->actingAs($hr)->post(route('holidays.store'), [
        'date' => '2026-12-25',
        'name' => 'Hari Libur Contoh',
    ])->assertRedirect(route('holidays.index'));
    expect(Holiday::count())->toBe(1);
    $this->actingAs($hr)->get(route('holidays.index'))->assertOk()->assertSee('Hari Libur Contoh');
    $this->actingAs($hr)->get(route('presences.create'))->assertOk()->assertSee('Input Manual');

    $this->actingAs($hr)->post(route('presences.store'), [
        'employee_id' => $employee->id,
        'date' => '2026-12-23',
        'checked_in_at' => '2026-12-23T08:20',
        'checked_out_at' => '2026-12-23T17:20',
        'location_type' => 'office',
    ])->assertRedirect(route('presences.index'));

    $presence = Presence::where('employee_id', $employee->id)->first();
    expect($presence->status)->toBe(Presence::STATUS_LATE)
        ->and($presence->late_minutes)->toBe(20)
        ->and($presence->work_minutes)->toBe(540);

    // Rekap bulanan tampil untuk HR.
    $this->actingAs($hr)->get(route('presences.index', ['month' => '2026-12']))
        ->assertOk()
        ->assertSee('Rekap Bulanan')
        ->assertSee($employee->fullname);
});

test('company profile validates work hours', function () {
    [$hr] = makeFase2User('HR');
    $company = CompanySetting::current();

    $payload = [
        'name' => $company->name,
        'jkk_rate_percent' => '0.24',
        'pay_day' => 25,
        'work_start_time' => '08:00',
        'work_end_time' => '07:00',
        'late_tolerance_minutes' => 5,
        'work_days_per_week' => 5,
    ];

    $this->actingAs($hr)->put(route('company-settings.update'), $payload)
        ->assertSessionHasErrors('work_end_time');

    $payload['work_end_time'] = '17:00';
    $payload['late_tolerance_minutes'] = 10;
    $this->actingAs($hr)->put(route('company-settings.update'), $payload)
        ->assertRedirect(route('company-settings.edit'));

    $this->actingAs($hr)->get(route('company-settings.edit'))
        ->assertOk()->assertSee('Jam Masuk Kerja');

    expect($company->fresh()->workStartTime())->toBe('08:00')
        ->and($company->fresh()->late_tolerance_minutes)->toBe(10);
});
