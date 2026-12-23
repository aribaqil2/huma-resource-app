<?php

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\OvertimeRequest;
use App\Models\Presence;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/** @return array{0: User, 1: Employee} */
function fase6dUser(string $roleTitle = 'HR'): array
{
    $employee = Employee::factory()->create([
        'department_id' => Department::factory()->create()->id,
        'role_id' => Role::factory()->create(['title' => $roleTitle])->id,
        'status' => 'active',
    ]);

    $user = User::factory()->create([
        'name' => $employee->fullname,
        'email' => $employee->email,
        'employee_id' => $employee->id,
    ]);

    return [$user, $employee];
}

test('health publik menjawab ok tanpa data sensitif', function () {
    $response = $this->get('/health');

    $response->assertOk()
        ->assertJsonPath('status', 'ok')
        ->assertJsonPath('database', 'ok');

    // Hanya dua kunci status; tidak ada versi, path, host, atau rahasia.
    expect(array_keys($response->json()))->toBe(['status', 'database'])
        ->and($response->getContent())->not->toContain('APP_KEY')
        ->not->toContain(base_path())
        ->not->toContain((string) config('database.connections.sqlite.database'));
});

test('health menjawab 503 bila database tidak terjangkau', function () {
    config([
        'database.default' => 'rusak',
        'database.connections.rusak' => [
            'driver' => 'sqlite',
            'database' => '/direktori/tidak/ada/database.sqlite',
            'prefix' => '',
        ],
    ]);

    $response = $this->get('/health');

    // Pulihkan koneksi bawaan agar teardown RefreshDatabase normal.
    config(['database.default' => 'sqlite']);
    \Illuminate\Support\Facades\DB::purge('rusak');

    $response->assertStatus(503)
        ->assertJsonPath('status', 'error')
        ->assertJsonPath('database', 'error');
});

test('status sistem hanya untuk HR', function () {
    [$hr] = fase6dUser('HR');
    [$developer] = fase6dUser('Developer');

    $this->get(route('system-status.index'))->assertRedirect(route('login'));

    $this->actingAs($developer)->get(route('system-status.index'))
        ->assertForbidden();

    $this->actingAs($hr)->get(route('system-status.index'))
        ->assertOk()
        ->assertSee('Status Sistem')
        ->assertSee(PHP_VERSION)
        ->assertSee(app()->version())
        ->assertSee('Pekerjaan Gagal (failed_jobs)')
        ->assertSee('Backup Terakhir')
        ->assertSee('php artisan backup:database')
        ->assertSee('php artisan reminders:daily');
});

test('ekspor CSV HR berisi data tanpa gaji dan nomor rekening', function () {
    [$hr] = fase6dUser('HR');

    $employee = Employee::factory()->create([
        'fullname' => 'Budi Santoso',
        'employee_number' => 'EMP-9001',
        'salary' => 12345678,
        'bank_account_number' => '9876543210',
        'bpjs_health_number' => '0001234567890',
        'tax_id' => '12.345.678.9-012.345',
        'status' => 'active',
    ]);

    Presence::create([
        'employee_id' => $employee->id,
        'check_in' => '2026-12-01',
        'check_out' => '2026-12-01',
        'date' => '2026-12-01',
        'status' => Presence::STATUS_PRESENT,
        'checked_in_at' => '2026-12-01 08:00:00',
        'checked_out_at' => '2026-12-01 17:00:00',
        'work_minutes' => 540,
    ]);
    // Presensi bulan lain tidak boleh ikut ekspor Desember.
    Presence::create([
        'employee_id' => $employee->id,
        'check_in' => '2026-11-02',
        'check_out' => '2026-11-02',
        'date' => '2026-11-02',
        'status' => Presence::STATUS_LATE,
        'late_minutes' => 25,
    ]);

    LeaveRequest::create([
        'employee_id' => $employee->id,
        'leave_type' => LeaveRequest::TYPE_ANNUAL,
        'start_date' => '2026-12-21',
        'end_date' => '2026-12-22',
        'reason' => 'Keperluan keluarga.',
        'status' => LeaveRequest::STATUS_APPROVED,
        'total_days' => 2,
    ]);

    OvertimeRequest::create([
        'employee_id' => $employee->id,
        'date' => '2026-12-05',
        'start_time' => '17:00',
        'end_time' => '20:00',
        'hours' => 3,
        'reason' => 'Menyelesaikan laporan.',
        'status' => OvertimeRequest::STATUS_APPROVED,
        'amount' => 450000,
    ]);

    $employeesCsv = $this->actingAs($hr)->get(route('exports.employees'));
    $employeesCsv->assertOk()
        ->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
    expect($employeesCsv->getContent())
        ->toContain('nama,nomor_karyawan,email')
        ->toContain('Budi Santoso')
        ->toContain('EMP-9001')
        // Tanpa gaji, rekening, BPJS, dan NPWP.
        ->not->toContain('12345678')
        ->not->toContain('9876543210')
        ->not->toContain('0001234567890')
        ->not->toContain('12.345.678.9-012.345');

    $presenceCsv = $this->actingAs($hr)
        ->get(route('exports.presences', ['year' => 2026, 'month' => 12]));
    $presenceCsv->assertOk();
    expect($presenceCsv->getContent())
        ->toContain('tanggal,nomor_karyawan,nama')
        ->toContain('2026-12-01')
        ->toContain('Budi Santoso')
        ->not->toContain('2026-11-02');

    $leaveCsv = $this->actingAs($hr)
        ->get(route('exports.leave-requests', ['year' => 2026]));
    $leaveCsv->assertOk();
    expect($leaveCsv->getContent())
        ->toContain('Cuti Tahunan')
        ->toContain('2026-12-21')
        ->not->toContain('Keperluan keluarga.');

    $overtimeCsv = $this->actingAs($hr)
        ->get(route('exports.overtime', ['year' => 2026, 'month' => 12]));
    $overtimeCsv->assertOk();
    expect($overtimeCsv->getContent())
        ->toContain('2026-12-05')
        ->toContain('450000');

    // Setiap unduhan tercatat di audit log.
    expect(AuditLog::where('action', 'report_downloaded')->count())->toBe(4);
});

