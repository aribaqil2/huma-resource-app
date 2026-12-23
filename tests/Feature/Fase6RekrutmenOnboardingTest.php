<?php

use App\Models\AppNotification;
use App\Models\Asset;
use App\Models\AssetAssignment;
use App\Models\Department;
use App\Models\Employee;
use App\Models\JobApplication;
use App\Models\JobOpening;
use App\Models\OnboardingChecklist;
use App\Models\OnboardingTemplate;
use App\Models\Payroll;
use App\Models\PayrollPeriod;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\OnboardingTemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

/** @return array{0: User, 1: Employee} */
function fase6User(string $roleTitle = 'Developer', array $attributes = []): array
{
    $employee = Employee::factory()->create(array_merge([
        'department_id' => Department::factory()->create()->id,
        'role_id' => Role::factory()->create(['title' => $roleTitle])->id,
        'status' => 'active',
    ], $attributes));

    $user = User::factory()->create([
        'name' => $employee->fullname,
        'email' => $employee->email,
        'employee_id' => $employee->id,
    ]);

    return [$user, $employee];
}

function fase6Opening(array $attributes = []): JobOpening
{
    return JobOpening::create(array_merge([
        'title' => 'Backend Developer',
        'department_id' => Department::factory()->create(['name' => 'Teknologi'])->id,
        'location' => 'Cilacap',
        'employment_type' => 'full-time',
        'description' => 'Membangun aplikasi Laravel.',
        'qualifications' => 'Menguasai PHP dan Laravel.',
        'salary_min' => 5_000_000,
        'salary_max' => 8_000_000,
        'show_salary' => false,
        'quota' => 2,
        'status' => JobOpening::STATUS_PUBLISHED,
    ], $attributes));
}

function fase6ApplicationData(array $overrides = []): array
{
    return array_merge([
        'name' => 'Budi Santoso',
        'email' => 'budi@example.test',
        'phone' => '081234567890',
        'cv' => UploadedFile::fake()->create('cv-budi.pdf', 200, 'application/pdf'),
        'cover_letter' => 'Saya tertarik bergabung.',
        'portfolio_url' => 'https://example.test/budi',
        'privacy_consent' => '1',
    ], $overrides);
}

function fase6EmployeePayload(Employee $employee, array $overrides = []): array
{
    return array_merge([
        'fullname' => $employee->fullname,
        'employee_number' => $employee->employee_number,
        'email' => $employee->email,
        'phone_number' => $employee->phone_number,
        'address' => $employee->address,
        'birth_date' => $employee->birth_date?->format('Y-m-d'),
        'hire_date' => $employee->hire_date?->format('Y-m-d'),
        'department_id' => $employee->department_id,
        'role_id' => $employee->role_id,
        'supervisor_id' => $employee->supervisor_id,
        'branch' => $employee->branch,
        'position' => $employee->position,
        'employment_type' => $employee->employment_type ?? 'PKWTT',
        'status' => $employee->status,
        'salary' => $employee->salary,
        'tax_status' => $employee->tax_status ?? 'TK/0',
    ], $overrides);
}

test('halaman karier publik hanya menampilkan lowongan published yang belum tutup', function () {
    $published = fase6Opening(['title' => 'Lowongan Terbit']);
    fase6Opening(['title' => 'Lowongan Draft', 'status' => JobOpening::STATUS_DRAFT]);
    fase6Opening(['title' => 'Lowongan Ditutup', 'status' => JobOpening::STATUS_CLOSED]);
    fase6Opening([
        'title' => 'Lowongan Kedaluwarsa',
        'closing_date' => now()->subDay()->toDateString(),
    ]);

    $this->get(route('careers.index'))
        ->assertOk()
        ->assertSee('Lowongan Terbit')
        ->assertDontSee('Lowongan Draft')
        ->assertDontSee('Lowongan Ditutup')
        ->assertDontSee('Lowongan Kedaluwarsa')
        // Gaji tidak tampil karena flag show_salary mati.
        ->assertDontSee('Rp5.000.000');

    $this->get(route('careers.show', $published))
        ->assertOk()->assertSee('Membangun aplikasi Laravel.')
        ->assertDontSee('Rp5.000.000');

    $draft = JobOpening::where('title', 'Lowongan Draft')->firstOrFail();
    $this->get(route('careers.show', $draft))->assertNotFound();
});

test('rentang gaji tampil di publik hanya bila flag tampil aktif', function () {
    $opening = fase6Opening(['show_salary' => true]);

    $this->get(route('careers.index'))
        ->assertOk()->assertSee('Rp5.000.000')->assertSee('Rp8.000.000');
    $this->get(route('careers.show', $opening))
        ->assertOk()->assertSee('Rp5.000.000');
});

