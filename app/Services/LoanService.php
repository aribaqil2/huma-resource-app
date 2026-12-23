<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\EmployeeLoan;
use App\Models\LoanInstallment;
use App\Models\PayrollPeriod;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Kasbon/pinjaman karyawan.
 *
 * Pengajuan karyawan mengikuti pola approval Fase 3: atasan langsung
 * dulu (pending_supervisor), lalu HR final (pending_hr). HR dapat
 * membuat pinjaman langsung untuk karyawan lain (langsung approved);
 * pinjaman untuk diri sendiri tetap harus disetujui HR lain.
 *
 * Cicilan per bulan = jumlah/tenor dibulatkan ke bawah, sisa pembulatan
 * masuk cicilan terakhir. Cicilan pertama jatuh tempo bulan berikutnya
 * setelah approved. Cicilan otomatis menjadi komponen potongan payroll
 * "Cicilan Kasbon" pada bulan jatuh tempo, sekali per periode (penanda
 * payroll_period_id, generate ulang tidak menggandakan). Saldo pinjaman
 * berkurang saat periode payroll ditandai paid, bukan saat generate,
 * agar angka sisa selalu mencerminkan uang yang benar-benar terpotong.
 */
class LoanService
{
    public function __construct(private AuditLogger $audit) {}

    /** Nominal cicilan reguler (sisa pembulatan di cicilan terakhir). */
    public function installmentAmount(float $amount, int $tenorMonths): int
    {
        return intdiv((int) round($amount), max(1, $tenorMonths));
    }

    /**
     * Validasi batas cicilan: tidak melebihi rasio config dari
     * gaji pokok + tunjangan tetap karyawan.
     *
     * @throws ValidationException
     */
    public function assertWithinLimit(Employee $employee, float $amount, int $tenorMonths): void
    {
        $installment = $this->installmentAmount($amount, $tenorMonths);
        $limit = (int) floor(
            $employee->bpjsBase() * (float) config('payroll.loan.max_installment_ratio', 0.5)
        );

        if ($installment > $limit) {
            throw ValidationException::withMessages([
                'amount' => 'Cicilan per bulan Rp'.number_format($installment, 0, ',', '.')
                    .' melebihi batas '.(config('payroll.loan.max_installment_ratio', 0.5) * 100)
                    .'% gaji pokok + tunjangan tetap (maks Rp'
                    .number_format($limit, 0, ',', '.').'). Kurangi jumlah atau perpanjang tenor.',
            ]);
        }
    }

    /** Status awal pengajuan karyawan (pola Fase 3). */
    public function initialStatus(Employee $requester): string
    {
        $supervisor = $requester->supervisor;

        return $supervisor !== null
            && $supervisor->id !== $requester->id
            && $supervisor->isWorking()
                ? EmployeeLoan::STATUS_PENDING_SUPERVISOR
                : EmployeeLoan::STATUS_PENDING_HR;
    }

    /** Boleh memutuskan pengajuan pada tahap saat ini? */
    public function canDecide(EmployeeLoan $loan, ?Employee $actor): bool
    {
        if ($actor === null || ! $loan->isPending() || $actor->id === $loan->employee_id) {
            return false;
        }

        if ($loan->status === EmployeeLoan::STATUS_PENDING_SUPERVISOR) {
            $supervisor = $loan->employee?->supervisor;

            if ($supervisor !== null && $supervisor->isWorking()) {
                return $actor->id === $supervisor->id;
            }

            return $actor->isHr();
        }

        return $actor->isHr();
    }

