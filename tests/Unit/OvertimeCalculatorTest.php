<?php

use App\Services\OvertimeCalculator;

beforeEach(function () {
    $this->overtime = new OvertimeCalculator(require __DIR__.'/../../config/payroll.php');
});

test('overtime workday example matches manual calculation', function () {
    // 12.000.000 / 173 x (1,5 + 2 + 2) = 381.502,89 -> Rp381.503
    expect($this->overtime->calculate(12_000_000, 3, false, 5))->toBe(381_503)
        ->and($this->overtime->weightedHours(3, false, 5))->toBe(5.5)
        ->and($this->overtime->hourlyWage(12_000_000))->toEqualWithDelta(69_364.16, 0.01);
});

test('overtime holiday multipliers follow five and six day patterns', function () {
    // Pola 5 hari, 9 jam: 8 jam x 2 + 1 jam x 3 = 19 jam terbobot
    // 12.000.000 / 173 x 19 = 1.317.919,08 -> Rp1.317.919
    expect($this->overtime->calculate(12_000_000, 9, true, 5))->toBe(1_317_919)
        ->and($this->overtime->weightedHours(9, true, 5))->toBe(19.0)
        // Pola 5 hari, 12 jam: 16 + 3 + 12 = 31 jam terbobot
        ->and($this->overtime->weightedHours(12, true, 5))->toBe(31.0)
        // Pola 6 hari, 8 jam: 7 jam x 2 + 1 jam x 3 = 17 jam terbobot
        // 12.000.000 / 173 x 17 = 1.179.190,75 -> Rp1.179.191
        ->and($this->overtime->calculate(12_000_000, 8, true, 6))->toBe(1_179_191)
        ->and($this->overtime->weightedHours(11, true, 6))->toBe(29.0);
});

test('fractional overtime hours are proportional per minute', function () {
    // 2,5 jam hari kerja = 1 x 1,5 + 1,5 x 2 = 4,5 jam terbobot
    // 12.000.000 / 173 x 4,5 = 312.138,73 -> Rp312.139
    expect($this->overtime->calculate(12_000_000, 2.5, false, 5))->toBe(312_139)
        // 8,5 jam hari libur pola 5 = 8 x 2 + 0,5 x 3 = 17,5 jam terbobot
        ->and($this->overtime->calculate(12_000_000, 8.5, true, 5))->toBe(1_213_873)
        ->and($this->overtime->calculate(12_000_000, 0, false, 5))->toBe(0);
});

test('overtime breakdown and max hours come from config', function () {
    expect($this->overtime->multiplierBreakdown(3, false, 5))->toBe([
        ['hours' => 1.0, 'multiplier' => 1.5, 'weighted_hours' => 1.5],
        ['hours' => 2.0, 'multiplier' => 2.0, 'weighted_hours' => 4.0],
    ])
        ->and($this->overtime->maxHours(false))->toBe(4.0)
        ->and($this->overtime->maxHours(true))->toBe(12.0);
});