test('lamaran publik valid tersimpan, CV privat, HR ternotifikasi', function () {
    Storage::fake('private');
    [, $hr] = fase6User('HR');
    $opening = fase6Opening();

    $this->post(route('careers.apply', $opening), fase6ApplicationData())
        ->assertRedirect(route('careers.thanks'));

    $application = JobApplication::firstOrFail();
    expect($application->stage)->toBe(JobApplication::STAGE_APPLIED)
        ->and($application->privacy_consent_at)->not->toBeNull()
        ->and(Storage::disk('private')->exists($application->cv_path))->toBeTrue()
        ->and($application->stageHistories)->toHaveCount(1);

    expect(AppNotification::where('employee_id', $hr->id)
        ->where('type', 'job_application_received')->exists())->toBeTrue();
});

test('lamaran ditolak bila email sama melamar dua kali, honeypot, CV bukan pdf, tanpa persetujuan', function () {
    Storage::fake('private');
    $opening = fase6Opening();

    $this->post(route('careers.apply', $opening), fase6ApplicationData())
        ->assertRedirect(route('careers.thanks'));

    // Email sama, lowongan sama: ditolak.
    $this->post(route('careers.apply', $opening), fase6ApplicationData())
        ->assertSessionHasErrors('email');
    expect(JobApplication::count())->toBe(1);

    // Honeypot terisi: seolah berhasil, tetapi tidak tersimpan.
    $this->post(route('careers.apply', $opening), fase6ApplicationData([
        'email' => 'bot@example.test',
        'website' => 'https://spam.example.test',
    ]))->assertRedirect(route('careers.thanks'));
    expect(JobApplication::count())->toBe(1);

    // CV bukan PDF ditolak.
    $this->post(route('careers.apply', $opening), fase6ApplicationData([
        'email' => 'lain@example.test',
        'cv' => UploadedFile::fake()->create('cv.docx', 100, 'application/msword'),
    ]))->assertSessionHasErrors('cv');

    // Tanpa persetujuan privasi ditolak.
    $this->post(route('careers.apply', $opening), fase6ApplicationData([
        'email' => 'tanpa-setuju@example.test',
        'privacy_consent' => null,
    ]))->assertSessionHasErrors('privacy_consent');

    expect(JobApplication::count())->toBe(1);
});

test('pipeline: HR ubah tahap dan jadwal interview, manager terkait hanya lihat dan catat', function () {
    Storage::fake('private');
    [$hrUser] = fase6User('HR');
    $opening = fase6Opening();
    [$managerUser, $manager] = fase6User('Manager', [
        'department_id' => $opening->department_id,
    ]);
    [$otherManagerUser] = fase6User('Manager');

    $this->post(route('careers.apply', $opening), fase6ApplicationData());
    $application = JobApplication::firstOrFail();

    // Manager departemen terkait melihat kandidat dan menambah catatan.
    $this->actingAs($managerUser)
        ->get(route('recruitment.applications.show', $application))
        ->assertOk()->assertSee('Budi Santoso');
    $this->actingAs($managerUser)
        ->post(route('recruitment.applications.notes', $application), [
            'body' => 'Portofolio bagus, lanjut interview.',
        ])->assertRedirect(route('recruitment.applications.show', $application));
    expect($application->notes()->count())->toBe(1);

    // Manager tidak boleh mengubah tahap.
    $this->actingAs($managerUser)
        ->post(route('recruitment.applications.stage', $application), [
            'stage' => JobApplication::STAGE_SCREENING,
        ])->assertForbidden();
    expect($application->fresh()->stage)->toBe(JobApplication::STAGE_APPLIED);

    // Manager departemen lain tidak boleh melihat maupun unduh CV.
    $this->actingAs($otherManagerUser)
        ->get(route('recruitment.applications.show', $application))
        ->assertForbidden();
    $this->actingAs($otherManagerUser)
        ->get(route('recruitment.applications.cv', $application))
        ->assertForbidden();

    // Manager terkait boleh unduh CV.
    $this->actingAs($managerUser)
        ->get(route('recruitment.applications.cv', $application))
        ->assertOk()->assertDownload('cv-budi.pdf');

    // HR mengubah tahap + penilaian, riwayat tercatat.
    $this->actingAs($hrUser)
        ->post(route('recruitment.applications.stage', $application), [
            'stage' => JobApplication::STAGE_INTERVIEW,
            'rating' => 4,
            'note' => 'Lolos screening.',
        ])->assertRedirect(route('recruitment.applications.show', $application));
    expect($application->fresh()->stage)->toBe(JobApplication::STAGE_INTERVIEW)
        ->and($application->fresh()->rating)->toBe(4)
        ->and($application->stageHistories()->count())->toBe(2);

    // HR menjadwalkan interview dan mencatat hasilnya.
    $this->actingAs($hrUser)
        ->post(route('recruitment.applications.interviews', $application), [
            'scheduled_at' => now()->addDays(2)->format('Y-m-d H:i:s'),
            'interviewer_id' => $manager->id,
            'location' => 'Kantor Cilacap',
        ])->assertRedirect(route('recruitment.applications.show', $application));

    $interview = $application->interviews()->firstOrFail();
    $this->actingAs($hrUser)
        ->post(route('recruitment.interviews.update', $interview), [
            'scheduled_at' => $interview->scheduled_at->format('Y-m-d H:i:s'),
            'interviewer_id' => $manager->id,
            'status' => 'completed',
            'result' => 'Direkomendasikan.',
        ])->assertRedirect(route('recruitment.applications.show', $application));
    expect($interview->fresh()->status)->toBe('completed')
        ->and($interview->fresh()->result)->toBe('Direkomendasikan.');
});

