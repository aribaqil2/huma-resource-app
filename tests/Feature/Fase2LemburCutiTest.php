<?php

use App\Models\Department;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\OvertimeRequest;
use App\Models\Payroll;
use App\Models\PayrollPeriod;
use App\Models\Presence;
use App\Models\Role;
use App\Models\User;
use App\Services\LeaveService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

function makeLemburCutiUser(string $roleTitle, array $employeeAttributes = []): array
{
    $employee = Employee::factory()->create(array_merge([
        'department_id' => Department::factory()->create()->id,
        'role_id' => Role::factory()->create(['title' => $roleTitle])->id,
    ], $employeeAttributes));

    $user = User::factory()->create();
    $user->forceFill(['employee_id' => $employee->id])->save();

    return [$user, $employee];
}

test('overtime over four hours on a workday and overnight ranges are rejected', function () {
    [$user] = makeLemburCutiUser('Developer');

    // Rabu 23 Desember 2026 adalah hari kerja: 5 jam melebihi batas 4 jam.
    $this->actingAs($user)->post(route('overtime.store'), [
        'date' => '2026-12-23',
        'start_time' => '17:00',
        'end_time' => '22:00',
        'reason' => 'Menyelesaikan laporan.',
    ])->assertSessionHasErrors('end_time');

    // Melewati tengah malam tidak didukung.
    $this->actingAs($user)->post(route('overtime.store'), [
        'date' => '2026-12-23',
        'start_time' => '22:00',
        'end_time' => '01:00',
        'reason' => 'Menyelesaikan laporan.',
    ])->assertSessionHasErrors('end_time');

    // Alasan wajib diisi.
    $this->actingAs($user)->post(route('overtime.store'), [
        'date' => '2026-12-23',
        'start_time' => '17:00',
        'end_time' => '19:00',
    ])->assertSessionHasErrors('reason');

    expect(OvertimeRequest::count())->toBe(0);
});

test('overlapping overtime is rejected but adjacent and holiday overtime are allowed', function () {
    [$user, $employee] = makeLemburCutiUser('Developer');

    $this->actingAs($user)->post(route('overtime.store'), [
        'date' => '2026-12-23',
        'start_time' => '17:00',
        'end_time' => '19:00',
        'reason' => 'Lembur pertama.',
    ])->assertRedirect(route('overtime.index'));

    $this->actingAs($user)->post(route('overtime.store'), [
        'date' => '2026-12-23',
        'start_time' => '18:00',
        'end_time' => '20:00',
        'reason' => 'Lembur tumpang tindih.',
    ])->assertSessionHasErrors('start_time');

    // Tepat setelah pengajuan sebelumnya tidak tumpang tindih.
    $this->actingAs($user)->post(route('overtime.store'), [
        'date' => '2026-12-23',
        'start_time' => '19:00',
        'end_time' => '20:00',
        'reason' => 'Lembur lanjutan.',
    ])->assertRedirect(route('overtime.index'));

    // Sabtu 26 Desember 2026 hari istirahat: 9 jam masih di bawah batas 12 jam.
    $this->actingAs($user)->post(route('overtime.store'), [
        'date' => '2026-12-26',
        'start_time' => '08:00',
        'end_time' => '17:00',
        'reason' => 'Lembur akhir pekan.',
    ])->assertRedirect(route('overtime.index'));

    expect(OvertimeRequest::where('employee_id', $employee->id)->count())->toBe(3)
        ->and(OvertimeRequest::whereDate('date', '2026-12-26')->first()->hours)->toBe(9.0);
});

