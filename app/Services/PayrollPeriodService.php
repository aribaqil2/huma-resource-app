<?php

namespace App\Services;

use App\Models\CompanySetting;
use App\Models\Employee;
use App\Models\OvertimeRequest;
use App\Models\Payroll;
use App\Models\PayrollItem;
use App\Models\PayrollPeriod;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Menjalankan payroll satu periode: menghitung gaji semua karyawan aktif
 * dan menyimpannya sebagai snapshot, sehingga slip lama tidak berubah
 * ketika data karyawan diperbarui.
 *
 * Lembur approved yang tanggalnya jatuh di bulan periode ikut dibayar
 * dan ditandai payroll_period_id periode ini, sehingga generate ulang
 * tidak menggandakannya dan periode lain tidak mengambilnya lagi.
 * Cuti tanpa gaji (unpaid) approved dipotong proporsional hari kerja.
 * Lembur yang baru disetujui setelah periode disetujui tidak masuk,
 * karena periode terkunci tidak bisa di-generate ulang (dijaga
 * PayrollPeriodController::generate).
 *
 * Fase 4: pola klaim yang sama dipakai THR approved (bulan pembayaran),
 * bonus approved (bulan target), dan cicilan kasbon jatuh tempo.
 * Periode Desember tidak memakai TER: PPh 21 dihitung ulang setahun
 * (AnnualTaxCalculator) dari bruto Januari-Desember; kelebihan potong
 * dikembalikan sebagai komponen penghasilan. Approve/mark paid
 * menerapkan maker-checker terhadap pembuat & peng-generate terakhir.
 * Saat periode dibayar, THR/bonus menjadi paid dan saldo kasbon
 * berkurang.
 */
class PayrollPeriodService
{
    public function __construct(
        private PayrollCalculator $calculator,
        private OvertimeCalculator $overtimeCalculator,
        private WorkCalendarService $calendar,
        private LeaveService $leaveService,
        private ThrService $thrService,
        private BonusService $bonusService,
        private LoanService $loanService,
        private AnnualTaxCalculator $annualTaxCalculator,
        private MakerCheckerService $makerChecker,
        private ReimbursementService $reimbursementService,
        private NotificationService $notifications,
        private AuditLogger $audit,
    ) {}

    public function generate(PayrollPeriod $period, ?Employee $actor = null): int
    {
        $company = CompanySetting::current();
        // Karyawan aktif dan masa percobaan sama-sama digaji.
        $employees = Employee::with(['department', 'role'])
            ->working()
            ->get();

        DB::transaction(function () use ($period, $company, $employees, $actor) {
            foreach ($employees as $employee) {
                $existing = Payroll::where('payroll_period_id', $period->id)
                    ->where('employee_id', $employee->id)
                    ->first();

                $this->storePayroll(
                    $period,
                    $employee,
                    $company,
                    (float) ($existing->other_earnings ?? 0),
                    (float) ($existing->other_deductions ?? 0),
                );
            }

            $period->update([
                'status' => PayrollPeriod::STATUS_CALCULATED,
                'generated_by' => $actor?->id ?? $period->generated_by,
            ]);
        });

        return $employees->count();
    }

    /**
     * Hitung ulang satu payroll setelah HR mengubah penghasilan/potongan
     * lain. Lembur dan potongan cuti tanpa gaji dihitung ulang dari data
     * periode, jadi penyesuaian manual tidak menghilangkannya.
     */
    public function recalculate(Payroll $payroll, float $otherEarnings, float $otherDeductions): Payroll
    {
        return $this->storePayroll(
            $payroll->period,
            $payroll->employee()->with(['department', 'role'])->first(),
            CompanySetting::current(),
            $otherEarnings,
            $otherDeductions,
        );
    }

    /**
     * Setujui & kunci periode. Maker-checker: pembuat/peng-generate
     * terakhir tidak boleh menyetujui (kecuali bypass satu HR aktif,
     * yang dicatat audit).
     *
     * @throws ValidationException
     */
    public function approve(PayrollPeriod $period, Employee $actor): void
    {
        if ($period->status !== PayrollPeriod::STATUS_CALCULATED) {
            throw ValidationException::withMessages([
                'status' => 'Generate payroll terlebih dahulu sebelum menyetujui.',
            ]);
        }

        $this->assertMakerChecker($period, $actor, 'menyetujui');

        DB::transaction(function () use ($period, $actor) {
            $period->update([
                'status' => PayrollPeriod::STATUS_APPROVED,
                'approved_by' => $actor->id,
                'approved_at' => now(),
            ]);
            $period->payrolls()->update(['status' => PayrollPeriod::STATUS_APPROVED]);
        });
    }

