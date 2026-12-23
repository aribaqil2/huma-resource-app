<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Seeder lama dipertahankan sebagai alias agar perintah lama tetap jalan.
 *
 * Isinya sekarang diarahkan ke CompanyBootstrapSeeder yang idempotent,
 * menggantikan data contoh acak (Faker) yang dulu menggandakan data dan
 * memakai role "HR Specialist" yang tidak dikenali middleware role.
 */
class HumanResourcesSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(CompanyBootstrapSeeder::class);
    }
}
