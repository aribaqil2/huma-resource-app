<?php

use App\Http\Controllers\AnnouncementController;
use App\Http\Controllers\BackupController;
use App\Http\Controllers\ApprovalController;
use App\Http\Controllers\AssetController;
use App\Http\Controllers\CompanyDocumentController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PerformanceController;
use App\Http\Controllers\ReimbursementController;
use App\Http\Controllers\BonusController;
use App\Http\Controllers\EmployeeLoanController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\CompanySettingController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DataExportController;
use App\Http\Controllers\DepartmentController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\EmployeeDocumentController;
use App\Http\Controllers\EmployeeImportController;
use App\Http\Controllers\HolidayController;
use App\Http\Controllers\JobApplicationController;
use App\Http\Controllers\JobOpeningController;
use App\Http\Controllers\LeaveRequestController;
use App\Http\Controllers\OnboardingController;
use App\Http\Controllers\OnboardingTemplateController;
use App\Http\Controllers\PaklaringController;
use App\Http\Controllers\PublicCareerController;
use App\Http\Controllers\OrganizationController;
use App\Http\Controllers\OvertimeRequestController;
use App\Http\Controllers\PayrollController;
use App\Http\Controllers\PayrollPeriodController;
use App\Http\Controllers\PayrollReportController;
use App\Http\Controllers\PayslipDeliveryController;
use App\Http\Controllers\TaxCertificateController;
use App\Http\Controllers\ThrPaymentController;
use App\Http\Controllers\PresenceController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\SecurityController;
use App\Http\Controllers\SystemStatusController;
use App\Http\Controllers\TaskController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect()->route('login');
});

// Pemeriksaan kesehatan publik (Fase 6D) untuk load balancer/
// monitoring: hanya status aplikasi + database, tanpa data sensitif.
Route::get('/health', HealthController::class)
    ->name('health')->middleware('throttle:60,1');

// Halaman karier publik tanpa login (Fase 6A): hanya lowongan
// published; lamaran dibatasi rate limit + honeypot di controller.
// Route terima-kasih didefinisikan sebelum karier/{opening}.
Route::get('/karier', [PublicCareerController::class, 'index'])
    ->name('careers.index');
Route::get('/karier/terima-kasih', [PublicCareerController::class, 'thanks'])
    ->name('careers.thanks');
Route::get('/karier/{opening}', [PublicCareerController::class, 'show'])
    ->name('careers.show');
