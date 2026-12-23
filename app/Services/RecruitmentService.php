<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\Interview;
use App\Models\JobApplication;
use App\Models\JobOpening;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Rekrutmen ATS (Fase 6A): lowongan, lamaran publik, pipeline
 * kandidat, interview, dan konversi kandidat hired menjadi karyawan.
 *
 * CV kandidat selalu di disk private dan hanya diunduh lewat
 * controller berotorisasi (HR / Manager departemen terkait).
 */
class RecruitmentService
{
    public const CV_DISK = 'private';

    public function __construct(
        private AuditLogger $audit,
        private NotificationService $notifications,
        private OnboardingService $onboarding,
    ) {}

    /** @param array<string, mixed> $data */
    public function createOpening(array $data, Employee $actor): JobOpening
    {
        $opening = JobOpening::create(array_merge($data, [
            'created_by' => $actor->id,
        ]));

        $this->audit->log('created', $opening,
            "Lowongan \"{$opening->title}\" dibuat ({$opening->statusLabel()})",
            null, $opening->getAttributes(), $actor);

        return $opening;
    }

    /** @param array<string, mixed> $data */
    public function updateOpening(JobOpening $opening, array $data, Employee $actor): JobOpening
    {
        $oldAttributes = $opening->getAttributes();
        $opening->update($data);

        $this->audit->logModelChange('updated', $opening, $oldAttributes,
            "Lowongan \"{$opening->title}\" diubah", $actor);

        return $opening->fresh();
    }

    /**
     * Terima lamaran publik. Email yang sama tidak boleh melamar
     * lowongan yang sama dua kali (dicek di sini dan unique index).
     *
     * @param  array{name: string, email: string, phone: string, cover_letter?: ?string, portfolio_url?: ?string}  $data
     */
    public function apply(JobOpening $opening, array $data, UploadedFile $cv): JobApplication
    {
        if (! $opening->isPubliclyVisible()) {
            throw ValidationException::withMessages([
                'opening' => 'Lowongan ini sudah ditutup.',
            ]);
        }

        $email = strtolower(trim($data['email']));

        $alreadyApplied = JobApplication::query()
            ->where('job_opening_id', $opening->id)
            ->where('email', $email)
            ->exists();

        if ($alreadyApplied) {
            throw ValidationException::withMessages([
                'email' => 'Email ini sudah pernah melamar lowongan ini.',
            ]);
        }

        $cvPath = $cv->store("job-applications/{$opening->id}", self::CV_DISK);

        try {
            $application = DB::transaction(function () use ($opening, $data, $email, $cv, $cvPath) {
                $application = JobApplication::create([
                    'job_opening_id' => $opening->id,
                    'name' => $data['name'],
                    'email' => $email,
                    'phone' => $data['phone'],
                    'cv_path' => $cvPath,
                    'cv_original_name' => $cv->getClientOriginalName(),
                    'cover_letter' => $data['cover_letter'] ?? null,
                    'portfolio_url' => $data['portfolio_url'] ?? null,
                    'privacy_consent_at' => now(),
                    'stage' => JobApplication::STAGE_APPLIED,
                ]);

                $application->stageHistories()->create([
                    'from_stage' => null,
                    'to_stage' => JobApplication::STAGE_APPLIED,
                    'note' => 'Lamaran masuk dari halaman karier publik.',
                ]);

                return $application;
            });
        } catch (\Throwable $exception) {
            // Jangan tinggalkan file CV yatim bila simpan gagal
            // (mis. balapan email yang sama menabrak unique index).
            Storage::disk(self::CV_DISK)->delete($cvPath);

            throw $exception;
        }

        $this->notifications->notifyHr(
            'job_application_received',
            'Lamaran baru masuk',
            "{$application->name} melamar posisi \"{$opening->title}\".",
            route('recruitment.applications.show', $application),
            ['job_application_id' => $application->id, 'job_opening_id' => $opening->id],
        );

        return $application;
    }

    /** Pindahkan kandidat ke tahap pipeline lain + catat riwayatnya. */
    public function changeStage(
        JobApplication $application,
        string $toStage,
        Employee $actor,
        ?string $note = null,
        ?int $rating = null,
    ): JobApplication {
        if (! array_key_exists($toStage, JobApplication::STAGES)) {
            throw ValidationException::withMessages([
                'stage' => 'Tahap kandidat tidak dikenal.',
            ]);
        }

        $fromStage = $application->stage;

        DB::transaction(function () use ($application, $toStage, $fromStage, $actor, $note, $rating) {
            $application->update([
                'stage' => $toStage,
                'rating' => $rating ?? $application->rating,
            ]);

            if ($fromStage !== $toStage) {
                $application->stageHistories()->create([
                    'from_stage' => $fromStage,
                    'to_stage' => $toStage,
                    'changed_by' => $actor->id,
                    'note' => $note,
                ]);
            }
        });

        $this->audit->log('updated', $application,
            "Kandidat {$application->name} dipindah dari tahap "
                .(JobApplication::STAGES[$fromStage] ?? $fromStage)
                .' ke '.(JobApplication::STAGES[$toStage] ?? $toStage),
            ['stage' => $fromStage], ['stage' => $toStage], $actor);

        return $application->fresh();
    }

