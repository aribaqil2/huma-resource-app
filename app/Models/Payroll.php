<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Payroll extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'payroll_period_id',
        'employee_id',
        'employee_name',
        'employee_number',
        'position',
        'department_name',
        'tax_status',
        'bank_name',
        'bank_account_number',
        'bank_account_name',
        'salary',
        'basic_salary',
        'fixed_allowances',
        'gross_salary',
        'taxable_gross',
        'bpjs_health_employee',
        'bpjs_health_employer',
        'jht_employee',
        'jht_employer',
        'jp_employee',
        'jp_employer',
        'jkk_employer',
        'jkm_employer',
        'income_tax',
        'other_earnings',
        'other_deductions',
        'bonuses',
        'deductions',
        'total_deductions',
        'net_salary',
        'employer_cost',
        'status',
        'pay_date',
        'overtime_pay',
        'overtime_hours',
        'unpaid_leave_days',
        'unpaid_leave_deduction',
        'thr_amount',
        'bonus_amount',
        'reimbursement_amount',
        'loan_deduction',
        'tax_refund',
        'annual_taxable_gross',
        'annual_income_tax',
        'tax_already_withheld',
    ];

    protected function casts(): array
    {
        return [
            'pay_date' => 'date',
            'overtime_pay' => 'float',
            'overtime_hours' => 'float',
            'unpaid_leave_days' => 'integer',
            'unpaid_leave_deduction' => 'float',
            'thr_amount' => 'float',
            'bonus_amount' => 'float',
            'reimbursement_amount' => 'float',
            'loan_deduction' => 'float',
            'tax_refund' => 'float',
            'annual_taxable_gross' => 'float',
            'annual_income_tax' => 'float',
            'tax_already_withheld' => 'float',
        ];
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    public function period()
    {
        return $this->belongsTo(PayrollPeriod::class, 'payroll_period_id');
    }

    public function deliveries()
    {
        return $this->hasMany(PayslipDelivery::class)->latest('id');
    }

    public function items()
    {
        return $this->hasMany(PayrollItem::class)->orderBy('sort_order');
    }

    public function isLocked(): bool
    {
        return $this->period?->isLocked() ?? false;
    }

    /** Nomor rekening tersamar untuk slip gaji, mis. ****1234. */
    public function maskedBankAccount(): ?string
    {
        if (! $this->bank_account_number) {
            return null;
        }

        return '****'.substr($this->bank_account_number, -4);
    }
}
