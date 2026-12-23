<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\CurrentEmployee;
use App\Models\CompanySetting;
use App\Models\Payroll;
use App\Services\AuditLogger;
use App\Services\PayrollPeriodService;
use App\Support\Terbilang;
use Illuminate\Http\Request;

class PayrollController extends Controller
{
    use CurrentEmployee;

    public function __construct(private AuditLogger $audit) {}

    public function index()
    {
        // Payroll hanya HR + diri sendiri, termasuk untuk Manager:
        // atasan tidak melihat gaji bawahannya.
        $payrolls = Payroll::with(['employee', 'period'])
            ->when(! $this->isHr(), fn ($query) => $query->where('employee_id', $this->employeeId()))
            ->latest('pay_date')
            ->get();

        return view('payrolls.index', compact('payrolls'));
    }

    /** Payroll korporat dibuat per periode, bukan lagi input manual per karyawan. */
    public function create()
    {
        return redirect()->route('payroll-periods.index');
    }

    public function store()
    {
        return redirect()->route('payroll-periods.index');
    }

    /** Slip gaji siap cetak. HR dapat melihat semua, karyawan hanya miliknya. */
    public function show(Payroll $payroll)
    {
        $this->authorizePayrollAccess($payroll);

        $payroll->load(['employee.department', 'period', 'items']);

        return view('payrolls.show', [
            'payroll' => $payroll,
            'company' => CompanySetting::current(),
            'terbilang' => Terbilang::rupiah((int) round($payroll->net_salary)),
        ]);
    }

    /** Form penyesuaian penghasilan/potongan lain sebelum periode disetujui. */
    public function edit(Payroll $payroll)
    {
        $this->authorizeHrAndUnlocked($payroll);

        return view('payrolls.edit', compact('payroll'));
    }

    public function update(Request $request, Payroll $payroll, PayrollPeriodService $service)
    {
        $this->authorizeHrAndUnlocked($payroll);

        $validated = $request->validate([
            'other_earnings' => 'required|numeric|min:0',
            'other_deductions' => 'required|numeric|min:0',
        ]);

        $oldValues = [
            'other_earnings' => $payroll->other_earnings,
            'other_deductions' => $payroll->other_deductions,
            'net_salary' => $payroll->net_salary,
        ];

        $service->recalculate(
            $payroll,
            (float) $validated['other_earnings'],
            (float) $validated['other_deductions'],
        );

        $payroll->refresh();
        $this->audit->log('payroll_adjusted', $payroll,
            "Payroll {$payroll->employee_name} disesuaikan",
            $oldValues,
            ['other_earnings' => $payroll->other_earnings,
                'other_deductions' => $payroll->other_deductions,
                'net_salary' => $payroll->net_salary],
            $this->currentEmployee());

        return redirect()->route('payroll-periods.show', $payroll->payroll_period_id)
            ->with('success', 'Payroll dihitung ulang.');
    }

    public function destroy(Payroll $payroll)
    {
        $this->authorizeHrAndUnlocked($payroll);
        $this->audit->log('deleted', $payroll,
            "Payroll {$payroll->employee_name} dihapus",
            ['net_salary' => $payroll->net_salary], null, $this->currentEmployee());
        $payroll->delete();

        return redirect()->route('payrolls.index')
            ->with('success', 'Payroll record deleted successfully.');
    }

    private function authorizePayrollAccess(Payroll $payroll): void
    {
        if (! $this->isHr() && $this->employeeId() !== $payroll->employee_id) {
            abort(403, 'Unauthorized action.');
        }
    }

    private function authorizeHrAndUnlocked(Payroll $payroll): void
    {
        if (! $this->isHr()) {
            abort(403, 'Unauthorized action.');
        }

        if (! $payroll->payroll_period_id) {
            abort(403, 'Payroll lama tanpa periode tidak dapat disesuaikan.');
        }

        if ($payroll->isLocked()) {
            abort(403, 'Periode payroll sudah disetujui dan terkunci.');
        }
    }
}
