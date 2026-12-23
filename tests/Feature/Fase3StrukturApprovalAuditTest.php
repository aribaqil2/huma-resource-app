<?php

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeDocument;
use App\Models\EmployeeHistory;
use App\Models\LeaveRequest;
use App\Models\OvertimeRequest;
use App\Models\Payroll;
use App\Models\PayrollPeriod;
use App\Models\Presence;
use App\Models\Role;
use App\Models\Task;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\LeaveService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

function makeFase3User(string $roleTitle, array $employeeAttributes = []): array
{
    $employee = Employee::factory()->create(array_merge([
        'department_id' => Department::factory()->create()->id,
        'role_id' => Role::factory()->create(['title' => $roleTitle])->id,
    ], $employeeAttributes));

    $user = User::factory()->create();
    $user->forceFill(['employee_id' => $employee->id])->save();

    return [$user, $employee];
}

/** Payload form karyawan lengkap berdasarkan data karyawan saat ini. */
function fase3EmployeePayload(Employee $employee, array $overrides = []): array
{
    return array_merge([
        'fullname' => $employee->fullname,
        'employee_number' => $employee->employee_number,
        'email' => $employee->email,
        'phone_number' => $employee->phone_number,
        'address' => $employee->address,
        'birth_date' => $employee->birth_date?->format('Y-m-d'),
        'hire_date' => $employee->hire_date?->format('Y-m-d'),
        'department_id' => $employee->department_id,
        'role_id' => $employee->role_id,
        'supervisor_id' => $employee->supervisor_id,
        'branch' => $employee->branch,
        'position' => $employee->position,
        'employment_type' => $employee->employment_type ?? 'PKWTT',
        'status' => $employee->status,
        'contract_end_date' => $employee->contract_end_date?->format('Y-m-d'),
        'probation_end_date' => $employee->probation_end_date?->format('Y-m-d'),
        'resign_date' => $employee->resign_date?->format('Y-m-d'),
        'annual_leave_quota' => $employee->annual_leave_quota,
        'salary' => $employee->salary,
        'position_allowance' => $employee->position_allowance ?? 0,
        'transport_allowance' => $employee->transport_allowance ?? 0,
        'meal_allowance' => $employee->meal_allowance ?? 0,
        'tax_status' => $employee->tax_status ?? 'TK/0',
        'bank_name' => $employee->bank_name,
        'bank_account_number' => $employee->bank_account_number,
        'bank_account_name' => $employee->bank_account_name,
        'bpjs_health_number' => $employee->bpjs_health_number,
        'bpjs_employment_number' => $employee->bpjs_employment_number,
    ], $overrides);
}

test('supervisor cannot be self, form a cycle, or be inactive; department head must be working', function () {
    [$hrUser] = makeFase3User('HR');
    [, $manager] = makeFase3User('Manager', ['fullname' => 'Manajer Satu']);
    [, $employee] = makeFase3User('Developer', [
        'fullname' => 'Karyawan Satu',
        'supervisor_id' => $manager->id,
    ]);
    [, $resigned] = makeFase3User('Developer', ['status' => Employee::STATUS_RESIGNED]);

    // Diri sendiri ditolak.
    $this->actingAs($hrUser)->put(route('employees.update', $employee),
        fase3EmployeePayload($employee, ['supervisor_id' => $employee->id]))
        ->assertSessionHasErrors('supervisor_id');

    // Lingkaran: manajer tidak boleh melapor ke bawahannya.
    $this->actingAs($hrUser)->put(route('employees.update', $manager),
        fase3EmployeePayload($manager, ['supervisor_id' => $employee->id]))
        ->assertSessionHasErrors('supervisor_id');

    // Atasan yang sudah resign ditolak.
    $this->actingAs($hrUser)->put(route('employees.update', $employee),
        fase3EmployeePayload($employee, ['supervisor_id' => $resigned->id]))
        ->assertSessionHasErrors('supervisor_id');

    // Atasan sah + cabang tersimpan dan tampil di daftar karyawan HR.
    $this->actingAs($hrUser)->put(route('employees.update', $employee),
        fase3EmployeePayload($employee, [
            'supervisor_id' => $manager->id,
            'branch' => 'Cilacap',
        ]))->assertRedirect(route('employees.index'));
    expect($employee->fresh()->branch)->toBe('Cilacap');
    $this->actingAs($hrUser)->get(route('employees.index'))
        ->assertOk()->assertSee('Manajer Satu')->assertSee('Cilacap');

    // Kepala departemen harus karyawan yang masih bekerja.
    $department = Department::factory()->create(['name' => 'Operasional']);
    $this->actingAs($hrUser)->put(route('departments.update', $department), [
        'name' => 'Operasional',
        'description' => 'Tim operasional',
        'status' => 'active',
        'head_employee_id' => $resigned->id,
    ])->assertSessionHasErrors('head_employee_id');

    $this->actingAs($hrUser)->put(route('departments.update', $department), [
        'name' => 'Operasional',
        'description' => 'Tim operasional',
        'status' => 'active',
        'head_employee_id' => $manager->id,
    ])->assertRedirect(route('departments.index'));
    $this->actingAs($hrUser)->get(route('departments.index'))
        ->assertOk()->assertSee('Manajer Satu');
});