test('konversi kandidat hired menjadi karyawan hanya sekali dan membuat onboarding', function () {
    Storage::fake('private');
    [$hrUser] = fase6User('HR');
    $opening = fase6Opening();
    $developerRole = Role::factory()->create(['title' => 'Developer']);

    $this->post(route('careers.apply', $opening), fase6ApplicationData());
    $application = JobApplication::firstOrFail();

    // Belum hired: konversi ditolak.
    $this->actingAs($hrUser)
        ->post(route('recruitment.applications.convert', $application), [
            'hire_date' => now()->toDateString(),
            'role_id' => $developerRole->id,
        ])->assertSessionHasErrors('convert');
    expect(Employee::where('email', 'budi@example.test')->exists())->toBeFalse();

    $application->update(['stage' => JobApplication::STAGE_HIRED]);

    $this->actingAs($hrUser)
        ->post(route('recruitment.applications.convert', $application), [
            'hire_date' => now()->addWeek()->toDateString(),
            'role_id' => $developerRole->id,
            'salary' => 6_000_000,
        ])->assertRedirect();

    $employee = Employee::where('email', 'budi@example.test')->firstOrFail();
    expect($employee->status)->toBe(Employee::STATUS_PROBATION)
        ->and($employee->department_id)->toBe($opening->department_id)
        ->and($employee->position)->toBe('Backend Developer')
        ->and($application->fresh()->employee_id)->toBe($employee->id);

    $checklist = OnboardingChecklist::where('employee_id', $employee->id)
        ->where('type', 'onboarding')->firstOrFail();
    expect($checklist->items()->count())->toBe(7)
        ->and($checklist->progressPercent())->toBe(0);

    // Konversi kedua ditolak, tidak ada karyawan ganda.
    $this->actingAs($hrUser)
        ->post(route('recruitment.applications.convert', $application), [
            'hire_date' => now()->toDateString(),
            'role_id' => $developerRole->id,
        ])->assertSessionHasErrors('convert');
    expect(Employee::where('email', 'budi@example.test')->count())->toBe(1);
});

test('pembuatan karyawan manual memicu onboarding dan progres checklist berjalan', function () {
    [$hrUser, $hr] = fase6User('HR');
    [$supervisorUser, $supervisor] = fase6User('Manager');
    $department = Department::factory()->create();
    $role = Role::factory()->create(['title' => 'Developer']);

    $this->actingAs($hrUser)->post(route('employees.store'), [
        'fullname' => 'Sari Wulandari',
        'email' => 'sari@example.test',
        'phone_number' => '081298765432',
        'hire_date' => now()->toDateString(),
        'department_id' => $department->id,
        'role_id' => $role->id,
        'supervisor_id' => $supervisor->id,
        'position' => 'Staff Admin',
        'status' => Employee::STATUS_PROBATION,
        'salary' => 4_500_000,
    ])->assertRedirect(route('employees.index'));

    $employee = Employee::where('email', 'sari@example.test')->firstOrFail();
    $checklist = OnboardingChecklist::where('employee_id', $employee->id)
        ->where('type', 'onboarding')->firstOrFail();
    expect($checklist->items()->count())->toBe(7);

    $employeeUser = User::factory()->create([
        'email' => $employee->email,
        'employee_id' => $employee->id,
    ]);

    // Item penanggung jawab karyawan dicentang karyawan sendiri.
    $ownItem = $checklist->items()->where('responsible_role', 'employee')->firstOrFail();
    $this->actingAs($employeeUser)
        ->post(route('onboarding.items.toggle', $ownItem), ['completed' => 1])
        ->assertRedirect(route('onboarding.show', $checklist));
    expect($checklist->fresh()->progressPercent())->toBe(14);

    // Item HR tidak boleh dicentang karyawan.
    $hrItem = $checklist->items()->where('responsible_role', 'hr')->firstOrFail();
    $this->actingAs($employeeUser)
        ->post(route('onboarding.items.toggle', $hrItem), ['completed' => 1])
        ->assertSessionHasErrors('item');

    // Item atasan dicentang atasan; item HR dicentang HR.
    $supervisorItem = $checklist->items()
        ->where('responsible_role', 'supervisor')->firstOrFail();
    $this->actingAs($supervisorUser)
        ->post(route('onboarding.items.toggle', $supervisorItem), ['completed' => 1])
        ->assertRedirect(route('onboarding.show', $checklist));
    $this->actingAs($hrUser)
        ->post(route('onboarding.items.toggle', $hrItem), ['completed' => 1])
        ->assertRedirect(route('onboarding.show', $checklist));

    expect($checklist->fresh()->progressPercent())->toBe(43)
        ->and($checklist->fresh()->status)->toBe('in_progress');

    // Karyawan lain tidak boleh melihat checklist ini.
    [$otherUser] = fase6User('Developer');
    $this->actingAs($otherUser)
        ->get(route('onboarding.show', $checklist))->assertForbidden();
});

