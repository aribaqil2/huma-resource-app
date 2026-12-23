<?php

use App\Services\PayrollCalculator;
use Carbon\Carbon;

beforeEach(function () {
    $this->calculator = new PayrollCalculator(require __DIR__.'/../../config/payroll.php');
});

function calculatePayroll(array $overrides = []): array
{
    return test()->calculator->calculate(
        basicSalary: $overrides['basic'] ?? 10_000_000,
        fixedAllowances: $overrides['allowances'] ?? [],
        otherEarnings: $overrides['other_earnings'] ?? 0,
        otherDeductions: $overrides['other_deductions'] ?? 0,
        taxStatus: $overrides['tax_status'] ?? 'TK/0',
        periodDate: $overrides['date'] ?? Carbon::create(2026, 11, 1),
    );
}

test('employee BPJS deduction is 4 percent below the wage caps', function () {
    $result = calculatePayroll();

    expect($result['bpjs']['health_employee'])->toBe(100_000)
        ->and($result['bpjs']['jht_employee'])->toBe(200_000)
        ->and($result['bpjs']['jp_employee'])->toBe(100_000)
        ->and($result['employee_bpjs_total'])->toBe(400_000)
        ->and($result['bpjs']['health_employer'])->toBe(400_000)
        ->and($result['bpjs']['jht_employer'])->toBe(370_000)
        ->and($result['bpjs']['jp_employer'])->toBe(200_000)
        ->and($result['bpjs']['jkk_employer'])->toBe(24_000)
        ->and($result['bpjs']['jkm_employer'])->toBe(30_000)
        ->and($result['employer_bpjs_total'])->toBe(1_024_000);
});

test('salary 10 million TK/0 example matches manual calculation', function () {
    $result = calculatePayroll();

    // Bruto kena pajak = 10.000.000 + 400.000 + 24.000 + 30.000 = 10.454.000
    // TER A lapisan s.d. 10.700.000 = 2,5% -> PPh 21 Rp261.350
    expect($result['taxable_gross'])->toBe(10_454_000)
        ->and($result['ter_category'])->toBe('A')
        ->and($result['ter_rate'])->toBe(0.025)
        ->and($result['income_tax'])->toBe(261_350)
        ->and($result['total_deductions'])->toBe(661_350)
        ->and($result['net_salary'])->toBe(9_338_650)
        ->and($result['employer_cost'])->toBe(11_024_000);
});

test('health and pension contributions respect wage caps while JHT does not', function () {
    $result = calculatePayroll(['basic' => 20_000_000]);

    expect($result['bpjs']['health_employee'])->toBe(120_000)   // 1% x 12.000.000
        ->and($result['bpjs']['health_employer'])->toBe(480_000)
        ->and($result['bpjs']['jp_employee'])->toBe(110_863)    // 1% x 11.086.300
        ->and($result['bpjs']['jp_employer'])->toBe(221_726)
        ->and($result['bpjs']['jht_employee'])->toBe(400_000)   // 2% x 20.000.000
        ->and($result['bpjs']['jht_employer'])->toBe(740_000);
});

test('pension wage cap changes in March 2026', function () {
    $february = calculatePayroll(['basic' => 20_000_000, 'date' => Carbon::create(2026, 2, 1)]);
    $march = calculatePayroll(['basic' => 20_000_000, 'date' => Carbon::create(2026, 3, 1)]);

    expect($february['bpjs']['jp_employee'])->toBe(105_474) // 1% x 10.547.400
        ->and($march['bpjs']['jp_employee'])->toBe(110_863); // 1% x 11.086.300
});

test('fixed allowances are part of the BPJS base', function () {
    $result = calculatePayroll([
        'basic' => 8_000_000,
        'allowances' => ['Tunjangan Jabatan' => 1_000_000, 'Tunjangan Transport' => 500_000],
    ]);

    expect($result['bpjs_base'])->toBe(9_500_000)
        ->and($result['employee_bpjs_total'])->toBe(380_000)
        ->and($result['gross_salary'])->toBe(9_500_000);
});

test('TER rate is zero below each category threshold', function () {
    expect($this->calculator->terRate(5_400_000, 'A'))->toBe(0.0)
        ->and($this->calculator->terRate(6_200_000, 'B'))->toBe(0.0)
        ->and($this->calculator->terRate(6_600_000, 'C'))->toBe(0.0)
        ->and($this->calculator->terRate(5_400_001, 'A'))->toBe(0.0025)
        ->and($this->calculator->terRate(6_200_001, 'B'))->toBe(0.0025)
        ->and($this->calculator->terRate(6_600_001, 'C'))->toBe(0.0025);
});

test('TER categories follow PTKP status', function () {
    expect($this->calculator->terCategory('TK/0'))->toBe('A')
        ->and($this->calculator->terCategory('K/0'))->toBe('A')
        ->and($this->calculator->terCategory('K/1'))->toBe('B')
        ->and($this->calculator->terCategory('TK/3'))->toBe('B')
        ->and($this->calculator->terCategory('K/3'))->toBe('C')
        ->and($this->calculator->terRate(10_000_000, 'A'))->toBe(0.02)
        ->and($this->calculator->terRate(10_000_000, 'B'))->toBe(0.015)
        ->and($this->calculator->terRate(10_000_000, 'C'))->toBe(0.015)
        ->and($this->calculator->terRate(2_000_000_000, 'A'))->toBe(0.34);
});

test('TER tables are complete', function () {
    $config = require __DIR__.'/../../config/payroll.php';

    expect($config['ter']['A'])->toHaveCount(44)
        ->and($config['ter']['B'])->toHaveCount(40)
        ->and($config['ter']['C'])->toHaveCount(41);
});