test('organization chart is visible to all employees without sensitive data', function () {
    [, $manager] = makeFase3User('Manager', [
        'fullname' => 'Atasan Organisasi',
        'position' => 'Engineering Manager',
        'salary' => 25_000_000,
    ]);
    [$employeeUser, $employee] = makeFase3User('Developer', [
        'fullname' => 'Bawahan Organisasi',
        'position' => 'Backend Developer',
        'supervisor_id' => $manager->id,
        'branch' => 'Jakarta',
        'salary' => 17_500_000,
    ]);

    $this->actingAs($employeeUser)->get(route('organization.index'))
        ->assertOk()
        ->assertSee('Atasan Organisasi')
        ->assertSee('Bawahan Organisasi')
        ->assertSee('Backend Developer')
        ->assertSee('Cabang Jakarta')
        ->assertDontSee('17.500.000')
        ->assertDontSee('17500000')
        ->assertDontSee($manager->email);

    // Akun tanpa karyawan tetap 403.
    $this->actingAs(User::factory()->create())
        ->get(route('organization.index'))->assertForbidden();
});

test('manager only sees own team across modules and never other payroll or salary', function () {
    [$managerUser, $manager] = makeFase3User('Manager', ['fullname' => 'Manajer Tim A']);
    [, $direct] = makeFase3User('Developer', [
        'fullname' => 'Bawahan Langsung A',
        'supervisor_id' => $manager->id,
        'salary' => 13_000_000,
    ]);
    [, $indirect] = makeFase3User('Developer', [
        'fullname' => 'Bawahan Tidak Langsung A',
        'supervisor_id' => $direct->id,
    ]);
    [$otherManagerUser, $otherManager] = makeFase3User('Manager', ['fullname' => 'Manajer Tim B']);
    [, $otherEmployee] = makeFase3User('Developer', [
        'fullname' => 'Karyawan Tim B Rahasia',
        'supervisor_id' => $otherManager->id,
        'salary' => 19_000_000,
    ]);

    // Helper lingkup tim rekursif.
    expect($manager->teamMemberIds())->toContain($direct->id, $indirect->id)
        ->and($manager->canViewEmployee($indirect))->toBeTrue()
        ->and($manager->canViewEmployee($otherEmployee))->toBeFalse()
        ->and($manager->hasPermission('leave.view_team'))->toBeTrue()
        ->and($manager->hasPermission('payroll.view_all'))->toBeFalse();

    // Daftar & detail karyawan: tim terlihat, tim lain tidak, gaji tidak tampil.
    $this->actingAs($managerUser)->get(route('employees.index'))
        ->assertOk()
        ->assertSee('Bawahan Langsung A')
        ->assertSee('Bawahan Tidak Langsung A')
        ->assertDontSee('Karyawan Tim B Rahasia')
        ->assertDontSee('13,000,000');
    $this->actingAs($managerUser)->get(route('employees.show', $direct))
        ->assertOk()->assertDontSee('13,000,000');
    $this->actingAs($managerUser)->get(route('employees.show', $otherEmployee))
        ->assertForbidden();

    // Presensi, cuti, lembur, tugas tim vs tim lain.
    $month = now()->format('Y-m');
    foreach ([$indirect, $otherEmployee] as $person) {
        Presence::create([
            'employee_id' => $person->id,
            'check_in' => now()->toDateString(),
            'check_out' => now()->toDateString(),
            'date' => now()->toDateString(),
            'status' => Presence::STATUS_PRESENT,
        ]);
    }
    LeaveRequest::create([
        'employee_id' => $indirect->id, 'leave_type' => 'annual',
        'start_date' => '2026-12-21', 'end_date' => '2026-12-22',
        'reason' => 'Cuti tim A terlihat', 'status' => LeaveRequest::STATUS_PENDING_HR,
        'total_days' => 2,
    ]);
    LeaveRequest::create([
        'employee_id' => $otherEmployee->id, 'leave_type' => 'annual',
        'start_date' => '2026-12-21', 'end_date' => '2026-12-22',
        'reason' => 'Cuti tim B rahasia', 'status' => LeaveRequest::STATUS_PENDING_HR,
        'total_days' => 2,
    ]);
    OvertimeRequest::create([
        'employee_id' => $indirect->id, 'date' => '2026-12-23',
        'start_time' => '17:00', 'end_time' => '19:00', 'hours' => 2,
        'reason' => 'Lembur tim A terlihat', 'status' => OvertimeRequest::STATUS_PENDING_HR,
    ]);
    OvertimeRequest::create([
        'employee_id' => $otherEmployee->id, 'date' => '2026-12-23',
        'start_time' => '17:00', 'end_time' => '19:00', 'hours' => 2,
        'reason' => 'Lembur tim B rahasia', 'status' => OvertimeRequest::STATUS_PENDING_HR,
    ]);
    Task::create([
        'title' => 'Tugas tim A terlihat', 'assigned_to' => $indirect->id,
        'created_by' => $manager->id, 'due_date' => '2026-12-30',
        'status' => Task::STATUS_PENDING,
    ]);
    Task::create([
        'title' => 'Tugas tim B rahasia', 'assigned_to' => $otherEmployee->id,
        'created_by' => $otherManager->id, 'due_date' => '2026-12-30',
        'status' => Task::STATUS_PENDING,
    ]);

    $this->actingAs($managerUser)->get(route('presences.index', ['month' => $month]))
        ->assertOk()
        ->assertSee('Bawahan Tidak Langsung A')
        ->assertDontSee('Karyawan Tim B Rahasia');
    $this->actingAs($managerUser)->get(route('leave-requests.index'))
        ->assertOk()->assertSee('Cuti tim A terlihat')->assertDontSee('Cuti tim B rahasia');
    $this->actingAs($managerUser)->get(route('overtime.index'))
        ->assertOk()->assertSee('Lembur tim A terlihat')->assertDontSee('Lembur tim B rahasia');
    $this->actingAs($managerUser)->get(route('tasks.index'))
        ->assertOk()->assertSee('Tugas tim A terlihat')->assertDontSee('Tugas tim B rahasia');

    // Payroll bawahan pun tidak boleh dilihat manajer.
    $payroll = Payroll::create([
        'employee_id' => $direct->id, 'salary' => 13_000_000,
        'net_salary' => 12_000_000, 'pay_date' => '2026-12-25',
        'status' => PayrollPeriod::STATUS_PAID,
    ]);
    $this->actingAs($managerUser)->get(route('payrolls.index'))
        ->assertOk()->assertDontSee('12.000.000');
    $this->actingAs($managerUser)->get(route('payrolls.show', $payroll))
        ->assertForbidden();
    $this->actingAs($otherManagerUser)->get(route('employees.index'))
        ->assertOk()->assertDontSee('Bawahan Langsung A');
});