test('HR cannot approve own overtime but approves employee overtime with amount', function () {
    [$hrUser, $hr] = makeLemburCutiUser('HR', ['salary' => 12_000_000]);
    [$employeeUser, $employee] = makeLemburCutiUser('Developer', ['salary' => 12_000_000]);

    // HR mengajukan lembur untuk dirinya sendiri.
    $this->actingAs($hrUser)->post(route('overtime.store'), [
        'employee_id' => $hr->id,
        'date' => '2026-12-23',
        'start_time' => '17:00',
        'end_time' => '20:00',
        'reason' => 'Lembur HR.',
    ])->assertRedirect(route('overtime.index'));
    $ownRequest = OvertimeRequest::where('employee_id', $hr->id)->first();

    // Tanpa self-approval, termasuk untuk HR.
    $this->actingAs($hrUser)->post(route('overtime.approve', $ownRequest))
        ->assertSessionHas('error');
    expect($ownRequest->fresh()->status)->toBe(OvertimeRequest::STATUS_PENDING);

    // Karyawan mengajukan 3 jam hari kerja, HR menyetujui.
    $this->actingAs($employeeUser)->post(route('overtime.store'), [
        'date' => '2026-12-23',
        'start_time' => '17:00',
        'end_time' => '20:00',
        'reason' => 'Menyelesaikan laporan.',
    ])->assertRedirect(route('overtime.index'));
    $request = OvertimeRequest::where('employee_id', $employee->id)->first();

    // Non-HR tidak bisa menyetujui.
    $this->actingAs($employeeUser)->post(route('overtime.approve', $request))->assertForbidden();

    $this->actingAs($hrUser)->post(route('overtime.approve', $request))
        ->assertRedirect(route('overtime.index'));

    $request->refresh();
    // Dasar Rp12.000.000, 3 jam hari kerja = Rp381.503.
    expect($request->status)->toBe(OvertimeRequest::STATUS_APPROVED)
        ->and((int) $request->amount)->toBe(381_503)
        ->and($request->approved_by)->toBe($hr->id)
        ->and($request->approved_at)->not->toBeNull();

    // Penolakan wajib memakai alasan.
    $this->actingAs($employeeUser)->post(route('overtime.store'), [
        'date' => '2026-12-24',
        'start_time' => '17:00',
        'end_time' => '19:00',
        'reason' => 'Lembur lain.',
    ]);
    $second = OvertimeRequest::where('employee_id', $employee->id)
        ->whereDate('date', '2026-12-24')->first();

    $this->actingAs($hrUser)->post(route('overtime.reject', $second))
        ->assertSessionHasErrors('rejection_reason');
    $this->actingAs($hrUser)->post(route('overtime.reject', $second), [
        'rejection_reason' => 'Tidak ada kebutuhan lembur.',
    ])->assertRedirect(route('overtime.index'));
    expect($second->fresh()->status)->toBe(OvertimeRequest::STATUS_REJECTED);
});

test('overtime index only shows own requests to non HR', function () {
    [$ownerUser] = makeLemburCutiUser('Developer');
    [$otherUser] = makeLemburCutiUser('Developer');

    $this->actingAs($ownerUser)->post(route('overtime.store'), [
        'date' => '2026-12-23',
        'start_time' => '17:00',
        'end_time' => '19:00',
        'reason' => 'Alasan lembur pemilik.',
    ]);

    $this->actingAs($ownerUser)->get(route('overtime.index'))
        ->assertOk()->assertSee('Alasan lembur pemilik.');
    $this->actingAs($otherUser)->get(route('overtime.index'))
        ->assertOk()->assertDontSee('Alasan lembur pemilik.');
});

