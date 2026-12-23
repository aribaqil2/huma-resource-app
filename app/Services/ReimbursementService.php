<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\Reimbursement;
use Carbon\Carbon;
use DateTimeInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Reimbursement karyawan (Fase 5E).
 *
 * Approval dua tahap meniru ApprovalService (Fase 3): pengaju yang
 * punya atasan langsung yang masih bekerja masuk pending_supervisor,
 * lalu pending_hr; tanpa atasan langsung ke HR. Tidak ada tahap yang
 * boleh diputuskan pengaju sendiri. HR final menetapkan cara bayar:
 * payroll (masuk komponen payroll periode berikutnya) atau transfer
 * terpisah (ditandai dibayar manual oleh HR).
 *
 * Bukti pengeluaran wajib dan disimpan di disk private; hanya pemilik,
 * atasan langsung, dan HR yang boleh mengunduhnya (controller).
 */
class ReimbursementService
{
    public const RECEIPT_DISK = 'private';

    public function __construct(
        private AuditLogger $audit,
        private NotificationService $notifications,
    ) {}

    /** Batas nominal satu klaim dari config operations. */
    public function maxAmount(): int
    {
        return (int) config('operations.reimbursement.max_amount', 5_000_000);
    }

    /** Status awal pengajuan berdasarkan atasan langsung pengaju. */
    public function initialStatus(Employee $requester): string
    {
        $supervisor = $requester->supervisor;

        return $supervisor !== null
            && $supervisor->id !== $requester->id
            && $supervisor->isWorking()
                ? Reimbursement::STATUS_PENDING_SUPERVISOR
                : Reimbursement::STATUS_PENDING_HR;
    }

    /**
     * Ajukan klaim baru dengan bukti wajib.
     *
     * @param  array{category?: string, expense_date: mixed, amount: mixed, description?: ?string}  $data
     *
     * @throws ValidationException
     */
    public function submit(Employee $employee, array $data, UploadedFile $receipt): Reimbursement
    {
        $amount = (float) ($data['amount'] ?? 0);
        $category = (string) ($data['category'] ?? 'lainnya');

        if (! array_key_exists($category, Reimbursement::CATEGORIES)) {
            throw ValidationException::withMessages([
                'category' => 'Kategori reimbursement tidak dikenal.',
            ]);
        }
        if ($amount <= 0) {
            throw ValidationException::withMessages([
                'amount' => 'Nominal reimbursement harus lebih dari 0.',
            ]);
        }
        if ($amount > $this->maxAmount()) {
            throw ValidationException::withMessages([
                'amount' => 'Nominal melebihi batas maksimum Rp'
                    .number_format($this->maxAmount(), 0, ',', '.').' per klaim.',
            ]);
        }
        $this->assertReceiptValid($receipt);

        $receiptPath = $receipt->store("reimbursements/{$employee->id}", self::RECEIPT_DISK);

        $claim = Reimbursement::create([
            'employee_id' => $employee->id,
            'category' => $category,
            'expense_date' => Carbon::parse($data['expense_date'])->toDateString(),
            'amount' => $amount,
            'description' => $data['description'] ?? null,
            'receipt_path' => $receiptPath,
            'receipt_name' => $receipt->getClientOriginalName(),
            'status' => $this->initialStatus($employee),
        ]);

        $this->audit->log('created', $claim,
            "Reimbursement {$employee->fullname} diajukan: {$claim->categoryLabel()} "
                .'Rp'.number_format($amount, 0, ',', '.'),
            null, $claim->getAttributes(), $employee);

        $this->notifyApprovers($claim);

        return $claim;
    }

    /** Boleh memutuskan klaim pada tahap saat ini? (pola ApprovalService) */
    public function canDecide(Reimbursement $claim, ?Employee $actor): bool
    {
        if ($actor === null || ! $claim->isPending() || $actor->id === $claim->employee_id) {
            return false;
        }

        if ($claim->status === Reimbursement::STATUS_PENDING_SUPERVISOR) {
            $supervisor = $claim->employee?->supervisor;

            if ($supervisor !== null && $supervisor->isWorking()) {
                return $actor->id === $supervisor->id;
            }

            // Atasan hilang/tidak bekerja: HR mengambil alih sebagai final.
            return $actor->isHr();
        }

        return $actor->isHr();
    }