test('HR can edit role permission matrix and HR role cannot be reduced', function () {
    [$hrUser, $hr] = makeFase3User('HR');
    [$managerUser, $manager] = makeFase3User('Manager');
    [, $employee] = makeFase3User('Developer', ['supervisor_id' => $manager->id]);
    LeaveRequest::create([
        'employee_id' => $employee->id, 'leave_type' => 'annual',
        'start_date' => '2026-12-21', 'end_date' => '2026-12-22',
        'reason' => 'Cuti untuk uji izin', 'status' => LeaveRequest::STATUS_PENDING_SUPERVISOR,
        'total_days' => 2,
    ]);

    $this->actingAs($managerUser)->get(route('leave-requests.index'))
        ->assertOk()->assertSee('Cuti untuk uji izin');

    // HR mencabut izin melihat cuti tim dari role Manager ini.
    $managerRole = $manager->role;
    $permissions = array_values(array_diff(
        $managerRole->effectivePermissions(), ['leave.view_team']));
    $this->actingAs($hrUser)->put(route('roles.update', $managerRole), [
        'title' => 'Manager',
        'description' => $managerRole->description,
        'permissions' => $permissions,
    ])->assertRedirect(route('roles.index'));

    expect($managerRole->fresh()->permissions)->not->toContain('leave.view_team')
        ->and($manager->fresh()->hasPermission('leave.view_team'))->toBeFalse();

    $this->actingAs($managerUser)->get(route('leave-requests.index'))
        ->assertOk()->assertDontSee('Cuti untuk uji izin');

    // Role HR tidak bisa dikurangi izinnya.
    $hrRole = $hr->role;
    $this->actingAs($hrUser)->put(route('roles.update', $hrRole), [
        'title' => 'HR',
        'description' => $hrRole->description,
        'permissions' => [],
    ])->assertRedirect(route('roles.index'));
    expect($hr->fresh()->hasPermission('audit.view'))->toBeTrue()
        ->and($hrRole->fresh()->effectivePermissions())->toBe(['*']);
});

