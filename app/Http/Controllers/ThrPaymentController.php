<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\CurrentEmployee;
use App\Models\CompanySetting;
use App\Models\ThrPayment;
use App\Models\ThrPaymentItem;
use App\Services\AuditLogger;
use App\Services\ThrService;
use App\Support\Terbilang;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** THR keagamaan: HR mengelola, karyawan melihat slip THR sendiri. */
class ThrPaymentController extends Controller
{
    use CurrentEmployee;

    public function __construct(
        private ThrService $thrService,
        private AuditLogger $audit,
    ) {}

    public function index()
    {
        $payments = ThrPayment::withCount('items')
            ->withSum('items', 'amount')
            ->orderByDesc('holiday_date')
            ->get();

        return view('thr-payments.index', compact('payments'));
    }

    public function create()
    {
        return view('thr-payments.create');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'holiday_name' => 'required|string|max:100',
            'holiday_date' => 'required|date',
            'pay_date' => 'required|date',
            'notes' => 'nullable|string',
        ]);

        $thr = ThrPayment::create($validated + [
            'status' => ThrPayment::STATUS_DRAFT,
            'created_by' => $this->employeeId(),
        ]);

        $this->audit->log('created', $thr,
            "Pembayaran THR {$thr->holiday_name} dibuat",
            null, $thr->getAttributes(), $this->currentEmployee());

        return redirect()->route('thr-payments.show', $thr)
            ->with('success', 'THR dibuat. Klik Generate untuk menghitung nominal per karyawan.');
    }

    public function show(ThrPayment $thrPayment)
    {
        $thrPayment->load(['items.employee', 'creator', 'approver']);

        return view('thr-payments.show', ['thr' => $thrPayment]);
    }

    public function generate(ThrPayment $thrPayment)
    {
        try {
            $count = $this->thrService->generate($thrPayment, $this->currentEmployee());
        } catch (ValidationException $exception) {
            return back()->with('error', $exception->validator->errors()->first());
        }

        return back()->with('success', "THR dihitung untuk {$count} karyawan aktif/probation.");
    }

    public function approve(ThrPayment $thrPayment)
    {
        try {
            $this->thrService->approve($thrPayment, $this->currentEmployee());
        } catch (ValidationException $exception) {
            return back()->with('error', $exception->validator->errors()->first());
        }

        return back()->with('success',
            'THR disetujui. Nominal masuk payroll periode bulan pembayaran sebagai komponen kena pajak.');
    }

    /** Slip THR siap cetak: HR semua, karyawan hanya miliknya. */
    public function slip(ThrPayment $thrPayment, ThrPaymentItem $item)
    {
        abort_unless($item->thr_payment_id === $thrPayment->id, 404);
        abort_unless(
            $this->isHr() || $this->employeeId() === $item->employee_id,
            403
        );

        $item->load(['employee.department', 'thrPayment', 'payrollPeriod']);

        return view('thr-payments.slip', [
            'item' => $item,
            'thr' => $thrPayment,
            'company' => CompanySetting::current(),
            'terbilang' => Terbilang::rupiah((int) round($item->amount)),
        ]);
    }
}
