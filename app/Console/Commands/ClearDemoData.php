<?php

namespace App\Console\Commands;

use App\Models\Announcement;
use App\Models\Asset;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\JobOpening;
use App\Models\Payroll;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Menghapus hanya data uji coba DemoDataSeeder (nomor karyawan DEMO-*,
 * aset DEMO-*, judul berawalan [Demo]). Data asli tidak disentuh.
 */
class ClearDemoData extends Command
{
    protected $signature = 'demo:clear {--force : Lewati konfirmasi}';

    protected $description = 'Hapus data uji coba dari DemoDataSeeder';

    public function handle(): int
    {
        $employeeIds = Employee::withTrashed()
            ->where('employee_number', 'like', 'DEMO-%')
            ->pluck('id');

        if ($employeeIds->isEmpty()) {
            $this->info('Tidak ada data demo yang ditemukan.');

            return self::SUCCESS;
        }

        if (Payroll::whereIn('employee_id', $employeeIds)->exists()) {
            $this->error('Data demo sudah masuk payroll. Hapus/periode payroll terkait dulu agar riwayat gaji tidak rusak.');

            return self::FAILURE;
        }

        if (! $this->option('force') && ! $this->confirm("Hapus {$employeeIds->count()} karyawan demo beserta data terkaitnya?")) {
            $this->info('Dibatalkan.');

            return self::SUCCESS;
        }

        DB::transaction(function () use ($employeeIds) {
            foreach ([
                'presences', 'tasks', 'leave_requests', 'overtime_requests',
                'reimbursements', 'asset_assignments', 'employee_documents',
                'employee_histories', 'onboarding_checklists', 'app_notifications',
            ] as $table) {
                if (! Schema::hasTable($table)) {
                    continue;
                }
                $column = $table === 'tasks' ? 'assigned_to' : 'employee_id';
                if (Schema::hasColumn($table, $column)) {
                    DB::table($table)->whereIn($column, $employeeIds)->delete();
                }
            }

            Asset::where('code', 'like', 'DEMO-%')->delete();
            Announcement::where('title', 'like', '[Demo]%')->delete();
            Holiday::where('name', 'like', '%(Demo)%')->delete();

            $openingIds = JobOpening::withTrashed()->where('title', 'like', '[Demo]%')->pluck('id');
            DB::table('job_applications')->whereIn('job_opening_id', $openingIds)->delete();
            JobOpening::withTrashed()->whereIn('id', $openingIds)->forceDelete();

            User::whereIn('employee_id', $employeeIds)->delete();
            Employee::withTrashed()->whereIn('id', $employeeIds)->forceDelete();
        });

        $this->info('Data demo berhasil dihapus.');

        return self::SUCCESS;
    }
}