Route::post('/karier/{opening}/lamar', [PublicCareerController::class, 'storeApplication'])
    ->name('careers.apply')->middleware('throttle:5,1');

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

    // THR: HR mengelola; slip THR HR/pemilik (diperiksa controller).
    Route::resource('/thr-payments', ThrPaymentController::class)
        ->only(['index', 'create', 'store', 'show'])
        ->parameters(['thr-payments' => 'thrPayment'])->middleware($hrOnly);
    Route::post('/thr-payments/{thrPayment}/generate', [ThrPaymentController::class, 'generate'])
        ->name('thr-payments.generate')->middleware($hrOnly);
    Route::post('/thr-payments/{thrPayment}/approve', [ThrPaymentController::class, 'approve'])
        ->name('thr-payments.approve')->middleware($hrOnly);
    Route::get('/thr-payments/{thrPayment}/items/{item}/slip', [ThrPaymentController::class, 'slip'])
        ->name('thr-payments.slip')->middleware($allRoles);

    // Bonus: HR membuat/menyetujui, karyawan melihat bonusnya sendiri.
    Route::resource('/bonuses', BonusController::class)
        ->only(['index', 'create', 'store'])->middleware($allRoles);
    Route::post('/bonuses/{bonus}/approve', [BonusController::class, 'approve'])
        ->name('bonuses.approve')->middleware($hrOnly);
    Route::post('/bonuses/{bonus}/reject', [BonusController::class, 'reject'])
        ->name('bonuses.reject')->middleware($hrOnly);

    // Kasbon: pengajuan karyawan, approval atasan lalu HR.
    Route::resource('/loans', EmployeeLoanController::class)
        ->only(['index', 'create', 'store', 'show'])->middleware($allRoles);
    Route::post('/loans/{loan}/approve', [EmployeeLoanController::class, 'approve'])
        ->name('loans.approve')->middleware($allRoles);
    Route::post('/loans/{loan}/reject', [EmployeeLoanController::class, 'reject'])
        ->name('loans.reject')->middleware($allRoles);
    Route::post('/loans/{loan}/cancel', [EmployeeLoanController::class, 'cancel'])
        ->name('loans.cancel')->middleware($allRoles);
    Route::post('/loans/{loan}/payoff', [EmployeeLoanController::class, 'payoff'])
        ->name('loans.payoff')->middleware($hrOnly);

    // Laporan payroll, rekap BPJS/PPh 21, ekspor transfer bank: HR.
    Route::get('/payroll-reports', [PayrollReportController::class, 'index'])
        ->name('payroll-reports.index')->middleware($hrOnly);
    Route::get('/payroll-reports/bpjs', [PayrollReportController::class, 'bpjs'])
        ->name('payroll-reports.bpjs')->middleware($hrOnly);
    Route::get('/payroll-reports/pph21', [PayrollReportController::class, 'incomeTax'])
        ->name('payroll-reports.pph21')->middleware($hrOnly);
    Route::get('/payroll-reports/pph21/csv', [PayrollReportController::class, 'incomeTaxCsv'])
        ->name('payroll-reports.pph21-csv')->middleware($hrOnly);
    Route::get('/payroll-reports/{payrollPeriod}', [PayrollReportController::class, 'show'])
        ->name('payroll-reports.show')->middleware($hrOnly);
    Route::get('/payroll-reports/{payrollPeriod}/csv', [PayrollReportController::class, 'periodCsv'])
        ->name('payroll-reports.csv')->middleware($hrOnly);
    Route::get('/payroll-reports/{payrollPeriod}/bank-export', [PayrollReportController::class, 'bankExport'])
        ->name('payroll-reports.bank-export')->middleware($hrOnly);
    Route::get('/payroll-reports/{payrollPeriod}/bpjs-csv', [PayrollReportController::class, 'bpjsCsv'])
        ->name('payroll-reports.bpjs-csv')->middleware($hrOnly);

    // Bukti potong tahunan: HR/pemilik; data manual sebelum aplikasi HR.
    Route::get('/tax-certificates', [TaxCertificateController::class, 'index'])
        ->name('tax-certificates.index')->middleware($allRoles);
    Route::get('/tax-certificates/{employee}/{year}', [TaxCertificateController::class, 'show'])
        ->name('tax-certificates.show')->middleware($allRoles)
        ->whereNumber('year');
    Route::post('/tax-certificates/prior-data', [TaxCertificateController::class, 'storePriorData'])
        ->name('tax-certificates.prior-data')->middleware($hrOnly);

    // Kirim pemberitahuan slip gaji: HR, per karyawan/per periode.
    Route::post('/payrolls/{payroll}/send-email', [PayslipDeliveryController::class, 'sendEmail'])
        ->name('payrolls.send-email')->middleware($hrOnly);
    Route::post('/payrolls/{payroll}/send-whatsapp', [PayslipDeliveryController::class, 'sendWhatsapp'])
        ->name('payrolls.send-whatsapp')->middleware($hrOnly);
    Route::post('/payroll-periods/{payrollPeriod}/send-slips-email', [PayslipDeliveryController::class, 'sendPeriodEmail'])
        ->name('payroll-periods.send-slips-email')->middleware($hrOnly);
    Route::post('/payroll-periods/{payrollPeriod}/send-slips-whatsapp', [PayslipDeliveryController::class, 'sendPeriodWhatsapp'])
        ->name('payroll-periods.send-slips-whatsapp')->middleware($hrOnly);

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


    // Fase 5: penilaian kinerja/KPI. HR mengelola periode & rekap,
    // atasan menilai bawahan, karyawan self-assessment + acknowledge
    // (otorisasi rinci di PerformanceService/controller).
    Route::get('/performance', [PerformanceController::class, 'index'])
        ->name('performance.index')->middleware($allRoles);
    Route::post('/performance/periods', [PerformanceController::class, 'storePeriod'])
        ->name('performance.periods.store')->middleware($hrOnly);
    Route::post('/performance/periods/{period}/generate', [PerformanceController::class, 'generateReviews'])
        ->name('performance.periods.generate')->middleware($hrOnly);
    Route::post('/performance/periods/{period}/close', [PerformanceController::class, 'closePeriod'])
        ->name('performance.periods.close')->middleware($hrOnly);
    Route::get('/performance/recap', [PerformanceController::class, 'recap'])
        ->name('performance.recap')->middleware($hrOnly);
    Route::get('/performance/recap/export', [PerformanceController::class, 'exportRecap'])
        ->name('performance.recap.export')->middleware($hrOnly);
    Route::get('/performance/reviews/{review}', [PerformanceController::class, 'showReview'])
        ->name('performance.reviews.show')->middleware($allRoles);
    Route::post('/performance/reviews/{review}/self-assessment', [PerformanceController::class, 'submitSelfAssessment'])
        ->name('performance.reviews.self-assessment')->middleware($allRoles);
    Route::post('/performance/reviews/{review}/review', [PerformanceController::class, 'submitReview'])
        ->name('performance.reviews.review')->middleware($allRoles);
    Route::post('/performance/reviews/{review}/acknowledge', [PerformanceController::class, 'acknowledge'])
        ->name('performance.reviews.acknowledge')->middleware($allRoles);

    // Pengumuman perusahaan: HR membuat, karyawan melihat targetnya.
    Route::resource('/announcements', AnnouncementController::class)
        ->only(['index', 'create', 'store', 'show', 'destroy'])->middleware($allRoles);
    Route::post('/announcements/{announcement}/mark-read', [AnnouncementController::class, 'markRead'])
        ->name('announcements.mark-read')->middleware($allRoles);
    Route::get('/announcements/{announcement}/attachment', [AnnouncementController::class, 'attachment'])
        ->name('announcements.attachment')->middleware($allRoles);

    // Dokumen SOP perusahaan: semua karyawan unduh yang aktif, HR kelola.
    Route::resource('/company-documents', CompanyDocumentController::class)
        ->only(['index', 'create', 'store'])->middleware($allRoles);
    Route::get('/company-documents/{document}/download', [CompanyDocumentController::class, 'download'])
        ->name('company-documents.download')->middleware($allRoles);
    Route::post('/company-documents/{document}/archive', [CompanyDocumentController::class, 'archive'])
        ->name('company-documents.archive')->middleware($hrOnly);

    // Inventaris aset: HR mengelola, karyawan melihat pinjamannya.
    Route::get('/assets/my', [AssetController::class, 'my'])
        ->name('assets.my')->middleware($allRoles);
    Route::resource('/assets', AssetController::class)
        ->except(['destroy'])->middleware($allRoles);
    Route::post('/assets/{asset}/assign', [AssetController::class, 'assign'])
        ->name('assets.assign')->middleware($allRoles);
    Route::post('/asset-assignments/{assignment}/return', [AssetController::class, 'returnAsset'])
        ->name('assets.return')->middleware($allRoles);

    // Reimbursement: klaim karyawan, approval atasan lalu HR.
    Route::resource('/reimbursements', ReimbursementController::class)
        ->only(['index', 'create', 'store', 'show'])->middleware($allRoles);
    Route::post('/reimbursements/{reimbursement}/approve', [ReimbursementController::class, 'approve'])
        ->name('reimbursements.approve')->middleware($allRoles);
    Route::post('/reimbursements/{reimbursement}/reject', [ReimbursementController::class, 'reject'])
        ->name('reimbursements.reject')->middleware($allRoles);
    Route::post('/reimbursements/{reimbursement}/cancel', [ReimbursementController::class, 'cancel'])
        ->name('reimbursements.cancel')->middleware($allRoles);
    Route::post('/reimbursements/{reimbursement}/mark-paid', [ReimbursementController::class, 'markPaid'])
        ->name('reimbursements.mark-paid')->middleware($allRoles);
    Route::get('/reimbursements/{reimbursement}/receipt', [ReimbursementController::class, 'receipt'])
        ->name('reimbursements.receipt')->middleware($allRoles);

    // Notifikasi dalam aplikasi.
    Route::get('/notifications', [NotificationController::class, 'index'])
        ->name('notifications.index')->middleware($allRoles);
    Route::post('/notifications/mark-all-read', [NotificationController::class, 'markAllRead'])
        ->name('notifications.mark-all-read')->middleware($allRoles);
    Route::post('/notifications/{notification}/mark-read', [NotificationController::class, 'markRead'])
        ->name('notifications.mark-read')->middleware($allRoles);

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

    // Fase 6A rekrutmen: HR mengelola lowongan/pipeline; Manager
    // departemen terkait melihat kandidat + catatan (izin rinci di
    // controller/service, gerbang role di sini kasar).
    Route::resource('/recruitment/openings', JobOpeningController::class)
        ->names('recruitment.openings')
        ->parameters(['openings' => 'opening'])
        ->middleware($allRoles);
    Route::get('/recruitment/applications', [JobApplicationController::class, 'index'])
        ->name('recruitment.applications.index')->middleware($allRoles);
    Route::get('/recruitment/applications/{application}', [JobApplicationController::class, 'show'])
        ->name('recruitment.applications.show')->middleware($allRoles);
    Route::post('/recruitment/applications/{application}/stage', [JobApplicationController::class, 'updateStage'])
        ->name('recruitment.applications.stage')->middleware($hrOnly);
    Route::post('/recruitment/applications/{application}/notes', [JobApplicationController::class, 'storeNote'])
        ->name('recruitment.applications.notes')->middleware($allRoles);
    Route::post('/recruitment/applications/{application}/interviews', [JobApplicationController::class, 'storeInterview'])
        ->name('recruitment.applications.interviews')->middleware($hrOnly);
    Route::post('/recruitment/interviews/{interview}', [JobApplicationController::class, 'updateInterview'])
        ->name('recruitment.interviews.update')->middleware($hrOnly);
    Route::post('/recruitment/applications/{application}/convert', [JobApplicationController::class, 'convert'])
        ->name('recruitment.applications.convert')->middleware($hrOnly);
    Route::get('/recruitment/applications/{application}/cv', [JobApplicationController::class, 'downloadCv'])
        ->name('recruitment.applications.cv')->middleware($allRoles);

    // Fase 6B onboarding/offboarding: template HR; checklist HR
    // semua, atasan bawahan, karyawan miliknya (controller/service).
    Route::get('/onboarding/templates', [OnboardingTemplateController::class, 'index'])
        ->name('onboarding.templates.index')->middleware($hrOnly);
    Route::post('/onboarding/templates', [OnboardingTemplateController::class, 'store'])
        ->name('onboarding.templates.store')->middleware($hrOnly);
    Route::post('/onboarding/templates/{template}', [OnboardingTemplateController::class, 'update'])
        ->name('onboarding.templates.update')->middleware($hrOnly);
    Route::delete('/onboarding/templates/{template}', [OnboardingTemplateController::class, 'destroy'])
        ->name('onboarding.templates.destroy')->middleware($hrOnly);
    Route::get('/onboarding', [OnboardingController::class, 'index'])
        ->name('onboarding.index')->middleware($allRoles);
    Route::get('/onboarding/{checklist}', [OnboardingController::class, 'show'])
        ->name('onboarding.show')->middleware($allRoles);
    Route::post('/onboarding/items/{item}/toggle', [OnboardingController::class, 'toggleItem'])
        ->name('onboarding.items.toggle')->middleware($allRoles);

    // Fase 6C backup database: HR saja (unduh/hapus tercatat audit).
    Route::get('/backups', [BackupController::class, 'index'])
        ->name('backups.index')->middleware($hrOnly);
    Route::post('/backups', [BackupController::class, 'store'])
        ->name('backups.store')->middleware($hrOnly);
    Route::get('/backups/{filename}/download', [BackupController::class, 'download'])
        ->name('backups.download')->middleware($hrOnly)
        ->where('filename', '[A-Za-z0-9._-]+');
    Route::delete('/backups/{filename}', [BackupController::class, 'destroy'])
        ->name('backups.destroy')->middleware($hrOnly)
        ->where('filename', '[A-Za-z0-9._-]+');

    // HR mereset 2FA karyawan yang kehilangan authenticator.
    Route::post('/employees/{employee}/reset-two-factor',
        [SecurityController::class, 'resetEmployeeTwoFactor'])
        ->name('employees.reset-two-factor')->middleware($hrOnly);

    // Riwayat login semua pengguna: HR saja.
    Route::get('/login-histories', [SecurityController::class, 'loginHistories'])
        ->name('login-histories.index')->middleware($hrOnly);

    // Paklaring (surat keterangan kerja): HR atau pemilik.
    Route::get('/employees/{employee}/paklaring', [PaklaringController::class, 'show'])
        ->name('employees.paklaring')->middleware($allRoles);

    // Fase 6D operasi: status sistem dan ekspor CSV operasional,
    // HR saja (unduhan ekspor tercatat audit log).
    Route::get('/system-status', [SystemStatusController::class, 'index'])
        ->name('system-status.index')->middleware($hrOnly);
    Route::get('/exports/employees', [DataExportController::class, 'employees'])
        ->name('exports.employees')->middleware($hrOnly);
    Route::get('/exports/presences', [DataExportController::class, 'presences'])
        ->name('exports.presences')->middleware($hrOnly);
    Route::get('/exports/leave-requests', [DataExportController::class, 'leaveRequests'])
        ->name('exports.leave-requests')->middleware($hrOnly);
    Route::get('/exports/overtime', [DataExportController::class, 'overtimeRequests'])
        ->name('exports.overtime')->middleware($hrOnly);
});

Route::middleware('auth')->group(function () {
    // Halaman Keamanan (2FA + riwayat login saya): semua pengguna login,
    // tanpa gerbang role agar HR yang wajib 2FA tetap bisa aktivasi.
    Route::get('/security', [SecurityController::class, 'index'])
        ->name('security.index');
    Route::post('/security/two-factor', [SecurityController::class, 'startTwoFactor'])
        ->name('security.two-factor.start');
    Route::post('/security/two-factor/confirm', [SecurityController::class, 'confirmTwoFactor'])
        ->name('security.two-factor.confirm')->middleware('throttle:5,1');
    Route::delete('/security/two-factor', [SecurityController::class, 'destroyTwoFactor'])
        ->name('security.two-factor.destroy');
    Route::post('/security/two-factor/recovery-codes',
        [SecurityController::class, 'regenerateRecoveryCodes'])
        ->name('security.two-factor.recovery-codes');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';
