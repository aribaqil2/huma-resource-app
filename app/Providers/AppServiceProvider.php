<?php

namespace App\Providers;

use App\Services\AnnualTaxCalculator;
use App\Services\OvertimeCalculator;
use App\Services\PayrollCalculator;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(PayrollCalculator::class, fn () => new PayrollCalculator(config('payroll')));
        $this->app->bind(OvertimeCalculator::class, fn () => new OvertimeCalculator(config('payroll')));
        $this->app->bind(AnnualTaxCalculator::class, fn () => new AnnualTaxCalculator(config('payroll')));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