test('payroll generation pays approved overtime once and shows it on the payslip', function () {
    [$hrUser] = makeLemburCutiUser('HR');
    [, $employee] = makeLemburCutiUser('Developer', ['salary' => 12_000_000]);
    $period = PayrollPeriod::factory()->create(); // November 2026

    // Selasa 10 November 2026, 3 jam hari kerja, sudah disetujui.
    $overtime = OvertimeRequest::create([
        'employee_id' => $employee->id,
        'date' => '2026-11-10',
        'start_time' => '17:00',
        'end_time' => '20:00',
        'hours' => 3,
        'reason' => 'Menyelesaikan laporan.',
        'status' => OvertimeRequest::STATUS_APPROVED,
        'amount' => 0,
    ]);

    $this->actingAs($hrUser)->post(route('payroll-periods.generate', $period));
    // Generate ulang tidak menggandakan lembur.
    $this->actingAs($hrUser)->post(route('payroll-periods.generate', $period));

    $payroll = Payroll::where('employee_id', $employee->id)->first();
    expect((int) $payroll->overtime_pay)->toBe(381_503)
        ->and($payroll->overtime_hours)->toBe(3.0)
        // Bruto dan bruto kena pajak ikut naik oleh upah lembur.
        ->and((int) $payroll->gross_salary)->toBe(12_381_503)
        ->and((int) $payroll->taxable_gross)->toBe(12_926_303)
        ->and((int) $payroll->income_tax)->toBe(646_315)
        ->and($payroll->items->where('name', 'Upah Lembur'))->toHaveCount(1)
        ->and($overtime->fresh()->payroll_period_id)->toBe($period->id)
        ->and((int) $overtime->fresh()->amount)->toBe(381_503);

    $this->actingAs($hrUser)->get(route('payrolls.show', $payroll))
        ->assertOk()
        ->assertSee('Upah Lembur')
        ->assertSee('381.503');

    // Penyesuaian manual mempertahankan lembur.
    $this->actingAs($hrUser)->put(route('payrolls.update', $payroll), [
        'other_earnings' => 100_000,
        'other_deductions' => 0,
    ]);
    $payroll->refresh();
    expect((int) $payroll->overtime_pay)->toBe(381_503)
        ->and((int) $payroll->gross_salary)->toBe(12_481_503);
});

test('approved annual leave reduces balance and weekends and holidays are not counted', function () {
    [$hrUser] = makeLemburCutiUser('HR');
    [$user, $employee] = makeLemburCutiUser('Developer', ['annual_leave_quota' => 5]);
    Holiday::create(['date' => '2026-12-25', 'name' => 'Hari Libur Contoh']);

    // Senin 21 s.d. Senin 28 Desember 2026: hari kerja 21, 22, 23, 24, 28
    // (25 libur, 26-27 akhir pekan) = 5 hari kerja.
    $this->actingAs($user)->post(route('leave-requests.store'), [
        'leave_type' => 'annual',
        'start_date' => '2026-12-21',
        'end_date' => '2026-12-28',
        'reason' => 'Liburan keluarga.',
    ])->assertRedirect(route('leave-requests.index'));

    $leave = LeaveRequest::first();
    expect($leave->total_days)->toBe(5)
        ->and($leave->status)->toBe(LeaveRequest::STATUS_PENDING);

    // Pending belum mengurangi saldo.
    expect(app(LeaveService::class)->balance($employee, 2026)['remaining'])->toBe(5);

    $this->actingAs($hrUser)->post(route('leave-requests.confirm', $leave->id))
        ->assertRedirect(route('leave-requests.index'));

    $leave->refresh();
    expect($leave->status)->toBe(LeaveRequest::STATUS_APPROVED)
        ->and($leave->approved_by)->not->toBeNull()
        ->and(app(LeaveService::class)->balance($employee, 2026))
        ->toBe(['quota' => 5, 'used' => 5, 'remaining' => 0]);

    $this->actingAs($user)->get(route('leave-requests.index', ['year' => 2026]))
        ->assertOk()->assertSee('Sisa Saldo')->assertSee('0 hari');

    // Saldo habis: pengajuan cuti tahunan berikutnya ditolak.
    $this->actingAs($user)->post(route('leave-requests.store'), [
        'leave_type' => 'annual',
        'start_date' => '2026-12-29',
        'end_date' => '2026-12-29',
        'reason' => 'Cuti tambahan.',
    ])->assertSessionHasErrors('leave_type');

    // Pengajuan yang sudah disetujui tidak bisa diubah atau dihapus.
    $this->actingAs($user)->get(route('leave-requests.edit', $leave))
        ->assertRedirect(route('leave-requests.index'))->assertSessionHas('error');
    $this->actingAs($user)->delete(route('leave-requests.destroy', $leave))
        ->assertSessionHas('error');
    expect(LeaveRequest::find($leave->id))->not->toBeNull();
});

