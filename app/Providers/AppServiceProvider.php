<?php

namespace App\Providers;

use App\Services\AnnualTaxCalculator;
use App\Services\OvertimeCalculator;
use App\Services\PayrollCalculator;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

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
        // Password baru/diubah (register, reset, profil) minimal 10
        // karakter berisi huruf dan angka. Password lama yang lebih
        // lemah tidak dipaksa ganti saat login.
        Password::defaults(fn () => Password::min(10)->letters()->numbers());
    }
}
