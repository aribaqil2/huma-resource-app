<?php

use App\Models\Announcement;
use App\Models\CompanyDocument;
use App\Models\Department;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\OvertimeRequest;
use App\Models\PerformancePeriod;
use App\Models\PerformanceReview;
use App\Models\Presence;
use App\Models\Role;
use App\Models\Task;
use App\Models\TaskSubmission;
use App\Services\AnnouncementService;
use App\Services\CompanyDocumentService;
use App\Services\PerformanceService;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/*
 * Test level service/model Fase 5 (kinerja, pengumuman, SOP).
 * Route Fase 5 didaftarkan terpisah oleh integrasi, jadi test ini
 * sengaja tidak memakai HTTP.
 */

uses(RefreshDatabase::class);

function fase5kEmployee(string $roleTitle, array $attributes = []): Employee
{
    return Employee::factory()->create(array_merge([
        'department_id' => Department::factory()->create()->id,
        'role_id' => Role::factory()->create(['title' => $roleTitle])->id,
    ], $attributes));
}

function fase5Presence(Employee $employee, string $date, string $status, int $lateMinutes = 0): void
{
    Presence::create([
        'employee_id' => $employee->id,
        'check_in' => $date,
        'check_out' => $date,
        'date' => $date,
        'status' => $status,
        'late_minutes' => $lateMinutes,
    ]);
}

