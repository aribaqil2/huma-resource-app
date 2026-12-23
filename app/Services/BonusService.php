<?php

namespace App\Services;

use App\Models\Bonus;
use App\Models\Employee;
use App\Models\PayrollPeriod;
use Illuminate\Validation\ValidationException;

/**
 * Bonus terstruktur: HR membuat, HR lain menyetujui (maker-checker,
 * tanpa self-approval termasuk bonus untuk diri sendiri). Bonus
 * approved masuk payroll periode target sekali saja sebagai komponen
 * "Bonus ..." yang kena pajak, ditandai payroll_period_id seperti
 * lembur; status menjadi paid saat periode itu dibayar.
 */
class BonusService
{
    public function __construct(
        private MakerCheckerService $makerChecker,
        private AuditLogger $audit,
    ) {}

    public function approve(Bonus $bonus, Employee $actor): void
    {
        $this->assertPending($bonus);

        if ($actor->id === $bonus->employee_id) {
            throw ValidationException::withMessages([
                'status' => 'Bonus untuk diri sendiri tidak boleh disetujui sendiri.',
            ]);
        }

        $check = $this->makerChecker->check($actor, [$bonus->created_by]);
        if (! $check['allowed']) {
            throw ValidationException::withMessages(['status' => $check['reason']]);
        }

        $bonus->update([
            'status' => Bonus::STATUS_APPROVED,
            'approved_by' => $actor->id,
            'approved_at' => now(),
        ]);

        if ($check['bypassed']) {
            $this->audit->log('maker_checker_bypassed', $bonus,
                "Maker-checker bonus {$bonus->title} dilewati (satu HR)",
                null, ['approved_by' => $actor->id], $actor);
        }

        $this->audit->log('bonus_approved', $bonus,
            "Bonus {$bonus->title} untuk {$bonus->employee?->fullname} disetujui",
            ['status' => Bonus::STATUS_PENDING],
            ['status' => Bonus::STATUS_APPROVED, 'amount' => $bonus->amount], $actor);
    }

    public function reject(Bonus $bonus, Employee $actor, string $reason): void
    {
        $this->assertPending($bonus);

        if ($actor->id === $bonus->created_by || $actor->id === $bonus->employee_id) {
            throw ValidationException::withMessages([
                'status' => 'Pembuat/penerima bonus tidak boleh menolak bonus ini.',
            ]);
        }

        $bonus->update([
            'status' => Bonus::STATUS_REJECTED,
            'rejected_by' => $actor->id,
            'rejection_reason' => $reason,
        ]);

        $this->audit->log('bonus_rejected', $bonus,
            "Bonus {$bonus->title} untuk {$bonus->employee?->fullname} ditolak",
            ['status' => Bonus::STATUS_PENDING],
            ['status' => Bonus::STATUS_REJECTED, 'rejection_reason' => $reason], $actor);
    }

    /**
     * Klaim bonus approved target bulan periode ini untuk satu karyawan.
     *
     * @return array{0: int, 1: list<array{name: string, amount: int}>}
     */
    public function claimForPayroll(PayrollPeriod $period, Employee $employee): array
    {
        $bonuses = Bonus::query()
            ->where('employee_id', $employee->id)
            ->where('status', Bonus::STATUS_APPROVED)
            ->where('target_year', $period->year)
            ->where('target_month', $period->month)
            ->where(fn ($query) => $query
                ->whereNull('payroll_period_id')
                ->orWhere('payroll_period_id', $period->id))
            ->orderBy('id')
            ->get();

        $total = 0;
        $components = [];

        foreach ($bonuses as $bonus) {
            $bonus->update(['payroll_period_id' => $period->id]);
            $amount = (int) round($bonus->amount);
            $total += $amount;
            $components[] = ['name' => $bonus->componentName(), 'amount' => $amount];
        }

        return [$total, $components];
    }

    /** Bonus yang masuk periode ini menjadi paid saat periode dibayar. */
    public function syncPaidForPeriod(PayrollPeriod $period): void
    {
        Bonus::query()
            ->where('payroll_period_id', $period->id)
            ->where('status', Bonus::STATUS_APPROVED)
            ->update(['status' => Bonus::STATUS_PAID]);
    }

    private function assertPending(Bonus $bonus): void
    {
        if ($bonus->status !== Bonus::STATUS_PENDING) {
            throw ValidationException::withMessages([
                'status' => 'Hanya bonus yang menunggu persetujuan yang dapat diputuskan.',
            ]);
        }
    }
}