test('leave goes supervisor then HR and balance only drops at final approval', function () {
    [$hrUser, $hr] = makeFase3User('HR');
    [$managerUser, $manager] = makeFase3User('Manager');
    [$otherManagerUser] = makeFase3User('Manager');
    [$employeeUser, $employee] = makeFase3User('Developer', [
        'supervisor_id' => $manager->id,
        'annual_leave_quota' => 5,
    ]);

    $this->actingAs($employeeUser)->post(route('leave-requests.store'), [
        'leave_type' => 'annual',
        'start_date' => '2026-12-21',
        'end_date' => '2026-12-22',
        'reason' => 'Cuti berjenjang.',
    ])->assertRedirect(route('leave-requests.index'));

    $leave = LeaveRequest::first();
    expect($leave->status)->toBe(LeaveRequest::STATUS_PENDING_SUPERVISOR)
        ->and(app(LeaveService::class)->balance($employee, 2026)['remaining'])->toBe(5);

    // Kotak Persetujuan hanya untuk yang berhak pada tahap ini.
    $this->actingAs($managerUser)->get(route('approvals.index'))
        ->assertOk()->assertSee('Cuti berjenjang.');
    $this->actingAs($hrUser)->get(route('approvals.index'))
        ->assertOk()->assertDontSee('Cuti berjenjang.');
    $this->actingAs($otherManagerUser)->get(route('approvals.index'))
        ->assertOk()->assertDontSee('Cuti berjenjang.');

    // HR tidak boleh melompati tahap atasan; pengaju tidak boleh memutuskan sendiri.
    $this->actingAs($hrUser)->post(route('leave-requests.confirm', $leave->id))
        ->assertForbidden();
    $this->actingAs($employeeUser)->post(route('leave-requests.confirm', $leave->id))
        ->assertForbidden();

    // Tahap atasan: naik ke HR, saldo belum berkurang.
    $this->actingAs($managerUser)->post(route('leave-requests.confirm', $leave->id), [
        'redirect_to' => 'approvals',
    ])->assertRedirect(route('approvals.index'));
    $leave->refresh();
    expect($leave->status)->toBe(LeaveRequest::STATUS_PENDING_HR)
        ->and($leave->supervisor_approved_by)->toBe($manager->id)
        ->and($leave->supervisor_approved_at)->not->toBeNull()
        ->and(app(LeaveService::class)->balance($employee, 2026)['remaining'])->toBe(5);

    // Atasan tidak bisa memutuskan tahap HR.
    $this->actingAs($managerUser)->post(route('leave-requests.confirm', $leave->id))
        ->assertForbidden();
    $this->actingAs($hrUser)->get(route('approvals.index'))
        ->assertOk()->assertSee('Cuti berjenjang.');

    // Tahap HR final: saldo berkurang sekarang.
    $this->actingAs($hrUser)->post(route('leave-requests.confirm', $leave->id))
        ->assertRedirect(route('leave-requests.index'));
    $leave->refresh();
    expect($leave->status)->toBe(LeaveRequest::STATUS_APPROVED)
        ->and($leave->hr_approved_by)->toBe($hr->id)
        ->and($leave->approved_by)->toBe($hr->id)
        ->and(app(LeaveService::class)->balance($employee, 2026)['remaining'])->toBe(3);
});

test('leave without supervisor goes straight to HR, supervisor request goes up, supervisor rejection stops it', function () {
    [$hrUser] = makeFase3User('HR');
    [$directorUser, $director] = makeFase3User('Manager', ['fullname' => 'Direktur']);
    [$managerUser, $manager] = makeFase3User('Manager', ['supervisor_id' => $director->id]);
    [$employeeUser, $employee] = makeFase3User('Developer', ['supervisor_id' => $manager->id]);
    [$soloUser] = makeFase3User('Developer');

    // Tanpa atasan langsung: langsung tahap HR.
    $this->actingAs($soloUser)->post(route('leave-requests.store'), [
        'leave_type' => 'annual', 'start_date' => '2026-12-21',
        'end_date' => '2026-12-21', 'reason' => 'Cuti tanpa atasan.',
    ]);
    $soloLeave = LeaveRequest::where('reason', 'Cuti tanpa atasan.')->first();
    expect($soloLeave->status)->toBe(LeaveRequest::STATUS_PENDING_HR);
    $this->actingAs($hrUser)->post(route('leave-requests.confirm', $soloLeave->id))
        ->assertRedirect(route('leave-requests.index'));
    expect($soloLeave->fresh()->status)->toBe(LeaveRequest::STATUS_APPROVED);

    // Atasan mengajukan sendiri: naik ke atasannya, bukan ke dirinya.
    $this->actingAs($managerUser)->post(route('leave-requests.store'), [
        'leave_type' => 'annual', 'start_date' => '2026-12-23',
        'end_date' => '2026-12-24', 'reason' => 'Cuti manajer.',
    ]);
    $managerLeave = LeaveRequest::where('reason', 'Cuti manajer.')->first();
    expect($managerLeave->status)->toBe(LeaveRequest::STATUS_PENDING_SUPERVISOR);
    $this->actingAs($managerUser)->post(route('leave-requests.confirm', $managerLeave->id))
        ->assertForbidden();
    $this->actingAs($directorUser)->post(route('leave-requests.confirm', $managerLeave->id))
        ->assertRedirect(route('leave-requests.index'));
    expect($managerLeave->fresh()->status)->toBe(LeaveRequest::STATUS_PENDING_HR)
        ->and($managerLeave->fresh()->supervisor_approved_by)->toBe($director->id);

    // Penolakan tahap atasan menghentikan pengajuan.
    $this->actingAs($employeeUser)->post(route('leave-requests.store'), [
        'leave_type' => 'annual', 'start_date' => '2026-12-28',
        'end_date' => '2026-12-29', 'reason' => 'Cuti akan ditolak atasan.',
    ]);
    $rejected = LeaveRequest::where('reason', 'Cuti akan ditolak atasan.')->first();
    $this->actingAs($managerUser)->post(route('leave-requests.reject', $rejected->id), [
        'rejection_reason' => 'Bentrok dengan rilis.',
    ])->assertRedirect(route('leave-requests.index'));
    $rejected->refresh();
    expect($rejected->status)->toBe(LeaveRequest::STATUS_REJECTED)
        ->and($rejected->rejected_stage)->toBe('supervisor')
        ->and($rejected->rejected_by)->toBe($manager->id)
        ->and(app(LeaveService::class)->balance($employee, 2026)['remaining'])->toBe(12);

    $this->actingAs($hrUser)->post(route('leave-requests.confirm', $rejected->id))
        ->assertSessionHas('error');
    expect($rejected->fresh()->status)->toBe(LeaveRequest::STATUS_REJECTED);
});

