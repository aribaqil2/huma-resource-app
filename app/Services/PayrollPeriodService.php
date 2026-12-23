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
 */
class PayrollPeriodService
{
    public function __construct(
        private PayrollCalculator $calculator,
        private OvertimeCalculator $overtimeCalculator,
        private WorkCalendarService $calendar,
        private LeaveService $leaveService,
    ) {}

    public function generate(PayrollPeriod $period): int
    {
        $company = CompanySetting::current();
        // Karyawan aktif dan masa percobaan sama-sama digaji.
        $employees = Employee::with(['department', 'role'])
            ->working()
            ->get();

        DB::transaction(function () use ($period, $company, $employees) {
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

            $period->update(['status' => PayrollPeriod::STATUS_CALCULATED]);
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

            $result = $this->calculator->calculate(
                basicSalary: (float) $employee->salary,
                fixedAllowances: $employee->fixedAllowances(),
                otherEarnings: $otherEarnings,
                otherDeductions: $otherDeductions,
                taxStatus: $employee->tax_status ?: 'TK/0',
                periodDate: Carbon::create($period->year, $period->month, 1),
                jkkEmployerRate: (float) $company->jkk_rate,
                overtimePay: $overtimePay,
                unpaidLeaveDeduction: $unpaidLeaveDeduction,
            );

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
            $payroll->items()->createMany($this->snapshotItems($employee, $result));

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

    /** @return array<int, array<string, mixed>> */
    private function snapshotItems(Employee $employee, array $result): array
    {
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
        $add(PayrollItem::TYPE_EARNING, 'Penghasilan Lain', $result['other_earnings']);

        $add(PayrollItem::TYPE_DEDUCTION, 'BPJS Kesehatan (1%)', $result['bpjs']['health_employee']);
        $add(PayrollItem::TYPE_DEDUCTION, 'JHT (2%)', $result['bpjs']['jht_employee']);
        $add(PayrollItem::TYPE_DEDUCTION, 'Jaminan Pensiun (1%)', $result['bpjs']['jp_employee']);
        $add(PayrollItem::TYPE_DEDUCTION, 'PPh 21', $result['income_tax']);
        $add(PayrollItem::TYPE_DEDUCTION, 'Potongan Cuti Tanpa Bayar', $result['unpaid_leave_deduction']);
        $add(PayrollItem::TYPE_DEDUCTION, 'Potongan Lain', $result['other_deductions']);

        $add(PayrollItem::TYPE_EMPLOYER_CONTRIBUTION, 'BPJS Kesehatan (4%)', $result['bpjs']['health_employer']);
        $add(PayrollItem::TYPE_EMPLOYER_CONTRIBUTION, 'JHT (3,7%)', $result['bpjs']['jht_employer']);
        $add(PayrollItem::TYPE_EMPLOYER_CONTRIBUTION, 'Jaminan Pensiun (2%)', $result['bpjs']['jp_employer']);
        $add(PayrollItem::TYPE_EMPLOYER_CONTRIBUTION, 'JKK', $result['bpjs']['jkk_employer']);
        $add(PayrollItem::TYPE_EMPLOYER_CONTRIBUTION, 'JKM (0,3%)', $result['bpjs']['jkm_employer']);

        return $items;
    }
}
