<?php

use App\Mail\PayslipMail;
use App\Models\AuditLog;
use App\Models\Bonus;
use App\Models\CompanySetting;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeLoan;
use App\Models\LoanInstallment;
use App\Models\Payroll;
use App\Models\PayrollPeriod;
use App\Models\PayslipDelivery;
use App\Models\Role;
use App\Models\ThrPayment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

function fase4User(string $roleTitle, array $employeeAttributes = []): array
{
    $employee = Employee::factory()->create(array_merge([
        'department_id' => Department::factory()->create()->id,
        'role_id' => Role::factory()->create(['title' => $roleTitle])->id,
        'hire_date' => '2024-01-01',
        'salary' => 10_000_000,
    ], $employeeAttributes));

    $user = User::factory()->create(['email' => $employee->email]);
    $user->forceFill(['employee_id' => $employee->id])->save();

    return [$user, $employee];
}

function fase4Period(int $year, int $month): PayrollPeriod
{
    return PayrollPeriod::factory()->create([
        'year' => $year,
        'month' => $month,
        'pay_date' => sprintf('%04d-%02d-25', $year, $month),
    ]);
}

test('THR full prorata and under one month enters payroll taxable but not BPJS base', function () {
    [$hr] = fase4User('HR');
    [$checker] = fase4User('HR');
    [, $full] = fase4User('Developer', [
        'hire_date' => '2024-01-01', 'position_allowance' => 2_000_000,
    ]);
    [, $prorata] = fase4User('Developer', [
        'hire_date' => '2026-01-15', 'position_allowance' => 2_000_000,
    ]);
    [, $newcomer] = fase4User('Developer', [
        'hire_date' => '2026-06-01', 'position_allowance' => 2_000_000,
    ]);

    $this->actingAs($hr)->post(route('thr-payments.store'), [
        'holiday_name' => 'Idul Fitri 1447 H',
        'holiday_date' => '2026-06-15',
        'pay_date' => '2026-06-08',
    ])->assertRedirect();
    $thr = ThrPayment::first();

    $this->actingAs($hr)->post(route('thr-payments.generate', $thr));

    $items = $thr->items()->get()->keyBy('employee_id');
    expect((int) $items[$full->id]->amount)->toBe(12_000_000)
        ->and($items[$prorata->id]->months_of_service)->toBe(5)
        ->and((int) $items[$prorata->id]->amount)->toBe(5_000_000)
        ->and((int) $items[$newcomer->id]->amount)->toBe(0);

    // Maker-checker: pembuat tidak boleh menyetujui THR sendiri.
    $this->actingAs($hr)->post(route('thr-payments.approve', $thr))
        ->assertSessionHas('error');
    expect($thr->fresh()->status)->toBe(ThrPayment::STATUS_DRAFT);

    $this->actingAs($checker)->post(route('thr-payments.approve', $thr));
    expect($thr->fresh()->status)->toBe(ThrPayment::STATUS_APPROVED);

    $period = fase4Period(2026, 6);
    $this->actingAs($hr)->post(route('payroll-periods.generate', $period));

    $payroll = Payroll::where('payroll_period_id', $period->id)
        ->where('employee_id', $prorata->id)->first();
    // THR Rp5.000.000 kena pajak bulan dibayar; dasar BPJS tetap
    // Rp12.000.000 sehingga JHT karyawan 2% = Rp240.000.
    expect((int) $payroll->thr_amount)->toBe(5_000_000)
        ->and((int) $payroll->jht_employee)->toBe(240_000)
        ->and((int) $payroll->taxable_gross)->toBe(17_544_800)
        ->and((int) $payroll->income_tax)->toBe(1_403_584)
        ->and($payroll->items->where('name', 'THR Idul Fitri 1447 H')->first())->not->toBeNull();

    // Generate ulang tidak menggandakan THR.
    $this->actingAs($hr)->post(route('payroll-periods.generate', $period));
    expect((int) $payroll->fresh()->thr_amount)->toBe(5_000_000);

    $this->actingAs($checker)->post(route('payroll-periods.approve', $period));
    $this->actingAs($checker)->post(route('payroll-periods.mark-paid', $period));
    expect($thr->fresh()->status)->toBe(ThrPayment::STATUS_PAID);
});

