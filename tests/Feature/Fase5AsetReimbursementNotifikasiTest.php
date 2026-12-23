<?php

use App\Mail\ImportantNotificationMail;
use App\Models\AppNotification;
use App\Models\Asset;
use App\Models\Department;
use App\Models\Employee;
use App\Models\PayrollPeriod;
use App\Models\Reimbursement;
use App\Models\Role;
use App\Models\Task;
use App\Services\AssetService;
use App\Services\NotificationService;
use App\Services\ReimbursementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

function fase5Employee(string $roleTitle = 'Developer', array $attributes = []): Employee
{
    return Employee::factory()->create(array_merge([
        'department_id' => Department::factory()->create()->id,
        'role_id' => Role::factory()->create(['title' => $roleTitle])->id,
        'status' => 'active',
    ], $attributes));
}

function fase5Receipt(string $name = 'bukti.pdf'): UploadedFile
{
    return UploadedFile::fake()->create($name, 100, 'application/pdf');
}

function fase5ClaimData(array $overrides = []): array
{
    return array_merge([
        'category' => 'transport',
        'expense_date' => now()->subDay()->toDateString(),
        'amount' => 250_000,
        'description' => 'Transport kunjungan klien',
    ], $overrides);
}

test('aset dipinjamkan hanya saat tersedia, kembali menyinkronkan status, overdue terdeteksi', function () {
    $hr = fase5Employee('HR');
    $borrower = fase5Employee();
    $service = app(AssetService::class);

    $asset = $service->create([
        'code' => 'AST-001', 'name' => 'Laptop Kerja', 'category' => 'laptop',
        'condition' => 'baik', 'status' => 'tersedia',
    ], $hr);

    $assignment = $service->assign($asset, $borrower,
        now()->subDay()->toDateString(), 'baik', $hr);

    expect($asset->fresh()->status)->toBe(Asset::STATUS_DIPINJAM)
        ->and($service->myAssets($borrower))->toHaveCount(1)
        ->and($service->overdueAssignments())->toHaveCount(1)
        ->and(app(NotificationService::class)->unreadCount($borrower))->toBe(1);

    // Aset yang sedang dipinjam tidak bisa dipinjamkan lagi.
    expect(fn () => $service->assign($asset->fresh(), fase5Employee(), null, 'baik', $hr))
        ->toThrow(ValidationException::class);

    $service->returnAsset($assignment, 'rusak', $hr);

    expect($asset->fresh()->status)->toBe(Asset::STATUS_PERBAIKAN)
        ->and($asset->fresh()->condition)->toBe('rusak')
        ->and($service->myAssets($borrower))->toHaveCount(0)
        ->and($service->overdueAssignments())->toHaveCount(0)
        ->and($service->history($asset))->toHaveCount(1);

    // Pengembalian kedua ditolak.
    expect(fn () => $service->returnAsset($assignment->fresh(), 'baik', $hr))
        ->toThrow(ValidationException::class);
});

test('reimbursement dua tahap atasan lalu HR masuk payroll dan ditandai dibayar', function () {
    Storage::fake('private');
    $hr = fase5Employee('HR');
    $supervisor = fase5Employee('Manager');
    $employee = fase5Employee('Developer', ['supervisor_id' => $supervisor->id]);
    $service = app(ReimbursementService::class);

    $claim = $service->submit($employee, fase5ClaimData(), fase5Receipt());

    expect($claim->status)->toBe(Reimbursement::STATUS_PENDING_SUPERVISOR)
        ->and(Storage::disk('private')->exists($claim->receipt_path))->toBeTrue()
        ->and(app(NotificationService::class)->unreadCount($supervisor))->toBe(1);

    // HR tidak bisa melompati tahap atasan yang masih aktif.
    expect(fn () => $service->approve($hr, $claim, 'payroll'))
        ->toThrow(ValidationException::class);

    expect($service->approve($supervisor, $claim))
        ->toBe(Reimbursement::STATUS_PENDING_HR);

    // HR final wajib memilih cara bayar.
    expect(fn () => $service->approve($hr, $claim))
        ->toThrow(ValidationException::class);

    expect($service->approve($hr, $claim, 'payroll'))
        ->toBe(Reimbursement::STATUS_APPROVED);

    $periodStart = now()->startOfMonth();
    $periodEnd = now()->endOfMonth();
    $ready = $service->approvedForPayroll($employee, $periodStart, $periodEnd);
    expect($ready)->toHaveCount(1)
        ->and($ready->first()->id)->toBe($claim->id);

    $period = PayrollPeriod::factory()->create([
        'year' => (int) now()->format('Y'),
        'month' => (int) now()->format('m'),
    ]);
    $service->markIncludedInPayroll($claim, $period->id);

    // Sudah terikat periode: tidak muncul lagi untuk generate berikutnya.
    expect($service->approvedForPayroll($employee, $periodStart, $periodEnd))
        ->toHaveCount(0);

    expect($service->markPaidByPayroll($period->id))->toBe(1)
        ->and($claim->fresh()->status)->toBe(Reimbursement::STATUS_PAID)
        ->and($claim->fresh()->paid_at)->not->toBeNull();
});

