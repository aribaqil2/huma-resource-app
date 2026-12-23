<?php

namespace App\Console\Commands;

use App\Models\AssetAssignment;
use App\Models\Employee;
use App\Models\EmployeeLoan;
use App\Models\LeaveRequest;
use App\Models\OvertimeRequest;
use App\Models\Reimbursement;
use App\Models\Task;
use App\Services\NotificationService;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;

/**
 * Pengingat harian (Fase 5F): tenggat tugas, kontrak/probation
 * berakhir, aset jatuh tempo, dan persetujuan yang menunggu.
 *
 * Semua notifikasi memakai dedupe_key bertanggal, sehingga perintah
 * boleh dijalankan berkali-kali pada hari yang sama tanpa menggandakan
 * notifikasi; besok pengingat yang masih relevan terkirim lagi.
 * Dijadwalkan parent di routes/console.php (mis. daily 07:00).
 */
class SendDailyReminders extends Command
{
    protected $signature = 'reminders:daily';

    protected $description = 'Kirim pengingat harian: tugas, kontrak, aset, dan persetujuan menunggu';

    private int $sent = 0;

    public function handle(NotificationService $notifications): int
    {
        $this->sent = 0;
        $today = now()->startOfDay();

        $this->remindTasks($notifications, $today);
        $this->remindContracts($notifications, $today);
        $this->remindAssets($notifications, $today);
        $this->remindPendingApprovals($notifications);

        $this->info("Pengingat harian selesai: {$this->sent} notifikasi baru terkirim.");

        return self::SUCCESS;
    }

    /** Tugas tenggat H-1 dan yang sudah lewat tenggat, ke penerima tugas. */
    private function remindTasks(NotificationService $notifications, $today): void
    {
        $daysBefore = (int) config('operations.notifications.task_reminder_days_before', 1);
        $deadline = $today->copy()->addDays($daysBefore);

        $tasks = Task::query()
            ->with('employee')
            ->where('status', '!=', Task::STATUS_DONE)
            ->whereNotNull('due_date')
            ->whereDate('due_date', '<=', $deadline->toDateString())
            ->get();

        foreach ($tasks as $task) {
            if ($task->employee === null) {
                continue;
            }
            $overdue = $task->due_date->lt($today);
            $this->sendOnce($notifications, $task->employee,
                ($overdue ? 'task_overdue' : 'task_deadline').":{$task->id}",
                $overdue ? 'task_overdue' : 'task_deadline',
                $overdue ? 'Tugas melewati tenggat' : 'Tugas segera tenggat',
                "Tugas \"{$task->title}\" tenggat "
                    .$task->due_date->translatedFormat('d F Y')
                    .($overdue ? ' dan belum selesai.' : '.'),
                "/tasks/{$task->id}",
                ['task_id' => $task->id]);
        }
    }

    /** Kontrak berakhir <= ambang dan probation berakhir <= ambang, ke HR. */
    private function remindContracts(NotificationService $notifications, $today): void
    {
        $contractDays = (int) config('operations.notifications.contract_reminder_days', 30);
        $probationDays = (int) config('operations.notifications.probation_reminder_days', 14);
        $hrEmployees = $notifications->hrEmployees();

        $contracts = Employee::query()->working()
            ->whereNotNull('contract_end_date')
            ->whereDate('contract_end_date', '>=', $today->toDateString())
            ->whereDate('contract_end_date', '<=', $today->copy()->addDays($contractDays)->toDateString())
            ->get();
        foreach ($contracts as $employee) {
            foreach ($hrEmployees as $hr) {
                $this->sendOnce($notifications, $hr,
                    "contract_expiry:{$employee->id}",
                    'contract_expiry',
                    'Kontrak karyawan segera berakhir',
                    "Kontrak {$employee->fullname} berakhir "
                        .$employee->contract_end_date->translatedFormat('d F Y').'.',
                    "/employees/{$employee->id}",
                    ['employee_id' => $employee->id]);
            }
        }

        $probations = Employee::query()->working()
            ->whereNotNull('probation_end_date')
            ->whereDate('probation_end_date', '>=', $today->toDateString())
            ->whereDate('probation_end_date', '<=', $today->copy()->addDays($probationDays)->toDateString())
            ->get();
        foreach ($probations as $employee) {
            foreach ($hrEmployees as $hr) {
                $this->sendOnce($notifications, $hr,
                    "probation_expiry:{$employee->id}",
                    'probation_expiry',
                    'Masa percobaan segera berakhir',
                    "Masa percobaan {$employee->fullname} berakhir "
                        .$employee->probation_end_date->translatedFormat('d F Y').'.',
                    "/employees/{$employee->id}",
                    ['employee_id' => $employee->id]);
            }
        }
    }

