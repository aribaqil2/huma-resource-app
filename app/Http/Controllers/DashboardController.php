<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\CurrentEmployee;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Payroll;
use App\Models\Presence;
use App\Models\PayrollPeriod;
use App\Models\Task;
use App\Services\AnnouncementService;
use App\Services\AssetService;
use App\Services\LeaveService;
use App\Services\ApprovalService;

class DashboardController extends Controller
{
    use CurrentEmployee;

    public function index(
        ApprovalService $approvals,
        AnnouncementService $announcements,
        AssetService $assets,
        LeaveService $leave,
    )
    {
        $employee = Employee::count();
        $department = Department::count();
        $payroll = Payroll::count();

        // Kehadiran dihitung dari status hadir dan terlambat dalam
        // lingkup pengguna: HR semua, Manager tim + diri, selain itu diri.
        $presenceIds = $this->visibleEmployeeIds('presence.view_team');
        $presence = Presence::whereIn('status', [Presence::STATUS_PRESENT, Presence::STATUS_LATE])
            ->when($presenceIds !== null,
                fn ($query) => $query->whereIn('employee_id', $presenceIds))
            ->count();

        $taskIds = $this->visibleEmployeeIds('tasks.view_team');
        $tasks = Task::with('employee')
            ->when($taskIds !== null,
                fn ($query) => $query->whereIn('assigned_to', $taskIds))
            ->latest()
            ->get();

        // Peringatan kontrak/masa percobaan hanya untuk HR.
        $contractWarnings = collect();
        $probationWarnings = collect();
        if ($this->isHr()) {
            $contractWarnings = Employee::working()
                ->whereNotNull('contract_end_date')
                ->whereBetween('contract_end_date', [
                    now()->toDateString(),
                    now()->addDays(30)->toDateString(),
                ])
                ->orderBy('contract_end_date')
                ->get();
            $probationWarnings = Employee::query()
                ->where('status', Employee::STATUS_PROBATION)
                ->whereNotNull('probation_end_date')
                ->whereBetween('probation_end_date', [
                    now()->toDateString(),
                    now()->addDays(14)->toDateString(),
                ])
                ->orderBy('probation_end_date')
                ->get();
        }

        $me = $this->currentEmployee();
        $pendingApprovals = $me ? $approvals->pendingCountFor($me) : 0;

        // Fase 5: ringkasan per peran. Data gaji orang lain tidak
        // pernah masuk dashboard non-HR; total payroll hanya HR.
        $importantAnnouncements = $me
            ? $announcements->unreadFor($me)
                ->where(fn ($q) => $q->where('pinned', true)
                    ->orWhere('category', 'darurat'))
                ->latest('publish_at')->limit(5)->get()
            : collect();
        $myOpenTasks = $me ? Task::where('assigned_to', $me->id)
            ->where('status', '!=', Task::STATUS_DONE)->count() : 0;
        $leaveBalance = $me ? $leave->balance($me) : null;
        $lastPayslip = $me ? Payroll::where('employee_id', $me->id)
            ->latest('pay_date')->first() : null;
        $myAssets = $me ? $assets->myAssets($me) : collect();
        $teamCount = $me && ! $this->isHr() ? count($me->teamMemberIds()) : 0;
        $overdueAssets = $this->isHr() ? $assets->overdueAssignments() : collect();
        $activeEmployees = Employee::working()->count();
        $presenceToday = Presence::whereDate('date', now()->toDateString())
            ->whereIn('status', [Presence::STATUS_PRESENT, Presence::STATUS_LATE])
            ->when($presenceIds !== null,
                fn ($query) => $query->whereIn('employee_id', $presenceIds))
            ->count();
        $lastPeriod = $this->isHr()
            ? PayrollPeriod::latest('year')->latest('month')->first() : null;
        $lastPeriodNetTotal = $lastPeriod
            ? (float) $lastPeriod->payrolls()->sum('net_salary') : null;

        return view('dashboard.index', compact(
            'employee', 'department', 'payroll', 'presence', 'tasks',
            'contractWarnings', 'probationWarnings', 'pendingApprovals',
            'importantAnnouncements', 'myOpenTasks', 'leaveBalance',
            'lastPayslip', 'myAssets', 'teamCount', 'overdueAssets',
            'activeEmployees', 'presenceToday', 'lastPeriod',
            'lastPeriodNetTotal'
        ));
    }

    /** Data grafik kehadiran (hadir + terlambat) per bulan tahun ini. */
    public function presence()
    {
        $visibleIds = $this->visibleEmployeeIds('presence.view_team');

        $data = Presence::whereIn('status', [Presence::STATUS_PRESENT, Presence::STATUS_LATE])
            ->whereYear('date', date('Y'))
            ->when($visibleIds !== null,
                fn ($query) => $query->whereIn('employee_id', $visibleIds))
            ->selectRaw('MONTH(date) as month, COUNT(*) as total_present')
            ->groupBy('month')
            ->pluck('total_present', 'month');

        $monthlyData = [];
        for ($month = 1; $month <= 12; $month++) {
            $monthlyData[] = $data->get($month, 0);
        }

        return response()->json($monthlyData);
    }
}
