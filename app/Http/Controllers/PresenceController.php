<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\CurrentEmployee;
use App\Models\Employee;
use App\Models\Presence;
use App\Services\PresenceService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PresenceController extends Controller
{
    use CurrentEmployee;

    public function __construct(private PresenceService $presenceService) {}

    public function index(Request $request)
    {
        $validated = $request->validate([
            'month' => ['nullable', 'date_format:Y-m'],
            'employee_id' => ['nullable', 'integer', 'exists:employees,id'],
        ]);

        $isHr = $this->isHr();
        $month = $validated['month'] ?? now()->format('Y-m');
        $monthStart = Carbon::createFromFormat('Y-m', $month)->startOfMonth();
        // Lingkup: HR semua, Manager tim + diri, selain itu diri.
        // Filter karyawan di luar lingkup menghasilkan daftar kosong,
        // bukan kebocoran data tim lain.
        $visibleIds = $this->visibleEmployeeIds('presence.view_team');
        $canFilterEmployees = $visibleIds === null || count($visibleIds) > 1;
        $employeeId = $canFilterEmployees
            ? ($validated['employee_id'] ?? null)
            : $this->employeeId();

        $presences = Presence::with('employee')
            ->whereBetween('date', [$monthStart->toDateString(), $monthStart->copy()->endOfMonth()->toDateString()])
            ->when($visibleIds !== null,
                fn ($query) => $query->whereIn('employee_id', $visibleIds))
            ->when($employeeId, fn ($query) => $query->where('employee_id', $employeeId))
            ->orderByDesc('date')
            ->orderByDesc('checked_in_at')
            ->get();

        $recap = $presences
            ->groupBy('employee_id')
            ->map(fn ($rows) => [
                'employee' => $rows->first()->employee,
                'present_count' => $rows->whereIn('status', [Presence::STATUS_PRESENT, Presence::STATUS_LATE])->count(),
                'late_count' => $rows->where('status', Presence::STATUS_LATE)->count(),
                'total_late_minutes' => (int) $rows->sum('late_minutes'),
                'total_work_minutes' => (int) $rows->sum('work_minutes'),
            ])
            ->sortBy(fn ($row) => $row['employee']?->fullname)
            ->values();

        $todayPresence = Presence::where('employee_id', $this->employeeId())
            ->whereDate('date', now()->toDateString())
            ->first();
        $employees = $canFilterEmployees
            ? Employee::query()
                ->when($visibleIds !== null,
                    fn ($query) => $query->whereIn('id', $visibleIds))
                ->orderBy('fullname')->get()
            : collect();

        return view('presences.index', compact(
            'presences', 'recap', 'todayPresence', 'employees', 'isHr', 'month', 'employeeId'
        ) + ['canFilterEmployees' => $canFilterEmployees]);
    }

    public function checkIn(Request $request)
    {
        $validated = $request->validate([
            'location_type' => ['nullable', Rule::in(array_keys(Presence::LOCATIONS))],
            'notes' => ['nullable', 'string', 'max:1000'],
            'latitude' => ['nullable', 'string', 'max:50'],
            'longitude' => ['nullable', 'string', 'max:50'],
        ]);

        $employee = Employee::findOrFail($this->employeeId());
        $presence = $this->presenceService->checkIn(
            $employee,
            $validated['location_type'] ?? Presence::LOCATION_OFFICE,
            $validated['notes'] ?? null,
            null,
            [
                'latitude' => $validated['latitude'] ?? null,
                'longitude' => $validated['longitude'] ?? null,
            ],
        );

        $message = $presence->status === Presence::STATUS_LATE
            ? "Check in berhasil, Anda terlambat {$presence->late_minutes} menit."
            : 'Check in berhasil. Selamat bekerja.';

        return redirect()->route('presences.index')->with('success', $message);
    }

    public function checkOut(Request $request)
    {
        $employee = Employee::findOrFail($this->employeeId());
        $presence = $this->presenceService->checkOut($employee);

        return redirect()->route('presences.index')
            ->with('success', "Check out berhasil. Durasi kerja hari ini {$presence->workDurationLabel()}.");
    }

    public function create()
    {
        if (! $this->isHr()) {
            return redirect()->route('presences.index')
                ->with('info', 'Gunakan tombol Check In / Check Out untuk mencatat presensi hari ini.');
        }

        $employees = Employee::orderBy('fullname')->get();

        return view('presences.create', compact('employees'));
    }

    public function store(Request $request)
    {
        // Karyawan biasa: store lama sekarang berarti check in hari ini.
        if (! $this->isHr()) {
            return $this->checkIn($request);
        }

        $validated = $request->validate($this->manualRules());

        $this->presenceService->manualRecord($validated);

        return redirect()->route('presences.index')
            ->with('success', 'Presensi manual berhasil dicatat.');
    }

    public function show(Presence $presence)
    {
        $this->authorizeOwnerOrHr($presence);

        return redirect()->route('presences.index');
    }

    public function edit(Presence $presence)
    {
        $this->authorizeOwnerOrHr($presence);
        $employees = $this->isHr()
            ? Employee::orderBy('fullname')->get()
            : collect();

        return view('presences.edit', compact('presence', 'employees'));
    }

    public function update(Request $request, Presence $presence)
    {
        $this->authorizeOwnerOrHr($presence);

        $validated = $request->validate($this->manualRules(
            employeeRequired: $this->isHr()
        ));

        // Karyawan biasa tidak bisa memindahkan presensinya ke orang lain.
        if (! $this->isHr()) {
            $validated['employee_id'] = $this->employeeId();
        }

        // Status yang tidak diubah dihitung ulang dari jam masuk/pulang;
        // status yang diganti HR/owner dianggap dipaksa manual.
        if (($validated['status'] ?? null) === $presence->status) {
            $validated['status'] = null;
        }

        $this->presenceService->updateRecord($presence, $validated);

        return redirect()->route('presences.index')
            ->with('success', 'Presensi berhasil diperbarui.');
    }

    public function destroy(Presence $presence)
    {
        $this->authorizeOwnerOrHr($presence);
        $presence->delete();

        return redirect()->route('presences.index')
            ->with('success', 'Presensi berhasil dihapus.');
    }

    private function manualRules(bool $employeeRequired = true): array
    {
        return [
            'employee_id' => [$employeeRequired ? 'required' : 'nullable', 'exists:employees,id'],
            'date' => ['required', 'date'],
            'checked_in_at' => ['nullable', 'date'],
            'checked_out_at' => ['nullable', 'date', 'after:checked_in_at'],
            'status' => ['nullable', Rule::in(array_keys(Presence::STATUSES))],
            'location_type' => ['nullable', Rule::in(array_keys(Presence::LOCATIONS))],
            'notes' => ['nullable', 'string', 'max:1000'],
            'latitude' => ['nullable', 'string', 'max:50'],
            'longitude' => ['nullable', 'string', 'max:50'],
        ];
    }

    private function authorizeOwnerOrHr(Presence $presence): void
    {
        abort_unless(
            $this->isHr() || $this->employeeId() === $presence->employee_id,
            403
        );
    }
}