    /** Aset lewat tanggal kembali ke peminjam + HR; mendekati jatuh tempo ke peminjam. */
    private function remindAssets(NotificationService $notifications, $today): void
    {
        $daysBefore = (int) config('operations.assets.reminder_days_before_due', 3);

        $assignments = AssetAssignment::query()
            ->with(['asset', 'employee'])
            ->whereNull('returned_at')
            ->whereNotNull('due_at')
            ->whereDate('due_at', '<=', $today->copy()->addDays($daysBefore)->toDateString())
            ->get();

        foreach ($assignments as $assignment) {
            $asset = $assignment->asset;
            $borrower = $assignment->employee;
            if ($asset === null || $borrower === null) {
                continue;
            }
            $overdue = $assignment->due_at->lt($today);
            $type = $overdue ? 'asset_overdue' : 'asset_due_soon';
            $title = $overdue ? 'Aset terlambat dikembalikan' : 'Aset segera jatuh tempo';
            $message = "Aset {$asset->code} - {$asset->name} dipinjam "
                ."{$borrower->fullname}, tanggal kembali "
                .$assignment->due_at->translatedFormat('d F Y').'.';
            $data = ['asset_id' => $asset->id, 'asset_assignment_id' => $assignment->id];

            $this->sendOnce($notifications, $borrower,
                "{$type}:{$assignment->id}", $type, $title, $message,
                '/assets/my', $data);

            if ($overdue) {
                foreach ($notifications->hrEmployees() as $hr) {
                    if ($hr->id === $borrower->id) {
                        continue;
                    }
                    $this->sendOnce($notifications, $hr,
                        "{$type}:{$assignment->id}", $type, $title, $message,
                        "/assets/{$asset->id}", $data);
                }
            }
        }
    }

    /**
     * Persetujuan menunggu: cuti, lembur, kasbon, reimbursement.
     * Tahap atasan diingatkan ke atasan langsung pengaju (atau HR bila
     * atasan tidak lagi bekerja), tahap HR ke semua HR.
     */
    private function remindPendingApprovals(NotificationService $notifications): void
    {
        $modules = [
            [LeaveRequest::class, 'cuti', '/leave-requests'],
            [OvertimeRequest::class, 'lembur', '/overtime'],
            [EmployeeLoan::class, 'kasbon', '/loans'],
            [Reimbursement::class, 'reimbursement', '/reimbursements'],
        ];
        $hrEmployees = $notifications->hrEmployees();

        foreach ($modules as [$modelClass, $label, $baseUrl]) {
            $pending = $modelClass::query()
                ->with('employee.supervisor')
                ->whereIn('status', [
                    'pending_supervisor',
                    'pending_hr',
                ])
                ->get();

            foreach ($pending as $request) {
                $requester = $request->employee;
                if ($requester === null) {
                    continue;
                }

                $recipients = $this->approvalRecipients($request, $hrEmployees);
                foreach ($recipients as $recipient) {
                    if ($recipient->id === $requester->id) {
                        continue;
                    }
                    $this->sendOnce($notifications, $recipient,
                        "approval_request:{$label}:{$request->id}",
                        'approval_request',
                        "Persetujuan {$label} menunggu",
                        "Pengajuan {$label} {$requester->fullname} menunggu persetujuan Anda.",
                        "{$baseUrl}/{$request->id}",
                        ['module' => $label, 'request_id' => $request->id]);
                }
            }
        }
    }

    /** @return iterable<Employee> */
    private function approvalRecipients(Model $request, $hrEmployees): iterable
    {
        if ($request->status === 'pending_supervisor') {
            $supervisor = $request->employee?->supervisor;
            if ($supervisor !== null && $supervisor->isWorking()) {
                return [$supervisor];
            }
        }

        return $hrEmployees;
    }

    /** @param array<string, mixed> $data */
    private function sendOnce(
        NotificationService $notifications,
        Employee $recipient,
        string $key,
        string $type,
        string $title,
        string $message,
        ?string $url,
        array $data,
    ): void {
        $created = $notifications->notifyOnce(
            $recipient,
            now()->toDateString().':'.$key,
            $type, $title, $message, $url, $data,
        );

        if ($created !== null) {
            $this->sent++;
        }
    }
}