test('approved bonus enters target payroll once and employee sees own bonus', function () {
    [$hr] = fase4User('HR');
    [$checker] = fase4User('HR');
    [$employeeUser, $employee] = fase4User('Developer');
    [$otherUser] = fase4User('Developer');

    $this->actingAs($hr)->post(route('bonuses.store'), [
        'employee_id' => $employee->id,
        'title' => 'Kinerja Q4',
        'type' => 'kinerja',
        'amount' => 2_000_000,
        'target_year' => 2026,
        'target_month' => 11,
    ])->assertRedirect(route('bonuses.index'));
    $bonus = Bonus::first();

    // Pembuat tidak boleh menyetujui bonusnya sendiri.
    $this->actingAs($hr)->post(route('bonuses.approve', $bonus))
        ->assertSessionHas('error');
    expect($bonus->fresh()->status)->toBe(Bonus::STATUS_PENDING);

    $this->actingAs($checker)->post(route('bonuses.approve', $bonus));
    expect($bonus->fresh()->status)->toBe(Bonus::STATUS_APPROVED);

    $period = fase4Period(2026, 11);
    $this->actingAs($hr)->post(route('payroll-periods.generate', $period));
    $payroll = Payroll::where('payroll_period_id', $period->id)
        ->where('employee_id', $employee->id)->first();

    expect((int) $payroll->bonus_amount)->toBe(2_000_000)
        ->and((int) $payroll->gross_salary)->toBe(12_000_000)
        ->and($payroll->items->where('name', 'Bonus Kinerja Q4')->first()?->amount)
        ->toEqual(2_000_000);

    $this->actingAs($hr)->post(route('payroll-periods.generate', $period));
    expect((int) $payroll->fresh()->bonus_amount)->toBe(2_000_000);

    $this->actingAs($employeeUser)->get(route('bonuses.index'))
        ->assertOk()->assertSee('Kinerja Q4');
    $this->actingAs($otherUser)->get(route('bonuses.index'))
        ->assertOk()->assertDontSee('Kinerja Q4');

    $this->actingAs($checker)->post(route('payroll-periods.approve', $period));
    $this->actingAs($checker)->post(route('payroll-periods.mark-paid', $period));
    expect($bonus->fresh()->status)->toBe(Bonus::STATUS_PAID);
});

test('loan approval flow installment enters payroll and balance drops when paid', function () {
    $this->travelTo('2026-10-15 09:00:00');

    [$hr] = fase4User('HR');
    [$checker] = fase4User('HR');
    [$managerUser, $manager] = fase4User('Manager');
    [$employeeUser, $employee] = fase4User('Developer', [
        'supervisor_id' => $manager->id,
    ]);

    // Batas cicilan 50% dasar upah: Rp36jt/6 = Rp6jt > Rp5jt ditolak.
    $this->actingAs($employeeUser)->post(route('loans.store'), [
        'amount' => 36_000_000, 'tenor_months' => 6, 'reason' => 'Terlalu besar',
    ])->assertSessionHasErrors('amount');

    $this->actingAs($employeeUser)->post(route('loans.store'), [
        'amount' => 6_000_000, 'tenor_months' => 6, 'reason' => 'Kebutuhan keluarga',
    ])->assertRedirect();
    $loan = EmployeeLoan::first();
    expect($loan->status)->toBe(EmployeeLoan::STATUS_PENDING_SUPERVISOR)
        ->and((int) $loan->installment_amount)->toBe(1_000_000);

    // Pengaju tidak boleh menyetujui kasbonnya sendiri.
    $this->actingAs($employeeUser)->post(route('loans.approve', $loan))
        ->assertSessionHas('error');

    $this->actingAs($managerUser)->post(route('loans.approve', $loan));
    expect($loan->fresh()->status)->toBe(EmployeeLoan::STATUS_PENDING_HR);

    $this->actingAs($hr)->post(route('loans.approve', $loan));
    $loan->refresh();
    expect($loan->status)->toBe(EmployeeLoan::STATUS_APPROVED)
        ->and($loan->installments()->count())->toBe(6)
        ->and($loan->installments()->first()->due_year)->toBe(2026)
        ->and($loan->installments()->first()->due_month)->toBe(11)
        ->and((int) $loan->outstandingBalance())->toBe(6_000_000);

    $period = fase4Period(2026, 11);
    $this->actingAs($hr)->post(route('payroll-periods.generate', $period));
    $payroll = Payroll::where('payroll_period_id', $period->id)
        ->where('employee_id', $employee->id)->first();

    expect((int) $payroll->loan_deduction)->toBe(1_000_000)
        ->and($payroll->items->where('name', 'Cicilan Kasbon')->first())->not->toBeNull()
        // Saldo belum berkurang sebelum periode dibayar.
        ->and((int) $loan->fresh()->load('installments')->outstandingBalance())->toBe(6_000_000);

    // Generate ulang tidak menggandakan cicilan.
    $this->actingAs($hr)->post(route('payroll-periods.generate', $period));
    expect((int) $payroll->fresh()->loan_deduction)->toBe(1_000_000)
        ->and(LoanInstallment::where('payroll_period_id', $period->id)->count())->toBe(1);

    $this->actingAs($checker)->post(route('payroll-periods.approve', $period));
    $this->actingAs($checker)->post(route('payroll-periods.mark-paid', $period));

    $loan->refresh()->load('installments');
    expect((int) $loan->outstandingBalance())->toBe(5_000_000)
        ->and($loan->installments->first()->status)->toBe(LoanInstallment::STATUS_PAID);

    // Karyawan melihat sisa pinjamannya.
    $this->actingAs($employeeUser)->get(route('loans.show', $loan))
        ->assertOk()->assertSee('5.000.000');

    // Pelunasan dipercepat oleh HR.
    $this->actingAs($hr)->post(route('loans.payoff', $loan));
    $loan->refresh()->load('installments');
    expect($loan->status)->toBe(EmployeeLoan::STATUS_PAID_OFF)
        ->and((int) $loan->outstandingBalance())->toBe(0);
});

