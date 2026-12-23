<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\EmployeePriorTaxData;
use App\Models\Payroll;
use InvalidArgumentException;

/**
 * Hitung ulang PPh 21 setahun (PMK 168/2023) untuk masa pajak terakhir
 * (Desember) dan bukti potong tahunan gaya 1721-A1/BPA1.
 *
 * Bruto setahun diambil dari taxable_gross payroll Januari-Desember di
 * aplikasi (sudah termasuk THR, bonus, lembur, dan premi BPJS Kesehatan/
 * JKK/JKM pemberi kerja) ditambah data manual sebelum memakai aplikasi.
 * Neto = bruto - biaya jabatan (5%, maks Rp500.000 x bulan bekerja)
 * - iuran JHT+JP karyawan setahun. PKP = neto - PTKP, dibulatkan ke
 * bawah ke ribuan penuh, lalu tarif Pasal 17. PPh Desember adalah PPh
 * setahun dikurangi yang sudah dipotong Januari-November; hasil negatif
 * berarti kelebihan potong yang dikembalikan ke karyawan.
 */
class AnnualTaxCalculator
{
    public function __construct(private array $config) {}

    /**
     * Hitungan murni dari angka setahun.
     *
     * @return array<string, int|string>
     */
    public function calculate(
        float $annualTaxableGross,
        int $monthsWorked,
        float $annualJhtJpEmployee,
        string $taxStatus,
        float $alreadyWithheld,
    ): array {
        $ptkp = $this->config['ptkp'][$taxStatus] ?? null;

        if ($ptkp === null) {
            throw new InvalidArgumentException("Status PTKP tidak dikenal: {$taxStatus}");
        }

        $monthsWorked = max(0, min(12, $monthsWorked));
        $annualTaxableGross = $this->money($annualTaxableGross);
        $annualJhtJpEmployee = $this->money($annualJhtJpEmployee);
        $alreadyWithheld = $this->money($alreadyWithheld);

        $positionExpense = min(
            $this->money($annualTaxableGross * $this->config['annual_tax']['position_expense_rate']),
            $this->config['annual_tax']['position_expense_monthly_cap'] * $monthsWorked,
        );
        $netIncome = max(0, $annualTaxableGross - $positionExpense - $annualJhtJpEmployee);
        $taxableIncome = max(0, $netIncome - $ptkp);
        // PKP dibulatkan ke bawah ke ribuan penuh.
        $taxableIncome = intdiv($taxableIncome, 1000) * 1000;
        $annualTax = $this->article17Tax($taxableIncome);
        $balance = $annualTax - $alreadyWithheld;

        return [
            'tax_status' => $taxStatus,
            'months_worked' => $monthsWorked,
            'annual_taxable_gross' => $annualTaxableGross,
            'position_expense' => $positionExpense,
            'jht_jp_employee' => $annualJhtJpEmployee,
            'net_income' => $netIncome,
            'ptkp' => $ptkp,
            'taxable_income' => $taxableIncome,
            'annual_tax' => $annualTax,
            'already_withheld' => $alreadyWithheld,
            // Positif: dipotong di Desember. Negatif: kelebihan potong.
            'december_tax' => max(0, $balance),
            'tax_refund' => max(0, -$balance),
            'balance' => $balance,
        ];
    }

    /** Tarif Pasal 17 berlapis atas PKP. */
    public function article17Tax(int $taxableIncome): int
    {
        $tax = 0.0;
        $lowerBound = 0;

        foreach ($this->config['annual_tax']['brackets'] as [$upperBound, $rate]) {
            if ($taxableIncome <= $lowerBound) {
                break;
            }

            $tax += (min($taxableIncome, $upperBound) - $lowerBound) * $rate;
            $lowerBound = $upperBound;
        }

        return $this->money($tax);
    }

    /**
     * Rincian setahun seorang karyawan dari payroll di aplikasi.
     *
     * $decemberTaxableGross/$decemberJhtJp diteruskan saat payroll
     * Desember sedang digenerate (belum tersimpan); bila null, payroll
     * Desember yang sudah tersimpan yang dipakai (bukti potong).
     *
     * @return array<string, mixed>
     */
    public function forEmployee(
        Employee $employee,
        int $year,
        ?float $decemberTaxableGross = null,
        ?float $decemberJhtJp = null,
        ?string $taxStatus = null,
    ): array {
        $payrolls = Payroll::query()
            ->where('employee_id', $employee->id)
            ->whereHas('period', fn ($query) => $query->where('year', $year))
            ->with('period')
            ->get();

        $januaryToNovember = $payrolls->filter(
            fn (Payroll $payroll) => $payroll->period->month < 12
        );
        $december = $payrolls->first(
            fn (Payroll $payroll) => $payroll->period->month === 12
        );

        $prior = EmployeePriorTaxData::query()
            ->where('employee_id', $employee->id)
            ->where('year', $year)
            ->first();

        $decemberGross = $decemberTaxableGross ?? (float) ($december?->taxable_gross ?? 0);
        $decemberContributions = $decemberJhtJp
            ?? (float) (($december?->jht_employee ?? 0) + ($december?->jp_employee ?? 0));
        $hasDecember = $decemberTaxableGross !== null || $december !== null;

        $annualGross = (float) ($prior?->gross_amount ?? 0)
            + (float) $januaryToNovember->sum('taxable_gross')
            + $decemberGross;
        $annualJhtJp = (float) ($prior?->jht_jp_amount ?? 0)
            + (float) $januaryToNovember->sum(
                fn (Payroll $payroll) => $payroll->jht_employee + $payroll->jp_employee
            )
            + $decemberContributions;
        $alreadyWithheld = (float) ($prior?->income_tax_amount ?? 0)
            + (float) $januaryToNovember->sum('income_tax');
        $monthsWorked = (int) ($prior?->months_count ?? 0)
            + $januaryToNovember->count()
            + ($hasDecember ? 1 : 0);

        $result = $this->calculate(
            annualTaxableGross: $annualGross,
            monthsWorked: $monthsWorked,
            annualJhtJpEmployee: $annualJhtJp,
            taxStatus: $taxStatus
                ?: ($december?->tax_status ?: ($employee->tax_status ?: 'TK/0')),
            alreadyWithheld: $alreadyWithheld,
        );

        // Untuk bukti potong: yang benar-benar sudah dipotong termasuk
        // Desember (potongan Desember dikurangi pengembalian kelebihan).
        $decemberWithheld = $december !== null
            ? (float) $december->income_tax - (float) $december->tax_refund
            : 0.0;

        return $result + [
            'year' => $year,
            'has_december_payroll' => $hasDecember,
            'prior_gross' => (float) ($prior?->gross_amount ?? 0),
            'prior_income_tax' => (float) ($prior?->income_tax_amount ?? 0),
            'january_november_gross' => (float) $januaryToNovember->sum('taxable_gross'),
            'december_gross' => $decemberGross,
            'december_withheld' => $decemberWithheld,
            'total_withheld' => $result['already_withheld'] + $decemberWithheld,
            // Kurang (+) / lebih (-) bayar setelah Desember diproses.
            'under_over_payment' => $result['annual_tax']
                - ($result['already_withheld'] + $decemberWithheld),
        ];
    }

    private function money(float $amount): int
    {
        return (int) round($amount);
    }
}