    /**
     * Tandai periode dibayar; THR/bonus yang masuk periode ini menjadi
     * paid dan cicilan kasbon mengurangi saldo pinjaman.
     *
     * @throws ValidationException
     */
    public function markPaid(PayrollPeriod $period, Employee $actor): void
    {
        if ($period->status !== PayrollPeriod::STATUS_APPROVED) {
            throw ValidationException::withMessages([
                'status' => 'Periode harus disetujui sebelum ditandai dibayar.',
            ]);
        }

        $this->assertMakerChecker($period, $actor, 'menandai dibayar');

        DB::transaction(function () use ($period, $actor) {
            $period->update([
                'status' => PayrollPeriod::STATUS_PAID,
                'paid_by' => $actor->id,
                'paid_at' => now(),
            ]);
            $period->payrolls()->update(['status' => PayrollPeriod::STATUS_PAID]);
            $this->thrService->syncPaidForPeriod($period);
            $this->bonusService->syncPaidForPeriod($period);
            $this->loanService->syncPaidForPeriod($period);
            $this->reimbursementService->markPaidByPayroll($period->id);
            foreach ($period->payrolls()->pluck('employee_id') as $employeeId) {
                $this->notifications->notify($employeeId, 'payslip_available',
                    'Slip gaji tersedia',
                    'Slip gaji periode '.$period->label().' sudah tersedia.',
                    '/payrolls');
            }
        });
    }

    /** @throws ValidationException bila maker-checker dilanggar */
    private function assertMakerChecker(PayrollPeriod $period, Employee $actor, string $action): void
    {
        $check = $this->makerChecker->check(
            $actor, [$period->created_by, $period->generated_by]
        );

        if (! $check['allowed']) {
            throw ValidationException::withMessages(['status' => $check['reason']]);
        }

        if ($check['bypassed']) {
            $this->audit->log('maker_checker_bypassed', $period,
                "Maker-checker payroll {$period->label()} dilewati saat {$action} (satu HR)",
                null, ['actor_id' => $actor->id, 'action' => $action], $actor);
        }
    }