    /** Setujui satu tahap; tahap HR final membuat jadwal cicilan. */
    public function approve(EmployeeLoan $loan, Employee $actor): string
    {
        $this->assertCanDecide($loan, $actor);
        $oldStatus = $loan->status;

        if ($loan->status === EmployeeLoan::STATUS_PENDING_SUPERVISOR
            && $loan->employee?->supervisor?->isWorking()
            && $actor->id === $loan->employee->supervisor_id) {
            $loan->update([
                'status' => EmployeeLoan::STATUS_PENDING_HR,
                'supervisor_approved_by' => $actor->id,
                'supervisor_approved_at' => now(),
            ]);
            $this->audit->log('loan_approved', $loan,
                "Kasbon {$loan->employee?->fullname} disetujui atasan langsung, menunggu HR final",
                ['status' => $oldStatus], ['status' => $loan->status], $actor);

            return $loan->status;
        }

        $this->activate($loan, $actor);
        $this->audit->log('loan_approved', $loan,
            "Kasbon {$loan->employee?->fullname} disetujui HR (final)",
            ['status' => $oldStatus],
            ['status' => $loan->status, 'amount' => $loan->amount,
                'tenor_months' => $loan->tenor_months], $actor);

        return $loan->status;
    }

    public function reject(EmployeeLoan $loan, Employee $actor, string $reason): void
    {
        $this->assertCanDecide($loan, $actor);
        $oldStatus = $loan->status;

        $loan->update([
            'status' => EmployeeLoan::STATUS_REJECTED,
            'rejected_by' => $actor->id,
            'rejection_reason' => $reason,
        ]);

        $this->audit->log('loan_rejected', $loan,
            "Kasbon {$loan->employee?->fullname} ditolak",
            ['status' => $oldStatus],
            ['status' => $loan->status, 'rejection_reason' => $reason], $actor);
    }

    /**
     * Aktifkan pinjaman approved dan buat jadwal cicilan mulai bulan
     * berikutnya. Dipakai persetujuan HR final dan pembuatan langsung
     * oleh HR.
     */
    public function activate(EmployeeLoan $loan, Employee $actor): void
    {
        DB::transaction(function () use ($loan, $actor) {
            $approvedAt = now();
            $installment = $this->installmentAmount((float) $loan->amount, $loan->tenor_months);
            $total = (int) round($loan->amount);

            $loan->update([
                'status' => EmployeeLoan::STATUS_APPROVED,
                'installment_amount' => $installment,
                'hr_approved_by' => $actor->isHr() ? $actor->id : $loan->hr_approved_by,
                'hr_approved_at' => $actor->isHr() ? $approvedAt : $loan->hr_approved_at,
                'approved_at' => $approvedAt,
            ]);

            $loan->installments()->delete();
            $firstDue = Carbon::create($approvedAt->year, $approvedAt->month, 1)->addMonth();

            for ($sequence = 1; $sequence <= $loan->tenor_months; $sequence++) {
                $due = $firstDue->copy()->addMonths($sequence - 1);
                $amount = $sequence === $loan->tenor_months
                    ? $total - $installment * ($loan->tenor_months - 1)
                    : $installment;

                $loan->installments()->create([
                    'sequence' => $sequence,
                    'due_year' => $due->year,
                    'due_month' => $due->month,
                    'amount' => $amount,
                    'status' => LoanInstallment::STATUS_SCHEDULED,
                ]);
            }
        });
    }

    /**
     * Batalkan sebelum cair: masih menunggu persetujuan, atau approved
     * tetapi belum ada cicilan yang masuk payroll/terbayar.
     */
    public function cancel(EmployeeLoan $loan, Employee $actor): void
    {
        $cancellable = $loan->isPending()
            || ($loan->status === EmployeeLoan::STATUS_APPROVED
                && ! $loan->installments()
                    ->whereIn('status', [LoanInstallment::STATUS_CLAIMED, LoanInstallment::STATUS_PAID])
                    ->exists());

        if (! $cancellable) {
            throw ValidationException::withMessages([
                'status' => 'Kasbon yang cicilannya sudah masuk payroll tidak dapat dibatalkan; gunakan pelunasan dipercepat.',
            ]);
        }

        $oldStatus = $loan->status;
        DB::transaction(function () use ($loan) {
            $loan->installments()
                ->where('status', LoanInstallment::STATUS_SCHEDULED)
                ->update(['status' => LoanInstallment::STATUS_CANCELLED]);
            $loan->update(['status' => EmployeeLoan::STATUS_CANCELLED]);
        });

        $this->audit->log('loan_cancelled', $loan,
            "Kasbon {$loan->employee?->fullname} dibatalkan sebelum cair",
            ['status' => $oldStatus], ['status' => $loan->status], $actor);
    }

