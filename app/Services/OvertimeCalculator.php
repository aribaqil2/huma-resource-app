<?php

namespace App\Services;

use InvalidArgumentException;

/**
 * Mesin hitung upah lembur PP 35/2021.
 *
 * Upah sejam adalah 1/173 upah sebulan (gaji pokok + tunjangan tetap,
 * sama dengan dasar BPJS karyawan). Jam pecahan dibayar proporsional
 * per menit pada pengali jam yang sedang berjalan, mis. 2,5 jam pada
 * hari kerja = 1 jam x 1,5 + 1,5 jam x 2. Hasil dibulatkan ke rupiah
 * penuh terdekat.
 */
class OvertimeCalculator
{
    /** @var array<string, mixed> */
    private array $overtime;

    /**
     * @param  array<string, mixed>  $config  isi config/payroll.php
     *                                        (atau langsung bagian "overtime"-nya)
     */
    public function __construct(array $config)
    {
        $this->overtime = $config['overtime'] ?? $config;
    }

    /** Upah sejam dari upah sebulan. */
    public function hourlyWage(float $monthlyWageBase): float
    {
        if ($monthlyWageBase < 0) {
            throw new InvalidArgumentException('Dasar upah lembur tidak boleh negatif.');
        }

        return $monthlyWageBase / $this->overtime['hourly_divisor'];
    }

    /**
     * Upah lembur dalam rupiah penuh.
     *
     * Contoh: dasar Rp12.000.000, 3 jam hari kerja
     * = 12.000.000 / 173 x (1,5 + 2 + 2) = Rp381.503.
     */
    public function calculate(
        float $monthlyWageBase,
        float $hours,
        bool $isHolidayOrRestDay,
        int $workDaysPerWeek,
    ): int {
        $weightedHours = $this->weightedHours($hours, $isHolidayOrRestDay, $workDaysPerWeek);

        return (int) round($this->hourlyWage($monthlyWageBase) * $weightedHours);
    }

    /** Total jam terbobot pengali, mis. 3 jam hari kerja = 5,5. */
    public function weightedHours(float $hours, bool $isHolidayOrRestDay, int $workDaysPerWeek): float
    {
        return array_sum(array_column(
            $this->multiplierBreakdown($hours, $isHolidayOrRestDay, $workDaysPerWeek),
            'weighted_hours'
        ));
    }

    /**
     * Rincian jam per tingkatan pengali yang terpakai.
     *
     * @return array<int, array{hours: float, multiplier: float, weighted_hours: float}>
     */
    public function multiplierBreakdown(
        float $hours,
        bool $isHolidayOrRestDay,
        int $workDaysPerWeek,
    ): array {
        if ($hours < 0) {
            throw new InvalidArgumentException('Jam lembur tidak boleh negatif.');
        }

        $tiers = $isHolidayOrRestDay
            ? $this->overtime['multipliers']['holiday'][$workDaysPerWeek >= 6 ? 6 : 5]
            : $this->overtime['multipliers']['workday'];

        $breakdown = [];
        $remaining = $hours;

        foreach ($tiers as $index => $tier) {
            if ($remaining <= 0) {
                break;
            }

            // Tingkatan terakhir menampung sisa jam selebihnya.
            $tierHours = $tier['hours'] === null || $index === array_key_last($tiers)
                ? $remaining
                : min($remaining, (float) $tier['hours']);

            $breakdown[] = [
                'hours' => $tierHours,
                'multiplier' => (float) $tier['multiplier'],
                'weighted_hours' => $tierHours * (float) $tier['multiplier'],
            ];
            $remaining -= $tierHours;
        }

        return $breakdown;
    }

    /** Batas jam lembur per hari untuk hari kerja / hari libur. */
    public function maxHours(bool $isHolidayOrRestDay): float
    {
        return (float) $this->overtime['max_hours'][$isHolidayOrRestDay ? 'holiday' : 'workday'];
    }
}