    /** Tahap keputusan berikutnya: supervisor, hr, atau null bila selesai. */
    public function currentStage(Reimbursement $claim): ?string
    {
        return match ($claim->status) {
            Reimbursement::STATUS_PENDING_SUPERVISOR => $this->supervisorStageAvailable($claim)
                ? 'supervisor' : 'hr',
            Reimbursement::STATUS_PENDING_HR => 'hr',
            default => null,
        };
    }

    /**
     * Setujui satu tahap. Pada tahap HR final, $paymentMethod wajib
     * payroll|transfer. Mengembalikan status sesudahnya.
     *
     * @throws ValidationException
     */
    public function approve(Employee $actor, Reimbursement $claim, ?string $paymentMethod = null): string
    {
        $this->assertCanDecide($claim, $actor);
        $stage = $this->currentStage($claim);
        $oldStatus = $claim->status;

        if ($stage === 'supervisor') {
            $claim->update([
                'status' => Reimbursement::STATUS_PENDING_HR,
                'supervisor_approved_by' => $actor->id,
                'supervisor_approved_at' => now(),
            ]);

            $this->audit->log('approved', $claim,
                "Reimbursement {$claim->employee?->fullname} disetujui atasan langsung, menunggu HR final",
                ['status' => $oldStatus], ['status' => $claim->status], $actor);
            $this->notifyApprovers($claim);

            return $claim->status;
        }

        if (! array_key_exists((string) $paymentMethod, Reimbursement::PAYMENT_METHODS)) {
            throw ValidationException::withMessages([
                'payment_method' => 'Pilih cara bayar: lewat payroll atau transfer terpisah.',
            ]);
        }

        $claim->update([
            'status' => Reimbursement::STATUS_APPROVED,
            'payment_method' => $paymentMethod,
            'hr_approved_by' => $actor->id,
            'hr_approved_at' => now(),
            'rejected_by' => null,
            'rejected_stage' => null,
            'rejection_reason' => null,
        ]);

        $this->audit->log('approved', $claim,
            "Reimbursement {$claim->employee?->fullname} disetujui HR (final), "
                ."dibayar {$claim->paymentMethodLabel()}",
            ['status' => $oldStatus],
            ['status' => $claim->status, 'payment_method' => $paymentMethod],
            $actor);

        $this->notifications->notify($claim->employee_id, 'approval_result',
            'Reimbursement disetujui',
            "Klaim {$claim->categoryLabel()} Rp".number_format($claim->amount, 0, ',', '.')
                ." disetujui dan akan dibayar {$claim->paymentMethodLabel()}.",
            "/reimbursements/{$claim->id}",
            ['reimbursement_id' => $claim->id]);

        return $claim->status;
    }

    /** Tolak pada tahap saat ini; klaim berhenti dan tidak naik tahap. */
    public function reject(Employee $actor, Reimbursement $claim, string $reason): string
    {
        $this->assertCanDecide($claim, $actor);
        $stage = $this->currentStage($claim);
        $oldStatus = $claim->status;

        $claim->update([
            'status' => Reimbursement::STATUS_REJECTED,
            'rejection_reason' => $reason,
            'rejected_by' => $actor->id,
            'rejected_stage' => $stage,
        ]);

        $stageLabel = $stage === 'supervisor' ? 'atasan langsung' : 'HR';
        $this->audit->log('rejected', $claim,
            "Reimbursement {$claim->employee?->fullname} ditolak pada tahap {$stageLabel}",
            ['status' => $oldStatus],
            ['status' => $claim->status, 'rejected_stage' => $stage,
                'rejection_reason' => $reason],
            $actor);

        $this->notifications->notify($claim->employee_id, 'approval_result',
            'Reimbursement ditolak',
            "Klaim {$claim->categoryLabel()} Rp".number_format($claim->amount, 0, ',', '.')
                ." ditolak pada tahap {$stageLabel}: {$reason}",
            "/reimbursements/{$claim->id}",
            ['reimbursement_id' => $claim->id]);

        return $claim->status;
    }

