<?php

namespace Database\Factories;

use App\Models\PayrollPeriod;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<PayrollPeriod> */
class PayrollPeriodFactory extends Factory
{
    public function definition(): array
    {
        return [
            'year' => 2026,
            'month' => 11,
            'pay_date' => '2026-11-25',
            'status' => PayrollPeriod::STATUS_DRAFT,
        ];
    }
}