test('ekspor CSV ditolak untuk non-HR dan tamu', function () {
    [$developer] = fase6dUser('Developer');

    $routes = ['exports.employees', 'exports.presences',
        'exports.leave-requests', 'exports.overtime'];

    foreach ($routes as $route) {
        $this->get(route($route))->assertRedirect(route('login'));
    }

    foreach ($routes as $route) {
        $this->actingAs($developer)->get(route($route))->assertForbidden();
    }

    expect(AuditLog::where('action', 'report_downloaded')->count())->toBe(0);
});

test('berkas deployment ada dan workflow CI memuat matriks PHP', function () {
    $dockerfile = file_get_contents(base_path('Dockerfile'));
    $compose = file_get_contents(base_path('docker-compose.yml'));
    $workflow = file_get_contents(base_path('.github/workflows/tests.yml'));
    $deployment = file_get_contents(base_path('DEPLOYMENT.md'));
    $envExample = file_get_contents(base_path('.env.example'));

    expect($dockerfile)
        ->toContain('FROM node:22-alpine AS assets')
        ->toContain('FROM php:8.3-fpm AS app')
        ->toContain('FROM nginx:alpine AS web')
        ->toContain('pdo_mysql')
        ->toContain('USER www-data')
        ->and($compose)
        ->toContain('mysql:8')
        ->toContain('healthcheck')
        ->toContain('queue:work')
        ->toContain('schedule:run')
        ->toContain('app-storage')
        ->and($workflow)
        ->toContain("php: ['8.2', '8.3']")
        ->toContain('npm ci')
        ->toContain('php artisan test')
        ->and($deployment)
        ->toContain('Docker Compose')
        ->toContain('certbot')
        ->toContain('Checklist Go-Live')
        ->and($envExample)
        ->toContain('APP_ENV=production')
        ->toContain('APP_DEBUG=false')
        ->toContain('DB_CONNECTION=mysql')
        ->toContain('SESSION_SECURE_COOKIE=true')
        ->toContain('QUEUE_CONNECTION=database')
        ->toContain("FONNTE_TOKEN=\n")
        ->toContain('BACKUP_RETENTION=7');

    foreach (['.dockerignore', 'docker/entrypoint.sh',
        'docker/nginx/default.conf'] as $file) {
        expect(file_exists(base_path($file)))->toBeTrue($file);
    }

    expect(is_executable(base_path('docker/entrypoint.sh')))->toBeTrue()
        ->and(file_get_contents(base_path('docker/nginx/default.conf')))
        ->toContain('fastcgi_pass app:9000');
});