test('kpi score example: task 70.50, attendance 88, reviewer 80, final 77.80 Baik', function () {
    $department = Department::factory()->create(['name' => 'Teknologi']);
    $hr = fase5kEmployee('HR', ['fullname' => 'HR Satu', 'department_id' => $department->id]);
    $manager = fase5kEmployee('Manager', ['fullname' => 'Manajer Satu', 'department_id' => $department->id]);
    $employee = fase5kEmployee('Developer', [
        'fullname' => 'Karyawan Dinilai',
        'department_id' => $department->id,
        'supervisor_id' => $manager->id,
    ]);

    $service = app(PerformanceService::class);
    // Senin 7 s.d. Jumat 18 Desember 2026 = 10 hari kerja (5 hari/minggu).
    $period = $service->createPeriod([
        'name' => 'Kinerja Desember 2026',
        'starts_on' => '2026-12-07',
        'ends_on' => '2026-12-18',
    ], $hr);

    // 4 tugas jatuh tempo pada periode: 3 selesai (2 tepat waktu,
    // 1 terlambat), 1 belum selesai, 1 kali permintaan revisi.
    $taskData = [
        ['due_date' => '2026-12-09', 'status' => Task::STATUS_DONE, 'completed_at' => '2026-12-09 15:00:00'],
        ['due_date' => '2026-12-11', 'status' => Task::STATUS_DONE, 'completed_at' => '2026-12-11 10:00:00'],
        ['due_date' => '2026-12-14', 'status' => Task::STATUS_DONE, 'completed_at' => '2026-12-16 09:00:00'],
        ['due_date' => '2026-12-18', 'status' => Task::STATUS_ON_PROGRESS, 'completed_at' => null],
    ];
    $tasks = collect($taskData)->map(fn (array $data) => Task::factory()->create(array_merge($data, [
        'assigned_to' => $employee->id,
        'created_by' => $manager->id,
    ])));
    TaskSubmission::create([
        'task_id' => $tasks[0]->id,
        'submitted_by' => $employee->id,
        'version' => 1,
        'status' => TaskSubmission::STATUS_REVISION_REQUESTED,
        'submitted_at' => '2026-12-08 10:00:00',
    ]);

    // Presensi: 8 hadir + 1 terlambat 15 menit dari 10 hari kerja;
    // 1 hari cuti tanpa gaji disetujui menjelaskan ketidakhadiran.
    foreach (['2026-12-07', '2026-12-08', '2026-12-09', '2026-12-10',
        '2026-12-11', '2026-12-14', '2026-12-15', '2026-12-16'] as $date) {
        fase5Presence($employee, $date, Presence::STATUS_PRESENT);
    }
    fase5Presence($employee, '2026-12-17', Presence::STATUS_LATE, 15);
    LeaveRequest::create([
        'employee_id' => $employee->id,
        'leave_type' => LeaveRequest::TYPE_UNPAID,
        'start_date' => '2026-12-18',
        'end_date' => '2026-12-18',
        'status' => LeaveRequest::STATUS_APPROVED,
        'total_days' => 1,
    ]);
    OvertimeRequest::create([
        'employee_id' => $employee->id,
        'date' => '2026-12-10',
        'start_time' => '17:00',
        'end_time' => '20:30',
        'hours' => 3.5,
        'reason' => 'Rilis fitur',
        'status' => OvertimeRequest::STATUS_APPROVED,
    ]);

    // Generate: 3 karyawan bekerja; penilai karyawan = atasannya,
    // penilai manajer = HR, HR sendiri tidak punya penilai.
    expect($service->generateReviews($period, $hr))->toBe(3)
        ->and($period->fresh()->status)->toBe(PerformancePeriod::STATUS_ACTIVE)
        ->and($service->generateReviews($period, $hr))->toBe(0);

    $review = PerformanceReview::where('period_id', $period->id)
        ->where('employee_id', $employee->id)->firstOrFail();
    expect($review->reviewer_id)->toBe($manager->id)
        ->and(PerformanceReview::where('employee_id', $manager->id)->value('reviewer_id'))->toBe($hr->id)
        ->and(PerformanceReview::where('employee_id', $hr->id)->value('reviewer_id'))->toBeNull();

    // task_score = 3/4*70 + 2/3*30 - 1*2 = 52,50 + 20 - 2 = 70,50
    // attendance_score = 9/10*100 - 1*2 = 88
    expect($review->task_score)->toBe(70.5)
        ->and($review->attendance_score)->toBe(88.0)
        ->and($review->metrics['task_total'])->toBe(4)
        ->and($review->metrics['task_completed'])->toBe(3)
        ->and($review->metrics['task_on_time'])->toBe(2)
        ->and($review->metrics['task_revisions'])->toBe(1)
        ->and($review->metrics['workdays'])->toBe(10)
        ->and($review->metrics['present_days'])->toBe(9)
        ->and($review->metrics['late_days'])->toBe(1)
        ->and($review->metrics['late_minutes'])->toBe(15)
        ->and($review->metrics['overtime_hours'])->toBe(3.5)
        ->and($review->metrics['unpaid_leave_days'])->toBe(1);

    // Penilaian diri lalu penilaian atasan (5,4,4,3 -> rata-rata 4
    // -> reviewer_score 80). Final = 70,50*40% + 88*20% + 80*40%
    // = 28,20 + 17,60 + 32 = 77,80 (Baik).
    $service->submitSelfAssessment($employee, $review, 'Menyelesaikan tiga tugas utama.');
    expect($review->fresh()->status)->toBe(PerformanceReview::STATUS_SUBMITTED);

    $review = $service->review($manager, $review, [
        'quality' => 5,
        'responsibility' => 4,
        'teamwork' => 4,
        'initiative' => 3,
    ], 'Hasil baik, tingkatkan ketepatan waktu.');

    expect($review->reviewer_score)->toBe(80.0)
        ->and($review->final_score)->toBe(77.8)
        ->and($review->category)->toBe('Baik')
        ->and($review->status)->toBe(PerformanceReview::STATUS_REVIEWED)
        // Bobot efektif tersimpan di JSON; 40,0 terbaca kembali 40.
        ->and($review->metrics['weights'])->toBe([
            'task' => 40, 'attendance' => 20, 'reviewer' => 40,
        ]);

    // Rekap departemen + CSV memuat contoh yang sama.
    $recap = $service->departmentRecap($period);
    $technology = $recap->firstWhere('department', 'Teknologi');
    expect($technology['total'])->toBe(3)
        ->and($technology['scored'])->toBe(1)
        ->and($technology['avg_final_score'])->toBe(77.8)
        ->and($technology['categories'])->toBe(['Baik' => 1])
        ->and($service->recapCsv($period))->toContain('Karyawan Dinilai')
        ->toContain('77.80');

    // Acknowledge mengunci penilaian.
    $review = $service->acknowledge($employee, $review, 'Terima kasih atas masukannya.');
    expect($review->status)->toBe(PerformanceReview::STATUS_ACKNOWLEDGED)
        ->and($review->acknowledged_at)->not->toBeNull()
        ->and($review->employee_comment)->toBe('Terima kasih atas masukannya.');

    expect(fn () => $service->review($manager, $review, [
        'quality' => 5, 'responsibility' => 5, 'teamwork' => 5, 'initiative' => 5,
    ]))->toThrow(ValidationException::class);
});

