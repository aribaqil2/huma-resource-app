<?php

namespace App\Services;

use Carbon\CarbonInterface;
use InvalidArgumentException;

/**
 * Mesin hitung gaji korporat Indonesia.
 *
 * Dasar iuran BPJS adalah gaji pokok + tunjangan tetap. Bruto kena pajak
 * adalah penghasilan tunai ditambah premi BPJS Kesehatan, JKK, dan JKM
 * yang dibayar perusahaan, karena premi tersebut merupakan penghasilan
 * karyawan. Iuran JHT/JP perusahaan tidak masuk bruto kena pajak.
 * Upah lembur menambah bruto (dan bruto kena pajak); potongan cuti tanpa
 * gaji mengurangi bruto kena pajak dan gaji bersih. Semua hasil
 * dibulatkan ke rupiah penuh terdekat.
 *
 * Fase 4: THR dan bonus adalah penghasilan kena pajak pada bulan
 * dibayar tetapi tidak masuk dasar BPJS. Cicilan kasbon adalah potongan
 * non-pajak. Pada periode Desember PPh 21 tidak memakai TER: nominal
 * hasil hitung ulang setahun diteruskan lewat $incomeTaxOverride, dan
 * kelebihan potong dikembalikan lewat $taxRefund sebagai penghasilan
 * tunai yang tidak menambah bruto kena pajak (pengembalian pajak,
 * bukan penghasilan baru).
 */
class PayrollCalculator
{
    public function __construct(private array $config) {}

    /**
     * @param  array<string, float|int>  $fixedAllowances  nama komponen => nominal
     * @return array<string, mixed>
     */
    public function calculate(
        float $basicSalary,
        array $fixedAllowances,
        float $otherEarnings,
        float $otherDeductions,
        string $taxStatus,
        CarbonInterface $periodDate,
        ?float $jkkEmployerRate = null,
        float $overtimePay = 0,
        float $unpaidLeaveDeduction = 0,
        float $thrPay = 0,
        float $bonusPay = 0,
        float $loanDeduction = 0,
        ?int $incomeTaxOverride = null,
        float $taxRefund = 0,
        float $reimbursementPay = 0,
    ): array {
        $config = $this->config['bpjs'];
        $fixedAllowanceTotal = $this->money(array_sum($fixedAllowances));
        $bpjsBase = $this->money($basicSalary + $fixedAllowanceTotal);

        $healthBase = min($bpjsBase, $config['health']['wage_cap']);
        $jpBase = min($bpjsBase, $this->jpWageCap($periodDate));
        $jkkRate = $jkkEmployerRate ?? $config['jkk']['default_employer_rate'];

        $bpjs = [
            'health_employee' => $this->money($healthBase * $config['health']['employee_rate']),
            'health_employer' => $this->money($healthBase * $config['health']['employer_rate']),
            'jht_employee' => $this->money($bpjsBase * $config['jht']['employee_rate']),
            'jht_employer' => $this->money($bpjsBase * $config['jht']['employer_rate']),
            'jp_employee' => $this->money($jpBase * $config['jp']['employee_rate']),
            'jp_employer' => $this->money($jpBase * $config['jp']['employer_rate']),
            'jkk_employer' => $this->money($bpjsBase * $jkkRate),
            'jkm_employer' => $this->money($bpjsBase * $config['jkm']['employer_rate']),
        ];

        $overtimePay = $this->money($overtimePay);
        $unpaidLeaveDeduction = $this->money($unpaidLeaveDeduction);
        $thrPay = $this->money($thrPay);
        $bonusPay = $this->money($bonusPay);
        $loanDeduction = $this->money($loanDeduction);
        $taxRefund = $this->money($taxRefund);
        // Penggantian biaya perusahaan (bukti lengkap) bukan penghasilan:
        // menambah uang diterima, di luar bruto kena pajak & dasar BPJS.
        $reimbursementPay = $this->money($reimbursementPay);
        $grossSalary = $this->money(
            $bpjsBase + $otherEarnings + $overtimePay + $thrPay + $bonusPay + $taxRefund + $reimbursementPay
        );
        $taxableGross = $this->money(max(0,
            $grossSalary - $taxRefund - $reimbursementPay - $unpaidLeaveDeduction
            + $bpjs['health_employer'] + $bpjs['jkk_employer'] + $bpjs['jkm_employer']
        ));
        $terCategory = $this->terCategory($taxStatus);
        $terRate = $this->terRate($taxableGross, $terCategory);
        $incomeTax = $incomeTaxOverride !== null
            ? max(0, $incomeTaxOverride)
            : $this->money($taxableGross * $terRate);

        $employeeBpjsTotal = $bpjs['health_employee'] + $bpjs['jht_employee'] + $bpjs['jp_employee'];
        $employerBpjsTotal = $bpjs['health_employer'] + $bpjs['jht_employer'] + $bpjs['jp_employer']
            + $bpjs['jkk_employer'] + $bpjs['jkm_employer'];
        $totalDeductions = $this->money(
            $employeeBpjsTotal + $incomeTax + $otherDeductions
            + $unpaidLeaveDeduction + $loanDeduction
        );

        return [
            'basic_salary' => $this->money($basicSalary),
            'fixed_allowances' => $fixedAllowanceTotal,
            'bpjs_base' => $bpjsBase,
            'other_earnings' => $this->money($otherEarnings),
            'other_deductions' => $this->money($otherDeductions),
            'overtime_pay' => $overtimePay,
            'unpaid_leave_deduction' => $unpaidLeaveDeduction,
            'thr_pay' => $thrPay,
            'bonus_pay' => $bonusPay,
            'loan_deduction' => $loanDeduction,
            'tax_refund' => $taxRefund,
            'reimbursement_pay' => $reimbursementPay,
            'gross_salary' => $grossSalary,
            'taxable_gross' => $taxableGross,
            'tax_status' => $taxStatus,
            'ter_category' => $terCategory,
            'ter_rate' => $terRate,
            'income_tax' => $incomeTax,
            'bpjs' => $bpjs,
            'employee_bpjs_total' => $employeeBpjsTotal,
            'employer_bpjs_total' => $employerBpjsTotal,
            'total_deductions' => $totalDeductions,
            'net_salary' => $this->money($grossSalary - $totalDeductions),
            'employer_cost' => $this->money($grossSalary - $taxRefund - $unpaidLeaveDeduction + $employerBpjsTotal),
        ];
    }

    public function terCategory(string $taxStatus): string
    {
        $category = $this->config['tax_status_categories'][$taxStatus] ?? null;

        if ($category === null) {
            throw new InvalidArgumentException("Status PTKP tidak dikenal: {$taxStatus}");
        }

        return $category;
    }

    public function terRate(float $taxableGross, string $category): float
    {
        foreach ($this->config['ter'][$category] ?? [] as [$upperBound, $rate]) {
            if ($taxableGross <= $upperBound) {
                return $rate;
            }
        }

        throw new InvalidArgumentException("Kategori TER tidak dikenal: {$category}");
    }

    public function jpWageCap(CarbonInterface $periodDate): int
    {
        $cap = null;

        foreach ($this->config['bpjs']['jp']['wage_caps'] as $entry) {
            if ($periodDate->format('Y-m-d') >= $entry['effective_from']) {
                $cap = $entry['wage_cap'];
            }
        }

        return $cap ?? $this->config['bpjs']['jp']['wage_caps'][0]['wage_cap'];
    }

    private function money(float $amount): int
    {
        return (int) round($amount);
    }
}
