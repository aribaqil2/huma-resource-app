<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\Presence;
use Carbon\Carbon;
use Illuminate\Http\Request;

class PresenceController extends Controller
{
    public function index()
    {
        if (session('role') == 'HR') {
            $presences = Presence::with('employee')->latest()->get();
        } else {
            $presences = Presence::with('employee')
                ->where('employee_id', session('employee_id'))
                ->latest()
                ->get();
        }

        return view('presences.index', compact('presences'));
    }

    public function create()
    {
        $employees = Employee::all();

        return view('presences.create', compact('employees'));
    }

    public function store(Request $request)
    {
        if (session('role') == 'HR') {
            $validated = $request->validate([
                'employee_id' => 'required|exists:employees,id',
                'check_in' => 'required',
                'check_out' => 'required',
                'date' => 'required|date',
                'status' => 'required|string',
                'latitude' => 'nullable',
                'longitude' => 'nullable',
            ]);

            Presence::create($validated);
        } else {
            Presence::create([
                'employee_id' => session('employee_id'),
                'check_in' => Carbon::now()->format('Y-m-d H:i:s'),
                'latitude' => $request->latitude,
                'longitude' => $request->longitude,
                'date' => Carbon::now()->format('Y-m-d'),
                'status' => 'present',
            ]);
        }

        return redirect()->route('presences.index')->with('success', 'Presence recorded successfully.');
    }

    public function edit(Presence $presence)
    {
        $this->authorizeOwnerOrHr($presence);
        $employees = Employee::all();

        return view('presences.edit', compact('presence', 'employees'));
    }

    public function update(Request $request, Presence $presence)
    {
        $this->authorizeOwnerOrHr($presence);

        $validated = $request->validate([
            'employee_id' => 'required|exists:employees,id',
            'check_in' => 'required',
            'check_out' => 'nullable',
            'date' => 'required|date',
            'status' => 'required|string',
            'latitude' => 'nullable',
            'longitude' => 'nullable',
        ]);

        // Karyawan biasa tidak bisa memindahkan presensinya ke orang lain.
        if (session('role') != 'HR') {
            $validated['employee_id'] = session('employee_id');
        }

        $presence->update($validated);

        return redirect()->route('presences.index')->with('success', 'Presence updated successfully.');
    }

    public function destroy(Presence $presence)
    {
        $this->authorizeOwnerOrHr($presence);
        $presence->delete();

        return redirect()->route('presences.index')->with('success', 'Presence deleted successfully.');
    }

    private function authorizeOwnerOrHr(Presence $presence): void
    {
        abort_unless(
            session('role') === 'HR' || (int) session('employee_id') === $presence->employee_id,
            403
        );
    }
}