    /** Batalkan klaim sendiri yang masih menunggu persetujuan. */
    public function cancel(Employee $actor, Reimbursement $claim): string
    {
        if ($actor->id !== $claim->employee_id || ! $claim->isPending()) {
            throw ValidationException::withMessages([
                'status' => 'Hanya klaim sendiri yang masih menunggu persetujuan yang bisa dibatalkan.',
            ]);
        }

        $oldStatus = $claim->status;
        $claim->update(['status' => Reimbursement::STATUS_CANCELLED]);

        $this->audit->log('updated', $claim,
            "Reimbursement {$actor->fullname} dibatalkan pengaju",
            ['status' => $oldStatus], ['status' => $claim->status], $actor);

        return $claim->status;
    }

    /** Tandai klaim transfer terpisah sudah dibayar (HR). */
    public function markPaidTransfer(Employee $actor, Reimbursement $claim): Reimbursement
    {
        if (! $actor->isHr()) {
            throw ValidationException::withMessages([
                'status' => 'Hanya HR yang bisa menandai reimbursement sudah dibayar.',
            ]);
        }
        if ($claim->status !== Reimbursement::STATUS_APPROVED
            || $claim->payment_method !== Reimbursement::PAYMENT_TRANSFER) {
            throw ValidationException::withMessages([
                'status' => 'Hanya klaim disetujui dengan cara bayar transfer yang bisa ditandai dibayar di sini.',
            ]);
        }

        $claim->update([
            'status' => Reimbursement::STATUS_PAID,
            'paid_at' => now(),
        ]);

        $this->audit->log('updated', $claim,
            "Reimbursement {$claim->employee?->fullname} ditandai sudah dibayar via transfer",
            ['status' => Reimbursement::STATUS_APPROVED],
            ['status' => $claim->status, 'paid_at' => $claim->paid_at],
            $actor);
        $this->notifyPaid($claim);

        return $claim;
    }

    /**
     * Klaim siap masuk payroll karyawan: disetujui, cara bayar payroll,
     * belum terikat periode, dan disetujui HR paling lambat akhir
     * periode. Klaim lama yang belum terangkut tetap ikut periode
     * berikutnya (tidak hangus), klaim yang baru disetujui setelah
     * periode berakhir menunggu periode selanjutnya.
     *
     * @return Collection<int, Reimbursement>
     */
    public function approvedForPayroll(
        Employee|int $employee,
        DateTimeInterface|string $periodStart,
        DateTimeInterface|string $periodEnd,
        ?int $payrollPeriodId = null,
    ): Collection {
        return Reimbursement::query()
            ->where('employee_id', $employee instanceof Employee ? $employee->id : $employee)
            ->where('status', Reimbursement::STATUS_APPROVED)
            ->where('payment_method', Reimbursement::PAYMENT_PAYROLL)
            // Klaim yang sudah ditandai periode ini tetap ikut agar
            // generate ulang tidak menghilangkan penggantian biaya.
            ->where(fn ($query) => $query->whereNull('payroll_period_id')
                ->when($payrollPeriodId !== null,
                    fn ($q) => $q->orWhere('payroll_period_id', $payrollPeriodId)))
            ->where('hr_approved_at', '<=', Carbon::parse($periodEnd)->endOfDay())
            ->orderBy('hr_approved_at')
            ->get();
    }

    /**
     * Ikat klaim ke periode payroll saat generate agar tidak dobel.
     * Idempoten untuk periode yang sama.
     */
    public function markIncludedInPayroll(Reimbursement $claim, int $payrollPeriodId): Reimbursement
    {
        if ($claim->payroll_period_id === $payrollPeriodId) {
            return $claim;
        }
        if ($claim->status !== Reimbursement::STATUS_APPROVED
            || $claim->payment_method !== Reimbursement::PAYMENT_PAYROLL
            || $claim->payroll_period_id !== null) {
            throw ValidationException::withMessages([
                'payroll_period_id' => 'Klaim ini tidak bisa dimasukkan ke payroll periode tersebut.',
            ]);
        }

        $claim->update(['payroll_period_id' => $payrollPeriodId]);

        return $claim;
    }

    /**
     * Tandai semua klaim payroll pada periode yang sudah dibayar
     * sebagai paid. Dipanggil saat periode payroll ditandai paid.
     * Mengembalikan jumlah klaim yang berubah.
     */
    public function markPaidByPayroll(int $payrollPeriodId): int
    {
        $claims = Reimbursement::query()
            ->where('payroll_period_id', $payrollPeriodId)
            ->where('status', Reimbursement::STATUS_APPROVED)
            ->where('payment_method', Reimbursement::PAYMENT_PAYROLL)
            ->get();

        foreach ($claims as $claim) {
            $claim->update([
                'status' => Reimbursement::STATUS_PAID,
                'paid_at' => now(),
            ]);
            $this->notifyPaid($claim);
        }

        return $claims->count();
    }