test('seeder template onboarding idempotent', function () {
    (new OnboardingTemplateSeeder)->run();
    (new OnboardingTemplateSeeder)->run();

    expect(OnboardingTemplate::where('type', 'onboarding')->count())->toBe(7)
        ->and(OnboardingTemplate::where('type', 'offboarding')->count())->toBe(4);
});

test('offboarding membuat checklist, menonaktifkan login, menampilkan aset dan hak akhir', function () {
    [$hrUser] = fase6User('HR');
    [$employeeUser, $employee] = fase6User('Developer', [
        'fullname' => 'Andi Resign',
        'annual_leave_quota' => 12,
    ]);

    $asset = Asset::create([
        'code' => 'AST-900', 'name' => 'Laptop Kantor',
        'category' => 'laptop', 'condition' => 'baik', 'status' => 'dipinjam',
    ]);
    AssetAssignment::create([
        'asset_id' => $asset->id,
        'employee_id' => $employee->id,
        'assigned_at' => now()->subMonths(3),
    ]);

    $period = PayrollPeriod::factory()->create([
        'status' => PayrollPeriod::STATUS_PAID,
        'pay_date' => now()->subDays(5)->toDateString(),
    ]);
    Payroll::create([
        'payroll_period_id' => $period->id,
        'employee_id' => $employee->id,
        'salary' => 7_000_000,
        'net_salary' => 6_500_000,
        'pay_date' => $period->pay_date,
        'status' => 'paid',
    ]);

    $this->actingAs($hrUser)->put(route('employees.update', $employee),
        fase6EmployeePayload($employee, [
            'status' => Employee::STATUS_RESIGNED,
            'resign_date' => now()->toDateString(),
        ]))->assertRedirect(route('employees.index'));

    $checklist = OnboardingChecklist::where('employee_id', $employee->id)
        ->where('type', 'offboarding')->firstOrFail();
    expect($checklist->items()->count())->toBe(4)
        ->and($employeeUser->fresh()->is_active)->toBeFalse();

    // Halaman offboarding HR: peringatan aset + catatan hak akhir.
    $this->actingAs($hrUser)->get(route('onboarding.show', $checklist))
        ->assertOk()
        ->assertSee('Peringatan aset belum kembali')
        ->assertSee('Laptop Kantor')
        ->assertSee('Catatan Hak Akhir')
        ->assertSee('Rp6.500.000')
        ->assertSee('12 hari');

    // Login karyawan resign ditolak.
    $this->post(route('logout'));
    $this->post(route('login'), [
        'email' => $employeeUser->email,
        'password' => 'password',
    ])->assertSessionHasErrors('email');
    $this->assertGuest();
});

test('paklaring hanya untuk HR dan pemilik', function () {
    [$hrUser] = fase6User('HR');
    [$ownerUser, $owner] = fase6User('Developer', ['fullname' => 'Pemilik Surat']);
    [$otherUser] = fase6User('Developer');

    $this->actingAs($hrUser)->get(route('employees.paklaring', $owner))
        ->assertOk()->assertSee('Surat Keterangan Kerja')->assertSee('Pemilik Surat');

    $this->actingAs($ownerUser)->get(route('employees.paklaring', $owner))
        ->assertOk()->assertSee('Pemilik Surat');

    $this->actingAs($otherUser)->get(route('employees.paklaring', $owner))
        ->assertForbidden();
});