test('HR direct loan and cancel before disbursement', function () {
    [$hr] = fase4User('HR');
    [, $employee] = fase4User('Developer');

    $this->actingAs($hr)->post(route('loans.store'), [
        'employee_id' => $employee->id,
        'amount' => 3_000_000, 'tenor_months' => 3, 'reason' => 'Kasbon HR',
    ])->assertRedirect();

    $loan = EmployeeLoan::first();
    expect($loan->status)->toBe(EmployeeLoan::STATUS_APPROVED)
        ->and($loan->installments()->count())->toBe(3);

    $this->actingAs($hr)->post(route('loans.cancel', $loan));
    expect($loan->fresh()->status)->toBe(EmployeeLoan::STATUS_CANCELLED);
});

test('December payroll recalculates annual tax instead of TER', function () {
    [$hr] = fase4User('HR');
    [, $employee] = fase4User('Developer');

    foreach (range(1, 12) as $month) {
        $period = fase4Period(2026, $month);
        $this->actingAs($hr)->post(route('payroll-periods.generate', $period));
    }

    $december = Payroll::where('employee_id', $employee->id)
        ->whereHas('period', fn ($query) => $query->where('month', 12))
        ->first();

    expect((int) $december->annual_taxable_gross)->toBe(125_448_000)
        ->and((int) $december->annual_income_tax)->toBe(3_277_200)
        ->and((int) $december->tax_already_withheld)->toBe(2_874_850)
        ->and((int) $december->income_tax)->toBe(402_350)
        ->and((int) $december->tax_refund)->toBe(0)
        ->and((int) $december->net_salary)->toBe(9_197_650);
});

