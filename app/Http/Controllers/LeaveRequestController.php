<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\CurrentEmployee;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Services\ApprovalService;
use App\Services\LeaveService;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class LeaveRequestController extends Controller
{
    use CurrentEmployee;

    /** Lampiran cuti disimpan privat, hanya diunduh lewat controller ini. */
    private const ATTACHMENT_DISK = 'private';

    private const ATTACHMENT_FOLDER = 'leave-attachments';

    public function __construct(
        private LeaveService $leaveService,
        private ApprovalService $approvals,
    ) {}

    public function index(Request $request)
    {
        $year = (int) $request->input('year', now()->year);
        $currentEmployee = Employee::find($this->employeeId());

        // Lingkup data: HR semua, Manager tim + diri, selain itu diri.
        $visibleIds = $this->visibleEmployeeIds('leave.view_team');
        $leaveRequests = LeaveRequest::with([
            'employee.supervisor', 'approver', 'supervisorApprover', 'hrApprover',
        ])
            ->when($visibleIds !== null,
                fn ($query) => $query->whereIn('employee_id', $visibleIds))
            ->orderByDesc('start_date')
            ->get();

        // Saldo cuti tahunan karyawan dalam lingkup yang sama.
        $balances = Employee::working()
            ->when($visibleIds !== null,
                fn ($query) => $query->whereIn('id', $visibleIds))
            ->orderBy('fullname')
            ->get()
            ->map(fn (Employee $employee) => [
                'employee' => $employee,
                'balance' => $this->leaveService->balance($employee, $year),
            ]);

        return view('leave-requests.index', [
            'leaveRequests' => $leaveRequests,
            'myBalance' => $currentEmployee
                ? $this->leaveService->balance($currentEmployee, $year)
                : null,
            'balances' => $balances,
            'year' => $year,
            'isHr' => $this->isHr(),
            'showEmployeeColumn' => $this->isHr()
                || $this->hasPermission('leave.view_team'),
            'showBalances' => $this->isHr()
                || $this->hasPermission('leave.view_team'),
            'canDecideIds' => $leaveRequests
                ->filter(fn (LeaveRequest $leave) => $this->approvals
                    ->canDecide($leave, $this->currentEmployee()))
                ->pluck('id')->all(),
            'currentEmployeeId' => $this->employeeId(),
        ]);
    }

    public function create()
    {
        return view('leave-requests.create', [
            'employees' => Employee::orderBy('fullname')->get(),
            'types' => LeaveRequest::TYPES,
            'isHr' => $this->isHr(),
        ]);
    }

    public function store(Request $request)
    {
        $validated = $this->validatedLeaveData($request);

        // Karyawan biasa hanya bisa mengajukan cuti untuk dirinya sendiri;
        // HR bisa membuatkan pengajuan untuk karyawan lain.
        $employee = $this->isHr()
            ? Employee::findOrFail($validated['employee_id'])
            : Employee::findOrFail($this->employeeId());

        if ($validated['leave_type'] === LeaveRequest::TYPE_ANNUAL) {
            $this->leaveService->assertBalance(
                $employee,
                $validated['start_date'],
                $validated['end_date'],
            );
        }

        $attachment = $this->storeAttachment($request->file('attachment'));

        LeaveRequest::create([
            'employee_id' => $employee->id,
            'leave_type' => $validated['leave_type'],
            'start_date' => $validated['start_date'],
            'end_date' => $validated['end_date'],
            'reason' => $validated['reason'],
            'attachment_path' => $attachment['path'] ?? null,
            'attachment_original_name' => $attachment['original_name'] ?? null,
            'status' => $this->approvals->initialStatus($employee),
            'total_days' => $this->leaveService->totalDays(
                $validated['start_date'],
                $validated['end_date'],
            ),
        ]);

        return redirect()->route('leave-requests.index')
            ->with('success', 'Pengajuan cuti dibuat dan menunggu persetujuan.');
    }

    public function edit(LeaveRequest $leaveRequest)
    {
        $this->authorizeOwnerOrHr($leaveRequest);

        if (! $leaveRequest->isPending()) {
            return redirect()->route('leave-requests.index')
                ->with('error', 'Hanya pengajuan cuti yang menunggu persetujuan yang bisa diubah.');
        }

        return view('leave-requests.edit', [
            'leaveRequest' => $leaveRequest,
            'employees' => Employee::orderBy('fullname')->get(),
            'types' => LeaveRequest::TYPES,
            'isHr' => $this->isHr(),
        ]);
    }

    public function update(Request $request, LeaveRequest $leaveRequest)
    {
        $this->authorizeOwnerOrHr($leaveRequest);

        if (! $leaveRequest->isPending()) {
            return redirect()->route('leave-requests.index')
                ->with('error', 'Hanya pengajuan cuti yang menunggu persetujuan yang bisa diubah.');
        }

        $validated = $this->validatedLeaveData($request);

        // Karyawan biasa tidak bisa memindahkan pengajuannya ke orang lain.
        $employee = $this->isHr()
            ? Employee::findOrFail($validated['employee_id'])
            : $leaveRequest->employee;

        if ($validated['leave_type'] === LeaveRequest::TYPE_ANNUAL) {
            $this->leaveService->assertBalance(
                $employee,
                $validated['start_date'],
                $validated['end_date'],
                $leaveRequest->id,
            );
        }

        $data = [
            'employee_id' => $employee->id,
            'leave_type' => $validated['leave_type'],
            'start_date' => $validated['start_date'],
            'end_date' => $validated['end_date'],
            'reason' => $validated['reason'],
            'total_days' => $this->leaveService->totalDays(
                $validated['start_date'],
                $validated['end_date'],
            ),
        ];

        if ($request->hasFile('attachment')) {
            $attachment = $this->storeAttachment($request->file('attachment'));
            $this->deleteAttachment($leaveRequest);
            $data['attachment_path'] = $attachment['path'];
            $data['attachment_original_name'] = $attachment['original_name'];
        }

        $leaveRequest->update($data);

        return redirect()->route('leave-requests.index')
            ->with('success', 'Pengajuan cuti diperbarui.');
    }

    /**
     * Setujui satu tahap: atasan langsung pada tahap atasan, HR pada
     * tahap final. Otorisasi tahap diperiksa ApprovalService.
     */
    public function confirm(Request $request, int $id)
    {
        $leaveRequest = LeaveRequest::with('employee.supervisor')->findOrFail($id);

        if (! $leaveRequest->isPending()) {
            return back()->with('error', 'Hanya pengajuan cuti yang menunggu persetujuan yang bisa disetujui.');
        }

        if ($this->isHr() && $this->employeeId() === $leaveRequest->employee_id) {
            return back()->with('error', 'Anda tidak bisa memutuskan pengajuan cuti Anda sendiri.');
        }

        abort_unless(
            $this->approvals->canDecide($leaveRequest, $this->currentEmployee()), 403);

        $status = $this->approvals->approve($leaveRequest, $this->currentEmployee());

        return $this->redirectAfterDecision($request)
            ->with('success', $status === LeaveRequest::STATUS_APPROVED
                ? 'Pengajuan cuti disetujui (final).'
                : 'Pengajuan cuti disetujui atasan dan diteruskan ke HR.');
    }

    /** Tolak pada tahap saat ini; alasan penolakan wajib diisi. */
    public function reject(Request $request, int $id)
    {
        $leaveRequest = LeaveRequest::with('employee.supervisor')->findOrFail($id);

        if (! $leaveRequest->isPending()) {
            return back()->with('error', 'Hanya pengajuan cuti yang menunggu persetujuan yang bisa ditolak.');
        }

        if ($this->isHr() && $this->employeeId() === $leaveRequest->employee_id) {
            return back()->with('error', 'Anda tidak bisa memutuskan pengajuan cuti Anda sendiri.');
        }

        abort_unless(
            $this->approvals->canDecide($leaveRequest, $this->currentEmployee()), 403);

        $validated = $request->validate([
            'rejection_reason' => ['required', 'string', 'max:1000'],
        ]);

        $this->approvals->reject(
            $leaveRequest, $this->currentEmployee(), $validated['rejection_reason']);

        return $this->redirectAfterDecision($request)
            ->with('success', 'Pengajuan cuti ditolak.');
    }

    /** Dari kotak Persetujuan kembali ke sana, selain itu ke daftar cuti. */
    private function redirectAfterDecision(Request $request)
    {
        return $request->input('redirect_to') === 'approvals'
            ? redirect()->route('approvals.index')
            : redirect()->route('leave-requests.index');
    }

    /** Batalkan pengajuan pending oleh pemiliknya. */
    public function cancel(LeaveRequest $leaveRequest)
    {
        abort_unless($this->employeeId() === $leaveRequest->employee_id, 403);

        if (! $leaveRequest->isPending()) {
            return back()->with('error', 'Hanya pengajuan cuti yang menunggu persetujuan yang bisa dibatalkan.');
        }

        $leaveRequest->update(['status' => LeaveRequest::STATUS_CANCELLED]);

        return redirect()->route('leave-requests.index')->with('success', 'Pengajuan cuti dibatalkan.');
    }

    /**
     * Unduh lampiran cuti dari disk privat: pemilik, HR, atau atasan
     * langsung yang harus memutuskan pengajuan ini.
     */
    public function downloadAttachment(LeaveRequest $leaveRequest)
    {
        $leaveRequest->loadMissing('employee');
        abort_unless(
            $this->isHr()
                || $this->employeeId() === $leaveRequest->employee_id
                || $this->employeeId() === $leaveRequest->employee?->supervisor_id,
            403
        );

        abort_unless(
            $leaveRequest->attachment_path
                && Storage::disk(self::ATTACHMENT_DISK)->exists($leaveRequest->attachment_path),
            404
        );

        return Storage::disk(self::ATTACHMENT_DISK)->download(
            $leaveRequest->attachment_path,
            $leaveRequest->attachment_original_name ?: basename($leaveRequest->attachment_path)
        );
    }

    public function destroy(LeaveRequest $leaveRequest)
    {
        $this->authorizeOwnerOrHr($leaveRequest);

        if (! in_array($leaveRequest->status, [
            ...LeaveRequest::PENDING_STATUSES,
            LeaveRequest::STATUS_CANCELLED,
            LeaveRequest::STATUS_REJECTED,
        ], true)) {
            return back()->with('error', 'Pengajuan cuti yang sudah disetujui tidak bisa dihapus.');
        }

        $this->deleteAttachment($leaveRequest);
        $leaveRequest->delete();

        return redirect()->route('leave-requests.index')->with('success', 'Pengajuan cuti dihapus.');
    }

    /** @return array<string, mixed> */
    private function validatedLeaveData(Request $request): array
    {
        return $request->validate([
            'employee_id' => [
                Rule::requiredIf(fn () => $this->isHr()),
                'nullable', 'exists:employees,id',
            ],
            'leave_type' => ['required', Rule::in(array_keys(LeaveRequest::TYPES))],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'reason' => ['required', 'string', 'max:1000'],
            'attachment' => [
                'nullable', 'file', 'max:5120',
                'mimes:pdf,jpg,jpeg,png',
            ],
        ], [
            'end_date.after_or_equal' => 'Tanggal selesai tidak boleh sebelum tanggal mulai.',
            'attachment.max' => 'Lampiran maksimal 5 MB.',
            'attachment.mimes' => 'Lampiran harus berupa PDF, JPG, JPEG, atau PNG.',
        ]);
    }

    /** @return array{path: string, original_name: string}|null */
    private function storeAttachment(?UploadedFile $file): ?array
    {
        if (! $file) {
            return null;
        }

        return [
            'path' => $file->store(self::ATTACHMENT_FOLDER, self::ATTACHMENT_DISK),
            'original_name' => $file->getClientOriginalName(),
        ];
    }

    private function deleteAttachment(LeaveRequest $leaveRequest): void
    {
        if ($leaveRequest->attachment_path) {
            Storage::disk(self::ATTACHMENT_DISK)->delete($leaveRequest->attachment_path);
        }
    }

    private function authorizeOwnerOrHr(LeaveRequest $leaveRequest): void
    {
        abort_unless(
            $this->isHr() || $this->employeeId() === $leaveRequest->employee_id,
            403
        );
    }
}
