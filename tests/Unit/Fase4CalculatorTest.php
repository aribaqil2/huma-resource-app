<?php

use App\Services\AnnualTaxCalculator;
use App\Services\AuditLogger;
use App\Services\MakerCheckerService;
use App\Services\ThrService;
use Carbon\Carbon;

test('THR amount follows Permenaker 6/2016 full prorata and under one month', function () {
    $thr = new ThrService(
        new MakerCheckerService,
        new AuditLogger,
    );

    // Dasar upah Rp12.000.000: >= 12 bulan penuh, 5 bulan prorata 5/12, < 1 bulan nol.
    expect($thr->amountFor(12_000_000, 12))->toBe(12_000_000)
        ->and($thr->amountFor(12_000_000, 24))->toBe(12_000_000)
        ->and($thr->amountFor(12_000_000, 5))->toBe(5_000_000)
        ->and($thr->amountFor(12_000_000, 1))->toBe(1_000_000)
        ->and($thr->amountFor(12_000_000, 0))->toBe(0);

    // Masa kerja bulan penuh dari hire_date sampai tanggal hari raya.
    expect($thr->monthsOfService(Carbon::create(2026, 1, 15), Carbon::create(2026, 6, 15)))->toBe(5)
        ->and($thr->monthsOfService(Carbon::create(2026, 1, 16), Carbon::create(2026, 6, 15)))->toBe(4)
        ->and($thr->monthsOfService(Carbon::create(2026, 6, 1), Carbon::create(2026, 6, 15)))->toBe(0)
        ->and($thr->monthsOfService(Carbon::create(2024, 6, 15), Carbon::create(2026, 6, 15)))->toBe(24);
});

test('annual tax recalculation December example is exact', function () {
    $calculator = new AnnualTaxCalculator(require __DIR__.'/../../config/payroll.php');

    // Gaji Rp10.000.000 TK/0 setahun: bruto kena pajak
    // 12 x Rp10.454.000 = Rp125.448.000, biaya jabatan mentok
    // Rp6.000.000, JHT+JP karyawan Rp3.600.000, PTKP Rp54.000.000,
    // PKP Rp61.848.000, PPh setahun Rp3.277.200.
    $result = $calculator->calculate(
        annualTaxableGross: 125_448_000,
        monthsWorked: 12,
        annualJhtJpEmployee: 3_600_000,
        taxStatus: 'TK/0',
        alreadyWithheld: 2_874_850,
    );

    expect($result['position_expense'])->toBe(6_000_000)
        ->and($result['net_income'])->toBe(115_848_000)
        ->and($result['ptkp'])->toBe(54_000_000)
        ->and($result['taxable_income'])->toBe(61_848_000)
        ->and($result['annual_tax'])->toBe(3_277_200)
        ->and($result['december_tax'])->toBe(402_350)
        ->and($result['tax_refund'])->toBe(0);
});

test('annual tax overpayment becomes December refund and PKP rounds down', function () {
    $calculator = new AnnualTaxCalculator(require __DIR__.'/../../config/payroll.php');

    $result = $calculator->calculate(
        annualTaxableGross: 125_448_000,
        monthsWorked: 12,
        annualJhtJpEmployee: 3_600_000,
        taxStatus: 'TK/0',
        alreadyWithheld: 4_000_000,
    );

    expect($result['december_tax'])->toBe(0)
        ->and($result['tax_refund'])->toBe(722_800);

    // Biaya jabatan prorata bulan bekerja dan PKP dibulatkan ke bawah ribuan.
    $midYear = $calculator->calculate(
        annualTaxableGross: 62_724_000,
        monthsWorked: 6,
        annualJhtJpEmployee: 1_800_000,
        taxStatus: 'TK/0',
        alreadyWithheld: 0,
    );

    expect($midYear['position_expense'])->toBe(3_000_000)
        ->and($midYear['taxable_income'] % 1000)->toBe(0);
});