test('rejected and cancelled leave do not reduce the balance', function () {
    [$hrUser] = makeLemburCutiUser('HR');
    [$user, $employee] = makeLemburCutiUser('Developer');

    $this->actingAs($user)->post(route('leave-requests.store'), [
        'leave_type' => 'annual',
        'start_date' => '2026-12-21',
        'end_date' => '2026-12-24',
        'reason' => 'Keperluan keluarga.',
    ]);
    $rejected = LeaveRequest::first();

    // Penolakan wajib memakai alasan.
    $this->actingAs($hrUser)->post(route('leave-requests.reject', $rejected->id))
        ->assertSessionHasErrors('rejection_reason');
    $this->actingAs($hrUser)->post(route('leave-requests.reject', $rejected->id), [
        'rejection_reason' => 'Jadwal bentrok dengan rilis.',
    ])->assertRedirect(route('leave-requests.index'));
    expect($rejected->fresh()->status)->toBe(LeaveRequest::STATUS_REJECTED);

    $this->actingAs($user)->post(route('leave-requests.store'), [
        'leave_type' => 'annual',
        'start_date' => '2026-12-28',
        'end_date' => '2026-12-29',
        'reason' => 'Keperluan keluarga.',
    ]);
    $cancelled = LeaveRequest::whereDate('start_date', '2026-12-28')->first();

    $this->actingAs($user)->post(route('leave-requests.cancel', $cancelled))
        ->assertRedirect(route('leave-requests.index'));
    expect($cancelled->fresh()->status)->toBe(LeaveRequest::STATUS_CANCELLED)
        ->and(app(LeaveService::class)->balance($employee, 2026)['remaining'])->toBe(12);
});

test('annual leave across new year uses each year quota', function () {
    [$hrUser] = makeLemburCutiUser('HR');
    [$user, $employee] = makeLemburCutiUser('Developer');

    // 28-31 Desember 2026 = 4 hari kerja, 1 dan 4 Januari 2027 = 2 hari kerja.
    $this->actingAs($user)->post(route('leave-requests.store'), [
        'leave_type' => 'annual',
        'start_date' => '2026-12-28',
        'end_date' => '2027-01-04',
        'reason' => 'Libur akhir tahun.',
    ])->assertRedirect(route('leave-requests.index'));

    $leave = LeaveRequest::first();
    expect($leave->total_days)->toBe(6);

    $this->actingAs($hrUser)->post(route('leave-requests.confirm', $leave->id));

    $service = app(LeaveService::class);
    expect($service->balance($employee, 2026)['used'])->toBe(4)
        ->and($service->balance($employee, 2027)['used'])->toBe(2);
});

test('leave attachment is private and only owner or HR can download it', function () {
    Storage::fake('private');
    [$hrUser] = makeLemburCutiUser('HR');
    [$user] = makeLemburCutiUser('Developer');
    [$otherUser] = makeLemburCutiUser('Developer');

    $this->actingAs($user)->post(route('leave-requests.store'), [
        'leave_type' => 'sick',
        'start_date' => '2026-12-21',
        'end_date' => '2026-12-22',
        'reason' => 'Sakit, surat dokter terlampir.',
        'attachment' => UploadedFile::fake()->create('surat-dokter.pdf', 120, 'application/pdf'),
    ])->assertRedirect(route('leave-requests.index'));

    $leave = LeaveRequest::first();
    expect($leave->attachment_original_name)->toBe('surat-dokter.pdf')
        ->and($leave->attachment_path)->toStartWith('leave-attachments/');
    Storage::disk('private')->assertExists($leave->attachment_path);

    $this->actingAs($user)->get(route('leave-requests.download-attachment', $leave))->assertOk();
    $this->actingAs($hrUser)->get(route('leave-requests.download-attachment', $leave))->assertOk();
    $this->actingAs($otherUser)->get(route('leave-requests.download-attachment', $leave))
        ->assertForbidden();

    // Mengganti lampiran menghapus berkas lama.
    $oldPath = $leave->attachment_path;
    $this->actingAs($user)->post(route('leave-requests.update', $leave), [
        '_method' => 'PUT',
        'leave_type' => 'sick',
        'start_date' => '2026-12-21',
        'end_date' => '2026-12-23',
        'reason' => 'Sakit, surat dokter diperbarui.',
        'attachment' => UploadedFile::fake()->create('surat-baru.png', 80, 'image/png'),
    ])->assertRedirect(route('leave-requests.index'));

    $leave->refresh();
    Storage::disk('private')->assertMissing($oldPath);
    Storage::disk('private')->assertExists($leave->attachment_path);
    expect($leave->total_days)->toBe(3);
});

