<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\CurrentEmployee;
use App\Services\AuditLogger;
use App\Services\DataExportService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Ekspor CSV karyawan/presensi/cuti/lembur (HR saja, Fase 6D).
 * Setiap unduhan tercatat di audit log, sama seperti laporan payroll.
 */
class DataExportController extends Controller
{
    use CurrentEmployee;

    public function __construct(
        private DataExportService $exports,
        private AuditLogger $audit,
    ) {}

    public function employees(): Response
    {
        $export = $this->exports->employees();

        return $this->download($export, 'data-karyawan.csv',
            'Ekspor data karyawan diunduh', ['report' => 'employees']);
    }

    /** Presensi per bulan: ?year=2026&month=12 (bawaan bulan berjalan). */
    public function presences(Request $request): Response
    {
        [$year, $month] = $this->yearMonth($request);
        $export = $this->exports->presences($year, $month);

        return $this->download($export,
            sprintf('presensi-%04d-%02d.csv', $year, $month),
            "Ekspor presensi {$year}-{$month} diunduh",
            ['report' => 'presences', 'year' => $year, 'month' => $month]);
    }

    /** Cuti per tahun: ?year=2026 (bawaan tahun berjalan). */
    public function leaveRequests(Request $request): Response
    {
        $year = $this->year($request);
        $export = $this->exports->leaveRequests($year);

        return $this->download($export, "cuti-{$year}.csv",
            "Ekspor cuti tahun {$year} diunduh",
            ['report' => 'leave-requests', 'year' => $year]);
    }

    /** Lembur per bulan: ?year=2026&month=12 (bawaan bulan berjalan). */
    public function overtimeRequests(Request $request): Response
    {
        [$year, $month] = $this->yearMonth($request);
        $export = $this->exports->overtimeRequests($year, $month);

        return $this->download($export,
            sprintf('lembur-%04d-%02d.csv', $year, $month),
            "Ekspor lembur {$year}-{$month} diunduh",
            ['report' => 'overtime', 'year' => $year, 'month' => $month]);
    }

    /** @return array{0: int, 1: int} */
    private function yearMonth(Request $request): array
    {
        $validated = $request->validate([
            'year' => ['nullable', 'integer', 'min:2000', 'max:2100'],
            'month' => ['nullable', 'integer', 'min:1', 'max:12'],
        ]);

        return [
            (int) ($validated['year'] ?? now()->year),
            (int) ($validated['month'] ?? now()->month),
        ];
    }

    private function year(Request $request): int
    {
        $validated = $request->validate([
            'year' => ['nullable', 'integer', 'min:2000', 'max:2100'],
        ]);

        return (int) ($validated['year'] ?? now()->year);
    }

    /**
     * @param  array{headers: list<string>, rows: iterable}  $export
     * @param  array<string, mixed>  $auditValues
     */
    private function download(array $export, string $filename, string $description, array $auditValues): Response
    {
        $this->audit->log('report_downloaded', null, $description,
            null, $auditValues + ['rows' => count($export['rows'])],
            $this->currentEmployee());

        return response($this->exports->toCsv($export['rows'], $export['headers']), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }
}
