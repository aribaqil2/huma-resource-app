<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\OvertimeRequest;
use App\Models\Presence;
use Illuminate\Support\Collection;

/**
 * Ekspor CSV data operasional untuk HR (Fase 6D), melengkapi ekspor
 * payroll (Fase 4) dan rekap kinerja (Fase 5) yang sudah ada.
 *
 * Data sensitif sengaja tidak ikut: ekspor karyawan tanpa gaji,
 * tunjangan, nomor rekening, BPJS, NPWP, alamat, dan tanggal lahir;
 * presensi tanpa koordinat GPS; cuti/lembur tanpa alasan pengajuan.
 * Nomor rekening lengkap hanya muncul di ekspor transfer bank.
 */
class DataExportService
{
    /** @return array{headers: list<string>, rows: Collection<int, array<string, mixed>>} */
    public function employees(): array
    {
        $rows = Employee::query()
            ->with(['department', 'role', 'supervisor'])
            ->orderBy('fullname')
            ->get()
            ->map(fn (Employee $employee) => [
                'nama' => $employee->fullname,
                'nomor_karyawan' => $employee->employee_number,
                'email' => $employee->email,
                'telepon' => $employee->phone_number,
                'departemen' => $employee->department?->name,
                'role' => $employee->role?->title,
                'jabatan' => $employee->position,
                'cabang' => $employee->branch,
                'atasan' => $employee->supervisor?->fullname,
                'jenis_kontrak' => $employee->employment_type,
                'status' => $employee->statusLabel(),
                'tanggal_masuk' => $employee->hire_date?->format('Y-m-d'),
                'akhir_kontrak' => $employee->contract_end_date?->format('Y-m-d'),
                'akhir_masa_percobaan' => $employee->probation_end_date?->format('Y-m-d'),
            ]);

        return [
            'headers' => ['nama', 'nomor_karyawan', 'email', 'telepon',
                'departemen', 'role', 'jabatan', 'cabang', 'atasan',
                'jenis_kontrak', 'status', 'tanggal_masuk', 'akhir_kontrak',
                'akhir_masa_percobaan'],
            'rows' => $rows,
        ];
    }

    /** Presensi satu bulan kalender. */
    public function presences(int $year, int $month): array
    {
        $rows = Presence::query()
            ->with('employee.department')
            ->whereYear('date', $year)
            ->whereMonth('date', $month)
            ->orderBy('date')
            ->get()
            ->sortBy(fn (Presence $presence) => $presence->employee?->fullname)
            ->values()
            ->map(fn (Presence $presence) => [
                'tanggal' => $presence->date?->format('Y-m-d'),
                'nomor_karyawan' => $presence->employee?->employee_number,
                'nama' => $presence->employee?->fullname,
                'departemen' => $presence->employee?->department?->name,
                'status' => $presence->statusLabel(),
                'lokasi' => $presence->locationLabel(),
                'jam_masuk' => $presence->checked_in_at?->format('H:i:s'),
                'jam_keluar' => $presence->checked_out_at?->format('H:i:s'),
                'terlambat_menit' => (int) $presence->late_minutes,
                'durasi_kerja_menit' => (int) $presence->work_minutes,
                'catatan' => $presence->notes,
            ]);

        return [
            'headers' => ['tanggal', 'nomor_karyawan', 'nama', 'departemen',
                'status', 'lokasi', 'jam_masuk', 'jam_keluar',
                'terlambat_menit', 'durasi_kerja_menit', 'catatan'],
            'rows' => $rows,
        ];
    }

    /** Pengajuan cuti; $year null berarti semua tahun. */
    public function leaveRequests(?int $year = null): array
    {
        $rows = LeaveRequest::query()
            ->with(['employee.department', 'approver'])
            ->when($year, fn ($query) => $query->whereYear('start_date', $year))
            ->orderBy('start_date')
            ->get()
            ->map(fn (LeaveRequest $leave) => [
                'nomor_karyawan' => $leave->employee?->employee_number,
                'nama' => $leave->employee?->fullname,
                'departemen' => $leave->employee?->department?->name,
                'jenis' => $leave->typeLabel(),
                'tanggal_mulai' => $leave->start_date?->format('Y-m-d'),
                'tanggal_selesai' => $leave->end_date?->format('Y-m-d'),
                'jumlah_hari' => (int) $leave->total_days,
                'status' => $leave->statusLabel(),
                'disetujui_oleh' => $leave->approver?->fullname,
                'disetujui_pada' => $leave->approved_at?->format('Y-m-d H:i:s'),
            ]);

        return [
            'headers' => ['nomor_karyawan', 'nama', 'departemen', 'jenis',
                'tanggal_mulai', 'tanggal_selesai', 'jumlah_hari', 'status',
                'disetujui_oleh', 'disetujui_pada'],
            'rows' => $rows,
        ];
    }

    /** Pengajuan lembur satu bulan; $month null berarti satu tahun penuh. */
    public function overtimeRequests(int $year, ?int $month = null): array
    {
        $rows = OvertimeRequest::query()
            ->with(['employee.department', 'approver'])
            ->whereYear('date', $year)
            ->when($month, fn ($query) => $query->whereMonth('date', $month))
            ->orderBy('date')
            ->get()
            ->map(fn (OvertimeRequest $overtime) => [
                'tanggal' => $overtime->date?->format('Y-m-d'),
                'nomor_karyawan' => $overtime->employee?->employee_number,
                'nama' => $overtime->employee?->fullname,
                'departemen' => $overtime->employee?->department?->name,
                'jam_mulai' => $overtime->start_time,
                'jam_selesai' => $overtime->end_time,
                'jumlah_jam' => (float) $overtime->hours,
                'status' => $overtime->statusLabel(),
                'nominal' => (int) round((float) $overtime->amount),
                'disetujui_oleh' => $overtime->approver?->fullname,
                'disetujui_pada' => $overtime->approved_at?->format('Y-m-d H:i:s'),
            ]);

        return [
            'headers' => ['tanggal', 'nomor_karyawan', 'nama', 'departemen',
                'jam_mulai', 'jam_selesai', 'jumlah_jam', 'status',
                'nominal', 'disetujui_oleh', 'disetujui_pada'],
            'rows' => $rows,
        ];
    }

    /**
     * Tulis baris asosiatif menjadi string CSV. Nilai teks yang diawali
     * =, +, -, @ diberi awalan apostrof agar tidak dieksekusi sebagai
     * rumus saat dibuka di spreadsheet (CSV injection).
     */
    public function toCsv(iterable $rows, array $headers): string
    {
        $handle = fopen('php://temp', 'r+');
        fputcsv($handle, $headers);

        foreach ($rows as $row) {
            fputcsv($handle, array_map(
                fn ($header) => $this->escapeCell($row[$header] ?? ''),
                $headers
            ));
        }

        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        return $csv;
    }

    private function escapeCell(mixed $value): mixed
    {
        if (is_string($value) && $value !== ''
            && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$value;
        }

        return $value;
    }
}