test('zero tasks redistributes weight and non-subordinate supervisor is rejected', function () {
    $hr = fase5kEmployee('HR');
    $manager = fase5kEmployee('Manager');
    $otherManager = fase5kEmployee('Manager', ['fullname' => 'Manajer Lain']);
    $employee = fase5kEmployee('Developer', ['supervisor_id' => $manager->id]);

    $service = app(PerformanceService::class);
    $period = $service->createPeriod([
        'name' => 'Kinerja Mingguan',
        'starts_on' => '2026-12-07',
        'ends_on' => '2026-12-11',
    ], $hr);

    // Tanpa tugas; presensi penuh 5 dari 5 hari kerja.
    foreach (['2026-12-07', '2026-12-08', '2026-12-09', '2026-12-10', '2026-12-11'] as $date) {
        fase5Presence($employee, $date, Presence::STATUS_PRESENT);
    }
    $service->generateReviews($period, $hr);
    $review = PerformanceReview::where('employee_id', $employee->id)->firstOrFail();

    expect($review->task_score)->toBeNull()
        ->and($review->attendance_score)->toBe(100.0);

    // Atasan yang bukan atasan langsungnya tidak boleh melihat/menilai.
    expect($service->canView($otherManager, $review))->toBeFalse()
        ->and($service->canReview($otherManager, $review))->toBeFalse()
        ->and($service->canView($manager, $review))->toBeTrue()
        ->and($service->canView($employee, $review))->toBeTrue()
        ->and($service->canView($hr, $review))->toBeTrue();

    expect(fn () => $service->review($otherManager, $review, [
        'quality' => 4, 'responsibility' => 4, 'teamwork' => 4, 'initiative' => 4,
    ]))->toThrow(AuthorizationException::class);

    // Karyawan tidak dapat mengisi penilaian diri orang lain, dan
    // acknowledge sebelum dinilai ditolak.
    expect(fn () => $service->submitSelfAssessment($manager, $review, 'Bukan milik saya'))
        ->toThrow(AuthorizationException::class)
        ->and(fn () => $service->acknowledge($employee, $review))
        ->toThrow(ValidationException::class);

    // reviewer_score 80; bobot tugas 40 didistribusikan ulang:
    // final = (100*20 + 80*40) / 60 = 86,67.
    $review = $service->review($manager, $review, [
        'quality' => 4, 'responsibility' => 4, 'teamwork' => 4, 'initiative' => 4,
    ]);
    expect($review->final_score)->toBe(86.67)
        ->and($review->category)->toBe('Baik')
        ->and($review->metrics['weights'])->toBe([
            'attendance' => 33.33, 'reviewer' => 66.67,
        ]);

    // Periode tidak valid ditolak.
    expect(fn () => $service->createPeriod([
        'name' => 'Terbalik',
        'starts_on' => '2026-12-11',
        'ends_on' => '2026-12-07',
    ], $hr))->toThrow(ValidationException::class);
});

