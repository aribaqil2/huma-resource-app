<?php

use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\TaskController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\DepartmentController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\PresenceController;
use App\Http\Controllers\PayrollController;
use App\Http\Controllers\PayrollPeriodController;
use App\Http\Controllers\CompanySettingController;
use App\Http\Controllers\LeaveRequestController;
use App\Models\Department;

Route::get('/', function () {
    return redirect()->route('login');
});

Route::middleware('auth')->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard')->middleware(['role:HR,Developer,Manager,Data Entry']);
    Route::get('/dashboard/presence', [DashboardController::class, 'presence']);
    //Handle employees
    Route::resource('/employees', EmployeeController::class)->middleware(['role:HR']);

    //Handle Departments
    Route::resource('/departments', DepartmentController::class)->middleware(['role:HR']);

    //handle roles
    Route::resource('/roles', RoleController::class)->middleware(['role:HR']);

    //handle presence
    Route::resource('/presences', PresenceController::class)->middleware(['role:HR,Developer,Manager,Data Entry']);

    //handle payroll
    Route::resource('/payrolls', PayrollController::class)->middleware(['role:HR,Developer,Manager,Data Entry']);

    //handle payroll periods and company profile (HR only)
    Route::resource('/payroll-periods', PayrollPeriodController::class)
        ->only(['index', 'create', 'store', 'show'])
        ->middleware(['role:HR']);
    Route::post('/payroll-periods/{payrollPeriod}/generate', [PayrollPeriodController::class, 'generate'])
        ->name('payroll-periods.generate')->middleware(['role:HR']);
    Route::post('/payroll-periods/{payrollPeriod}/approve', [PayrollPeriodController::class, 'approve'])
        ->name('payroll-periods.approve')->middleware(['role:HR']);
    Route::post('/payroll-periods/{payrollPeriod}/mark-paid', [PayrollPeriodController::class, 'markPaid'])
        ->name('payroll-periods.mark-paid')->middleware(['role:HR']);
    Route::get('/company-settings', [CompanySettingController::class, 'edit'])
        ->name('company-settings.edit')->middleware(['role:HR']);
    Route::put('/company-settings', [CompanySettingController::class, 'update'])
        ->name('company-settings.update')->middleware(['role:HR']);

    //handle leave-request
    Route::resource('/leave-requests', LeaveRequestController::class)->middleware(['role:HR,Developer,Manager,Data Entry']);
    Route::post('/leave-requests/confirm/{id}', [LeaveRequestController::class, 'confirm'])->name('leave-requests.confirm')->middleware(['role:HR']);
    Route::post('/leave-requests/reject/{id}', [LeaveRequestController::class, 'reject'])->name('leave-requests.reject')->middleware(['role:HR']);

    //Hande tasks
    Route::resource('/tasks', TaskController::class)->middleware(['role:HR,Developer,Manager,Data Entry']);
    Route::post('/tasks/{task}/start', [TaskController::class, 'start'])
        ->name('tasks.start')->middleware(['role:HR,Developer,Manager,Data Entry']);
    Route::post('/tasks/{task}/submit', [TaskController::class, 'submit'])
        ->name('tasks.submit')->middleware(['role:HR,Developer,Manager,Data Entry']);
    Route::post('/tasks/{task}/review', [TaskController::class, 'review'])
        ->name('tasks.review')->middleware(['role:HR,Developer,Manager,Data Entry']);
    Route::get('/tasks/{task}/submissions/{submission}/download', [TaskController::class, 'downloadSubmission'])
        ->name('tasks.submissions.download')->middleware(['role:HR,Developer,Manager,Data Entry']);
});

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';
