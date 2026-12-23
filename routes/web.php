<?php

use App\Http\Controllers\ApprovalController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\CompanySettingController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DepartmentController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\EmployeeDocumentController;
use App\Http\Controllers\EmployeeImportController;
use App\Http\Controllers\HolidayController;
use App\Http\Controllers\LeaveRequestController;
use App\Http\Controllers\OrganizationController;
use App\Http\Controllers\OvertimeRequestController;
use App\Http\Controllers\PayrollController;
use App\Http\Controllers\PayrollPeriodController;
use App\Http\Controllers\PresenceController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\TaskController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect()->route('login');
});

// Gerbang kasar per role; lingkup data (tim/diri) dan tahap approval
// diperiksa controller/service lewat izin & relasi atasan (Fase 3).
$allRoles = ['role:HR,Developer,Manager,Data Entry'];
$hrOnly = ['role:HR'];

Route::middleware('auth')->group(function () use ($allRoles, $hrOnly) {
    Route::get('/dashboard', [DashboardController::class, 'index'])
        ->name('dashboard')->middleware($allRoles);
    Route::get('/dashboard/presence', [DashboardController::class, 'presence']);

    // Struktur organisasi & kotak persetujuan: semua karyawan login.
    Route::get('/organization', [OrganizationController::class, 'index'])
        ->name('organization.index')->middleware($allRoles);
    Route::get('/approvals', [ApprovalController::class, 'index'])
        ->name('approvals.index')->middleware($allRoles);

    // Audit log: HR saja, hanya dibaca (tanpa route ubah/hapus).
    Route::get('/audit-logs', [AuditLogController::class, 'index'])
        ->name('audit-logs.index')->middleware($hrOnly);

    // Karyawan: daftar/detail mengikuti lingkup tim; kelola & impor HR.
    // Route impor didefinisikan sebelum resource agar tidak tertangkap
    // employees/{employee}.
    Route::get('/employees/import', [EmployeeImportController::class, 'index'])
        ->name('employees.import')->middleware($hrOnly);
    Route::post('/employees/import', [EmployeeImportController::class, 'store'])
        ->name('employees.import.store')->middleware($hrOnly);
    Route::get('/employees/import/template', [EmployeeImportController::class, 'template'])
        ->name('employees.import.template')->middleware($hrOnly);
    // Resource HR didaftarkan dulu agar employees/create tidak
    // tertangkap route show employees/{employee}.
    Route::resource('/employees', EmployeeController::class)
        ->except(['index', 'show'])->middleware($hrOnly);
    Route::resource('/employees', EmployeeController::class)
        ->only(['index', 'show'])->middleware($allRoles);

    // Dokumen pribadi karyawan: HR atau pemilik (diperiksa controller).
    Route::post('/employees/{employee}/documents', [EmployeeDocumentController::class, 'store'])
        ->name('employees.documents.store')->middleware($allRoles);
    Route::get('/employee-documents/{document}/download', [EmployeeDocumentController::class, 'download'])
        ->name('employee-documents.download')->middleware($allRoles);
    Route::delete('/employee-documents/{document}', [EmployeeDocumentController::class, 'destroy'])
        ->name('employee-documents.destroy')->middleware($allRoles);

    // Departments & roles (termasuk matriks izin): HR saja.
    Route::resource('/departments', DepartmentController::class)->middleware($hrOnly);
    Route::resource('/roles', RoleController::class)->middleware($hrOnly);

    // Presence (check-in/check-out sebelum resource agar tidak
    // tertangkap route show presences/{presence}).
    Route::post('/presences/check-in', [PresenceController::class, 'checkIn'])
        ->name('presences.check-in')->middleware($allRoles);
    Route::post('/presences/check-out', [PresenceController::class, 'checkOut'])
        ->name('presences.check-out')->middleware($allRoles);
    Route::resource('/presences', PresenceController::class)->middleware($allRoles);

    // Holidays (HR only).
    Route::resource('/holidays', HolidayController::class)
        ->only(['index', 'store', 'destroy'])
        ->middleware($hrOnly);

    // Payroll: HR semua, karyawan hanya slipnya sendiri.
    Route::resource('/payrolls', PayrollController::class)->middleware($allRoles);

    // Payroll periods and company profile (HR only).
    Route::resource('/payroll-periods', PayrollPeriodController::class)
        ->only(['index', 'create', 'store', 'show'])
        ->middleware($hrOnly);
    Route::post('/payroll-periods/{payrollPeriod}/generate', [PayrollPeriodController::class, 'generate'])
        ->name('payroll-periods.generate')->middleware($hrOnly);
    Route::post('/payroll-periods/{payrollPeriod}/approve', [PayrollPeriodController::class, 'approve'])
        ->name('payroll-periods.approve')->middleware($hrOnly);
    Route::post('/payroll-periods/{payrollPeriod}/mark-paid', [PayrollPeriodController::class, 'markPaid'])
        ->name('payroll-periods.mark-paid')->middleware($hrOnly);
    Route::get('/company-settings', [CompanySettingController::class, 'edit'])
        ->name('company-settings.edit')->middleware($hrOnly);
    Route::put('/company-settings', [CompanySettingController::class, 'update'])
        ->name('company-settings.update')->middleware($hrOnly);

    // Overtime: approve/reject berjenjang (atasan lalu HR), otorisasi
    // tahap diperiksa ApprovalService.
    Route::resource('/overtime', OvertimeRequestController::class)
        ->only(['index', 'create', 'store', 'destroy'])
        ->middleware($allRoles);
    Route::post('/overtime/{overtime}/approve', [OvertimeRequestController::class, 'approve'])
        ->name('overtime.approve')->middleware($allRoles);
    Route::post('/overtime/{overtime}/reject', [OvertimeRequestController::class, 'reject'])
        ->name('overtime.reject')->middleware($allRoles);

    // Leave requests: confirm/reject berjenjang seperti lembur.
    Route::resource('/leave-requests', LeaveRequestController::class)
        ->except(['show'])
        ->middleware($allRoles);
    Route::post('/leave-requests/confirm/{id}', [LeaveRequestController::class, 'confirm'])
        ->name('leave-requests.confirm')->middleware($allRoles);
    Route::post('/leave-requests/reject/{id}', [LeaveRequestController::class, 'reject'])
        ->name('leave-requests.reject')->middleware($allRoles);
    Route::post('/leave-requests/{leaveRequest}/cancel', [LeaveRequestController::class, 'cancel'])
        ->name('leave-requests.cancel')->middleware($allRoles);
    Route::get('/leave-requests/{leaveRequest}/attachment', [LeaveRequestController::class, 'downloadAttachment'])
        ->name('leave-requests.download-attachment')->middleware($allRoles);

    // Tasks.
    Route::resource('/tasks', TaskController::class)->middleware($allRoles);
    Route::post('/tasks/{task}/start', [TaskController::class, 'start'])
        ->name('tasks.start')->middleware($allRoles);
    Route::post('/tasks/{task}/submit', [TaskController::class, 'submit'])
        ->name('tasks.submit')->middleware($allRoles);
    Route::post('/tasks/{task}/review', [TaskController::class, 'review'])
        ->name('tasks.review')->middleware($allRoles);
    Route::get('/tasks/{task}/submissions/{submission}/download', [TaskController::class, 'downloadSubmission'])
        ->name('tasks.submissions.download')->middleware($allRoles);
});

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';
