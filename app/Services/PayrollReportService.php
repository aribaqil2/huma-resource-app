<?php

namespace App\Services;

use App\Models\Payroll;
use App\Models\PayrollPeriod;
use Illuminate\Support\Collection;

/**
 * Laporan payroll, rekap BPJS/PPh 21, dan ekspor transfer bank.
 *
 * Semua angka diambil dari snapshot payroll periode (bukan data
 * karyawan terkini) agar laporan lama tidak berubah. Ekspor bank
 * format generik CSV dengan kolom:
 * nama_penerima,bank,nomor_rekening,nominal,keterangan
 * Nominal adalah gaji bersih (neto) rupiah penuh tanpa pemisah ribuan,
 * siap dipetakan ke format mass-transfer bank masing-masing.
 */
class PayrollReportService
{
    /** Ringkasan satu periode payroll. */
    public function periodSummary(PayrollPeriod $period): array
    {
        $payrolls = $period->payrolls;

        $sum = fn (string $column) => (float) $payrolls->sum($column);

        return [
            'employees' => $payrolls->count(),
            'gross_salary' => $sum('gross_salary'),
            'taxable_gross' => $sum('taxable_gross'),
            'overtime_pay' => $sum('overtime_pay'),
            'thr_amount' => $sum('thr_amount'),
            'bonus_amount' => $sum('bonus_amount'),
            'tax_refund' => $sum('tax_refund'),
            'bpjs_health_employee' => $sum('bpjs_health_employee'),
            'bpjs_health_employer' => $sum('bpjs_health_employer'),
            'jht_employee' => $sum('jht_employee'),
            'jht_employer' => $sum('jht_employer'),
            'jp_employee' => $sum('jp_employee'),
            'jp_employer' => $sum('jp_employer'),
            'jkk_employer' => $sum('jkk_employer'),
            'jkm_employer' => $sum('jkm_employer'),
            'employee_bpjs_total' => $sum('bpjs_health_employee')
                + $sum('jht_employee') + $sum('jp_employee'),
            'employer_bpjs_total' => $sum('bpjs_health_employer')
                + $sum('jht_employer') + $sum('jp_employer')
                + $sum('jkk_employer') + $sum('jkm_employer'),
            'income_tax' => $sum('income_tax'),
            'loan_deduction' => $sum('loan_deduction'),
            'unpaid_leave_deduction' => $sum('unpaid_leave_deduction'),
            'total_deductions' => $sum('total_deductions'),
            'net_salary' => $sum('net_salary'),
            'employer_cost' => $sum('employer_cost'),
        ];
    }

    /**
     * Rekap BPJS per karyawan satu periode: nomor BPJS, dasar upah
     * (gaji pokok + tunjangan tetap snapshot), iuran per program.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function bpjsRecap(PayrollPeriod $period): Collection
    {
        return $period->payrolls()
            ->with('employee')
            ->orderBy('employee_name')
            ->get()
            ->map(fn (Payroll $payroll) => [
                'employee_name' => $payroll->employee_name ?? $payroll->employee?->fullname,
                'employee_number' => $payroll->employee_number,
                'bpjs_health_number' => $payroll->employee?->bpjs_health_number,
                'bpjs_employment_number' => $payroll->employee?->bpjs_employment_number,
                'wage_base' => (float) $payroll->basic_salary + (float) $payroll->fixed_allowances,
                'health_employee' => (float) $payroll->bpjs_health_employee,
                'health_employer' => (float) $payroll->bpjs_health_employer,
                'jht_employee' => (float) $payroll->jht_employee,
                'jht_employer' => (float) $payroll->jht_employer,
                'jp_employee' => (float) $payroll->jp_employee,
                'jp_employer' => (float) $payroll->jp_employer,
                'jkk_employer' => (float) $payroll->jkk_employer,
                'jkm_employer' => (float) $payroll->jkm_employer,
            ]);
    }

    /**
     * Rekap PPh 21 per karyawan per masa dalam satu tahun pajak.
     *
     * @return Collection<int, array<string, mixed>> baris per karyawan,
     *                                               kolom months[1..12] berisi PPh dipotong masa tersebut
     *                                               (Desember bersih: potongan dikurangi pengembalian)
     */
    public function incomeTaxRecap(int $year): Collection
    {
        $payrolls = Payroll::query()
            ->whereHas('period', fn ($query) => $query->where('year', $year))
            ->with('period')
            ->orderBy('employee_name')
            ->get();

        return $payrolls
            ->groupBy('employee_id')
            ->map(function (Collection $rows) {
                $months = array_fill(1, 12, 0.0);
                $gross = 0.0;

                foreach ($rows as $payroll) {
                    $months[$payroll->period->month] += (float) $payroll->income_tax
                        - (float) $payroll->tax_refund;
                    $gross += (float) $payroll->taxable_gross;
                }

                $first = $rows->first();

                return [
                    'employee_id' => $first->employee_id,
                    'employee_name' => $first->employee_name,
                    'employee_number' => $first->employee_number,
                    'tax_status' => $rows->sortByDesc(fn ($row) => $row->period->month)
                        ->first()->tax_status,
                    'taxable_gross' => $gross,
                    'months' => $months,
                    'total_tax' => array_sum($months),
                ];
            })
            ->values();
    }

    /**
     * Baris ekspor transfer bank periode approved/paid.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function bankTransferRows(PayrollPeriod $period): Collection
    {
        return $period->payrolls()
            ->orderBy('employee_name')
            ->get()
            ->map(fn (Payroll $payroll) => [
                'nama_penerima' => $payroll->bank_account_name
                    ?: ($payroll->employee_name ?? ''),
                'bank' => $payroll->bank_name ?? '',
                'nomor_rekening' => $payroll->bank_account_number ?? '',
                'nominal' => (int) round($payroll->net_salary),
                'keterangan' => 'Gaji '.$period->label(),
            ]);
    }

    /** Tulis baris asosiatif menjadi string CSV (header dari kunci baris pertama). */
    public function toCsv(iterable $rows, array $headers): string
    {
        $handle = fopen('php://temp', 'r+');
        fputcsv($handle, $headers);

        foreach ($rows as $row) {
            fputcsv($handle, array_map(
                fn ($header) => $row[$header] ?? '',
                $headers
            ));
        }

        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        return $csv;
    }
}