    /** @param array<string, mixed> $data */
    public function scheduleInterview(
        JobApplication $application,
        array $data,
        Employee $actor,
    ): Interview {
        $interview = $application->interviews()->create(array_merge($data, [
            'created_by' => $actor->id,
            'status' => $data['status'] ?? 'scheduled',
        ]));

        $this->audit->log('created', $interview,
            "Interview {$application->name} dijadwalkan "
                .$interview->scheduled_at->format('d-m-Y H:i'),
            null,
            ['job_application_id' => $application->id],
            $actor);

        return $interview;
    }

    /** @param array<string, mixed> $data */
    public function updateInterview(Interview $interview, array $data, Employee $actor): Interview
    {
        $oldAttributes = $interview->getAttributes();
        $interview->update($data);

        $this->audit->logModelChange('updated', $interview, $oldAttributes,
            "Interview {$interview->application?->name} diubah", $actor);

        return $interview->fresh();
    }

    /**
     * Konversi kandidat hired menjadi karyawan, sekali saja.
     * Departemen mengikuti lowongan, jabatan = judul lowongan,
     * status probation, tanggal masuk diatur HR. Checklist
     * onboarding langsung dibuat.
     */
    public function convertToEmployee(
        JobApplication $application,
        Employee $actor,
        string $hireDate,
        int $roleId,
        ?float $salary = null,
        ?int $supervisorId = null,
    ): Employee {
        $employee = DB::transaction(function () use (
            $application, $actor, $hireDate, $roleId, $salary, $supervisorId
        ) {
            // Kunci baris agar dua klik bersamaan tidak menggandakan.
            $locked = JobApplication::query()
                ->whereKey($application->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->isConverted()) {
                throw ValidationException::withMessages([
                    'convert' => 'Kandidat ini sudah pernah dikonversi menjadi karyawan.',
                ]);
            }

            if ($locked->stage !== JobApplication::STAGE_HIRED) {
                throw ValidationException::withMessages([
                    'convert' => 'Hanya kandidat bertahap Diterima (Hired) yang bisa dikonversi.',
                ]);
            }

            if (Employee::where('email', $locked->email)->exists()) {
                throw ValidationException::withMessages([
                    'convert' => 'Sudah ada karyawan dengan email kandidat ini.',
                ]);
            }

            $opening = $locked->opening()->firstOrFail();

            $employee = Employee::create([
                'fullname' => $locked->name,
                'email' => $locked->email,
                'phone_number' => $locked->phone,
                'whatsapp_number' => $locked->phone,
                'hire_date' => $hireDate,
                'department_id' => $opening->department_id,
                'role_id' => $roleId,
                'supervisor_id' => $supervisorId,
                'branch' => $opening->location,
                'position' => $opening->title,
                'employment_type' => 'PKWTT',
                'status' => Employee::STATUS_PROBATION,
                'salary' => $salary ?? 0,
                'tax_status' => 'TK/0',
                'annual_leave_quota' => 12,
            ]);

            $locked->update([
                'employee_id' => $employee->id,
                'converted_at' => now(),
                'converted_by' => $actor->id,
            ]);

            $application->forceFill($locked->getAttributes());

            return $employee;
        });

        $this->onboarding->startOnboarding($employee, $actor);

        $this->audit->log('created', $employee,
            "Kandidat {$application->name} dikonversi menjadi karyawan "
                ."({$employee->position}, masa percobaan)",
            null,
            ['job_application_id' => $application->id, 'employee_id' => $employee->id],
            $actor);

        return $employee;
    }

    /**
     * Manager departemen terkait: departemennya sama dengan lowongan
     * atau ia kepala departemen lowongan tersebut.
     */
    public function isRelatedManager(Employee $actor, JobOpening $opening): bool
    {
        if ($actor->isHr()) {
            return true;
        }

        if (! $actor->hasPermission('recruitment.view')) {
            return false;
        }

        return $actor->department_id === $opening->department_id
            || $opening->department?->head_employee_id === $actor->id;
    }
}
