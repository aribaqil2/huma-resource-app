<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\PayrollPeriod;
use App\Models\ThrPayment;
use App\Models\ThrPaymentItem;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * THR keagamaan (Permenaker 6/2016).
 *
 * Desain pembayaran: THR adalah entitas sendiri dengan snapshot nominal
 * per karyawan dan slip THR, tetapi uangnya dibayar lewat payroll bulan
 * pembayaran sebagai komponen penghasilan kena pajak (tidak masuk dasar
 * BPJS). Satu jalur pajak saja: PPh 21 THR dipotong bersama gaji bulan
 * itu (TER, atau hitung ulang setahun bila bulan pembayaran Desember),
 * sehingga tidak ada perhitungan pajak ganda. Status THR menjadi paid
 * saat periode payroll bulan pembayaran ditandai dibayar. Konsekuensi:
 * HR perlu membuat periode payroll bulan pembayaran dan menyelaraskan
 * tanggal bayarnya dengan batas H-7 sebelum hari raya.
 *
 * Rumus: masa kerja bulan penuh dari hire_date sampai tanggal hari
 * raya. >= 12 bulan: 1 bulan upah (gaji pokok + tunjangan tetap).
 * 1-11 bulan: masa kerja/12 x 1 bulan upah. < 1 bulan: tidak berhak.
 */
class ThrService
{
    public function __construct(
        private MakerCheckerService $makerChecker,
        private AuditLogger $audit,
    ) {}

    /** Masa kerja bulan penuh dari tanggal masuk sampai tanggal acuan. */
    public function monthsOfService(?Carbon $hireDate, Carbon $referenceDate): int
    {
        if ($hireDate === null || $hireDate->gt($referenceDate)) {
            return 0;
        }

        $months = ($referenceDate->year - $hireDate->year) * 12
            + ($referenceDate->month - $hireDate->month);

        if ($referenceDate->day < $hireDate->day) {
            $months--;
        }

        return max(0, $months);
    }

    /** Nominal THR satu karyawan dari dasar upah dan masa kerja. */
    public function amountFor(float $wageBase, int $monthsOfService): int
    {
        if ($monthsOfService < 1) {
            return 0;
        }

        $fullMonths = app()->bound('config')
            ? (int) config('payroll.thr.full_months', 12)
            : 12;

        return $monthsOfService >= $fullMonths
            ? (int) round($wageBase)
            : (int) round($wageBase * $monthsOfService / $fullMonths);
    }

    /**
     * Generate/ulang snapshot THR semua karyawan aktif & probation.
     * Hanya saat draft; snapshot lama diganti seluruhnya.
     */
    public function generate(ThrPayment $thr, Employee $actor): int
    {
        if ($thr->status !== ThrPayment::STATUS_DRAFT) {
            throw ValidationException::withMessages([
                'status' => 'THR yang sudah disetujui tidak dapat di-generate ulang.',
            ]);
        }

        $employees = Employee::working()->orderBy('fullname')->get();

        DB::transaction(function () use ($thr, $employees) {
            $thr->items()->delete();

            foreach ($employees as $employee) {
                $months = $this->monthsOfService($employee->hire_date, $thr->holiday_date);
                $wageBase = $employee->bpjsBase();

                $thr->items()->create([
                    'employee_id' => $employee->id,
                    'employee_name' => $employee->fullname,
                    'hire_date' => $employee->hire_date,
                    'months_of_service' => $months,
                    'wage_base' => $wageBase,
                    'amount' => $this->amountFor($wageBase, $months),
                ]);
            }
        });

        $this->audit->log('thr_generated', $thr,
            "THR {$thr->holiday_name} dihitung untuk {$employees->count()} karyawan",
            null, ['employees' => $employees->count(),
                'total' => (float) $thr->items()->sum('amount')], $actor);

        return $employees->count();
    }

    /** Setujui THR: maker-checker, pembuat tidak boleh menyetujui. */
    public function approve(ThrPayment $thr, Employee $actor): void
    {
        if ($thr->status !== ThrPayment::STATUS_DRAFT) {
            throw ValidationException::withMessages([
                'status' => 'Hanya THR draft yang dapat disetujui.',
            ]);
        }

        if ($thr->items()->count() === 0) {
            throw ValidationException::withMessages([
                'status' => 'Generate THR terlebih dahulu sebelum menyetujui.',
            ]);
        }

        $check = $this->makerChecker->check($actor, [$thr->created_by]);
        if (! $check['allowed']) {
            throw ValidationException::withMessages(['status' => $check['reason']]);
        }

        $thr->update([
            'status' => ThrPayment::STATUS_APPROVED,
            'approved_by' => $actor->id,
            'approved_at' => now(),
        ]);

        if ($check['bypassed']) {
            $this->audit->log('maker_checker_bypassed', $thr,
                "Maker-checker THR {$thr->holiday_name} dilewati (satu HR)",
                null, ['approved_by' => $actor->id], $actor);
        }

        $this->audit->log('thr_approved', $thr,
            "THR {$thr->holiday_name} disetujui",
            ['status' => ThrPayment::STATUS_DRAFT],
            ['status' => ThrPayment::STATUS_APPROVED,
                'total' => (float) $thr->items()->sum('amount')], $actor);
    }

    /**
     * Klaim item THR approved yang tanggal bayarnya jatuh di bulan
     * periode payroll ini untuk satu karyawan (pola lembur Fase 2:
     * penanda payroll_period_id mencegah dobel saat generate ulang).
     *
     * @return array{0: int, 1: list<string>} total THR dan nama komponen
     */
    public function claimForPayroll(PayrollPeriod $period, Employee $employee): array
    {
        $items = ThrPaymentItem::query()
            ->where('employee_id', $employee->id)
            ->where('amount', '>', 0)
            ->whereHas('thrPayment', fn ($query) => $query
                ->where('status', ThrPayment::STATUS_APPROVED)
                ->whereYear('pay_date', $period->year)
                ->whereMonth('pay_date', $period->month))
            ->where(fn ($query) => $query
                ->whereNull('payroll_period_id')
                ->orWhere('payroll_period_id', $period->id))
            ->with('thrPayment')
            ->get();

        $total = 0;
        $names = [];

        foreach ($items as $item) {
            $item->update(['payroll_period_id' => $period->id]);
            $total += (int) round($item->amount);
            $names[] = 'THR '.$item->thrPayment->holiday_name;
        }

        return [$total, $names];
    }

    /** Tandai THR paid bila semua itemnya terbayar lewat periode ini. */
    public function syncPaidForPeriod(PayrollPeriod $period): void
    {
        ThrPayment::query()
            ->where('status', ThrPayment::STATUS_APPROVED)
            ->whereHas('items', fn ($query) => $query
                ->where('payroll_period_id', $period->id))
            ->get()
            ->each(function (ThrPayment $thr) {
                $unpaid = $thr->items()
                    ->where('amount', '>', 0)
                    ->where(fn ($query) => $query
                        ->whereNull('payroll_period_id')
                        ->orWhereHas('payrollPeriod',
                            fn ($periodQuery) => $periodQuery
                                ->where('status', '!=', PayrollPeriod::STATUS_PAID)))
                    ->exists();

                if (! $unpaid) {
                    $thr->update([
                        'status' => ThrPayment::STATUS_PAID,
                        'paid_at' => now(),
                    ]);
                }
            });
    }
}
