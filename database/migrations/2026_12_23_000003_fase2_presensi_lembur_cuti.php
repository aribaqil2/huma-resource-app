<?php

use Carbon\Carbon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 2: fondasi presensi (jam masuk/pulang + keterlambatan), hari libur,
 * lembur, cuti, dan kolom integrasi payroll.
 *
 * Kolom lama presences.check_in/check_out/date tetap dipertahankan dan
 * disinkronkan oleh PresenceService. Nilai leave_type/status lama
 * dinormalisasi ke nilai baru; normalisasi ini tidak dibalikkan di down().
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('company_settings', function (Blueprint $table) {
            $table->time('work_start_time')->default('08:00:00');
            $table->time('work_end_time')->default('17:00:00');
            $table->unsignedInteger('late_tolerance_minutes')->default(5);
            $table->unsignedTinyInteger('work_days_per_week')->default(5);
        });

        Schema::table('employees', function (Blueprint $table) {
            $table->unsignedInteger('annual_leave_quota')->default(12);
        });

        Schema::table('presences', function (Blueprint $table) {
            $table->dateTime('checked_in_at')->nullable();
            $table->dateTime('checked_out_at')->nullable();
            $table->unsignedInteger('late_minutes')->default(0);
            $table->unsignedInteger('work_minutes')->default(0);
            $table->text('notes')->nullable();
            $table->string('location_type')->default('office');
        });

        $this->backfillPresenceTimes();

        // Satu presensi per karyawan per hari. Unique ini juga berlaku untuk
        // baris soft-deleted; PresenceService memulihkan baris terhapus hari
        // yang sama alih-alih membuat baris baru.
        Schema::table('presences', function (Blueprint $table) {
            $table->unique(['employee_id', 'date']);
        });

        Schema::create('holidays', function (Blueprint $table) {
            $table->id();
            $table->date('date')->unique();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('overtime_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees');
            $table->date('date');
            $table->time('start_time');
            $table->time('end_time');
            $table->decimal('hours', 5, 2);
            $table->text('reason');
            $table->string('status')->default('pending');
            $table->decimal('amount', 15, 2)->default(0);
            $table->foreignId('approved_by')->nullable()
                ->constrained('employees')->nullOnDelete();
            $table->dateTime('approved_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->foreignId('payroll_period_id')->nullable()
                ->constrained('payroll_periods')->nullOnDelete();
            $table->timestamps();

            $table->index(['employee_id', 'date']);
        });

        Schema::table('leave_requests', function (Blueprint $table) {
            $table->text('reason')->nullable();
            $table->string('attachment_path')->nullable();
            $table->string('attachment_original_name')->nullable();
            $table->foreignId('approved_by')->nullable()
                ->constrained('employees')->nullOnDelete();
            $table->dateTime('approved_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->unsignedInteger('total_days')->default(0);
        });

        $this->normalizeLeaveRequests();

        Schema::table('payrolls', function (Blueprint $table) {
            $table->decimal('overtime_pay', 15, 2)->default(0);
            $table->decimal('overtime_hours', 6, 2)->default(0);
            $table->unsignedInteger('unpaid_leave_days')->default(0);
            $table->decimal('unpaid_leave_deduction', 15, 2)->default(0);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('overtime_requests');
        Schema::dropIfExists('holidays');

        Schema::table('payrolls', function (Blueprint $table) {
            $table->dropColumn([
                'overtime_pay', 'overtime_hours',
                'unpaid_leave_days', 'unpaid_leave_deduction',
            ]);
        });

        Schema::table('leave_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('approved_by');
        });
        Schema::table('leave_requests', function (Blueprint $table) {
            $table->dropColumn([
                'reason', 'attachment_path', 'attachment_original_name',
                'approved_at', 'rejection_reason', 'total_days',
            ]);
        });

        Schema::table('presences', function (Blueprint $table) {
            $table->dropUnique(['employee_id', 'date']);
        });
        Schema::table('presences', function (Blueprint $table) {
            $table->dropColumn([
                'checked_in_at', 'checked_out_at', 'late_minutes',
                'work_minutes', 'notes', 'location_type',
            ]);
        });

        Schema::table('employees', function (Blueprint $table) {
            $table->dropColumn('annual_leave_quota');
        });

        Schema::table('company_settings', function (Blueprint $table) {
            $table->dropColumn([
                'work_start_time', 'work_end_time',
                'late_tolerance_minutes', 'work_days_per_week',
            ]);
        });

        // Normalisasi leave_type/status lama tidak dibalikkan: nilai baru
        // (annual/sick/permission, approved/rejected) tetap valid dibaca
        // aplikasi lama sebagai string biasa.
    }

    /**
     * Isi checked_in_at/checked_out_at dari kolom lama check_in/check_out.
     *
     * Nilai lama berupa datetime dipakai apa adanya. Nilai lama yang hanya
     * tanggal (kolom lama bertipe date, atau jam 00:00:00) digabung dengan
     * kolom date memakai jam kerja baku 08:00 untuk masuk dan 17:00 untuk
     * pulang. work_minutes dihitung bila keduanya tersedia.
     */
    private function backfillPresenceTimes(): void
    {
        DB::table('presences')->orderBy('id')->chunkById(500, function ($presences) {
            foreach ($presences as $presence) {
                $date = $this->parseDate($presence->date)
                    ?? $this->parseDate($presence->check_in)
                    ?? now()->toDateString();

                $checkedInAt = $this->combineLegacyValue($presence->check_in, $date, '08:00:00');
                $checkedOutAt = $this->combineLegacyValue($presence->check_out, $date, '17:00:00');

                $workMinutes = 0;
                if ($checkedInAt && $checkedOutAt && $checkedOutAt->greaterThan($checkedInAt)) {
                    $workMinutes = (int) $checkedInAt->diffInMinutes($checkedOutAt);
                }

                DB::table('presences')->where('id', $presence->id)->update([
                    'date' => $date,
                    'checked_in_at' => $checkedInAt?->format('Y-m-d H:i:s'),
                    'checked_out_at' => $checkedOutAt?->format('Y-m-d H:i:s'),
                    'work_minutes' => $workMinutes,
                ]);
            }
        });
    }

    private function combineLegacyValue(mixed $value, string $date, string $fallbackTime): ?Carbon
    {
        if ($value === null || trim((string) $value) === '' || str_starts_with((string) $value, '0000-00-00')) {
            return null;
        }

        $value = trim((string) $value);

        // Hanya tanggal, atau datetime tepat tengah malam dari kolom date:
        // jam aslinya tidak tercatat, pakai jam baku pada tanggal presensi.
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)
            || preg_match('/^\d{4}-\d{2}-\d{2}[ T]00:00(:00)?$/', $value)) {
            return Carbon::parse("{$date} {$fallbackTime}");
        }

        return Carbon::parse($value);
    }

    private function parseDate(mixed $value): ?string
    {
        if ($value === null || trim((string) $value) === '' || str_starts_with((string) $value, '0000-00-00')) {
            return null;
        }

        return Carbon::parse((string) $value)->toDateString();
    }

    private function normalizeLeaveRequests(): void
    {
        $leaveTypes = [
            'vacation' => 'annual',
            'sick leave' => 'sick',
            'birth leave' => 'permission',
        ];

        foreach ($leaveTypes as $old => $new) {
            DB::table('leave_requests')->where('leave_type', $old)
                ->update(['leave_type' => $new]);
        }

        $statuses = [
            'confirm' => 'approved',
            'reject' => 'rejected',
        ];

        foreach ($statuses as $old => $new) {
            DB::table('leave_requests')->where('status', $old)
                ->update(['status' => $new]);
        }
    }
};