test('overtime only enters payroll after final HR approval and supervisor rejection stops it', function () {
    [$hrUser] = makeFase3User('HR');
    [$managerUser, $manager] = makeFase3User('Manager');
    [$employeeUser, $employee] = makeFase3User('Developer', [
        'supervisor_id' => $manager->id,
        'salary' => 12_000_000,
    ]);
    $period = PayrollPeriod::factory()->create(); // November 2026

    $this->actingAs($employeeUser)->post(route('overtime.store'), [
        'date' => '2026-11-10', 'start_time' => '17:00', 'end_time' => '20:00',
        'reason' => 'Lembur berjenjang.',
    ])->assertRedirect(route('overtime.index'));
    $overtime = OvertimeRequest::first();
    expect($overtime->status)->toBe(OvertimeRequest::STATUS_PENDING_SUPERVISOR);

    // HR tidak melompati atasan.
    $this->actingAs($hrUser)->post(route('overtime.approve', $overtime))->assertForbidden();

    $this->actingAs($managerUser)->post(route('overtime.approve', $overtime))
        ->assertRedirect(route('overtime.index'));
    $overtime->refresh();
    expect($overtime->status)->toBe(OvertimeRequest::STATUS_PENDING_HR)
        ->and((int) $overtime->amount)->toBe(0)
        ->and($overtime->supervisor_approved_by)->toBe($manager->id);

    // Generate sebelum final: lembur belum dibayar.
    $this->actingAs($hrUser)->post(route('payroll-periods.generate', $period));
    $payroll = Payroll::where('employee_id', $employee->id)->first();
    expect((int) $payroll->overtime_pay)->toBe(0);

    // Final HR: nominal dihitung, generate ulang membayarnya.
    $this->actingAs($hrUser)->post(route('overtime.approve', $overtime))
        ->assertRedirect(route('overtime.index'));
    $overtime->refresh();
    expect($overtime->status)->toBe(OvertimeRequest::STATUS_APPROVED)
        ->and((int) $overtime->amount)->toBe(381_503)
        ->and($overtime->hr_approved_by)->not->toBeNull();

    $this->actingAs($hrUser)->post(route('payroll-periods.generate', $period));
    expect((int) $payroll->fresh()->overtime_pay)->toBe(381_503);

    // Penolakan atasan menghentikan lembur lain.
    $this->actingAs($employeeUser)->post(route('overtime.store'), [
        'date' => '2026-11-11', 'start_time' => '17:00', 'end_time' => '19:00',
        'reason' => 'Lembur ditolak atasan.',
    ]);
    $rejected = OvertimeRequest::where('reason', 'Lembur ditolak atasan.')->first();
    $this->actingAs($managerUser)->post(route('overtime.reject', $rejected), [
        'rejection_reason' => 'Tidak diperlukan.',
    ])->assertRedirect(route('overtime.index'));
    expect($rejected->fresh()->status)->toBe(OvertimeRequest::STATUS_REJECTED)
        ->and($rejected->fresh()->rejected_stage)->toBe('supervisor');
    $this->actingAs($hrUser)->post(route('overtime.approve', $rejected))
        ->assertSessionHas('error');
    expect($rejected->fresh()->status)->toBe(OvertimeRequest::STATUS_REJECTED);
});

