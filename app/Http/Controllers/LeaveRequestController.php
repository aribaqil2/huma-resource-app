<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\LeaveRequest;
use Illuminate\Http\Request;

class LeaveRequestController extends Controller
{
    public function index()
    {
        if (session('role') == 'HR') {
            $LeaveRequests = LeaveRequest::all();
        } else {
            $LeaveRequests = LeaveRequest::where('employee_id', session('employee_id'))->get();
        }

        return view('leave-requests.index', compact('LeaveRequests'));
    }

    public function create()
    {
        $employees = Employee::all();

        return view('leave-requests.create', compact('employees'));
    }

    public function store(Request $request)
    {
        if (session('role') == 'HR') {
            $validated = $request->validate([
                'employee_id' => 'required|exists:employees,id',
                'leave_type' => 'required|string',
                'start_date' => 'required|date',
                'end_date' => 'required|date',
            ]);

            LeaveRequest::create(array_merge($validated, ['status' => 'pending']));
        } else {
            $validated = $request->validate([
                'leave_type' => 'required|string',
                'start_date' => 'required|date',
                'end_date' => 'required|date',
            ]);

            LeaveRequest::create(array_merge($validated, [
                'employee_id' => session('employee_id'),
                'status' => 'pending',
            ]));
        }

        return redirect()->route('leave-requests.index')->with('success', 'Leave request created successfully.');
    }

    public function edit(LeaveRequest $leaveRequest)
    {
        $this->authorizeOwnerOrHr($leaveRequest);
        $employees = Employee::all();

        return view('leave-requests.edit', compact('leaveRequest', 'employees'));
    }

    public function update(Request $request, LeaveRequest $leaveRequest)
    {
        $this->authorizeOwnerOrHr($leaveRequest);

        $validated = $request->validate([
            'employee_id' => 'required|exists:employees,id',
            'leave_type' => 'required|string',
            'start_date' => 'required|date',
            'end_date' => 'required|date',
        ]);

        // Karyawan biasa tidak bisa memindahkan pengajuan cutinya ke orang lain.
        if (session('role') != 'HR') {
            $validated['employee_id'] = session('employee_id');
        }

        $leaveRequest->update($validated);

        return redirect()->route('leave-requests.index')->with('success', 'Leave request updated successfully.');
    }

    public function confirm(int $id)
    {
        $leaveRequest = LeaveRequest::findOrFail($id);
        $leaveRequest->update(['status' => 'confirm']);

        return redirect()->route('leave-requests.index')->with('success', 'Leave request confirmed successfully.');
    }

    public function reject(int $id)
    {
        $leaveRequest = LeaveRequest::findOrFail($id);
        $leaveRequest->update(['status' => 'reject']);

        return redirect()->route('leave-requests.index')->with('success', 'Leave request rejected successfully.');
    }

    public function destroy(LeaveRequest $leaveRequest)
    {
        $this->authorizeOwnerOrHr($leaveRequest);
        $leaveRequest->delete();

        return redirect()->route('leave-requests.index')->with('success', 'Leave request deleted successfully.');
    }

    private function authorizeOwnerOrHr(LeaveRequest $leaveRequest): void
    {
        abort_unless(
            session('role') === 'HR' || (int) session('employee_id') === $leaveRequest->employee_id,
            403
        );
    }
}
