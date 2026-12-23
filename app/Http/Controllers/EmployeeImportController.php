<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\CurrentEmployee;
use App\Services\EmployeeImportService;
use Illuminate\Http\Request;

/** Impor karyawan dari CSV (HR saja) beserta template unduhannya. */
class EmployeeImportController extends Controller
{
    use CurrentEmployee;

    public function __construct(private EmployeeImportService $importer) {}

    public function index()
    {
        abort_unless($this->hasPermission('employees.import'), 403);

        return view('employees.import', ['report' => null]);
    }

    public function store(Request $request)
    {
        abort_unless($this->hasPermission('employees.import'), 403);

        $request->validate([
            'file' => ['required', 'file', 'max:2048', 'mimes:csv,txt'],
        ], [
            'file.max' => 'Berkas CSV maksimal 2 MB.',
            'file.mimes' => 'Berkas harus berupa CSV.',
        ]);

        $report = $this->importer->import(
            $request->file('file'),
            $this->currentEmployee(),
        );

        return view('employees.import', ['report' => $report]);
    }

    public function template()
    {
        abort_unless($this->hasPermission('employees.import'), 403);

        return response($this->importer->template(), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="template-impor-karyawan.csv"',
        ]);
    }
}
