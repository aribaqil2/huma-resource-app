<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Snapshot THR satu karyawan pada satu pembayaran THR. */
class ThrPaymentItem extends Model
{
    protected $fillable = [
        'thr_payment_id', 'employee_id', 'employee_name', 'hire_date',
        'months_of_service', 'wage_base', 'amount', 'payroll_period_id',
    ];

    protected function casts(): array
    {
        return [
            'hire_date' => 'date',
            'months_of_service' => 'integer',
            'wage_base' => 'float',
            'amount' => 'float',
        ];
    }

    public function thrPayment()
    {
        return $this->belongsTo(ThrPayment::class);
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    public function payrollPeriod()
    {
        return $this->belongsTo(PayrollPeriod::class);
    }

    /** Penjelasan rumus untuk slip THR. */
    public function formulaLabel(): string
    {
        if ($this->months_of_service < 1) {
            return 'Masa kerja di bawah 1 bulan: tidak berhak THR';
        }

        if ($this->months_of_service >= 12) {
            return 'Masa kerja >= 12 bulan: 1 bulan upah';
        }

        return "Prorata {$this->months_of_service}/12 x 1 bulan upah";
    }
}
