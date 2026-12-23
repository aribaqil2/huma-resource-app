<?php

namespace Database\Seeders;

use App\Services\OnboardingService;
use Illuminate\Database\Seeder;

/**
 * Item bawaan checklist onboarding/offboarding (Fase 6B).
 * Idempotent: aman dijalankan berulang, template yang sudah diubah
 * HR tidak ditimpa.
 */
class OnboardingTemplateSeeder extends Seeder
{
    public function run(): void
    {
        app(OnboardingService::class)->ensureDefaultTemplates();
    }
}
