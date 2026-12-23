<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\CurrentEmployee;
use App\Models\Reimbursement;
use App\Services\ReimbursementService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Reimbursement karyawan (Fase 5E): karyawan mengajukan klaim sendiri
 * (reimbursement.view_self), atasan langsung dan HR memutuskan,
 * HR/pemilik reimbursement.manage melihat semua klaim.
 */
class ReimbursementController extends Controller
{
    use CurrentEmployee;

    public function __construct(private ReimbursementService $reimbursementService) {}

    public function index()
    {
        $actor = $this->currentEmployee();
        abort_unless($actor !== null, 403);

        $claims = Reimbursement::query()
            ->with(['employee.supervisor'])
            ->when(! $this->canManage(), function ($query) use ($actor) {
                // Karyawan: klaim sendiri + klaim bawahan langsung
                // (agar atasan bisa memutuskan tahapnya).
                $query->where(function ($scope) use ($actor) {
                    $scope->where('employee_id', $actor->id)
                        ->orWhereHas('employee',
                            fn ($employee) => $employee->where('supervisor_id', $actor->id));
                });
            })
            ->latest('id')
            ->get();

        $awaitingDecision = $claims
            ->filter(fn (Reimbursement $claim) => $this->reimbursementService->canDecide($claim, $actor))
            ->pluck('id')->all();

        return view('reimbursements.index', [
            'claims' => $claims,
            'canManage' => $this->canManage(),
            'currentEmployeeId' => $actor->id,
            'awaitingDecision' => $awaitingDecision,
        ]);
    }

    public function create()
    {
        abort_unless($this->canSubmit(), 403);

        return view('reimbursements.create', [
            'maxAmount' => $this->reimbursementService->maxAmount(),
        ]);
    }

    public function store(Request $request)
    {
        abort_unless($this->canSubmit(), 403);
        $actor = $this->currentEmployee();
        abort_unless($actor !== null, 403);

        $validated = $request->validate([
            'category' => ['required', Rule::in(array_keys(Reimbursement::CATEGORIES))],
            'expense_date' => 'required|date|before_or_equal:today',
            'amount' => 'required|numeric|min:1|max:'.$this->reimbursementService->maxAmount(),
            'description' => 'nullable|string|max:1000',
            'receipt' => 'required|file|mimes:pdf,jpg,jpeg,png|max:'
                .config('operations.reimbursement.receipt_max_kb', 5120),
        ]);

        try {
            $claim = $this->reimbursementService->submit(
                $actor, $validated, $request->file('receipt'));
        } catch (ValidationException $exception) {
            return back()->withInput()->withErrors($exception->validator->errors());
        }

        return redirect()->route('reimbursements.show', $claim)
            ->with('success', 'Klaim reimbursement terkirim dan menunggu persetujuan.');
    }

    public function show(Reimbursement $reimbursement)
    {
        $this->assertCanView($reimbursement);
        $actor = $this->currentEmployee();

        $reimbursement->load(['employee.supervisor', 'supervisorApprover',
            'hrApprover', 'rejecter', 'payrollPeriod']);

        return view('reimbursements.show', [
            'claim' => $reimbursement,
            'canDecide' => $this->reimbursementService->canDecide($reimbursement, $actor),
            'stage' => $this->reimbursementService->currentStage($reimbursement),
            'isOwner' => $actor?->id === $reimbursement->employee_id,
            'isHr' => $this->isHr(),
        ]);
    }

    public function approve(Request $request, Reimbursement $reimbursement)
    {
        $actor = $this->currentEmployee();
        abort_unless($actor !== null, 403);

        $validated = $request->validate([
            'payment_method' => ['nullable', Rule::in(array_keys(Reimbursement::PAYMENT_METHODS))],
        ]);

        try {
            $this->reimbursementService->approve(
                $actor, $reimbursement, $validated['payment_method'] ?? null);
        } catch (ValidationException $exception) {
            return back()->with('error', $exception->validator->errors()->first());
        }

        return back()->with('success', 'Klaim disetujui pada tahap ini.');
    }

    public function reject(Request $request, Reimbursement $reimbursement)
    {
        $actor = $this->currentEmployee();
        abort_unless($actor !== null, 403);

        $validated = $request->validate([
            'rejection_reason' => 'required|string|max:500',
        ]);

        try {
            $this->reimbursementService->reject(
                $actor, $reimbursement, $validated['rejection_reason']);
        } catch (ValidationException $exception) {
            return back()->with('error', $exception->validator->errors()->first());
        }

        return back()->with('success', 'Klaim reimbursement ditolak.');
    }

    public function cancel(Reimbursement $reimbursement)
    {
        $actor = $this->currentEmployee();
        abort_unless($actor !== null, 403);

        try {
            $this->reimbursementService->cancel($actor, $reimbursement);
        } catch (ValidationException $exception) {
            return back()->with('error', $exception->validator->errors()->first());
        }

        return back()->with('success', 'Klaim reimbursement dibatalkan.');
    }

    /** Tandai klaim transfer terpisah sudah dibayar (HR). */
    public function markPaid(Reimbursement $reimbursement)
    {
        $actor = $this->currentEmployee();
        abort_unless($actor !== null, 403);

        try {
            $this->reimbursementService->markPaidTransfer($actor, $reimbursement);
        } catch (ValidationException $exception) {
            return back()->with('error', $exception->validator->errors()->first());
        }

        return back()->with('success', 'Klaim ditandai sudah dibayar via transfer.');
    }

    /** Unduh bukti dari disk private; hanya pemilik, atasan, HR/manage. */
    public function receipt(Reimbursement $reimbursement)
    {
        $this->assertCanView($reimbursement);

        abort_unless(
            Storage::disk(ReimbursementService::RECEIPT_DISK)->exists($reimbursement->receipt_path),
            404
        );

        return Storage::disk(ReimbursementService::RECEIPT_DISK)->download(
            $reimbursement->receipt_path,
            $reimbursement->receipt_name ?: 'bukti-reimbursement'
        );
    }

    private function canManage(): bool
    {
        return $this->isHr() || $this->hasPermission('reimbursement.manage');
    }

    private function canSubmit(): bool
    {
        return $this->hasPermission('reimbursement.view_self') || $this->canManage();
    }

    private function assertCanView(Reimbursement $claim): void
    {
        $actor = $this->currentEmployee();

        abort_unless(
            $actor !== null && (
                $this->canManage()
                || $actor->id === $claim->employee_id
                || $actor->id === $claim->employee?->supervisor_id
            ),
            403
        );
    }
}
