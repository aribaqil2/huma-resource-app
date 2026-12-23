<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\CurrentEmployee;
use App\Models\Employee;
use App\Models\OvertimeRequest;
use App\Services\ApprovalService;
use App\Services\OvertimeCalculator;
use App\Services\WorkCalendarService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class OvertimeRequestController extends Controller
{
    use CurrentEmployee;

    public function __construct(
        private WorkCalendarService $calendar,
        private OvertimeCalculator $calculator,
        private ApprovalService $approvals,
    ) {}

    public function index(Request $request)
    {
        $filters = [
            'month' => $request->input('month'),
            'status' => $request->input('status'),
        ];

        // Lingkup data: HR semua, Manager tim + diri, selain itu diri.
        $visibleIds = $this->visibleEmployeeIds('overtime.view_team');
        $overtimeRequests = OvertimeRequest::with([
            'employee.supervisor', 'approver', 'supervisorApprover', 'hrApprover',
        ])
            ->when($visibleIds !== null,
                fn ($query) => $query->whereIn('employee_id', $visibleIds))
            ->when(
                $filters['month'] && preg_match('/^\d{4}-\d{2}$/', $filters['month']),
                fn ($query) => $query
                    ->whereYear('date', substr($filters['month'], 0, 4))
                    ->whereMonth('date', substr($filters['month'], 5, 2))
            )
            ->when(
                $filters['status'] && array_key_exists($filters['status'], OvertimeRequest::STATUSES),
                fn ($query) => $query->where('status', $filters['status'])
            )
            ->orderByDesc('date')
            ->orderByDesc('start_time')
            ->get();

        return view('overtime.index', [
            'overtimeRequests' => $overtimeRequests,
            'filters' => $filters,
            'statuses' => OvertimeRequest::STATUSES,
            'isHr' => $this->isHr(),
            'showEmployeeColumn' => $this->isHr()
                || $this->hasPermission('overtime.view_team'),
            'canDecideIds' => $overtimeRequests
                ->filter(fn (OvertimeRequest $overtime) => $this->approvals
                    ->canDecide($overtime, $this->currentEmployee()))
                ->pluck('id')->all(),
            'currentEmployeeId' => $this->employeeId(),
        ]);
    }

    public function create()
    {
        return view('overtime.create', [
            'employees' => $this->isHr()
                ? Employee::working()->orderBy('fullname')->get()
                : collect(),
            'isHr' => $this->isHr(),
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'employee_id' => [
                Rule::requiredIf(fn () => $this->isHr()),
                'nullable', 'exists:employees,id',
            ],
            'date' => ['required', 'date'],
            'start_time' => ['required', 'date_format:H:i,H:i:s'],
            'end_time' => ['required', 'date_format:H:i,H:i:s'],
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        // Karyawan biasa hanya bisa mengajukan lembur untuk dirinya sendiri.
        $employeeId = $this->isHr() ? (int) $validated['employee_id'] : $this->employeeId();
        $date = Carbon::parse($validated['date'])->toDateString();
        $startMinutes = $this->minutesOfDay($validated['start_time']);
        $endMinutes = $this->minutesOfDay($validated['end_time']);

        if ($endMinutes <= $startMinutes) {
            throw ValidationException::withMessages([
                'end_time' => 'Jam selesai harus setelah jam mulai. Lembur melewati '
                    .'tengah malam belum didukung; pisahkan menjadi dua pengajuan '
                    .'pada tanggal masing-masing.',
            ]);
        }

        $hours = round(($endMinutes - $startMinutes) / 60, 2);
        $isHolidayOrRestDay = ! $this->calendar->isWorkday($date);
        $maxHours = $this->calculator->maxHours($isHolidayOrRestDay);

        if ($hours > $maxHours) {
            $dayLabel = $isHolidayOrRestDay ? 'hari libur/istirahat' : 'hari kerja';

            throw ValidationException::withMessages([
                'end_time' => "Lembur pada {$dayLabel} maksimal "
                    .rtrim(rtrim(number_format($maxHours, 2, ',', '.'), '0'), ',')
                    .' jam per hari.',
            ]);
        }

        $this->assertNoOverlap($employeeId, $date, $startMinutes, $endMinutes);

        $employee = Employee::findOrFail($employeeId);

        OvertimeRequest::create([
            'employee_id' => $employeeId,
            'date' => $date,
            'start_time' => $validated['start_time'],
            'end_time' => $validated['end_time'],
            'hours' => $hours,
            'reason' => $validated['reason'],
            'status' => $this->approvals->initialStatus($employee),
            'amount' => 0,
        ]);

        return redirect()->route('overtime.index')
            ->with('success', 'Pengajuan lembur dibuat dan menunggu persetujuan.');
    }

    /**
     * Setujui satu tahap: atasan langsung pada tahap atasan, HR pada
     * tahap final (nominal dihitung saat final). Pengaju tidak pernah
     * bisa menyetujui lemburnya sendiri, termasuk bila ia HR.
     */
    public function approve(Request $request, OvertimeRequest $overtime)
    {
        $overtime->loadMissing('employee.supervisor');

        if (! $overtime->isPending()) {
            return back()->with('error', 'Hanya pengajuan lembur yang menunggu persetujuan yang bisa disetujui.');
        }

        if ($this->isHr() && $this->employeeId() === $overtime->employee_id) {
            return back()->with('error', 'Anda tidak bisa menyetujui pengajuan lembur Anda sendiri. '
                .'Minta atasan/HR lain untuk menyetujuinya.');
        }

        abort_unless(
            $this->approvals->canDecide($overtime, $this->currentEmployee()), 403);

        $status = $this->approvals->approve($overtime, $this->currentEmployee());

        return $this->redirectAfterDecision($request)
            ->with('success', $status === OvertimeRequest::STATUS_APPROVED
                ? 'Pengajuan lembur disetujui (final).'
                : 'Pengajuan lembur disetujui atasan dan diteruskan ke HR.');
    }

    /** Tolak pada tahap saat ini; alasan penolakan wajib diisi. */
    public function reject(Request $request, OvertimeRequest $overtime)
    {
        $overtime->loadMissing('employee.supervisor');

        if (! $overtime->isPending()) {
            return back()->with('error', 'Hanya pengajuan lembur yang menunggu persetujuan yang bisa ditolak.');
        }

        if ($this->isHr() && $this->employeeId() === $overtime->employee_id) {
            return back()->with('error', 'Anda tidak bisa menolak pengajuan lembur Anda sendiri. '
                .'Batalkan pengajuan tersebut atau minta atasan/HR lain memprosesnya.');
        }

        abort_unless(
            $this->approvals->canDecide($overtime, $this->currentEmployee()), 403);

        $validated = $request->validate([
            'rejection_reason' => ['required', 'string', 'max:1000'],
        ]);

        $this->approvals->reject(
            $overtime, $this->currentEmployee(), $validated['rejection_reason']);

        return $this->redirectAfterDecision($request)
            ->with('success', 'Pengajuan lembur ditolak.');
    }

    /** Dari kotak Persetujuan kembali ke sana, selain itu ke daftar lembur. */
    private function redirectAfterDecision(Request $request)
    {
        return $request->input('redirect_to') === 'approvals'
            ? redirect()->route('approvals.index')
            : redirect()->route('overtime.index');
    }

    /**
     * Batalkan pengajuan pending milik sendiri (atau oleh HR). Baris
     * dipertahankan berstatus cancelled sebagai riwayat, bukan dihapus.
     */
    public function destroy(OvertimeRequest $overtime)
    {
        abort_unless(
            $this->isHr() || $this->employeeId() === $overtime->employee_id,
            403
        );

        if (! $overtime->isPending()) {
            return back()->with('error', 'Hanya pengajuan lembur yang menunggu persetujuan yang bisa dibatalkan.');
        }

        $overtime->update(['status' => OvertimeRequest::STATUS_CANCELLED]);

        return redirect()->route('overtime.index')->with('success', 'Pengajuan lembur dibatalkan.');
    }

    /** Cegah tumpang tindih dengan pengajuan pending/approved di tanggal sama. */
    private function assertNoOverlap(int $employeeId, string $date, int $startMinutes, int $endMinutes): void
    {
        $overlaps = OvertimeRequest::query()
            ->where('employee_id', $employeeId)
            ->whereDate('date', $date)
            ->whereIn('status', [...OvertimeRequest::PENDING_STATUSES, OvertimeRequest::STATUS_APPROVED])
            ->get()
            ->contains(fn (OvertimeRequest $existing) => $startMinutes < $this->minutesOfDay($existing->end_time)
                && $endMinutes > $this->minutesOfDay($existing->start_time));

        if ($overlaps) {
            throw ValidationException::withMessages([
                'start_time' => 'Jam lembur tumpang tindih dengan pengajuan lembur lain '
                    .'pada tanggal yang sama.',
            ]);
        }
    }

    private function minutesOfDay(string $time): int
    {
        [$hour, $minute] = array_map('intval', explode(':', substr($time, 0, 5)));

        return $hour * 60 + $minute;
    }
}
