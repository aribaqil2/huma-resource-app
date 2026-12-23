<?php

use App\Models\Department;
use App\Models\Employee;
use App\Models\Payroll;
use App\Models\PayrollPeriod;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function makeUserWithRole(string $roleTitle, array $employeeAttributes = []): array
{
    $employee = Employee::factory()->create(array_merge([
        'department_id' => Department::factory()->create()->id,
        'role_id' => Role::factory()->create(['title' => $roleTitle])->id,
    ], $employeeAttributes));

    $user = User::factory()->create();
    $user->forceFill(['employee_id' => $employee->id])->save();

    return [$user, $employee];
}

test('HR can generate a payroll period without duplicates and snapshot values', function () {
    [$hr] = makeUserWithRole('HR');
    [, $employee] = makeUserWithRole('Developer', ['salary' => 10_000_000]);
    Employee::factory()->create(['status' => 'inactive']);

    $period = PayrollPeriod::factory()->create();

    $this->actingAs($hr)
        ->post(route('payroll-periods.generate', $period))
        ->assertRedirect();

    // Karyawan inactive tidak ikut; HR dan Developer aktif ikut.
    expect(Payroll::where('payroll_period_id', $period->id)->count())->toBe(2);

    $payroll = Payroll::where('employee_id', $employee->id)->first();
    expect((int) $payroll->net_salary)->toBe(9_338_650)
        ->and((int) $payroll->income_tax)->toBe(261_350)
        ->and($payroll->employee_name)->toBe($employee->fullname)
        ->and($payroll->items)->not->toBeEmpty();

    // Generate ulang tidak menggandakan dan snapshot tidak berubah
    // walaupun gaji karyawan kemudian naik.
    $employee->update(['salary' => 15_000_000, 'fullname' => 'Nama Baru']);
    $this->actingAs($hr)->post(route('payroll-periods.generate', $period));

    expect(Payroll::where('payroll_period_id', $period->id)->count())->toBe(2);
});

test('approved period is locked from regeneration and adjustment', function () {
    [$hr] = makeUserWithRole('HR');
    // Fase 4 maker-checker: persetujuan oleh HR berbeda dari peng-generate.
    [$checker] = makeUserWithRole('HR');
    $period = PayrollPeriod::factory()->create();

    $this->actingAs($hr)->post(route('payroll-periods.generate', $period));
    $this->actingAs($checker)->post(route('payroll-periods.approve', $period));

    expect($period->fresh()->status)->toBe(PayrollPeriod::STATUS_APPROVED);

    $this->actingAs($hr)
        ->post(route('payroll-periods.generate', $period))
        ->assertSessionHas('error');

    $payroll = Payroll::first();
    $this->actingAs($hr)
        ->put(route('payrolls.update', $payroll), [
            'other_earnings' => 500_000,
            'other_deductions' => 0,
        ])
        ->assertForbidden();

    $this->actingAs($checker)->post(route('payroll-periods.mark-paid', $period));
    expect($period->fresh()->status)->toBe(PayrollPeriod::STATUS_PAID);
});

test('HR can adjust other earnings and payroll is recalculated', function () {
    [$hr] = makeUserWithRole('HR');
    [, $employee] = makeUserWithRole('Developer', ['salary' => 10_000_000]);
    $period = PayrollPeriod::factory()->create();

    $this->actingAs($hr)->post(route('payroll-periods.generate', $period));
    $payroll = Payroll::where('employee_id', $employee->id)->first();

    $this->actingAs($hr)
        ->put(route('payrolls.update', $payroll), [
            'other_earnings' => 1_000_000,
            'other_deductions' => 100_000,
        ])
        ->assertRedirect(route('payroll-periods.show', $period));

    $payroll->refresh();
    expect((int) $payroll->gross_salary)->toBe(11_000_000)
        ->and((int) $payroll->other_deductions)->toBe(100_000)
        ->and($payroll->items->where('name', 'Penghasilan Lain')->first()->amount)->toEqual(1_000_000);
});

test('payslip is visible to HR and its owner but not other employees', function () {
    [$hr] = makeUserWithRole('HR');
    [$owner, $employee] = makeUserWithRole('Developer', ['salary' => 10_000_000]);
    [$other] = makeUserWithRole('Developer');
    $period = PayrollPeriod::factory()->create();

    $this->actingAs($hr)->post(route('payroll-periods.generate', $period));
    $payroll = Payroll::where('employee_id', $employee->id)->first();

    $this->actingAs($hr)->get(route('payrolls.show', $payroll))
        ->assertOk()
        ->assertSee('PT. CEREAKTIVE')
        ->assertSee('Slip Gaji')
        ->assertSee('9.338.650');

    $this->actingAs($owner)->get(route('payrolls.show', $payroll))->assertOk();
    $this->actingAs($other)->get(route('payrolls.show', $payroll))->assertForbidden();
});

test('non HR cannot access payroll periods or company settings', function () {
    [$developer] = makeUserWithRole('Developer');

    $this->actingAs($developer)->get(route('payroll-periods.index'))->assertForbidden();
    $this->actingAs($developer)->get(route('company-settings.edit'))->assertForbidden();
});
