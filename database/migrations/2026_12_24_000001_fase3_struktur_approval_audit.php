<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 3: struktur organisasi, izin per role, approval berjenjang,
 * audit log, riwayat & dokumen karyawan.
 *
 * Normalisasi data lama:
 * - employees.status: inactive -> resigned; nilai tak dikenal -> active
 *   hanya bila kosong, selain itu resigned (tidak lagi bekerja).
 * - leave/overtime status pending -> pending_hr (tahap atasan belum ada
 *   pada data lama, jadi langsung menunggu HR seperti sebelumnya).
 * - Pengajuan approved lama dicatat sebagai persetujuan HR final.
 * Normalisasi ini tidak dibalikkan persis di down() (pending_* menjadi
 * pending, inactive tidak dipulihkan).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->foreignId('supervisor_id')->nullable()
                ->constrained('employees')->nullOnDelete();
            $table->string('branch')->nullable();
            $table->date('contract_end_date')->nullable();
            $table->date('probation_end_date')->nullable();
            $table->date('resign_date')->nullable();
        });

        // Impor CSV tidak membawa alamat/telepon/tanggal lahir; kolom ini
        // dilonggarkan agar data yang belum diketahui tidak dikarang.
        Schema::table('employees', function (Blueprint $table) {
            $table->string('phone_number')->nullable()->change();
            $table->string('address')->nullable()->change();
            $table->date('birth_date')->nullable()->change();
        });

        $this->normalizeEmployeeStatuses();

        Schema::table('departments', function (Blueprint $table) {
            $table->foreignId('head_employee_id')->nullable()
                ->constrained('employees')->nullOnDelete();
        });

        Schema::table('roles', function (Blueprint $table) {
            $table->json('permissions')->nullable();
        });

        foreach (['leave_requests', 'overtime_requests'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->foreignId('supervisor_approved_by')->nullable()
                    ->constrained('employees')->nullOnDelete();
                $table->dateTime('supervisor_approved_at')->nullable();
                $table->foreignId('hr_approved_by')->nullable()
                    ->constrained('employees')->nullOnDelete();
                $table->dateTime('hr_approved_at')->nullable();
                $table->foreignId('rejected_by')->nullable()
                    ->constrained('employees')->nullOnDelete();
                $table->string('rejected_stage')->nullable();
            });

            $this->normalizeApprovalStatuses($tableName);
        }

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()
                ->constrained('users')->nullOnDelete();
            $table->foreignId('employee_id')->nullable()
                ->constrained('employees')->nullOnDelete();
            $table->string('action');
            $table->nullableMorphs('auditable');
            $table->string('description');
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['action', 'created_at']);
            $table->index(['employee_id', 'created_at']);
        });

        Schema::create('employee_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->string('field');
            $table->string('old_value')->nullable();
            $table->string('new_value')->nullable();
            $table->foreignId('changed_by')->nullable()
                ->constrained('employees')->nullOnDelete();
            $table->date('effective_date');
            $table->text('note')->nullable();
            $table->timestamps();

            $table->index(['employee_id', 'effective_date']);
        });

        Schema::create('employee_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->string('type');
            $table->string('title');
            $table->string('file_path');
            $table->string('original_filename')->nullable();
            $table->string('mime_type')->nullable();
            $table->unsignedBigInteger('file_size')->nullable();
            $table->foreignId('uploaded_by')->nullable()
                ->constrained('employees')->nullOnDelete();
            $table->timestamps();

            $table->index(['employee_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_documents');
        Schema::dropIfExists('employee_histories');
        Schema::dropIfExists('audit_logs');

        foreach (['leave_requests', 'overtime_requests'] as $tableName) {
            DB::table($tableName)
                ->whereIn('status', ['pending_supervisor', 'pending_hr'])
                ->update(['status' => 'pending']);

            Schema::table($tableName, function (Blueprint $table) {
                $table->dropConstrainedForeignId('supervisor_approved_by');
                $table->dropConstrainedForeignId('hr_approved_by');
                $table->dropConstrainedForeignId('rejected_by');
            });
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropColumn([
                    'supervisor_approved_at', 'hr_approved_at', 'rejected_stage',
                ]);
            });
        }

        Schema::table('roles', function (Blueprint $table) {
            $table->dropColumn('permissions');
        });

        Schema::table('departments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('head_employee_id');
        });

        Schema::table('employees', function (Blueprint $table) {
            $table->dropConstrainedForeignId('supervisor_id');
        });
        Schema::table('employees', function (Blueprint $table) {
            $table->dropColumn([
                'branch', 'contract_end_date', 'probation_end_date', 'resign_date',
            ]);
        });
    }

    private function normalizeEmployeeStatuses(): void
    {
        DB::table('employees')->orderBy('id')->chunkById(500, function ($employees) {
            foreach ($employees as $employee) {
                $status = strtolower(trim((string) $employee->status));
                $normalized = match ($status) {
                    'active', 'probation', 'resigned', 'terminated' => $status,
                    '' => 'active',
                    // inactive dan nilai lama lain berarti tidak lagi bekerja.
                    default => 'resigned',
                };

                if ($normalized !== $employee->status) {
                    DB::table('employees')->where('id', $employee->id)
                        ->update(['status' => $normalized]);
                }
            }
        });
    }

    private function normalizeApprovalStatuses(string $tableName): void
    {
        DB::table($tableName)->where('status', 'pending')
            ->update(['status' => 'pending_hr']);

        // Persetujuan lama hanya oleh HR, jadi dicatat sebagai tahap HR.
        DB::table($tableName)->where('status', 'approved')
            ->update([
                'hr_approved_by' => DB::raw('approved_by'),
                'hr_approved_at' => DB::raw('approved_at'),
            ]);

        DB::table($tableName)->where('status', 'rejected')
            ->whereNull('rejected_stage')
            ->update(['rejected_stage' => 'hr']);
    }
};
