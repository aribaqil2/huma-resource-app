<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\CurrentEmployee;
use App\Models\AuditLog;
use App\Models\Employee;
use Illuminate\Http\Request;

/**
 * Audit log (HR saja): hanya dibaca dengan filter tanggal/pelaku/aksi.
 * Tidak ada route ubah/hapus untuk log.
 */
class AuditLogController extends Controller
{
    use CurrentEmployee;

    public function index(Request $request)
    {
        abort_unless($this->hasPermission('audit.view'), 403);

        $validated = $request->validate([
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
            'employee_id' => ['nullable', 'integer', 'exists:employees,id'],
            'action' => ['nullable', 'string', 'max:50'],
        ]);

        $logs = AuditLog::query()
            ->with(['employee', 'user'])
            ->when($validated['date_from'] ?? null,
                fn ($query, $date) => $query->whereDate('created_at', '>=', $date))
            ->when($validated['date_to'] ?? null,
                fn ($query, $date) => $query->whereDate('created_at', '<=', $date))
            ->when($validated['employee_id'] ?? null,
                fn ($query, $employeeId) => $query->where('employee_id', $employeeId))
            ->when($validated['action'] ?? null,
                fn ($query, $action) => $query->where('action', $action))
            ->latest('created_at')
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        return view('audit-logs.index', [
            'logs' => $logs,
            'filters' => $validated,
            'actions' => AuditLog::query()->distinct()->orderBy('action')
                ->pluck('action'),
            'employees' => Employee::orderBy('fullname')->get(['id', 'fullname']),
        ]);
    }
}
