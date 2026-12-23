<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Penghasilan bruto & PPh 21 karyawan sebelum memakai aplikasi pada
 * satu tahun pajak, diisi manual HR agar hitung ulang Desember dan
 * bukti potong tetap akurat bila data Januari-November tidak lengkap.
 */
class EmployeePriorTaxData extends Model
{
    protected $table = 'employee_prior_tax_data';

    protected $fillable = [
        'employee_id', 'year', 'gross_amount', 'income_tax_amount',
        'jht_jp_amount', 'months_count', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'gross_amount' => 'float',
            'income_tax_amount' => 'float',
            'jht_jp_amount' => 'float',
            'months_count' => 'integer',
        ];
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }
}
