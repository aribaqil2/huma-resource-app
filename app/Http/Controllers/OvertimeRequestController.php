<?php

namespace App\Http\Controllers;

use App\Models\CompanySetting;
use App\Models\Employee;
use App\Models\OvertimeRequest;
use App\Services\OvertimeCalculator;
use App\Services\WorkCalendarService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class OvertimeRequestController extends Controller
{
    public function __construct(
        private WorkCalendarService $calendar,
        private OvertimeCalculator $calculator,
    ) {}

    public function index(Request $request)
    {
        $filters = [
            'month' => $request->input('month'),
            'status' => $request->input('status'),
        ];

        $overtimeRequests = OvertimeRequest::with(['employee', 'approver'])
            ->when(! $this->isHr(), fn ($query) => $query->where('employee_id', $this->employeeId()))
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
            'currentEmployeeId' => $this->employeeId(),
        ]);
    }

    public function create()
    {
        return view('overtime.create', [
            'employees' => $this->isHr()
                ? Employee::whereRaw('LOWER(status) = ?', ['active'])->orderBy('fullname')->get()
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

        OvertimeRequest::create([
            'employee_id' => $employeeId,
            'date' => $date,
            'start_time' => $validated['start_time'],
            'end_time' => $validated['end_time'],
            'hours' => $hours,
            'reason' => $validated['reason'],
            'status' => OvertimeRequest::STATUS_PENDING,
            'amount' => 0,
        ]);

        return redirect()->route('overtime.index')
            ->with('success', 'Pengajuan lembur dibuat dan menunggu persetujuan HR.');
    }

    /**
     * Setujui lembur (HR saja, dijaga middleware route). Pengaju tidak
     * pernah bisa menyetujui lemburnya sendiri, termasuk bila ia HR;
     * pengajuan HR harus disetujui HR lain.
     */
    public function approve(OvertimeRequest $overtime)
    {
        if ($overtime->status !== OvertimeRequest::STATUS_PENDING) {
            return back()->with('error', 'Hanya pengajuan lembur yang menunggu persetujuan yang bisa disetujui.');
        }

        if ($this->employeeId() === $overtime->employee_id) {
            return back()->with('error', 'Anda tidak bisa menyetujui pengajuan lembur Anda sendiri. '
                .'Minta HR lain untuk menyetujuinya.');
        }

        $company = CompanySetting::current();
        $employee = $overtime->employee;

        $overtime->update([
            'status' => OvertimeRequest::STATUS_APPROVED,
            'amount' => $this->calculator->calculate(
                monthlyWageBase: $employee->bpjsBase(),
                hours: (float) $overtime->hours,
                isHolidayOrRestDay: ! $this->calendar->isWorkday($overtime->date, $company),
                workDaysPerWeek: (int) $company->work_days_per_week,
            ),
            'approved_by' => $this->employeeId(),
            'approved_at' => now(),
            'rejection_reason' => null,
        ]);

        return redirect()->route('overtime.index')->with('success', 'Pengajuan lembur disetujui.');
    }

    /** Tolak lembur (HR saja); alasan penolakan wajib diisi. */
    public function reject(Request $request, OvertimeRequest $overtime)
    {
        if ($overtime->status !== OvertimeRequest::STATUS_PENDING) {
            return back()->with('error', 'Hanya pengajuan lembur yang menunggu persetujuan yang bisa ditolak.');
        }

        if ($this->employeeId() === $overtime->employee_id) {
            return back()->with('error', 'Anda tidak bisa menolak pengajuan lembur Anda sendiri. '
                .'Batalkan pengajuan tersebut atau minta HR lain memprosesnya.');
        }

        $validated = $request->validate([
            'rejection_reason' => ['required', 'string', 'max:1000'],
        ]);

        $overtime->update([
            'status' => OvertimeRequest::STATUS_REJECTED,
            'rejection_reason' => $validated['rejection_reason'],
        ]);

        return redirect()->route('overtime.index')->with('success', 'Pengajuan lembur ditolak.');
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

        if ($overtime->status !== OvertimeRequest::STATUS_PENDING) {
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
            ->whereIn('status', [OvertimeRequest::STATUS_PENDING, OvertimeRequest::STATUS_APPROVED])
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

    private function employeeId(): ?int
    {
        $id = session('employee_id');

        return $id === null ? null : (int) $id;
    }

    private function isHr(): bool
    {
        return session('role') === 'HR';
    }
}
