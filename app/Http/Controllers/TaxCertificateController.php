<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\CurrentEmployee;
use App\Models\CompanySetting;
use App\Models\Employee;
use App\Models\EmployeePriorTaxData;
use App\Services\AnnualTaxCalculator;
use App\Services\AuditLogger;
use Illuminate\Http\Request;

/**
 * Bukti potong tahunan gaya 1721-A1/BPA1 (halaman cetak per karyawan
 * per tahun) dan data manual penghasilan sebelum memakai aplikasi.
 * Hanya HR atau pemilik; NPWP karyawan tidak tampil ke pihak lain.
 * Dokumen ini ringkasan internal, bukan pengganti e-Bupot Coretax.
 */
class TaxCertificateController extends Controller
{
    use CurrentEmployee;

    public function __construct(
        private AnnualTaxCalculator $annualTax,
        private AuditLogger $audit,
    ) {}

    public function index(Request $request)
    {
        $year = (int) $request->input('year', now()->year);

        $employees = $this->isHr()
            ? Employee::orderBy('fullname')->get()
            : Employee::whereKey($this->employeeId())->get();

        return view('tax-certificates.index', [
            'employees' => $employees,
            'year' => $year,
            'isHr' => $this->isHr(),
            'priorData' => $this->isHr()
                ? EmployeePriorTaxData::where('year', $year)
                    ->with('employee')->get()
                : collect(),
        ]);
    }

    public function show(Employee $employee, int $year)
    {
        abort_unless(
            $this->isHr() || $this->employeeId() === $employee->id,
            403
        );

        $employee->load(['department', 'role']);

        return view('tax-certificates.show', [
            'employee' => $employee,
            'company' => CompanySetting::current(),
            'year' => $year,
            'tax' => $this->annualTax->forEmployee($employee, $year),
        ]);
    }

    /** Simpan data manual bruto/PPh sebelum memakai aplikasi (HR). */
    public function storePriorData(Request $request)
    {
        abort_unless($this->isHr(), 403);

        $validated = $request->validate([
            'employee_id' => 'required|exists:employees,id',
            'year' => 'required|integer|min:2020|max:2100',
            'gross_amount' => 'required|numeric|min:0',
            'income_tax_amount' => 'required|numeric|min:0',
            'jht_jp_amount' => 'nullable|numeric|min:0',
            'months_count' => 'nullable|integer|min:0|max:12',
        ]);

        $prior = EmployeePriorTaxData::updateOrCreate(
            ['employee_id' => $validated['employee_id'], 'year' => $validated['year']],
            [
                'gross_amount' => $validated['gross_amount'],
                'income_tax_amount' => $validated['income_tax_amount'],
                'jht_jp_amount' => $validated['jht_jp_amount'] ?? 0,
                'months_count' => $validated['months_count'] ?? 0,
                'created_by' => $this->employeeId(),
            ]
        );

        $this->audit->log('prior_tax_data_saved', $prior,
            "Data pajak sebelum aplikasi {$prior->employee?->fullname} tahun {$prior->year} disimpan",
            null, $prior->getAttributes(), $this->currentEmployee());

        return back()->with('success',
            'Data penghasilan sebelum memakai aplikasi disimpan. Generate ulang payroll Desember agar hitung ulang memakainya.');
    }
}