    private function storePayroll(
        PayrollPeriod $period,
        Employee $employee,
        CompanySetting $company,
        float $otherEarnings,
        float $otherDeductions,
    ): Payroll {
        return DB::transaction(function () use ($period, $employee, $company, $otherEarnings, $otherDeductions) {
            [$overtimePay, $overtimeHours] = $this->claimOvertime($period, $employee, $company);
            [$unpaidLeaveDays, $unpaidLeaveDeduction] = $this->unpaidLeave($period, $employee, $company);
            [$thrPay, $thrNames] = $this->thrService->claimForPayroll($period, $employee);
            [$bonusPay, $bonusComponents] = $this->bonusService->claimForPayroll($period, $employee);
            $loanDeduction = $this->loanService->claimForPayroll($period, $employee);
            // Reimbursement approved via payroll (non-pajak): klaim yang
            // belum terangkut periode lain ikut periode ini sekali saja.
            $reimbursementClaims = $this->reimbursementService->approvedForPayroll(
                $employee,
                Carbon::create($period->year, $period->month, 1),
                Carbon::create($period->year, $period->month, 1)->endOfMonth(),
                $period->id,
            );
            $reimbursementPay = (float) $reimbursementClaims->sum('amount');
            foreach ($reimbursementClaims as $claim) {
                $this->reimbursementService->markIncludedInPayroll($claim, $period->id);
            }

            $calculate = fn (?int $incomeTaxOverride = null, float $taxRefund = 0) => $this->calculator->calculate(
                basicSalary: (float) $employee->salary,
                fixedAllowances: $employee->fixedAllowances(),
                otherEarnings: $otherEarnings,
                otherDeductions: $otherDeductions,
                taxStatus: $employee->tax_status ?: 'TK/0',
                periodDate: Carbon::create($period->year, $period->month, 1),
                jkkEmployerRate: (float) $company->jkk_rate,
                overtimePay: $overtimePay,
                unpaidLeaveDeduction: $unpaidLeaveDeduction,
                thrPay: $thrPay,
                bonusPay: $bonusPay,
                loanDeduction: $loanDeduction,
                incomeTaxOverride: $incomeTaxOverride,
                taxRefund: $taxRefund,
                reimbursementPay: $reimbursementPay,
            );

            $annualTax = null;
            if ($period->isDecember()) {
                // Dua tahap: bruto kena pajak Desember dibutuhkan untuk
                // hitung ulang setahun, lalu PPh Desember (atau
                // pengembalian kelebihan potong) diterapkan ke slip.
                $provisional = $calculate(incomeTaxOverride: 0);
                $annualTax = $this->annualTaxCalculator->forEmployee(
                    $employee,
                    $period->year,
                    decemberTaxableGross: (float) $provisional['taxable_gross'],
                    decemberJhtJp: (float) ($provisional['bpjs']['jht_employee']
                        + $provisional['bpjs']['jp_employee']),
                    taxStatus: $employee->tax_status ?: 'TK/0',
                );
                $result = $calculate(
                    incomeTaxOverride: $annualTax['december_tax'],
                    taxRefund: (float) $annualTax['tax_refund'],
                );
            } else {
                $result = $calculate();
            }

            $payroll = Payroll::updateOrCreate(
                ['payroll_period_id' => $period->id, 'employee_id' => $employee->id],
                [
                    'employee_name' => $employee->fullname,
                    'employee_number' => $employee->employee_number,
                    'position' => $employee->position,
                    'department_name' => $employee->department?->name,
                    'tax_status' => $result['tax_status'],
                    'bank_name' => $employee->bank_name,
                    'bank_account_number' => $employee->bank_account_number,
                    'bank_account_name' => $employee->bank_account_name,
                    'salary' => $result['basic_salary'],
                    'basic_salary' => $result['basic_salary'],
                    'fixed_allowances' => $result['fixed_allowances'],
                    'gross_salary' => $result['gross_salary'],
                    'taxable_gross' => $result['taxable_gross'],
                    'bpjs_health_employee' => $result['bpjs']['health_employee'],
                    'bpjs_health_employer' => $result['bpjs']['health_employer'],
                    'jht_employee' => $result['bpjs']['jht_employee'],
                    'jht_employer' => $result['bpjs']['jht_employer'],
                    'jp_employee' => $result['bpjs']['jp_employee'],
                    'jp_employer' => $result['bpjs']['jp_employer'],
                    'jkk_employer' => $result['bpjs']['jkk_employer'],
                    'jkm_employer' => $result['bpjs']['jkm_employer'],
                    'income_tax' => $result['income_tax'],
                    'other_earnings' => $result['other_earnings'],
                    'other_deductions' => $result['other_deductions'],
                    'overtime_pay' => $result['overtime_pay'],
                    'overtime_hours' => $overtimeHours,
                    'unpaid_leave_days' => $unpaidLeaveDays,
                    'unpaid_leave_deduction' => $result['unpaid_leave_deduction'],
                    'thr_amount' => $result['thr_pay'],
                    'bonus_amount' => $result['bonus_pay'],
                    'reimbursement_amount' => $result['reimbursement_pay'],
                    'loan_deduction' => $result['loan_deduction'],
                    'tax_refund' => $result['tax_refund'],
                    'annual_taxable_gross' => $annualTax['annual_taxable_gross'] ?? null,
                    'annual_income_tax' => $annualTax['annual_tax'] ?? null,
                    'tax_already_withheld' => $annualTax['already_withheld'] ?? null,
                    'bonuses' => $result['other_earnings'],
                    'deductions' => $result['total_deductions'],
                    'total_deductions' => $result['total_deductions'],
                    'net_salary' => $result['net_salary'],
                    'employer_cost' => $result['employer_cost'],
                    'status' => PayrollPeriod::STATUS_CALCULATED,
                    'pay_date' => $period->pay_date,
                ]
            );

            $payroll->items()->delete();
            $payroll->items()->createMany(
                $this->snapshotItems($employee, $result, $thrNames, $bonusComponents)
            );

            return $payroll;
        });
    }

    /**
     * Ambil lembur approved karyawan pada bulan periode yang belum dibayar
     * periode lain, hitung ulang nominalnya dari dasar upah saat generate,
     * lalu tandai sebagai milik periode ini.
     *
     * @return array{0: int, 1: float} total upah lembur dan total jam
     */
    private function claimOvertime(PayrollPeriod $period, Employee $employee, CompanySetting $company): array
    {
        $requests = OvertimeRequest::query()
            ->where('employee_id', $employee->id)
            ->where('status', OvertimeRequest::STATUS_APPROVED)
            ->whereYear('date', $period->year)
            ->whereMonth('date', $period->month)
            ->where(fn ($query) => $query
                ->whereNull('payroll_period_id')
                ->orWhere('payroll_period_id', $period->id))
            ->orderBy('date')
            ->get();

        $totalPay = 0;
        $totalHours = 0.0;

        foreach ($requests as $request) {
            $amount = $this->overtimeCalculator->calculate(
                monthlyWageBase: $employee->bpjsBase(),
                hours: (float) $request->hours,
                isHolidayOrRestDay: ! $this->calendar->isWorkday($request->date, $company),
                workDaysPerWeek: (int) $company->work_days_per_week,
            );

            $request->update([
                'amount' => $amount,
                'payroll_period_id' => $period->id,
            ]);

            $totalPay += $amount;
            $totalHours += (float) $request->hours;
        }

        return [$totalPay, round($totalHours, 2)];
    }

