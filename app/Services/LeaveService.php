<?php

namespace App\Services;

use App\Models\CompanySetting;
use App\Models\Employee;
use App\Models\LeaveRequest;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use DateTimeInterface;
use Illuminate\Validation\ValidationException;

/**
 * Saldo cuti tahunan dan hari cuti tanpa gaji.
 *
 * Total hari pengajuan adalah hari kerja menurut WorkCalendarService
 * (akhir pekan dan hari libur perusahaan tidak dihitung). Saldo hanya
 * berkurang oleh cuti tahunan berstatus approved; pengajuan pending,
 * rejected, dan cancelled tidak mengurangi saldo. Rentang yang melewati
 * pergantian tahun dihitung per tahun: bagian di tahun lama memakai
 * kuota tahun lama, bagian di tahun baru memakai kuota tahun baru.
 */
class LeaveService
{
    public function __construct(private WorkCalendarService $calendar) {}

    /** Jumlah hari kerja inklusif dari tanggal mulai sampai selesai. */
    public function totalDays(
        CarbonInterface|DateTimeInterface|string $start,
        CarbonInterface|DateTimeInterface|string $end,
        ?CompanySetting $company = null,
    ): int {
        return $this->calendar->countWorkdays($start, $end, $company);
    }

    /**
     * Hari cuti tahunan approved yang terpakai pada tahun tersebut.
     * Pengajuan dalam satu tahun memakai total_days tersimpan (dihitung
     * ulang bila masih 0, mis. data lama); pengajuan lintas tahun
     * dihitung ulang khusus bagian yang jatuh di tahun ini.
     */
    public function usedAnnualLeave(Employee $employee, int $year, ?int $excludeLeaveRequestId = null): int
    {
        $yearStart = Carbon::create($year, 1, 1)->startOfYear();
        $yearEnd = $yearStart->copy()->endOfYear();

        $requests = LeaveRequest::query()
            ->where('employee_id', $employee->id)
            ->where('leave_type', LeaveRequest::TYPE_ANNUAL)
            ->where('status', LeaveRequest::STATUS_APPROVED)
            ->whereDate('start_date', '<=', $yearEnd->toDateString())
            ->whereDate('end_date', '>=', $yearStart->toDateString())
            ->when($excludeLeaveRequestId, fn ($query) => $query->whereKeyNot($excludeLeaveRequestId))
            ->get();

        return $requests->sum(function (LeaveRequest $request) use ($year, $yearStart, $yearEnd) {
            $withinYear = $request->start_date->year === $year && $request->end_date->year === $year;

            if ($withinYear && $request->total_days > 0) {
                return $request->total_days;
            }

            return $this->totalDays(
                $request->start_date->greaterThan($yearStart) ? $request->start_date : $yearStart,
                $request->end_date->lessThan($yearEnd) ? $request->end_date : $yearEnd,
            );
        });
    }

    /**
     * Saldo cuti tahunan karyawan pada satu tahun.
     *
     * @return array{quota: int, used: int, remaining: int}
     */
    public function balance(Employee $employee, ?int $year = null): array
    {
        $quota = (int) ($employee->annual_leave_quota ?? 12);
        $used = $this->usedAnnualLeave($employee, $year ?? now()->year);

        return [
            'quota' => $quota,
            'used' => $used,
            'remaining' => $quota - $used,
        ];
    }

    /**
     * Pastikan pengajuan cuti tahunan tidak melebihi sisa saldo,
     * dihitung per tahun untuk rentang lintas tahun.
     *
     * @throws ValidationException berkunci "leave_type" bila saldo kurang
     */
    public function assertBalance(
        Employee $employee,
        CarbonInterface|DateTimeInterface|string $start,
        CarbonInterface|DateTimeInterface|string $end,
        ?int $excludeLeaveRequestId = null,
    ): void {
        $start = Carbon::parse($start)->startOfDay();
        $end = Carbon::parse($end)->startOfDay();

        for ($year = $start->year; $year <= $end->year; $year++) {
            $segmentStart = $year === $start->year ? $start : Carbon::create($year, 1, 1);
            $segmentEnd = $year === $end->year ? $end : Carbon::create($year, 12, 31);
            $days = $this->totalDays($segmentStart, $segmentEnd);

            if ($days === 0) {
                continue;
            }

            $quota = (int) ($employee->annual_leave_quota ?? 12);
            $remaining = $quota - $this->usedAnnualLeave($employee, $year, $excludeLeaveRequestId);

            if ($days > $remaining) {
                throw ValidationException::withMessages([
                    'leave_type' => "Saldo cuti tahunan tahun {$year} tidak mencukupi: "
                        ."sisa {$remaining} hari kerja, pengajuan {$days} hari kerja.",
                ]);
            }
        }
    }

    /**
     * Setujui pengajuan cuti. Saldo cuti tahunan diperiksa ulang saat
     * persetujuan, karena pengajuan lain mungkin sudah disetujui lebih
     * dulu setelah pengajuan ini dibuat.
     *
     * @throws ValidationException bila saldo cuti tahunan tidak cukup
     */
    public function approve(LeaveRequest $leaveRequest, Employee $approver): LeaveRequest
    {
        if ($leaveRequest->leave_type === LeaveRequest::TYPE_ANNUAL) {
            $this->assertBalance(
                $leaveRequest->employee,
                $leaveRequest->start_date,
                $leaveRequest->end_date,
                $leaveRequest->id,
            );
        }

        $leaveRequest->update([
            'status' => LeaveRequest::STATUS_APPROVED,
            'approved_by' => $approver->id,
            'approved_at' => now(),
            'hr_approved_by' => $approver->id,
            'hr_approved_at' => now(),
            'rejection_reason' => null,
            'total_days' => $this->totalDays($leaveRequest->start_date, $leaveRequest->end_date),
        ]);

        return $leaveRequest->fresh();
    }

    /**
     * Hari kerja cuti tanpa gaji (unpaid) approved yang jatuh pada bulan
     * tersebut; dasar potongan payroll bulan itu.
     */
    public function unpaidDaysInMonth(Employee $employee, int $year, int $month): int
    {
        $monthStart = Carbon::create($year, $month, 1)->startOfMonth();
        $monthEnd = $monthStart->copy()->endOfMonth();

        $requests = LeaveRequest::query()
            ->where('employee_id', $employee->id)
            ->where('leave_type', LeaveRequest::TYPE_UNPAID)
            ->where('status', LeaveRequest::STATUS_APPROVED)
            ->whereDate('start_date', '<=', $monthEnd->toDateString())
            ->whereDate('end_date', '>=', $monthStart->toDateString())
            ->get();

        return $requests->sum(fn (LeaveRequest $request) => $this->totalDays(
            $request->start_date->greaterThan($monthStart) ? $request->start_date : $monthStart,
            $request->end_date->lessThan($monthEnd) ? $request->end_date : $monthEnd,
        ));
    }
}
