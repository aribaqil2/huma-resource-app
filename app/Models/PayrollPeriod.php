<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PayrollPeriod extends Model
{
    use HasFactory;

    public const STATUS_DRAFT = 'draft';
    public const STATUS_CALCULATED = 'calculated';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_PAID = 'paid';

    protected $fillable = ['year', 'month', 'pay_date', 'status', 'notes'];

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'month' => 'integer',
            'pay_date' => 'date',
        ];
    }

    public function payrolls()
    {
        return $this->hasMany(Payroll::class);
    }

    public function label(): string
    {
        return Carbon::create($this->year, $this->month, 1)
            ->locale('id')
            ->translatedFormat('F Y');
    }

    public function isLocked(): bool
    {
        return in_array($this->status, [self::STATUS_APPROVED, self::STATUS_PAID], true);
    }

    public function isDecember(): bool
    {
        return $this->month === 12;
    }
}