test('task can be reviewed by assignee supervisor but never by assignee', function () {
    [$creatorUser, $creator] = makeFase3User('Developer');
    [$managerUser, $manager] = makeFase3User('Manager');
    [$otherManagerUser] = makeFase3User('Manager');
    [$assigneeUser, $assignee] = makeFase3User('Developer', ['supervisor_id' => $manager->id]);

    $task = Task::create([
        'title' => 'Tugas direview atasan',
        'assigned_to' => $assignee->id,
        'created_by' => $creator->id,
        'due_date' => '2026-12-30',
        'status' => Task::STATUS_PENDING,
        'submission_type' => 'text',
        'requires_review' => true,
    ]);

    $this->actingAs($assigneeUser)->post(route('tasks.submit', $task), [
        'notes' => 'Hasil kerja selesai.',
    ])->assertRedirect(route('tasks.show', $task));
    expect($task->fresh()->status)->toBe(Task::STATUS_SUBMITTED);

    // Tanpa self-review dan manajer lain tidak berhak.
    $this->actingAs($assigneeUser)->post(route('tasks.review', $task), ['action' => 'approve'])
        ->assertForbidden();
    $this->actingAs($otherManagerUser)->post(route('tasks.review', $task), ['action' => 'approve'])
        ->assertForbidden();

    // Atasan langsung penerima boleh mereview.
    $this->actingAs($managerUser)->get(route('tasks.show', $task))
        ->assertOk()->assertSee('Tugas direview atasan');
    $this->actingAs($managerUser)->post(route('tasks.review', $task), ['action' => 'approve'])
        ->assertRedirect(route('tasks.show', $task));
    expect($task->fresh()->status)->toBe(Task::STATUS_DONE)
        ->and(AuditLog::where('action', 'approved')
            ->where('description', 'like', '%Review tugas%')->exists())->toBeTrue();
});

test('audit log records salary change, payroll lifecycle and login without leaking secrets', function () {
    [$hrUser, $hr] = makeFase3User('HR');
    [$managerUser] = makeFase3User('Manager');
    [, $employee] = makeFase3User('Developer', [
        'salary' => 10_000_000,
        'bank_account_number' => '1234567890',
        'bpjs_health_number' => '0001234567890',
    ]);

    $this->actingAs($hrUser)->put(route('employees.update', $employee),
        fase3EmployeePayload($employee, [
            'salary' => 11_000_000,
            'bank_account_number' => '9876543210',
        ]))->assertRedirect(route('employees.index'));

    $salaryLog = AuditLog::where('action', 'updated')
        ->where('auditable_id', $employee->id)->latest('id')->first();
    expect($salaryLog)->not->toBeNull()
        ->and($salaryLog->employee_id)->toBe($hr->id)
        ->and((float) $salaryLog->old_values['salary'])->toBe(10_000_000.0)
        ->and((float) $salaryLog->new_values['salary'])->toBe(11_000_000.0)
        ->and($salaryLog->new_values['bank_account_number'])->toBe('****3210')
        ->and(json_encode($salaryLog->new_values))->not->toContain('9876543210');

    // Nilai rahasia dibuang, rekening/BPJS disamarkan.
    app(AuditLogger::class)->log('updated', $employee, 'Uji penyaringan audit', null, [
        'password' => 'rahasia-password',
        'remember_token' => 'rahasia-token',
        'bank_account_number' => '111122223333',
        'bpjs_health_number' => '444455556666',
    ], $hr);
    $filtered = AuditLog::where('description', 'Uji penyaringan audit')->first();
    expect(json_encode($filtered->new_values))
        ->not->toContain('rahasia-password')
        ->not->toContain('rahasia-token')
        ->not->toContain('111122223333')
        ->toContain('****3333')
        ->toContain('****6666');

    // Siklus payroll tercatat. Fase 4 maker-checker: approve/mark paid
    // oleh HR kedua yang berbeda dari peng-generate.
    [$checkerUser] = makeFase3User('HR');
    $period = PayrollPeriod::factory()->create();
    $this->actingAs($hrUser)->post(route('payroll-periods.generate', $period));
    $this->actingAs($checkerUser)->post(route('payroll-periods.approve', $period));
    $this->actingAs($checkerUser)->post(route('payroll-periods.mark-paid', $period));
    foreach (['payroll_generated', 'payroll_approved', 'payroll_paid'] as $action) {
        expect(AuditLog::where('action', $action)
            ->where('auditable_id', $period->id)->exists())->toBeTrue();
    }

    // Login/logout tercatat.
    $this->post(route('logout'));
    expect(AuditLog::where('action', 'logout')->exists())->toBeTrue();
    $this->post(route('login'), [
        'email' => $hrUser->email,
        'password' => 'password',
    ])->assertRedirect(route('dashboard', absolute: false));
    expect(AuditLog::where('action', 'login')
        ->where('user_id', $hrUser->id)->exists())->toBeTrue();

    // Halaman audit hanya HR dan bisa difilter aksi.
    $this->actingAs($hrUser)->get(route('audit-logs.index', ['action' => 'payroll_paid']))
        ->assertOk()->assertSee('Payroll Dibayar');
    $this->actingAs($managerUser)->get(route('audit-logs.index'))->assertForbidden();
});

