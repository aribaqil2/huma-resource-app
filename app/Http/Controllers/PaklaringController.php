<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\CurrentEmployee;
use App\Models\CompanySetting;
use App\Models\Employee;
use App\Services\AuditLogger;

/**
 * Surat keterangan kerja (paklaring) siap cetak dengan kop
 * perusahaan. Hanya HR atau karyawan pemilik surat.
 */
class PaklaringController extends Controller
{
    use CurrentEmployee;

    public function __construct(private AuditLogger $audit) {}

    public function show(Employee $employee)
    {
        $actor = $this->currentEmployee();

        abort_unless($actor !== null
            && ($actor->isHr() || $actor->id === $employee->id), 403);

        $employee->load(['department', 'role']);

        $this->audit->log('viewed', $employee,
            "Paklaring {$employee->fullname} dibuka untuk dicetak",
            null, null, $actor);

        return view('employees.paklaring', [
            'company' => CompanySetting::current(),
            'employee' => $employee,
        ]);
    }
}