test('December overpayment is refunded and tax certificate is HR or owner only', function () {
    [$hr] = fase4User('HR');
    [$employeeUser, $employee] = fase4User('Developer', [
        'tax_id' => '12.345.678.9-012.345',
    ]);
    [$otherUser] = fase4User('Developer');

    // Data manual sebelum aplikasi: bruto Jan-Nov Rp114.994.000,
    // PPh sudah dipotong Rp4.000.000 (lebih besar dari PPh setahun).
    $this->actingAs($hr)->post(route('tax-certificates.prior-data'), [
        'employee_id' => $employee->id,
        'year' => 2026,
        'gross_amount' => 114_994_000,
        'income_tax_amount' => 4_000_000,
        'jht_jp_amount' => 3_300_000,
        'months_count' => 11,
    ])->assertRedirect();

    $period = fase4Period(2026, 12);
    $this->actingAs($hr)->post(route('payroll-periods.generate', $period));

    $payroll = Payroll::where('payroll_period_id', $period->id)
        ->where('employee_id', $employee->id)->first();

    expect((int) $payroll->annual_income_tax)->toBe(3_277_200)
        ->and((int) $payroll->income_tax)->toBe(0)
        ->and((int) $payroll->tax_refund)->toBe(722_800)
        ->and((int) $payroll->net_salary)->toBe(10_322_800)
        ->and($payroll->items->where('name', 'Pengembalian Kelebihan PPh 21')->first())
        ->not->toBeNull();

    $this->actingAs($hr)->get(route('tax-certificates.show', [$employee, 2026]))
        ->assertOk()
        ->assertSee('Bukti Pemotongan PPh Pasal 21')
        ->assertSee('3.277.200')
        ->assertSee('12.345.678.9-012.345')
        ->assertSee('bukan pengganti');
    $this->actingAs($employeeUser)->get(route('tax-certificates.show', [$employee, 2026]))
        ->assertOk();
    $this->actingAs($otherUser)->get(route('tax-certificates.show', [$employee, 2026]))
        ->assertForbidden();
});

test('bank export is HR only audited and reports render', function () {
    [$hr] = fase4User('HR');
    [$checker] = fase4User('HR');
    [$employeeUser, $employee] = fase4User('Developer', [
        'bank_name' => 'BCA',
        'bank_account_number' => '1234567890',
        'bank_account_name' => 'Karyawan Uji',
    ]);

    $period = fase4Period(2026, 11);
    $this->actingAs($hr)->post(route('payroll-periods.generate', $period));

    // Periode belum approved tidak dapat diekspor.
    $this->actingAs($hr)->get(route('payroll-reports.bank-export', $period))
        ->assertForbidden();

    $this->actingAs($checker)->post(route('payroll-periods.approve', $period));

    $response = $this->actingAs($hr)->get(route('payroll-reports.bank-export', $period));
    $response->assertOk();
    expect($response->getContent())
        ->toContain('nama_penerima,bank,nomor_rekening,nominal,keterangan')
        ->toContain('"Karyawan Uji",BCA,1234567890,9338650');
    expect(AuditLog::where('action', 'report_downloaded')
        ->where('auditable_id', $period->id)->exists())->toBeTrue();

    $this->actingAs($employeeUser)->get(route('payroll-reports.bank-export', $period))
        ->assertForbidden();
    $this->actingAs($employeeUser)->get(route('payroll-reports.index'))
        ->assertForbidden();

    $this->actingAs($hr)->get(route('payroll-reports.show', $period))
        ->assertOk()->assertSee('Total Biaya Perusahaan')
        ->assertDontSee('1234567890');
    $this->actingAs($hr)->get(route('payroll-reports.bpjs', ['period_id' => $period->id]))
        ->assertOk()->assertSee('Rekap BPJS');
    $this->actingAs($hr)->get(route('payroll-reports.pph21', ['year' => 2026]))
        ->assertOk()->assertSee('Rekap PPh 21');
});

test('maker checker rejects creator approving payroll and single HR bypass works', function () {
    [$hr] = fase4User('HR');
    [$checker] = fase4User('HR');

    $this->actingAs($hr)->post(route('payroll-periods.store'), [
        'year' => 2026, 'month' => 11, 'pay_date' => '2026-11-25',
    ])->assertRedirect();
    $period = PayrollPeriod::first();
    expect($period->created_by)->not->toBeNull();

    $this->actingAs($hr)->post(route('payroll-periods.generate', $period));
    expect($period->fresh()->generated_by)->toBe($period->created_by);

    $this->actingAs($hr)->post(route('payroll-periods.approve', $period))
        ->assertSessionHas('error');
    expect($period->fresh()->status)->toBe(PayrollPeriod::STATUS_CALCULATED);

    $this->actingAs($checker)->post(route('payroll-periods.approve', $period));
    expect($period->fresh()->status)->toBe(PayrollPeriod::STATUS_APPROVED);

    // Pembuat juga tidak boleh menandai dibayar.
    $this->actingAs($hr)->post(route('payroll-periods.mark-paid', $period))
        ->assertSessionHas('error');
    $this->actingAs($checker)->post(route('payroll-periods.mark-paid', $period));
    expect($period->fresh()->status)->toBe(PayrollPeriod::STATUS_PAID);
});