test('employee history is recorded for position salary department and supervisor changes', function () {
    [$hrUser] = makeFase3User('HR');
    [$managerUser, $manager] = makeFase3User('Manager', ['fullname' => 'Atasan Baru']);
    [, $oldManager] = makeFase3User('Manager', ['fullname' => 'Atasan Lama']);
    $newDepartment = Department::factory()->create(['name' => 'Departemen Baru']);
    [, $employee] = makeFase3User('Developer', [
        'position' => 'Junior Developer',
        'salary' => 8_000_000,
        'supervisor_id' => $oldManager->id,
    ]);

    $this->actingAs($hrUser)->put(route('employees.update', $employee),
        fase3EmployeePayload($employee, [
            'position' => 'Senior Developer',
            'salary' => 12_000_000,
            'department_id' => $newDepartment->id,
            'supervisor_id' => $manager->id,
        ]))->assertRedirect(route('employees.index'));

    $histories = EmployeeHistory::where('employee_id', $employee->id)->get()
        ->keyBy('field');
    expect($histories)->toHaveCount(4)
        ->and($histories['position']->old_value)->toBe('Junior Developer')
        ->and($histories['position']->new_value)->toBe('Senior Developer')
        ->and($histories['salary']->new_value)->toBe('Rp12.000.000')
        ->and($histories['department_id']->new_value)->toBe('Departemen Baru')
        ->and($histories['supervisor_id']->old_value)->toBe('Atasan Lama')
        ->and($histories['supervisor_id']->new_value)->toBe('Atasan Baru');

    $this->actingAs($hrUser)->get(route('employees.show', $employee))
        ->assertOk()->assertSee('Riwayat Perubahan')->assertSee('Senior Developer');

    // Manajer tim melihat detail dasar tanpa riwayat gaji.
    $this->actingAs($managerUser)->get(route('employees.show', $employee))
        ->assertOk()
        ->assertDontSee('Riwayat Perubahan')
        ->assertDontSee('Rp12.000.000');
});

test('employee documents are private to owner and HR', function () {
    Storage::fake('private');
    [$hrUser] = makeFase3User('HR');
    [$managerUser, $manager] = makeFase3User('Manager');
    [$ownerUser, $owner] = makeFase3User('Developer', ['supervisor_id' => $manager->id]);
    [$otherUser] = makeFase3User('Developer');

    $this->actingAs($ownerUser)->post(route('employees.documents.store', $owner), [
        'type' => 'ktp',
        'title' => 'KTP Pemilik',
        'file' => UploadedFile::fake()->create('ktp.pdf', 120, 'application/pdf'),
    ])->assertRedirect(route('employees.show', $owner));

    $document = EmployeeDocument::first();
    expect($document->type)->toBe('ktp')
        ->and($document->file_path)->toStartWith('employee-documents/');
    Storage::disk('private')->assertExists($document->file_path);

    $this->actingAs($ownerUser)->get(route('employee-documents.download', $document))
        ->assertOk();
    $this->actingAs($hrUser)->get(route('employee-documents.download', $document))
        ->assertOk();
    // Atasan dan karyawan lain tidak boleh mengunduh dokumen pribadi.
    $this->actingAs($managerUser)->get(route('employee-documents.download', $document))
        ->assertForbidden();
    $this->actingAs($otherUser)->get(route('employee-documents.download', $document))
        ->assertForbidden();
    $this->actingAs($otherUser)->post(route('employees.documents.store', $owner), [
        'type' => 'kk', 'title' => 'KK Orang Lain',
        'file' => UploadedFile::fake()->create('kk.pdf', 10, 'application/pdf'),
    ])->assertForbidden();

    // Jenis berkas di luar PDF/JPG/PNG ditolak.
    $this->actingAs($ownerUser)->post(route('employees.documents.store', $owner), [
        'type' => 'lainnya', 'title' => 'Berkas Berbahaya',
        'file' => UploadedFile::fake()->create('program.exe', 10, 'application/octet-stream'),
    ])->assertSessionHasErrors('file');

    $this->actingAs($ownerUser)->delete(route('employee-documents.destroy', $document))
        ->assertRedirect(route('employees.show', $owner));
    Storage::disk('private')->assertMissing($document->file_path);
    expect(EmployeeDocument::count())->toBe(0);
});