    /**
     * Potongan cuti tanpa gaji bulan periode:
     * dasar upah / hari kerja sebulan x hari unpaid approved.
     *
     * @return array{0: int, 1: int} jumlah hari dan nominal potongan
     */
    private function unpaidLeave(PayrollPeriod $period, Employee $employee, CompanySetting $company): array
    {
        $days = $this->leaveService->unpaidDaysInMonth($employee, $period->year, $period->month);
        $workdays = $this->calendar->workdaysInMonth($period->year, $period->month, $company);

        $deduction = $days > 0 && $workdays > 0
            ? (int) round($employee->bpjsBase() / $workdays * $days)
            : 0;

        return [$days, $deduction];
    }

    /**
     * @param  list<string>  $thrNames
     * @param  list<array{name: string, amount: int}>  $bonusComponents
     * @return array<int, array<string, mixed>>
     */
    private function snapshotItems(
        Employee $employee,
        array $result,
        array $thrNames = [],
        array $bonusComponents = [],
    ): array {
        $items = [];
        $sort = 0;
        $add = function (string $type, string $name, float $amount) use (&$items, &$sort) {
            if ($amount != 0.0) {
                $items[] = ['type' => $type, 'name' => $name, 'amount' => $amount, 'sort_order' => $sort++];
            }
        };

        $add(PayrollItem::TYPE_EARNING, 'Gaji Pokok', $result['basic_salary']);
        foreach ($employee->fixedAllowances() as $name => $amount) {
            $add(PayrollItem::TYPE_EARNING, $name, $amount);
        }
        $add(PayrollItem::TYPE_EARNING, 'Upah Lembur', $result['overtime_pay']);
        if ($thrNames !== []) {
            // Satu komponen per pembayaran THR; totalnya thr_pay.
            $add(PayrollItem::TYPE_EARNING, implode(' + ', $thrNames), $result['thr_pay']);
        }
        foreach ($bonusComponents as $component) {
            $add(PayrollItem::TYPE_EARNING, $component['name'], $component['amount']);
        }
        $add(PayrollItem::TYPE_EARNING, 'Penghasilan Lain', $result['other_earnings']);
        $add(PayrollItem::TYPE_EARNING, 'Pengembalian Kelebihan PPh 21', $result['tax_refund']);
        $add(PayrollItem::TYPE_EARNING, 'Penggantian Biaya (Reimbursement)', $result['reimbursement_pay'] ?? 0);

        $add(PayrollItem::TYPE_DEDUCTION, 'BPJS Kesehatan (1%)', $result['bpjs']['health_employee']);
        $add(PayrollItem::TYPE_DEDUCTION, 'JHT (2%)', $result['bpjs']['jht_employee']);
        $add(PayrollItem::TYPE_DEDUCTION, 'Jaminan Pensiun (1%)', $result['bpjs']['jp_employee']);
        $add(PayrollItem::TYPE_DEDUCTION, 'PPh 21', $result['income_tax']);
        $add(PayrollItem::TYPE_DEDUCTION, 'Potongan Cuti Tanpa Bayar', $result['unpaid_leave_deduction']);
        $add(PayrollItem::TYPE_DEDUCTION, 'Cicilan Kasbon', $result['loan_deduction']);
        $add(PayrollItem::TYPE_DEDUCTION, 'Potongan Lain', $result['other_deductions']);

        $add(PayrollItem::TYPE_EMPLOYER_CONTRIBUTION, 'BPJS Kesehatan (4%)', $result['bpjs']['health_employer']);
        $add(PayrollItem::TYPE_EMPLOYER_CONTRIBUTION, 'JHT (3,7%)', $result['bpjs']['jht_employer']);
        $add(PayrollItem::TYPE_EMPLOYER_CONTRIBUTION, 'Jaminan Pensiun (2%)', $result['bpjs']['jp_employer']);
        $add(PayrollItem::TYPE_EMPLOYER_CONTRIBUTION, 'JKK', $result['bpjs']['jkk_employer']);
        $add(PayrollItem::TYPE_EMPLOYER_CONTRIBUTION, 'JKM (0,3%)', $result['bpjs']['jkm_employer']);

        return $items;
    }
}