test('tanpa atasan langsung ke HR, self-approval ditolak, transfer ditandai dibayar HR', function () {
    Storage::fake('private');
    $hr = fase5Employee('HR');
    $otherHr = fase5Employee('HR');
    $employee = fase5Employee();
    $service = app(ReimbursementService::class);

    $claim = $service->submit($employee, fase5ClaimData(['category' => 'makan']), fase5Receipt('struk.jpg'));
    expect($claim->status)->toBe(Reimbursement::STATUS_PENDING_HR);

    // Pengaju tidak bisa menyetujui klaimnya sendiri.
    expect(fn () => $service->approve($employee, $claim, 'transfer'))
        ->toThrow(ValidationException::class);

    $service->approve($hr, $claim, 'transfer');
    expect($claim->fresh()->status)->toBe(Reimbursement::STATUS_APPROVED);

    // Bukan HR tidak bisa menandai dibayar.
    expect(fn () => $service->markPaidTransfer($employee, $claim->fresh()))
        ->toThrow(ValidationException::class);

    $service->markPaidTransfer($otherHr, $claim->fresh());
    expect($claim->fresh()->status)->toBe(Reimbursement::STATUS_PAID);

    // Klaim HR sendiri tetap butuh HR lain.
    $ownClaim = $service->submit($hr, fase5ClaimData(), fase5Receipt());
    expect(fn () => $service->approve($hr, $ownClaim, 'payroll'))
        ->toThrow(ValidationException::class);
    expect($service->approve($otherHr, $ownClaim, 'payroll'))
        ->toBe(Reimbursement::STATUS_APPROVED);
});

test('reimbursement menolak nominal di atas batas dan bukti bukan pdf/jpg/png', function () {
    Storage::fake('private');
    $employee = fase5Employee();
    $service = app(ReimbursementService::class);

    expect(fn () => $service->submit($employee,
        fase5ClaimData(['amount' => 5_000_001]), fase5Receipt()))
        ->toThrow(ValidationException::class);

    expect(fn () => $service->submit($employee, fase5ClaimData(),
        UploadedFile::fake()->create('bukti.txt', 10, 'text/plain')))
        ->toThrow(ValidationException::class);

    expect(Reimbursement::count())->toBe(0);
});

test('notifikasi dibuat, dibaca, dan email hanya untuk tipe penting saat mailer terkonfigurasi', function () {
    Mail::fake();
    $employee = fase5Employee();
    $service = app(NotificationService::class);

    // Mailer array (phpunit): tidak ada email walau tipe penting.
    $service->notify($employee, 'approval_request', 'Persetujuan', 'Ada pengajuan menunggu.', '/reimbursements/1');
    Mail::assertNothingSent();

    config(['mail.default' => 'smtp']);

    // Tipe tidak penting: tetap tanpa email.
    $service->notify($employee, 'asset_assigned', 'Aset', 'Aset dipinjamkan.', '/assets/my');
    Mail::assertNothingSent();

    // Tipe penting + mailer terkonfigurasi: email terkirim.
    $important = $service->notify($employee, 'announcement', 'Pengumuman', 'Libur bersama.', '/notifications');
    Mail::assertSent(ImportantNotificationMail::class, 1);

    expect($service->unreadCount($employee))->toBe(3);

    $service->markRead($employee, $important->id);
    expect($service->unreadCount($employee))->toBe(2)
        ->and($service->listFor($employee, onlyUnread: true))->toHaveCount(2);

    expect($service->markAllRead($employee))->toBe(2)
        ->and($service->unreadCount($employee))->toBe(0);
});

test('perintah reminders:daily mengirim pengingat dan tidak dobel saat jalan dua kali', function () {
    Storage::fake('private');
    $hr = fase5Employee('HR');
    $supervisor = fase5Employee('Manager');
    $employee = fase5Employee('Developer', [
        'supervisor_id' => $supervisor->id,
        'contract_end_date' => now()->addDays(10)->toDateString(),
    ]);

    Task::factory()->create([
        'assigned_to' => $employee->id,
        'created_by' => $supervisor->id,
        'due_date' => now()->subDay()->toDateString(),
        'status' => Task::STATUS_PENDING,
    ]);
    Task::factory()->create([
        'assigned_to' => $employee->id,
        'created_by' => $supervisor->id,
        'due_date' => now()->addDay()->toDateString(),
        'status' => Task::STATUS_ON_PROGRESS,
    ]);

    // Klaim menunggu atasan: pengingat persetujuan ke supervisor.
    app(ReimbursementService::class)->submit($employee, fase5ClaimData(), fase5Receipt());

    $this->artisan('reminders:daily')->assertExitCode(0);
    $afterFirst = AppNotification::count();

    expect(AppNotification::where('employee_id', $employee->id)
        ->where('type', 'task_overdue')->count())->toBe(1)
        ->and(AppNotification::where('employee_id', $employee->id)
            ->where('type', 'task_deadline')->count())->toBe(1)
        ->and(AppNotification::where('employee_id', $hr->id)
            ->where('type', 'contract_expiry')->count())->toBe(1)
        ->and(AppNotification::where('employee_id', $supervisor->id)
            ->where('type', 'approval_request')
            ->where('data->dedupe_key', 'like', '%approval_request:reimbursement:%')
            ->count())->toBe(1);

    $this->artisan('reminders:daily')->assertExitCode(0);

    expect(AppNotification::count())->toBe($afterFirst);
});
