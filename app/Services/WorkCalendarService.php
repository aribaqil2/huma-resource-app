<?php

namespace App\Services;

use App\Models\CompanySetting;
use App\Models\Holiday;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use DateTimeInterface;

/**
 * Kalender kerja perusahaan: akhir pekan mengikuti jumlah hari kerja
 * per minggu (5 hari = Sabtu-Minggu libur, 6 hari = Minggu libur),
 * ditambah hari libur yang dicatat HR di tabel holidays.
 */
class WorkCalendarService
{
    public function isWeekend(CarbonInterface|DateTimeInterface|string $date, ?int $workDaysPerWeek = null): bool
    {
        $dayOfWeek = $this->normalize($date)->dayOfWeek;
        $workDaysPerWeek ??= (int) CompanySetting::current()->work_days_per_week;

        if ($workDaysPerWeek >= 6) {
            return $dayOfWeek === Carbon::SUNDAY;
        }

        return in_array($dayOfWeek, [Carbon::SATURDAY, Carbon::SUNDAY], true);
    }

    public function isHoliday(CarbonInterface|DateTimeInterface|string $date): bool
    {
        return Holiday::whereDate('date', $this->normalize($date)->toDateString())->exists();
    }

    public function isWorkday(
        CarbonInterface|DateTimeInterface|string $date,
        ?CompanySetting $company = null,
    ): bool {
        $company ??= CompanySetting::current();

        return ! $this->isWeekend($date, (int) $company->work_days_per_week)
            && ! $this->isHoliday($date);
    }

    /** Jumlah hari kerja inklusif dari $start sampai $end. */
    public function countWorkdays(
        CarbonInterface|DateTimeInterface|string $start,
        CarbonInterface|DateTimeInterface|string $end,
        ?CompanySetting $company = null,
    ): int {
        $company ??= CompanySetting::current();
        $cursor = $this->normalize($start);
        $end = $this->normalize($end);

        if ($end->lessThan($cursor)) {
            return 0;
        }

        $holidays = Holiday::whereBetween('date', [$cursor->toDateString(), $end->toDateString()])
            ->pluck('date')
            ->map(fn ($date) => Carbon::parse($date)->toDateString())
            ->flip();

        $count = 0;
        while ($cursor->lessThanOrEqualTo($end)) {
            if (! $this->isWeekend($cursor, (int) $company->work_days_per_week)
                && ! $holidays->has($cursor->toDateString())) {
                $count++;
            }
            $cursor->addDay();
        }

        return $count;
    }

    public function workdaysInMonth(int $year, int $month, ?CompanySetting $company = null): int
    {
        $start = Carbon::create($year, $month, 1)->startOfMonth();

        return $this->countWorkdays($start, $start->copy()->endOfMonth(), $company);
    }

    private function normalize(CarbonInterface|DateTimeInterface|string $date): Carbon
    {
        return Carbon::parse($date)->startOfDay();
    }
}