test('CSV import creates valid rows, reports failures per row and never duplicates email', function () {
    [$hrUser] = makeFase3User('HR');
    [$managerUser] = makeFase3User('Manager');
    $department = Department::factory()->create(['name' => 'IT']);
    Role::factory()->create(['title' => 'Developer']);
    [, $supervisor] = makeFase3User('Manager', ['email' => 'atasan@perusahaan.test']);
    [, $existing] = makeFase3User('Developer', ['email' => 'sudah@perusahaan.test']);

    $csv = implode("\n", [
        'nama,email,telepon,departemen,role,jabatan,gaji,tanggal_masuk,atasan_email',
        'Budi Impor,budi@perusahaan.test,081234567890,IT,Developer,Backend Developer,10000000,2026-01-05,atasan@perusahaan.test',
        'Duplikat Lama,sudah@perusahaan.test,0812,IT,Developer,Developer,9000000,2026-01-05,',
        'Departemen Salah,salah@perusahaan.test,0812,Tidak Ada,Developer,Developer,9000000,2026-01-05,',
        'Gaji Salah,gaji@perusahaan.test,0812,IT,Developer,Developer,bukan-angka,2026-01-05,',
        'Sari Impor,sari@perusahaan.test,081298765432,IT,Developer,Frontend Developer,11.000.000,06/01/2026,budi@perusahaan.test',
        'Duplikat File,budi@perusahaan.test,0812,IT,Developer,Developer,9000000,2026-01-05,',
    ])."\n";

    $this->actingAs($managerUser)->get(route('employees.import'))->assertForbidden();
    $this->actingAs($hrUser)->get(route('employees.import.template'))
        ->assertOk()
        ->assertSee('nama,email,telepon,departemen,role,jabatan,gaji,tanggal_masuk,atasan_email', false);

    $this->actingAs($hrUser)->post(route('employees.import.store'), [
        'file' => UploadedFile::fake()->createWithContent('karyawan.csv', $csv),
    ])->assertOk()
        ->assertSee('2 berhasil')
        ->assertSee('4 gagal')
        ->assertSee('Email sudah terdaftar')
        ->assertSee('Departemen tidak ditemukan')
        ->assertSee('Gaji harus berupa angka');

    $budi = Employee::where('email', 'budi@perusahaan.test')->first();
    $sari = Employee::where('email', 'sari@perusahaan.test')->first();
    expect(Employee::where('email', 'budi@perusahaan.test')->count())->toBe(1)
        ->and(Employee::where('email', $existing->email)->count())->toBe(1)
        ->and($budi->supervisor_id)->toBe($supervisor->id)
        ->and($budi->department_id)->toBe($department->id)
        ->and($sari->supervisor_id)->toBe($budi->id)
        ->and((float) $sari->salary)->toBe(11_000_000.0)
        ->and(AuditLog::where('action', 'imported')->exists())->toBeTrue();
});

test('dashboard warns HR about expiring contracts and probation only', function () {
    $this->travelTo(Carbon::create(2026, 12, 23, 9, 0));
    [$hrUser] = makeFase3User('HR');
    [$managerUser] = makeFase3User('Manager');
    makeFase3User('Developer', [
        'fullname' => 'Kontrak Segera Habis',
        'contract_end_date' => '2027-01-10',
    ]);
    makeFase3User('Developer', [
        'fullname' => 'Kontrak Masih Lama',
        'contract_end_date' => '2027-06-01',
    ]);
    makeFase3User('Developer', [
        'fullname' => 'Percobaan Segera Habis',
        'status' => Employee::STATUS_PROBATION,
        'probation_end_date' => '2027-01-02',
    ]);

    $this->actingAs($hrUser)->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Peringatan kontrak berakhir')
        ->assertSee('Kontrak Segera Habis')
        ->assertDontSee('Kontrak Masih Lama')
        ->assertSee('Masa percobaan berakhir')
        ->assertSee('Percobaan Segera Habis');

    $this->actingAs($managerUser)->get(route('dashboard'))
        ->assertOk()
        ->assertDontSee('Peringatan kontrak berakhir')
        ->assertDontSee('Kontrak Segera Habis');
});

test('probation employees are paid and resigned employees are excluded from payroll', function () {
    [$hrUser] = makeFase3User('HR');
    [, $probation] = makeFase3User('Developer', [
        'status' => Employee::STATUS_PROBATION,
        'salary' => 6_000_000,
    ]);
    [, $resigned] = makeFase3User('Developer', [
        'status' => Employee::STATUS_RESIGNED,
        'salary' => 6_000_000,
    ]);
    $period = PayrollPeriod::factory()->create();

    $this->actingAs($hrUser)->post(route('payroll-periods.generate', $period));

    expect(Payroll::where('employee_id', $probation->id)->exists())->toBeTrue()
        ->and(Payroll::where('employee_id', $resigned->id)->exists())->toBeFalse();
});

test('fase 3 pages and forms render for HR', function () {
    [$hrUser] = makeFase3User('HR');
    [, $employee] = makeFase3User('Developer');
    $department = Department::factory()->create();
    $role = Role::factory()->create(['title' => 'Manager']);

    foreach ([
        route('employees.create'),
        route('employees.edit', $employee),
        route('employees.import'),
        route('departments.create'),
        route('departments.edit', $department),
        route('roles.create'),
        route('roles.edit', $role),
        route('organization.index'),
        route('approvals.index'),
        route('audit-logs.index'),
    ] as $url) {
        $this->actingAs($hrUser)->get($url)->assertOk();
    }

    $this->actingAs($hrUser)->get(route('employees.create'))
        ->assertSee('Atasan Langsung')->assertSee('Akhir Kontrak');
    $this->actingAs($hrUser)->get(route('roles.edit', $role))
        ->assertSee('Izin Role')->assertSee('leave.view_team');
});