test('announcements respect department target, schedule, expiry, attachment, and reads', function () {
    Storage::fake('private');
    $this->travelTo(Carbon::parse('2026-12-15 09:00:00'));

    $departmentA = Department::factory()->create(['name' => 'Operasional']);
    $departmentB = Department::factory()->create(['name' => 'Keuangan']);
    $hr = fase5kEmployee('HR', ['department_id' => $departmentA->id]);
    $employeeA = fase5kEmployee('Developer', ['department_id' => $departmentA->id]);
    $employeeB = fase5kEmployee('Developer', ['department_id' => $departmentB->id]);

    $service = app(AnnouncementService::class);
    $targeted = $service->create([
        'title' => 'Briefing Operasional',
        'body' => 'Briefing Senin pagi.',
        'category' => 'acara',
        'department_id' => $departmentA->id,
        'pinned' => true,
    ], $hr, UploadedFile::fake()->create('agenda.pdf', 20, 'application/pdf'));
    $general = $service->create([
        'title' => 'Libur Bersama',
        'body' => 'Kantor libur akhir tahun.',
        'category' => 'umum',
    ], $hr);
    $service->create([
        'title' => 'Belum Terbit',
        'body' => 'Terjadwal besok.',
        'publish_at' => '2026-12-16 09:00:00',
    ], $hr);
    $service->create([
        'title' => 'Sudah Kedaluwarsa',
        'body' => 'Sudah lewat.',
        'publish_at' => '2026-12-01 09:00:00',
        'expire_at' => '2026-12-10 09:00:00',
    ], $hr);

    Storage::disk('private')->assertExists($targeted->attachment_path);
    expect($targeted->attachment_name)->toBe('agenda.pdf');

    $visibleA = $service->visibleFor($employeeA)->pluck('title')->all();
    $visibleB = $service->visibleFor($employeeB)->pluck('title')->all();
    // Yang disematkan tampil pertama untuk sasaran departemennya.
    expect($visibleA)->toBe(['Briefing Operasional', 'Libur Bersama'])
        ->and($visibleB)->toBe(['Libur Bersama'])
        ->and($service->visibleFor($hr, true)->count())->toBe(4);

    expect($service->unreadCountFor($employeeA))->toBe(2);
    $service->markRead($employeeA, $targeted);
    $service->markRead($employeeA, $targeted); // idempoten
    expect($service->unreadCountFor($employeeA))->toBe(1)
        ->and($targeted->isReadBy($employeeA))->toBeTrue()
        ->and($service->unreadFor($employeeA)->pluck('id')->all())->toBe([$general->id]);

    // Karyawan departemen lain tidak dapat menandai pengumuman sasaran.
    expect(fn () => $service->markRead($employeeB, $targeted))
        ->toThrow(AuthorizationException::class);

    $service->delete($targeted, $hr);
    Storage::disk('private')->assertMissing($targeted->attachment_path);
    expect(Announcement::find($targeted->id))->toBeNull();
});

test('company document new version archives previous and search finds active', function () {
    Storage::fake('private');
    $hr = fase5kEmployee('HR');
    $service = app(CompanyDocumentService::class);

    $v1 = $service->upload([
        'title' => 'SOP Pengajuan Cuti',
        'category' => 'sop',
        'version' => '1.0',
        'description' => 'Prosedur pengajuan cuti tahunan.',
    ], $hr, UploadedFile::fake()->create('sop-cuti-v1.pdf', 30, 'application/pdf'));

    $v2 = $service->upload([
        'title' => 'SOP Pengajuan Cuti',
        'category' => 'sop',
        'version' => '2.0',
        'description' => 'Prosedur pengajuan cuti tahunan dan sakit.',
        'previous_document_id' => $v1->id,
    ], $hr, UploadedFile::fake()->create('sop-cuti-v2.pdf', 40, 'application/pdf'));

    expect($v1->fresh()->status)->toBe(CompanyDocument::STATUS_ARCHIVED)
        ->and($v2->status)->toBe(CompanyDocument::STATUS_ACTIVE)
        ->and($v2->previous_document_id)->toBe($v1->id)
        ->and($v2->file_name)->toBe('sop-cuti-v2.pdf')
        ->and($service->downloadPath($v2))->not->toBeNull()
        ->and(file_exists($service->downloadPath($v2)))->toBeTrue();

    // Pencarian bawaan hanya versi aktif; arsip dapat diminta eksplisit.
    expect($service->search('cuti')->pluck('id')->all())->toBe([$v2->id])
        ->and($service->search('cuti', 'sop', CompanyDocument::STATUS_ARCHIVED)
            ->pluck('id')->all())->toBe([$v1->id])
        ->and($service->search(null, 'formulir')->count())->toBe(0);

    $service->archive($v2, $hr);
    expect($v2->fresh()->status)->toBe(CompanyDocument::STATUS_ARCHIVED)
        ->and($service->search('cuti')->count())->toBe(0);
});
