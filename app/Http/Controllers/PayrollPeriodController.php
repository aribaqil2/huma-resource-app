<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\CurrentEmployee;
use App\Models\CompanySetting;
use App\Models\PayrollPeriod;
use App\Services\AuditLogger;
use App\Services\PayrollPeriodService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PayrollPeriodController extends Controller
{
    use CurrentEmployee;

    public function __construct(private AuditLogger $audit) {}

    public function index()
    {
        $periods = PayrollPeriod::withCount('payrolls')
            ->orderByDesc('year')->orderByDesc('month')->get();

        return view('payroll-periods.index', compact('periods'));
    }

    public function create()
    {
        $company = CompanySetting::current();

        return view('payroll-periods.create', compact('company'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'year' => 'required|integer|min:2020|max:2100',
            'month' => [
                'required', 'integer', 'min:1', 'max:12',
                Rule::unique('payroll_periods', 'month')
                    ->where('year', $request->input('year')),
            ],
            'pay_date' => 'required|date',
            'notes' => 'nullable|string',
        ], [
            'month.unique' => 'Periode payroll bulan tersebut sudah ada.',
        ]);

        $period = PayrollPeriod::create($validated + ['status' => PayrollPeriod::STATUS_DRAFT]);

        $this->audit->log('created', $period,
            "Periode payroll {$period->label()} dibuat",
            null, $period->getAttributes(), $this->currentEmployee());

        return redirect()->route('payroll-periods.show', $period)
            ->with('success', 'Periode payroll dibuat. Klik Generate untuk menghitung gaji.');
    }

    public function show(PayrollPeriod $payrollPeriod)
    {
        $payrollPeriod->load('payrolls.employee');

        return view('payroll-periods.show', ['period' => $payrollPeriod]);
    }

    public function generate(PayrollPeriod $payrollPeriod, PayrollPeriodService $service)
    {
        if ($payrollPeriod->isLocked()) {
            return back()->with('error', 'Periode sudah disetujui dan terkunci.');
        }

        $count = $service->generate($payrollPeriod);

        $this->audit->log('payroll_generated', $payrollPeriod,
            "Payroll periode {$payrollPeriod->label()} dihitung untuk {$count} karyawan",
            null, ['employees' => $count, 'status' => $payrollPeriod->fresh()->status],
            $this->currentEmployee());

        return back()->with('success', "Payroll dihitung untuk {$count} karyawan aktif.");
    }

    public function approve(PayrollPeriod $payrollPeriod)
    {
        if ($payrollPeriod->status !== PayrollPeriod::STATUS_CALCULATED) {
            return back()->with('error', 'Generate payroll terlebih dahulu sebelum menyetujui.');
        }

        $payrollPeriod->update(['status' => PayrollPeriod::STATUS_APPROVED]);
        $payrollPeriod->payrolls()->update(['status' => PayrollPeriod::STATUS_APPROVED]);

        $this->audit->log('payroll_approved', $payrollPeriod,
            "Periode payroll {$payrollPeriod->label()} disetujui dan terkunci",
            ['status' => PayrollPeriod::STATUS_CALCULATED],
            ['status' => PayrollPeriod::STATUS_APPROVED],
            $this->currentEmployee());

        return back()->with('success', 'Periode payroll disetujui dan terkunci.');
    }

    public function markPaid(PayrollPeriod $payrollPeriod)
    {
        if ($payrollPeriod->status !== PayrollPeriod::STATUS_APPROVED) {
            return back()->with('error', 'Periode harus disetujui sebelum ditandai dibayar.');
        }

        $payrollPeriod->update(['status' => PayrollPeriod::STATUS_PAID]);
        $payrollPeriod->payrolls()->update(['status' => PayrollPeriod::STATUS_PAID]);

        $this->audit->log('payroll_paid', $payrollPeriod,
            "Periode payroll {$payrollPeriod->label()} ditandai sudah dibayar",
            ['status' => PayrollPeriod::STATUS_APPROVED],
            ['status' => PayrollPeriod::STATUS_PAID],
            $this->currentEmployee());

        return back()->with('success', 'Periode payroll ditandai sudah dibayar.');
    }
}
