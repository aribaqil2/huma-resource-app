<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\CurrentEmployee;
use App\Services\ApprovalService;

/**
 * Kotak Persetujuan: cuti & lembur yang menunggu keputusan pengguna
 * saat ini (atasan langsung pada tahap atasan, HR pada tahap final).
 * Aksi setujui/tolak tetap lewat route cuti/lembur yang sama.
 */
class ApprovalController extends Controller
{
    use CurrentEmployee;

    public function index(ApprovalService $approvals)
    {
        $actor = $this->currentEmployee();
        abort_unless($actor !== null, 403);

        $pending = $approvals->pendingFor($actor);

        return view('approvals.index', [
            'leaveRequests' => $pending['leaveRequests'],
            'overtimeRequests' => $pending['overtimeRequests'],
            'loans' => $pending['loans'] ?? collect(),
            'reimbursements' => $pending['reimbursements'] ?? collect(),
            'isHr' => $this->isHr(),
        ]);
    }
}