test('single HR cannot approve by default but explicit bypass setting allows it', function () {
    [$hr] = fase4User('HR');

    $period = fase4Period(2026, 11);
    $this->actingAs($hr)->post(route('payroll-periods.generate', $period));

    // Default bypass mati: satu-satunya HR tetap tidak bisa approve.
    $this->actingAs($hr)->post(route('payroll-periods.approve', $period))
        ->assertSessionHas('error');
    expect($period->fresh()->status)->toBe(PayrollPeriod::STATUS_CALCULATED);

    CompanySetting::current()->update([
        'allow_single_hr_maker_checker_bypass' => true,
    ]);

    $this->actingAs($hr)->post(route('payroll-periods.approve', $period))
        ->assertSessionHas('success');
    expect($period->fresh()->status)->toBe(PayrollPeriod::STATUS_APPROVED)
        ->and(AuditLog::where('action', 'maker_checker_bypassed')
            ->where('auditable_id', $period->id)->exists())->toBeTrue();
});

test('payslip email is recorded with mail fake and whatsapp inactive without token', function () {
    Mail::fake();
    config(['payroll.whatsapp.fonnte_token' => null]);

    [$hr] = fase4User('HR');
    [, $employee] = fase4User('Developer', ['whatsapp_number' => '081234567890']);

    $period = fase4Period(2026, 11);
    $this->actingAs($hr)->post(route('payroll-periods.generate', $period));
    $payroll = Payroll::where('payroll_period_id', $period->id)
        ->where('employee_id', $employee->id)->first();

    $this->actingAs($hr)->post(route('payrolls.send-email', $payroll))
        ->assertSessionHas('success');

    Mail::assertSent(PayslipMail::class,
        fn (PayslipMail $mail) => $mail->hasTo($employee->email));
    expect(PayslipDelivery::where('payroll_id', $payroll->id)
        ->where('channel', 'email')->where('status', 'sent')->exists())->toBeTrue();

    // Tanpa FONNTE_TOKEN tombol nonaktif dan pengiriman tercatat gagal.
    $this->actingAs($hr)->get(route('payroll-periods.show', $period))
        ->assertOk()->assertSee('FONNTE_TOKEN');
    $this->actingAs($hr)->post(route('payrolls.send-whatsapp', $payroll))
        ->assertSessionHas('error');
    $delivery = PayslipDelivery::where('payroll_id', $payroll->id)
        ->where('channel', 'whatsapp')->first();
    expect($delivery->status)->toBe('failed')
        ->and($delivery->error_message)->toContain('FONNTE_TOKEN');

    // Dengan token + HTTP mock, WhatsApp terkirim tanpa nominal gaji.
    config(['payroll.whatsapp.fonnte_token' => 'token-uji']);
    Http::fake(['*' => Http::response(['status' => true], 200)]);
    $this->actingAs($hr)->post(route('payrolls.send-whatsapp', $payroll))
        ->assertSessionHas('success');
    expect(PayslipDelivery::where('payroll_id', $payroll->id)
        ->where('channel', 'whatsapp')->where('status', 'sent')->exists())->toBeTrue();
    Http::assertSent(fn ($request) => ! str_contains(
        $request['message'], number_format($payroll->net_salary, 0, ',', '.')
    ));
});

test('fase 4 pages render for HR and employee', function () {
    [$hr] = fase4User('HR');
    [$employeeUser, $employee] = fase4User('Developer');

    foreach ([
        route('thr-payments.index'),
        route('thr-payments.create'),
        route('bonuses.index'),
        route('bonuses.create'),
        route('loans.index'),
        route('loans.create'),
        route('payroll-reports.index'),
        route('payroll-reports.bpjs'),
        route('payroll-reports.pph21'),
        route('tax-certificates.index'),
    ] as $url) {
        $this->actingAs($hr)->get($url)->assertOk();
    }

    foreach ([
        route('bonuses.index'),
        route('loans.index'),
        route('loans.create'),
        route('tax-certificates.index'),
    ] as $url) {
        $this->actingAs($employeeUser)->get($url)->assertOk();
    }

    $this->actingAs($employeeUser)->get(route('thr-payments.index'))->assertForbidden();
    $this->actingAs($employeeUser)->get(route('payroll-reports.index'))->assertForbidden();
});