test('approved unpaid leave deducts payroll proportionally', function () {
    [$hrUser] = makeLemburCutiUser('HR');
    [, $employee] = makeLemburCutiUser('Developer', ['salary' => 10_000_000]);
    $period = PayrollPeriod::factory()->create(); // November 2026, 21 hari kerja

    // Senin-Selasa 9-10 November 2026 cuti tanpa gaji yang disetujui.
    LeaveRequest::create([
        'employee_id' => $employee->id,
        'leave_type' => LeaveRequest::TYPE_UNPAID,
        'start_date' => '2026-11-09',
        'end_date' => '2026-11-10',
        'reason' => 'Keperluan pribadi.',
        'status' => LeaveRequest::STATUS_APPROVED,
        'total_days' => 2,
    ]);

    $this->actingAs($hrUser)->post(route('payroll-periods.generate', $period));

    $payroll = Payroll::where('employee_id', $employee->id)->first();
    // Potongan = 10.000.000 / 21 hari kerja x 2 hari = Rp952.381.
    expect($payroll->unpaid_leave_days)->toBe(2)
        ->and((int) $payroll->unpaid_leave_deduction)->toBe(952_381)
        ->and((int) $payroll->gross_salary)->toBe(10_000_000)
        ->and((int) $payroll->taxable_gross)->toBe(9_501_619)
        ->and((int) $payroll->income_tax)->toBe(166_278)
        ->and((int) $payroll->net_salary)->toBe(8_481_341)
        ->and($payroll->items->where('name', 'Potongan Cuti Tanpa Bayar'))->toHaveCount(1);

    $this->actingAs($hrUser)->get(route('payrolls.show', $payroll))
        ->assertOk()
        ->assertSee('Potongan Cuti Tanpa Bayar')
        ->assertSee('952.381');
});

test('dashboard counts present and late presences', function () {
    [$user, $employee] = makeLemburCutiUser('Developer');
    [, $other] = makeLemburCutiUser('Developer');

    foreach ([
        [$employee, '2026-12-21', Presence::STATUS_PRESENT],
        [$employee, '2026-12-22', Presence::STATUS_LATE],
        [$employee, '2026-12-23', Presence::STATUS_ABSENT],
        [$other, '2026-12-21', Presence::STATUS_PRESENT],
    ] as [$person, $date, $status]) {
        Presence::create([
            'employee_id' => $person->id,
            'check_in' => $date,
            'check_out' => $date,
            'date' => $date,
            'status' => $status,
        ]);
    }

    $this->actingAs($user)->get(route('dashboard'))
        ->assertOk()
        ->assertViewHas('presence', 2);
});

test('overtime and leave create forms render for HR and employee', function () {
    [$hrUser] = makeLemburCutiUser('HR');
    [$user, $employee] = makeLemburCutiUser('Developer');

    $this->actingAs($hrUser)->get(route('overtime.create'))
        ->assertOk()->assertSee('Ajukan Lembur')->assertSee($employee->fullname);
    $this->actingAs($user)->get(route('overtime.create'))
        ->assertOk()->assertSee('Alasan Lembur');
    $this->actingAs($hrUser)->get(route('leave-requests.create'))
        ->assertOk()->assertSee('Cuti Tahunan')->assertSee('Cuti Tanpa Gaji');
    $this->actingAs($user)->get(route('leave-requests.index'))
        ->assertOk()->assertSee('Saldo Cuti Tahunan Saya')->assertSee('Lembur');

    // HR melihat saldo semua karyawan aktif di halaman cuti.
    $this->actingAs($hrUser)->get(route('leave-requests.index'))
        ->assertOk()
        ->assertSee('Saldo Cuti Tahunan Karyawan Aktif')
        ->assertSee($employee->fullname);
});
