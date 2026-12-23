<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\CurrentEmployee;
use App\Models\PayrollPeriod;
use App\Services\AuditLogger;
use App\Services\PayrollReportService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Laporan payroll & ekspor (HR saja, unduhan tercatat audit log).
 * Nomor rekening hanya muncul di ekspor transfer bank, tidak di
 * halaman laporan biasa.
 */
class PayrollReportController extends Controller
{
    use CurrentEmployee;

    public function __construct(
        private PayrollReportService $reports,
        private AuditLogger $audit,
    ) {}

    public function index()
    {
        $periods = PayrollPeriod::withCount('payrolls')
            ->orderByDesc('year')->orderByDesc('month')->get();

        return view('payroll-reports.index', compact('periods'));
    }

    public function show(PayrollPeriod $payrollPeriod)
    {
        $payrollPeriod->load('payrolls');

        return view('payroll-reports.show', [
            'period' => $payrollPeriod,
            'summary' => $this->reports->periodSummary($payrollPeriod),
        ]);
    }

    public function periodCsv(PayrollPeriod $payrollPeriod): Response
    {
        $payrollPeriod->load('payrolls');
        $summary = $this->reports->periodSummary($payrollPeriod);

        $rows = collect($summary)->map(fn ($value, $key) => [
            'komponen' => $key,
            'nominal' => is_float($value) ? (int) round($value) : $value,
        ])->values();

        $this->auditDownload($payrollPeriod, 'laporan payroll');

        return $this->csvResponse(
            $this->reports->toCsv($rows, ['komponen', 'nominal']),
            "laporan-payroll-{$payrollPeriod->year}-{$payrollPeriod->month}.csv"
        );
    }

    /** Ekspor transfer bank generik; hanya periode approved/paid. */
    public function bankExport(PayrollPeriod $payrollPeriod): Response
    {
        abort_unless($payrollPeriod->isLocked(), 403,
            'Ekspor transfer bank hanya untuk periode yang sudah disetujui/dibayar.');

        $rows = $this->reports->bankTransferRows($payrollPeriod);

        $this->auditDownload($payrollPeriod, 'ekspor transfer bank');

        return $this->csvResponse(
            $this->reports->toCsv($rows,
                ['nama_penerima', 'bank', 'nomor_rekening', 'nominal', 'keterangan']),
            "transfer-bank-{$payrollPeriod->year}-{$payrollPeriod->month}.csv"
        );
    }

    public function bpjs(Request $request)
    {
        $period = $this->selectedPeriod($request);

        return view('payroll-reports.bpjs', [
            'periods' => PayrollPeriod::orderByDesc('year')->orderByDesc('month')->get(),
            'period' => $period,
            'rows' => $period ? $this->reports->bpjsRecap($period) : collect(),
        ]);
    }

    public function bpjsCsv(PayrollPeriod $payrollPeriod): Response
    {
        $rows = $this->reports->bpjsRecap($payrollPeriod)
            ->map(fn (array $row) => array_map(
                fn ($value) => is_float($value) ? (int) round($value) : $value,
                $row
            ));

        $this->auditDownload($payrollPeriod, 'rekap BPJS');

        return $this->csvResponse(
            $this->reports->toCsv($rows, [
                'employee_name', 'employee_number', 'bpjs_health_number',
                'bpjs_employment_number', 'wage_base',
                'health_employee', 'health_employer',
                'jht_employee', 'jht_employer',
                'jp_employee', 'jp_employer',
                'jkk_employer', 'jkm_employer',
            ]),
            "rekap-bpjs-{$payrollPeriod->year}-{$payrollPeriod->month}.csv"
        );
    }

    public function incomeTax(Request $request)
    {
        $year = (int) $request->input('year', now()->year);

        return view('payroll-reports.pph21', [
            'year' => $year,
            'rows' => $this->reports->incomeTaxRecap($year),
        ]);
    }

    public function incomeTaxCsv(Request $request): Response
    {
        $year = (int) $request->input('year', now()->year);
        $headers = ['employee_name', 'employee_number', 'tax_status', 'taxable_gross'];
        foreach (range(1, 12) as $month) {
            $headers[] = 'masa_'.$month;
        }
        $headers[] = 'total_tax';

        $rows = $this->reports->incomeTaxRecap($year)->map(function (array $row) {
            $flat = [
                'employee_name' => $row['employee_name'],
                'employee_number' => $row['employee_number'],
                'tax_status' => $row['tax_status'],
                'taxable_gross' => (int) round($row['taxable_gross']),
                'total_tax' => (int) round($row['total_tax']),
            ];
            foreach ($row['months'] as $month => $amount) {
                $flat['masa_'.$month] = (int) round($amount);
            }

            return $flat;
        });

        $this->audit->log('report_downloaded', null,
            "Rekap PPh 21 tahun {$year} diunduh",
            null, ['year' => $year], $this->currentEmployee());

        return $this->csvResponse(
            $this->reports->toCsv($rows, $headers),
            "rekap-pph21-{$year}.csv"
        );
    }

    private function selectedPeriod(Request $request): ?PayrollPeriod
    {
        $periodId = $request->input('period_id');

        return $periodId
            ? PayrollPeriod::find((int) $periodId)
            : PayrollPeriod::orderByDesc('year')->orderByDesc('month')->first();
    }

    private function auditDownload(PayrollPeriod $period, string $what): void
    {
        $this->audit->log('report_downloaded', $period,
            ucfirst($what)." periode {$period->label()} diunduh",
            null, ['report' => $what], $this->currentEmployee());
    }

    private function csvResponse(string $csv, string $filename): Response
    {
        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }
}