    /** Pelunasan dipercepat oleh HR: sisa cicilan ditandai terbayar. */
    public function payoff(EmployeeLoan $loan, Employee $actor): void
    {
        if ($loan->status !== EmployeeLoan::STATUS_APPROVED) {
            throw ValidationException::withMessages([
                'status' => 'Hanya kasbon berjalan yang dapat dilunasi dipercepat.',
            ]);
        }

        DB::transaction(function () use ($loan) {
            $loan->installments()
                ->whereIn('status', [LoanInstallment::STATUS_SCHEDULED, LoanInstallment::STATUS_CLAIMED])
                ->update([
                    'status' => LoanInstallment::STATUS_PAID,
                    'paid_at' => now(),
                    'paid_via' => 'pelunasan_dipercepat',
                ]);
            $loan->update([
                'status' => EmployeeLoan::STATUS_PAID_OFF,
                'paid_off_at' => now(),
            ]);
        });

        $this->audit->log('loan_paid_off', $loan,
            "Kasbon {$loan->employee?->fullname} dilunasi dipercepat",
            ['status' => EmployeeLoan::STATUS_APPROVED],
            ['status' => EmployeeLoan::STATUS_PAID_OFF, 'amount' => $loan->amount], $actor);
    }

    /**
     * Klaim cicilan jatuh tempo bulan periode ini untuk satu karyawan.
     *
     * @return int total potongan cicilan kasbon
     */
    public function claimForPayroll(PayrollPeriod $period, Employee $employee): int
    {
        $installments = LoanInstallment::query()
            ->where('due_year', $period->year)
            ->where('due_month', $period->month)
            ->whereIn('status', [LoanInstallment::STATUS_SCHEDULED, LoanInstallment::STATUS_CLAIMED])
            ->whereHas('loan', fn ($query) => $query
                ->where('employee_id', $employee->id)
                ->where('status', EmployeeLoan::STATUS_APPROVED))
            ->where(fn ($query) => $query
                ->whereNull('payroll_period_id')
                ->orWhere('payroll_period_id', $period->id))
            ->get();

        $total = 0;

        foreach ($installments as $installment) {
            $installment->update([
                'status' => LoanInstallment::STATUS_CLAIMED,
                'payroll_period_id' => $period->id,
            ]);
            $total += (int) round($installment->amount);
        }

        return $total;
    }

    /**
     * Periode dibayar: cicilan yang masuk periode ini menjadi terbayar
     * sehingga saldo pinjaman berkurang; pinjaman lunas bila semua
     * cicilannya terbayar.
     */
    public function syncPaidForPeriod(PayrollPeriod $period): void
    {
        $installments = LoanInstallment::query()
            ->where('payroll_period_id', $period->id)
            ->where('status', LoanInstallment::STATUS_CLAIMED)
            ->with('loan')
            ->get();

        foreach ($installments as $installment) {
            $installment->update([
                'status' => LoanInstallment::STATUS_PAID,
                'paid_at' => now(),
                'paid_via' => 'payroll',
            ]);

            $loan = $installment->loan;
            if ($loan !== null
                && $loan->status === EmployeeLoan::STATUS_APPROVED
                && ! $loan->installments()
                    ->whereIn('status', [LoanInstallment::STATUS_SCHEDULED, LoanInstallment::STATUS_CLAIMED])
                    ->exists()) {
                $loan->update([
                    'status' => EmployeeLoan::STATUS_PAID_OFF,
                    'paid_off_at' => now(),
                ]);
            }
        }
    }

    private function assertCanDecide(EmployeeLoan $loan, Employee $actor): void
    {
        if (! $this->canDecide($loan, $actor)) {
            throw ValidationException::withMessages([
                'status' => 'Anda tidak berhak memutuskan kasbon ini pada tahap saat ini.',
            ]);
        }
    }
}
