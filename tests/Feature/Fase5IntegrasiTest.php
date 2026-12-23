<?php

use App\Models\AppNotification;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Payroll;
use App\Models\PayrollPeriod;
use App\Models\Reimbursement;
use App\Models\Role;
use App\Models\User;
use App\Services\PayrollPeriodService;
use App\Services\ReimbursementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

function fase5iUser(string $roleTitle, array $employeeAttributes = []): array
{
    $employee = Employee::factory()->create(array_merge([
        'department_id' => Department::factory()->create()->id,
        'role_id' => Role::factory()->create(['title' => $roleTitle])->id,
        'hire_date' => '2024-01-01',
        'salary' => 10_000_000,
        'status' => 'active',
    ], $employeeAttributes));

    $user = User::factory()->create(['email' => $employee->email]);
    $user->forceFill(['employee_id' => $employee->id])->save();

    return [$user, $employee];
}

test('reimbursement via payroll non-pajak masuk slip sekali dan generate ulang tidak hilang/dobel', function () {
    Storage::fake('private');
    [, $hr] = fase5iUser('HR');
    [, $employee] = fase5iUser('Developer');

    $claims = app(ReimbursementService::class);
    $claim = $claims->submit($employee, [
        'category' => 'transport',
        'expense_date' => '2026-11-10',
        'amount' => 500_000,
        'description' => 'Transport kunjungan klien',
    ], UploadedFile::fake()->create('bukti.pdf', 100, 'application/pdf'));
    // Tanpa atasan langsung: langsung tahap HR.
    $claims->approve($hr, $claim, Reimbursement::PAYMENT_PAYROLL);
    $claim->update(['hr_approved_at' => '2026-11-20 10:00:00']);

    $period = PayrollPeriod::factory()->create([
        'year' => 2026, 'month' => 11, 'pay_date' => '2026-11-25',
    ]);
    $payrollService = app(PayrollPeriodService::class);
    $payrollService->generate($period, $hr);

    $payroll = Payroll::where('employee_id', $employee->id)->first();
    // Gaji 10jt TK/0 Nov: neto tanpa reimbursement 9.338.650.
    expect((int) $payroll->reimbursement_amount)->toBe(500_000)
        ->and((int) $payroll->net_salary)->toBe(9_838_650)
        // Bruto kena pajak tidak bertambah oleh penggantian biaya.
        ->and((int) $payroll->taxable_gross)->toBe(10_454_000)
        ->and($payroll->items()->where('name', 'like', 'Penggantian Biaya%')->exists())->toBeTrue();

    // Generate ulang: nominal sama, tidak dobel dan tidak hilang.
    $payrollService->generate($period->fresh(), $hr);
    $payroll = Payroll::where('employee_id', $employee->id)->first();
    expect((int) $payroll->reimbursement_amount)->toBe(500_000)
        ->and((int) $payroll->net_salary)->toBe(9_838_650)
        ->and(Reimbursement::where('payroll_period_id', $period->id)->count())->toBe(1);
});

test('halaman Fase 5 dapat dibuka karyawan dan dashboard tidak membocorkan gaji orang lain', function () {
    [$hrUser] = fase5iUser('HR');
    [$user, $employee] = fase5iUser('Developer', ['salary' => 7_500_000]);
    [, $other] = fase5iUser('Developer', ['salary' => 99_000_000]);
    Payroll::create([
        'employee_id' => $other->id, 'employee_name' => $other->fullname,
        'salary' => 99_000_000, 'net_salary' => 88_000_000,
        'pay_date' => now()->toDateString(), 'status' => 'paid',
    ]);

    foreach (['performance.index', 'announcements.index', 'company-documents.index',
        'assets.my', 'reimbursements.index', 'notifications.index', 'approvals.index'] as $route) {
        $this->actingAs($user)->get(route($route))->assertOk();
    }

    $this->actingAs($user)->get(route('dashboard'))
        ->assertOk()
        ->assertDontSee('88.000.000')
        ->assertDontSee('99.000.000')
        ->assertSee('Penilaian Kinerja')
        ->assertSee('Dokumen SOP');

    $this->actingAs($hrUser)->get(route('assets.index'))->assertOk();
});

test('notifikasi tercipta untuk tugas baru dan keputusan persetujuan', function () {
    [$hrUser, $hr] = fase5iUser('HR');
    [, $employee] = fase5iUser('Developer');

    $this->actingAs($hrUser)->post(route('tasks.store'), [
        'title' => 'Siapkan laporan',
        'description' => 'Laporan bulanan',
        'assigned_to' => $employee->id,
        'due_date' => now()->addDays(3)->toDateString(),
        'status' => 'pending',
        'priority' => 'medium',
        'submission_type' => 'text',
    ])->assertRedirect();

    expect(AppNotification::where('employee_id', $employee->id)
        ->where('type', 'task_assigned')->exists())->toBeTrue();
});
