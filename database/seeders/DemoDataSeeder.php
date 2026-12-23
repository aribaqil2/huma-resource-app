<?php

namespace Database\Seeders;

use App\Models\Announcement;
use App\Models\Asset;
use App\Models\AssetAssignment;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\JobApplication;
use App\Models\JobOpening;
use App\Models\LeaveRequest;
use App\Models\OvertimeRequest;
use App\Models\Presence;
use App\Models\Reimbursement;
use App\Models\Role;
use App\Models\Task;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

/**
 * Data uji coba fiktif: 12 karyawan demo lintas departemen beserta data
 * terkait (presensi, task, cuti, lembur, aset, rekrutmen, dan lain-lain).
 *
 * Sengaja TIDAK dipanggil DatabaseSeeder agar tidak masuk produksi tanpa
 * sengaja. Jalankan manual:
 *
 *     php artisan db:seed --class=DemoDataSeeder
 *
 * Idempotent: aman dijalankan berulang, tidak menggandakan data dan tidak
 * menimpa password akun demo yang sudah diganti. Semua data demo berpenanda
 * email @cereaktive.test dan nomor karyawan berawalan DEMO-; hapus dengan
 * perintah `php artisan demo:clear`.
 */
class DemoDataSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(CompanyBootstrapSeeder::class);

        $departments = $this->departments();
        $roles = Role::pluck('id', 'title');
        $hrAdmin = Employee::where('email', 'hr@cereaktive.test')->first();
        $employees = $this->employees($departments, $roles, $hrAdmin);

        $this->presences($employees);
        $this->tasks($employees);
        $this->leaveRequests($employees, $hrAdmin);
        $this->overtime($employees, $hrAdmin);
        $this->holiday();
        $this->announcement($hrAdmin);
        $this->assets($employees, $hrAdmin);
        $this->reimbursements($employees, $hrAdmin);
        $this->recruitment($departments['IT'], $hrAdmin);
    }

    private function departments(): array
    {
        $result = [];
        foreach (['IT', 'HR', 'Finance', 'Marketing', 'Operasional'] as $name) {
            $result[$name] = Department::withTrashed()->updateOrCreate(
                ['name' => $name],
                ['description' => "Departemen {$name} (data uji coba)", 'status' => 'active']
            );
            if ($result[$name]->trashed()) {
                $result[$name]->restore();
            }
        }

        return $result;
    }

    private function employees(array $departments, $roles, ?Employee $hrAdmin): array
    {
        // [nama, departemen, role, jabatan, gaji, PTKP, bulan masa kerja, atasan(email|null=HR Admin), status]
        $rows = [
            ['Andi Pratama', 'IT', 'Manager', 'IT Manager', 15000000, 'K/1', 36, null, 'active'],
            ['Budi Santoso', 'IT', 'Developer', 'Backend Developer', 10000000, 'TK/0', 24, 'andi.pratama@cereaktive.test', 'active'],
            ['Citra Lestari', 'IT', 'Developer', 'Frontend Developer', 9000000, 'TK/1', 5, 'andi.pratama@cereaktive.test', 'active'],
            ['Dewi Anggraini', 'IT', 'Data Entry', 'IT Support', 5500000, 'TK/0', 14, 'andi.pratama@cereaktive.test', 'active'],
            ['Eko Wijaya', 'Finance', 'Manager', 'Finance Manager', 14000000, 'K/2', 30, null, 'active'],
            ['Fitri Rahmawati', 'Finance', 'Data Entry', 'Staff Finance', 6000000, 'K/0', 18, 'eko.wijaya@cereaktive.test', 'active'],
            ['Gilang Ramadhan', 'Finance', 'Data Entry', 'Staff Accounting', 7500000, 'TK/0', 8, 'eko.wijaya@cereaktive.test', 'probation'],
            ['Hana Kusuma', 'Marketing', 'Manager', 'Marketing Manager', 13000000, 'K/1', 28, null, 'active'],
            ['Ilham Saputra', 'Marketing', 'Data Entry', 'Staff Marketing', 6500000, 'TK/0', 16, 'hana.kusuma@cereaktive.test', 'active'],
            ['Joko Prasetyo', 'Operasional', 'Manager', 'Operations Manager', 12000000, 'K/3', 40, null, 'active'],
            ['Kartika Sari', 'Operasional', 'Data Entry', 'Staff Operasional', 5000000, 'TK/0', 3, 'joko.prasetyo@cereaktive.test', 'probation'],
            ['Lukman Hakim', 'HR', 'HR', 'HR Staff', 8000000, 'K/0', 20, null, 'active'],
        ];

        $employees = [];
        foreach ($rows as $i => [$name, $dept, $role, $position, $salary, $tax, $months, $supervisorEmail, $status]) {
            $email = str_replace(' ', '.', strtolower($name)).'@cereaktive.test';
            $supervisorId = $supervisorEmail
                ? ($employees[$supervisorEmail]->id ?? null)
                : $hrAdmin?->id;

            $employee = Employee::withTrashed()->updateOrCreate(
                ['email' => $email],
                [
                    'fullname' => $name,
                    'employee_number' => sprintf('DEMO-%03d', $i + 1),
                    'phone_number' => '0800000000'.str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT),
                    'whatsapp_number' => '0800000000'.str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT),
                    'address' => 'Jl. Contoh Demo No. '.($i + 1).', Cilacap',
                    'birth_date' => now()->subYears(24 + $i)->toDateString(),
                    'hire_date' => now()->subMonths($months)->toDateString(),
                    'department_id' => $departments[$dept]->id,
                    'role_id' => $roles[$role],
                    'position' => $position,
                    'employment_type' => $status === 'probation' ? 'PKWT' : 'PKWTT',
                    'status' => $status,
                    'salary' => $salary,
                    'position_allowance' => (int) round($salary * 0.1),
                    'transport_allowance' => 500000,
                    'meal_allowance' => 500000,
                    'tax_status' => $tax,
                    'bank_name' => ['BCA', 'BRI', 'Mandiri'][$i % 3],
                    'bank_account_number' => '99900000'.str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT),
                    'bank_account_name' => $name,
                    'bpjs_health_number' => '0000DEMO'.str_pad((string) ($i + 1), 4, '0', STR_PAD_LEFT),
                    'bpjs_employment_number' => '0000DEMO'.str_pad((string) ($i + 1), 4, '0', STR_PAD_LEFT),
                    'annual_leave_quota' => 12,
                    'supervisor_id' => $supervisorId,
                    'branch' => 'Cilacap',
                    'probation_end_date' => $status === 'probation' ? now()->addMonths(2)->toDateString() : null,
                    'contract_end_date' => $status === 'probation' ? now()->addYear()->toDateString() : null,
                ]
            );
            if ($employee->trashed()) {
                $employee->restore();
            }
            $employees[$email] = $employee;

            $user = User::where('email', $email)->first();
            if (! $user) {
                $user = User::create([
                    'name' => $name,
                    'email' => $email,
                    'password' => 'password',
                    'employee_id' => $employee->id,
                ]);
                $user->forceFill(['email_verified_at' => now()])->save();
            } elseif (! $user->employee_id) {
                $user->update(['employee_id' => $employee->id]);
            }
        }

        // Kepala departemen demo.
        foreach ([
            'IT' => 'andi.pratama@cereaktive.test',
            'Finance' => 'eko.wijaya@cereaktive.test',
            'Marketing' => 'hana.kusuma@cereaktive.test',
            'Operasional' => 'joko.prasetyo@cereaktive.test',
        ] as $dept => $email) {
            $departments[$dept]->update(['head_employee_id' => $employees[$email]->id]);
        }

        return $employees;
    }

    private function presences(array $employees): void
    {
        $days = collect();
        $cursor = now()->copy();
        while ($days->count() < 5) {
            if ($cursor->isWeekday()) {
                $days->push($cursor->copy());
            }
            $cursor->subDay();
        }

        foreach (array_values($employees) as $i => $employee) {
            foreach ($days as $d => $day) {
                $late = ($i + $d) % 4 === 0 ? 12 : 0;
                $checkIn = $day->copy()->setTime(8, 0)->addMinutes($late ?: -5);
                $checkOut = $day->copy()->setTime(17, 5);
                $presence = Presence::withTrashed()
                    ->where('employee_id', $employee->id)
                    ->whereDate('date', $day->toDateString())
                    ->first() ?? new Presence(['employee_id' => $employee->id, 'date' => $day->toDateString()]);
                $presence->fill([
                        'check_in' => $day->toDateString(),
                        'check_out' => $day->toDateString(),
                        'checked_in_at' => $checkIn,
                        'checked_out_at' => $checkOut,
                        'status' => $late ? 'late' : 'present',
                        'late_minutes' => $late,
                        'work_minutes' => (int) $checkIn->diffInMinutes($checkOut),
                        'location_type' => $i % 3 === 0 ? 'wfh' : 'office',
                        'notes' => 'Data uji coba',
                    ])->save();
            }
        }
    }

    private function tasks(array $employees): void
    {
        $rows = [
            ['[Demo] Perbaiki halaman login', 'budi.santoso@cereaktive.test', 'andi.pratama@cereaktive.test', 'on_progress', 'high', 3],
            ['[Demo] Buat landing page promo', 'citra.lestari@cereaktive.test', 'andi.pratama@cereaktive.test', 'pending', 'medium', 7],
            ['[Demo] Rekonsiliasi kas bulan ini', 'fitri.rahmawati@cereaktive.test', 'eko.wijaya@cereaktive.test', 'submitted', 'high', 2],
            ['[Demo] Siapkan materi kampanye', 'ilham.saputra@cereaktive.test', 'hana.kusuma@cereaktive.test', 'pending', 'low', 10],
            ['[Demo] Inventaris gudang', 'kartika.sari@cereaktive.test', 'joko.prasetyo@cereaktive.test', 'on_progress', 'urgent', 1],
            ['[Demo] Arsip dokumen karyawan', 'lukman.hakim@cereaktive.test', null, 'done', 'medium', -2],
        ];
        foreach ($rows as [$title, $assignee, $creator, $status, $priority, $dueInDays]) {
            Task::withTrashed()->updateOrCreate(
                ['title' => $title],
                [
                    'description' => 'Tugas contoh untuk uji coba aplikasi.',
                    'assigned_to' => $employees[$assignee]->id,
                    'created_by' => $creator ? $employees[$creator]->id : null,
                    'due_date' => now()->addDays($dueInDays)->toDateString(),
                    'status' => $status,
                    'priority' => $priority,
                    'submission_type' => 'file_or_link',
                    'requires_review' => true,
                    'started_at' => in_array($status, ['on_progress', 'submitted', 'done']) ? now()->subDay() : null,
                    'submitted_at' => in_array($status, ['submitted', 'done']) ? now()->subHours(3) : null,
                    'completed_at' => $status === 'done' ? now()->subHours(2) : null,
                ]
            );
        }
    }

    private function leaveRequests(array $employees, ?Employee $hrAdmin): void
    {
        $rows = [
            ['budi.santoso@cereaktive.test', 'annual', 7, 8, 'approved', 'Liburan keluarga (demo)'],
            ['ilham.saputra@cereaktive.test', 'annual', 14, 15, 'pending_supervisor', 'Keperluan keluarga (demo)'],
            ['fitri.rahmawati@cereaktive.test', 'sick', 3, 3, 'pending_hr', 'Sakit, surat dokter menyusul (demo)'],
        ];
        foreach ($rows as [$email, $type, $startIn, $endIn, $status, $reason]) {
            $employee = $employees[$email];
            LeaveRequest::withTrashed()->updateOrCreate(
                ['employee_id' => $employee->id, 'reason' => $reason],
                [
                    'leave_type' => $type,
                    'start_date' => now()->addDays($startIn)->toDateString(),
                    'end_date' => now()->addDays($endIn)->toDateString(),
                    'status' => $status,
                    'total_days' => $endIn - $startIn + 1,
                    'supervisor_approved_by' => $status === 'approved' ? $employee->supervisor_id : null,
                    'supervisor_approved_at' => $status === 'approved' ? now()->subDay() : null,
                    'hr_approved_by' => $status === 'approved' ? $hrAdmin?->id : null,
                    'hr_approved_at' => $status === 'approved' ? now()->subDay() : null,
                    'approved_by' => $status === 'approved' ? $hrAdmin?->id : null,
                    'approved_at' => $status === 'approved' ? now()->subDay() : null,
                ]
            );
        }
    }

    private function overtime(array $employees, ?Employee $hrAdmin): void
    {
        foreach (['budi.santoso@cereaktive.test', 'kartika.sari@cereaktive.test'] as $email) {
            $employee = $employees[$email];
            $base = $employee->salary + $employee->position_allowance
                + $employee->transport_allowance + $employee->meal_allowance;
            $date = now()->subDays(2);
            while ($date->isWeekend()) {
                $date->subDay();
            }
            $overtime = OvertimeRequest::where('employee_id', $employee->id)
                ->whereDate('date', $date->toDateString())
                ->where('reason', 'Menyelesaikan pekerjaan mendesak (demo)')
                ->first() ?? new OvertimeRequest([
                    'employee_id' => $employee->id,
                    'date' => $date->toDateString(),
                    'reason' => 'Menyelesaikan pekerjaan mendesak (demo)',
                ]);
            $overtime->fill([
                    'start_time' => '17:00:00',
                    'end_time' => '20:00:00',
                    'hours' => 3,
                    'status' => 'approved',
                    // 3 jam hari kerja: (1,5 + 2 + 2) x upah sejam 1/173.
                    'amount' => (int) round($base / 173 * 5.5),
                    'supervisor_approved_by' => $employee->supervisor_id,
                    'supervisor_approved_at' => now()->subDay(),
                    'hr_approved_by' => $hrAdmin?->id,
                    'hr_approved_at' => now()->subDay(),
                    'approved_by' => $hrAdmin?->id,
                    'approved_at' => now()->subDay(),
                ])->save();
        }
    }

    private function holiday(): void
    {
        $date = now()->endOfMonth()->toDateString();
        $holiday = Holiday::whereDate('date', $date)->first() ?? new Holiday(['date' => $date]);
        $holiday->fill(['name' => 'Hari Libur Contoh (Demo)'])->save();
    }

    private function announcement(?Employee $hrAdmin): void
    {
        Announcement::updateOrCreate(
            ['title' => '[Demo] Selamat datang di aplikasi HR'],
            [
                'body' => 'Ini pengumuman contoh untuk uji coba. Silakan jelajahi menu presensi, tugas, cuti, dan slip gaji.',
                'category' => 'umum',
                'department_id' => null,
                'pinned' => true,
                'publish_at' => now()->subDay(),
                'expire_at' => now()->addMonth(),
                'created_by' => $hrAdmin?->id,
            ]
        );
    }

    private function assets(array $employees, ?Employee $hrAdmin): void
    {
        $rows = [
            ['DEMO-AST-001', 'Laptop Demo 1', 'laptop', 'budi.santoso@cereaktive.test'],
            ['DEMO-AST-002', 'Laptop Demo 2', 'laptop', 'citra.lestari@cereaktive.test'],
            ['DEMO-AST-003', 'HP Demo 1', 'hp', null],
            ['DEMO-AST-004', 'Printer Demo', 'peralatan', null],
        ];
        foreach ($rows as [$code, $name, $category, $borrower]) {
            $asset = Asset::updateOrCreate(
                ['code' => $code],
                [
                    'name' => $name,
                    'category' => $category,
                    'brand' => 'Contoh',
                    'model' => 'Demo',
                    'serial_number' => 'SN-'.$code,
                    'purchased_at' => now()->subMonths(6)->toDateString(),
                    'purchase_price' => 8000000,
                    'condition' => 'baik',
                    'status' => $borrower ? 'dipinjam' : 'tersedia',
                    'branch' => 'Cilacap',
                    'notes' => 'Aset contoh uji coba',
                ]
            );
            if ($borrower) {
                AssetAssignment::updateOrCreate(
                    ['asset_id' => $asset->id, 'employee_id' => $employees[$borrower]->id, 'returned_at' => null],
                    [
                        'assigned_at' => now()->subMonths(2)->toDateString(),
                        'due_at' => now()->addMonths(10)->toDateString(),
                        'condition_out' => 'baik',
                        'notes' => 'Peminjaman contoh',
                        'assigned_by' => $hrAdmin?->id,
                    ]
                );
            }
        }
    }

    private function reimbursements(array $employees, ?Employee $hrAdmin): void
    {
        Storage::disk('private')->put('demo/bukti-reimbursement.txt', 'Bukti contoh data uji coba.');
        $rows = [
            ['ilham.saputra@cereaktive.test', 'transport', 150000, 'Transport kunjungan klien (demo)', 'pending_supervisor'],
            ['budi.santoso@cereaktive.test', 'peralatan', 350000, 'Mouse dan keyboard (demo)', 'approved'],
        ];
        foreach ($rows as [$email, $category, $amount, $description, $status]) {
            $employee = $employees[$email];
            Reimbursement::updateOrCreate(
                ['employee_id' => $employee->id, 'description' => $description],
                [
                    'category' => $category,
                    'expense_date' => now()->subDays(3)->toDateString(),
                    'amount' => $amount,
                    'receipt_path' => 'demo/bukti-reimbursement.txt',
                    'receipt_name' => 'bukti-reimbursement.txt',
                    'status' => $status,
                    'payment_method' => $status === 'approved' ? 'payroll' : null,
                    'supervisor_approved_by' => $status === 'approved' ? $employee->supervisor_id : null,
                    'supervisor_approved_at' => $status === 'approved' ? now()->subDay() : null,
                    'hr_approved_by' => $status === 'approved' ? $hrAdmin?->id : null,
                    'hr_approved_at' => $status === 'approved' ? now()->subDay() : null,
                ]
            );
        }
    }

    private function recruitment(Department $it, ?Employee $hrAdmin): void
    {
        $opening = JobOpening::withTrashed()->updateOrCreate(
            ['title' => '[Demo] Backend Developer Laravel'],
            [
                'department_id' => $it->id,
                'location' => 'Cilacap / Remote',
                'employment_type' => 'full-time',
                'description' => 'Lowongan contoh untuk uji coba halaman karier.',
                'qualifications' => 'PHP, Laravel, MySQL.',
                'salary_min' => 7000000,
                'salary_max' => 10000000,
                'show_salary' => true,
                'quota' => 1,
                'closing_date' => now()->addDays(30)->toDateString(),
                'status' => 'published',
                'created_by' => $hrAdmin?->id,
            ]
        );

        Storage::disk('private')->put('demo/cv-contoh.txt', 'CV contoh data uji coba.');
        foreach ([
            ['Rina Amelia', 'rina.amelia@contoh.test', 'applied'],
            ['Dimas Aditya', 'dimas.aditya@contoh.test', 'screening'],
            ['Sinta Dewi', 'sinta.dewi@contoh.test', 'interview'],
        ] as [$name, $email, $stage]) {
            JobApplication::updateOrCreate(
                ['job_opening_id' => $opening->id, 'email' => $email],
                [
                    'name' => $name,
                    'phone' => '080000009999',
                    'cv_path' => 'demo/cv-contoh.txt',
                    'cv_original_name' => 'cv-contoh.txt',
                    'cover_letter' => 'Lamaran contoh untuk uji coba.',
                    'privacy_consent_at' => now()->subDays(2),
                    'stage' => $stage,
                ]
            );
        }
    }
}
