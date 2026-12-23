<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\Employee;
use App\Models\Payroll;
use App\Models\Presence;
use App\Models\Task;

class DashboardController extends Controller
{
    public function index()
    {
        $employee = Employee::count();
        $department = Department::count();
        $payroll = Payroll::count();

        // Kehadiran dihitung dari status hadir dan terlambat; HR melihat
        // semua karyawan, karyawan biasa hanya kehadiran dan tugasnya.
        $presence = Presence::whereIn('status', [Presence::STATUS_PRESENT, Presence::STATUS_LATE])
            ->when(session('role') != 'HR', fn ($query) => $query
                ->where('employee_id', session('employee_id')))
            ->count();

        $tasks = session('role') == 'HR'
            ? Task::all()
            : Task::whereHas('employee', function ($query) {
                $query->where('id', session('employee_id'));
            })->get();

        return view('dashboard.index', compact('employee', 'department', 'payroll', 'presence', 'tasks'));
    }

    /** Data grafik kehadiran (hadir + terlambat) per bulan tahun ini. */
    public function presence()
    {
        $data = Presence::whereIn('status', [Presence::STATUS_PRESENT, Presence::STATUS_LATE])
            ->whereYear('date', date('Y'))
            ->when(session('role') != 'HR', fn ($query) => $query
                ->where('employee_id', session('employee_id')))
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
