<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 4: payroll tuntas — THR, bonus terstruktur, kasbon/cicilan,
 * PPh 21 Desember (hitung ulang setahun) + bukti potong, ekspor bank &
 * laporan, maker-checker payroll, dan pengiriman slip.
 *
 * Semua kolom baru nullable/berdefault aman sehingga data lama tetap
 * valid: periode lama tanpa created_by/generated_by tidak terkunci
 * maker-checker, NPWP/WhatsApp karyawan kosong sampai diisi HR.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            // NPWP karyawan untuk bukti potong; privasi: hanya HR/pemilik.
            $table->string('tax_id')->nullable();
            $table->string('whatsapp_number')->nullable();
        });

        Schema::table('company_settings', function (Blueprint $table) {
            // Jalan keluar maker-checker bila perusahaan hanya punya
            // satu HR. Default mati; perubahan tercatat audit log.
            $table->boolean('allow_single_hr_maker_checker_bypass')->default(false);
        });

        Schema::table('payroll_periods', function (Blueprint $table) {
            $table->foreignId('created_by')->nullable()
                ->constrained('employees')->nullOnDelete();
            $table->foreignId('generated_by')->nullable()
                ->constrained('employees')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()
                ->constrained('employees')->nullOnDelete();
            $table->dateTime('approved_at')->nullable();
            $table->foreignId('paid_by')->nullable()
                ->constrained('employees')->nullOnDelete();
            $table->dateTime('paid_at')->nullable();
        });

        Schema::table('payrolls', function (Blueprint $table) {
            // Komponen Fase 4 sebagai snapshot slip & laporan.
            $table->decimal('thr_amount', 15, 2)->default(0);
            $table->decimal('bonus_amount', 15, 2)->default(0);
            $table->decimal('loan_deduction', 15, 2)->default(0);
            $table->decimal('tax_refund', 15, 2)->default(0);
            // Rincian hitung ulang Desember (null di luar Desember).
            $table->decimal('annual_taxable_gross', 15, 2)->nullable();
            $table->decimal('annual_income_tax', 15, 2)->nullable();
            $table->decimal('tax_already_withheld', 15, 2)->nullable();
        });

        Schema::create('thr_payments', function (Blueprint $table) {
            $table->id();
            $table->string('holiday_name');
            $table->date('holiday_date');
            $table->date('pay_date');
            $table->string('status')->default('draft');
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()
                ->constrained('employees')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()
                ->constrained('employees')->nullOnDelete();
            $table->dateTime('approved_at')->nullable();
            $table->dateTime('paid_at')->nullable();
            $table->timestamps();
        });

        Schema::create('thr_payment_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('thr_payment_id')->constrained('thr_payments')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->string('employee_name')->nullable();
            $table->date('hire_date')->nullable();
            $table->unsignedInteger('months_of_service')->default(0);
            $table->decimal('wage_base', 15, 2)->default(0);
            $table->decimal('amount', 15, 2)->default(0);
            // Penanda THR sudah masuk payroll periode bulan pembayaran;
            // generate ulang periode yang sama tidak menggandakan.
            $table->foreignId('payroll_period_id')->nullable()
                ->constrained('payroll_periods')->nullOnDelete();
            $table->timestamps();
            $table->unique(['thr_payment_id', 'employee_id']);
        });

        Schema::create('bonuses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->string('title');
            $table->string('type')->default('lainnya');
            $table->decimal('amount', 15, 2);
            $table->unsignedSmallInteger('target_year');
            $table->unsignedTinyInteger('target_month');
            $table->string('status')->default('pending');
            $table->foreignId('created_by')->nullable()
                ->constrained('employees')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()
                ->constrained('employees')->nullOnDelete();
            $table->dateTime('approved_at')->nullable();
            $table->foreignId('rejected_by')->nullable()
                ->constrained('employees')->nullOnDelete();
            $table->string('rejection_reason')->nullable();
            $table->foreignId('payroll_period_id')->nullable()
                ->constrained('payroll_periods')->nullOnDelete();
            $table->timestamps();
            $table->index(['target_year', 'target_month', 'status']);
        });

        Schema::create('employee_loans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->decimal('amount', 15, 2);
            $table->unsignedInteger('tenor_months');
            $table->decimal('installment_amount', 15, 2)->default(0);
            $table->text('reason')->nullable();
            $table->string('status')->default('pending_hr');
            $table->foreignId('created_by')->nullable()
                ->constrained('employees')->nullOnDelete();
            $table->foreignId('supervisor_approved_by')->nullable()
                ->constrained('employees')->nullOnDelete();
            $table->dateTime('supervisor_approved_at')->nullable();
            $table->foreignId('hr_approved_by')->nullable()
                ->constrained('employees')->nullOnDelete();
            $table->dateTime('hr_approved_at')->nullable();
            $table->dateTime('approved_at')->nullable();
            $table->foreignId('rejected_by')->nullable()
                ->constrained('employees')->nullOnDelete();
            $table->string('rejection_reason')->nullable();
            $table->dateTime('paid_off_at')->nullable();
            $table->timestamps();
        });

        Schema::create('loan_installments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_loan_id')->constrained('employee_loans')->cascadeOnDelete();
            $table->unsignedInteger('sequence');
            $table->unsignedSmallInteger('due_year');
            $table->unsignedTinyInteger('due_month');
            $table->decimal('amount', 15, 2);
            // scheduled -> claimed (masuk payroll) -> paid (periode dibayar).
            $table->string('status')->default('scheduled');
            $table->foreignId('payroll_period_id')->nullable()
                ->constrained('payroll_periods')->nullOnDelete();
            $table->dateTime('paid_at')->nullable();
            $table->string('paid_via')->nullable();
            $table->timestamps();
            $table->unique(['employee_loan_id', 'sequence']);
            $table->index(['due_year', 'due_month', 'status']);
        });

        Schema::create('employee_prior_tax_data', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            // Penghasilan & PPh 21 sebelum memakai aplikasi (mis. dari
            // pemberi kerja sebelumnya / bulan yang belum tercatat).
            $table->decimal('gross_amount', 15, 2)->default(0);
            $table->decimal('income_tax_amount', 15, 2)->default(0);
            $table->decimal('jht_jp_amount', 15, 2)->default(0);
            $table->unsignedTinyInteger('months_count')->default(0);
            $table->foreignId('created_by')->nullable()
                ->constrained('employees')->nullOnDelete();
            $table->timestamps();
            $table->unique(['employee_id', 'year']);
        });

        Schema::create('payslip_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_id')->constrained('payrolls')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->string('channel'); // email | whatsapp
            $table->string('destination')->nullable();
            $table->string('status')->default('sent'); // sent | failed
            $table->text('error_message')->nullable();
            $table->foreignId('sent_by')->nullable()
                ->constrained('employees')->nullOnDelete();
            $table->dateTime('sent_at')->nullable();
            $table->timestamps();
            $table->index(['payroll_id', 'channel']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payslip_deliveries');
        Schema::dropIfExists('employee_prior_tax_data');
        Schema::dropIfExists('loan_installments');
        Schema::dropIfExists('employee_loans');
        Schema::dropIfExists('bonuses');
        Schema::dropIfExists('thr_payment_items');
        Schema::dropIfExists('thr_payments');

        Schema::table('payrolls', function (Blueprint $table) {
            $table->dropColumn([
                'thr_amount', 'bonus_amount', 'loan_deduction', 'tax_refund',
                'annual_taxable_gross', 'annual_income_tax', 'tax_already_withheld',
            ]);
        });

        Schema::table('payroll_periods', function (Blueprint $table) {
            $table->dropConstrainedForeignId('created_by');
            $table->dropConstrainedForeignId('generated_by');
            $table->dropConstrainedForeignId('approved_by');
            $table->dropConstrainedForeignId('paid_by');
        });
        Schema::table('payroll_periods', function (Blueprint $table) {
            $table->dropColumn(['approved_at', 'paid_at']);
        });

        Schema::table('company_settings', function (Blueprint $table) {
            $table->dropColumn('allow_single_hr_maker_checker_bypass');
        });

        Schema::table('employees', function (Blueprint $table) {
            $table->dropColumn(['tax_id', 'whatsapp_number']);
        });
    }
};
