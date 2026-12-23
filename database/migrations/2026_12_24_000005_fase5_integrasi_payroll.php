<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 5: snapshot penggantian biaya (reimbursement non-pajak) pada
 * payroll, agar slip lama tidak berubah bila klaim berubah.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payrolls', function (Blueprint $table) {
            $table->decimal('reimbursement_amount', 15, 2)->default(0)
                ->after('bonus_amount');
        });
    }

    public function down(): void
    {
        Schema::table('payrolls', function (Blueprint $table) {
            $table->dropColumn('reimbursement_amount');
        });
    }
};
