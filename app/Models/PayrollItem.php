<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PayrollItem extends Model
{
    public const TYPE_EARNING = 'earning';
    public const TYPE_DEDUCTION = 'deduction';
    public const TYPE_EMPLOYER_CONTRIBUTION = 'employer_contribution';

    protected $fillable = ['payroll_id', 'name', 'type', 'amount', 'sort_order'];

    protected function casts(): array
    {
        return ['amount' => 'float'];
    }

    public function payroll()
    {
        return $this->belongsTo(Payroll::class);
    }
}
