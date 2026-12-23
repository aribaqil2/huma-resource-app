<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_settings', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('address')->nullable();
            $table->string('city')->nullable();
            $table->string('phone')->nullable();
            $table->string('email')->nullable();
            $table->string('website')->nullable();
            $table->string('tax_id')->nullable();
            $table->string('logo_path')->nullable();
            $table->decimal('jkk_rate', 6, 4)->default(0.0024);
            $table->unsignedTinyInteger('pay_day')->default(25);
            $table->timestamps();
        });

        Schema::table('employees', function (Blueprint $table) {
            $table->string('employee_number')->nullable()->unique();
            $table->string('position')->nullable();
            $table->string('employment_type')->default('PKWTT');
            $table->string('tax_status', 10)->default('TK/0');
            $table->string('bank_name')->nullable();
            $table->string('bank_account_number')->nullable();
            $table->string('bank_account_name')->nullable();
            $table->string('bpjs_health_number')->nullable();
            $table->string('bpjs_employment_number')->nullable();
            $table->decimal('position_allowance', 15, 2)->default(0);
            $table->decimal('transport_allowance', 15, 2)->default(0);
            $table->decimal('meal_allowance', 15, 2)->default(0);
        });

        Schema::create('payroll_periods', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month');
            $table->date('pay_date');
            $table->string('status')->default('draft');
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['year', 'month']);
        });

        Schema::table('payrolls', function (Blueprint $table) {
            $table->foreignId('payroll_period_id')->nullable()
                ->constrained('payroll_periods')->nullOnDelete();
            $table->string('employee_name')->nullable();
            $table->string('employee_number')->nullable();
            $table->string('position')->nullable();
            $table->string('department_name')->nullable();
            $table->string('tax_status', 10)->nullable();
            $table->string('bank_name')->nullable();
            $table->string('bank_account_number')->nullable();
            $table->string('bank_account_name')->nullable();
            $table->decimal('basic_salary', 15, 2)->default(0);
            $table->decimal('fixed_allowances', 15, 2)->default(0);
            $table->decimal('gross_salary', 15, 2)->default(0);
            $table->decimal('taxable_gross', 15, 2)->default(0);
            $table->decimal('bpjs_health_employee', 15, 2)->default(0);
            $table->decimal('bpjs_health_employer', 15, 2)->default(0);
            $table->decimal('jht_employee', 15, 2)->default(0);
            $table->decimal('jht_employer', 15, 2)->default(0);
            $table->decimal('jp_employee', 15, 2)->default(0);
            $table->decimal('jp_employer', 15, 2)->default(0);
            $table->decimal('jkk_employer', 15, 2)->default(0);
            $table->decimal('jkm_employer', 15, 2)->default(0);
            $table->decimal('income_tax', 15, 2)->default(0);
            $table->decimal('other_earnings', 15, 2)->default(0);
            $table->decimal('other_deductions', 15, 2)->default(0);
            $table->decimal('total_deductions', 15, 2)->default(0);
            $table->decimal('employer_cost', 15, 2)->default(0);
            $table->string('status')->default('calculated');
            $table->unique(['payroll_period_id', 'employee_id']);
        });

        Schema::create('payroll_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_id')->constrained('payrolls')->cascadeOnDelete();
            $table->string('name');
            $table->string('type');
            $table->decimal('amount', 15, 2)->default(0);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payroll_items');

        Schema::table('payrolls', function (Blueprint $table) {
            $table->dropUnique(['payroll_period_id', 'employee_id']);
            $table->dropConstrainedForeignId('payroll_period_id');
            $table->dropColumn([
                'employee_name', 'employee_number', 'position', 'department_name',
                'tax_status', 'bank_name', 'bank_account_number', 'bank_account_name',
                'basic_salary', 'fixed_allowances', 'gross_salary', 'taxable_gross',
                'bpjs_health_employee', 'bpjs_health_employer', 'jht_employee',
                'jht_employer', 'jp_employee', 'jp_employer', 'jkk_employer',
                'jkm_employer', 'income_tax', 'other_earnings', 'other_deductions',
                'total_deductions', 'employer_cost', 'status',
            ]);
        });

        Schema::dropIfExists('payroll_periods');

        Schema::table('employees', function (Blueprint $table) {
            $table->dropColumn([
                'employee_number', 'position', 'employment_type', 'tax_status',
                'bank_name', 'bank_account_number', 'bank_account_name',
                'bpjs_health_number', 'bpjs_employment_number',
                'position_allowance', 'transport_allowance', 'meal_allowance',
            ]);
        });

        Schema::dropIfExists('company_settings');
    }
};