    /** Klaim yang menunggu keputusan aktor saat ini. */
    public function pendingFor(Employee $actor): Collection
    {
        return Reimbursement::query()
            ->with(['employee.supervisor'])
            ->where('employee_id', '!=', $actor->id)
            ->whereIn('status', Reimbursement::PENDING_STATUSES)
            ->orderBy('created_at')
            ->get()
            ->filter(fn (Reimbursement $claim) => $this->canDecide($claim, $actor))
            ->values();
    }

    private function supervisorStageAvailable(Reimbursement $claim): bool
    {
        $supervisor = $claim->employee?->supervisor;

        return $supervisor !== null && $supervisor->isWorking();
    }

    private function assertCanDecide(Reimbursement $claim, Employee $actor): void
    {
        if (! $claim->isPending()) {
            throw ValidationException::withMessages([
                'status' => 'Klaim ini sudah tidak menunggu persetujuan.',
            ]);
        }
        if ($actor->id === $claim->employee_id) {
            throw ValidationException::withMessages([
                'status' => 'Anda tidak bisa menyetujui/menolak klaim Anda sendiri.',
            ]);
        }
        if (! $this->canDecide($claim, $actor)) {
            throw ValidationException::withMessages([
                'status' => $claim->status === Reimbursement::STATUS_PENDING_SUPERVISOR
                    ? 'Klaim ini menunggu persetujuan atasan langsung pengaju.'
                    : 'Klaim ini menunggu persetujuan HR.',
            ]);
        }
    }

    /** Bukti wajib ada, pdf/jpg/png, maksimum sesuai config (5 MB). */
    private function assertReceiptValid(UploadedFile $receipt): void
    {
        $maxKb = (int) config('operations.reimbursement.receipt_max_kb', 5120);
        $mimes = config('operations.reimbursement.receipt_mimes', ['pdf', 'jpg', 'jpeg', 'png']);

        if (! $receipt->isValid()) {
            throw ValidationException::withMessages([
                'receipt' => 'Bukti pengeluaran wajib diunggah.',
            ]);
        }
        $extension = strtolower($receipt->getClientOriginalExtension());
        if (! in_array($extension, $mimes, true)) {
            throw ValidationException::withMessages([
                'receipt' => 'Bukti harus berupa file PDF, JPG, atau PNG.',
            ]);
        }
        if ($receipt->getSize() > $maxKb * 1024) {
            throw ValidationException::withMessages([
                'receipt' => 'Ukuran bukti maksimum '.round($maxKb / 1024).' MB.',
            ]);
        }
    }

    /** Beri tahu pihak yang harus memutuskan tahap saat ini. */
    private function notifyApprovers(Reimbursement $claim): void
    {
        $claim->loadMissing('employee.supervisor');
        $message = "{$claim->employee?->fullname} mengajukan reimbursement "
            ."{$claim->categoryLabel()} Rp".number_format($claim->amount, 0, ',', '.')
            .' dan menunggu persetujuan Anda.';
        $url = "/reimbursements/{$claim->id}";
        $data = ['reimbursement_id' => $claim->id];

        if ($claim->status === Reimbursement::STATUS_PENDING_SUPERVISOR
            && $claim->employee?->supervisor !== null) {
            $this->notifications->notify($claim->employee->supervisor,
                'approval_request', 'Permintaan persetujuan reimbursement',
                $message, $url, $data);

            return;
        }

        $this->notifications->notifyHr('approval_request',
            'Permintaan persetujuan reimbursement', $message, $url, $data,
            exceptEmployeeId: $claim->employee_id);
    }

    private function notifyPaid(Reimbursement $claim): void
    {
        $this->notifications->notify($claim->employee_id, 'reimbursement_paid',
            'Reimbursement sudah dibayar',
            "Klaim {$claim->categoryLabel()} Rp".number_format($claim->amount, 0, ',', '.')
                ." sudah dibayar {$claim->paymentMethodLabel()}.",
            "/reimbursements/{$claim->id}",
            ['reimbursement_id' => $claim->id]);
    }
}
