<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\CurrentEmployee;
use App\Models\Employee;
use App\Models\Interview;
use App\Models\JobApplication;
use App\Models\Role;
use App\Services\AuditLogger;
use App\Services\RecruitmentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * Pipeline kandidat (Fase 6A): HR mengelola tahap, interview, dan
 * konversi; Manager departemen terkait hanya melihat kandidat
 * lowongannya dan menambah catatan (tidak mengubah tahap).
 * Unduh CV hanya HR/Manager terkait, dari disk private.
 */
class JobApplicationController extends Controller
{
    use CurrentEmployee;

    public function __construct(
        private RecruitmentService $recruitment,
        private AuditLogger $audit,
    ) {}

    public function index(Request $request)
    {
        $actor = $this->currentEmployee();
        abort_unless($actor !== null
            && ($actor->isHr() || $actor->hasPermission('recruitment.view')), 403);

        $stage = $request->query('stage');
        $openingId = $request->query('job_opening_id');

        $applications = JobApplication::query()
            ->with(['opening.department', 'employee'])
            ->when(! $actor->isHr(), fn ($query) => $query
                ->whereHas('opening', fn ($query) => $query
                    ->where(function ($query) use ($actor) {
                        $query->where('department_id', $actor->department_id)
                            ->orWhereHas('department', fn ($query) => $query
                                ->where('head_employee_id', $actor->id));
                    })))
            ->when($stage, fn ($query) => $query->where('stage', $stage))
            ->when($openingId, fn ($query) => $query
                ->where('job_opening_id', (int) $openingId))
            ->latest('id')
            ->get();

        return view('recruitment.applications.index', [
            'applications' => $applications,
            'grouped' => $applications->groupBy('stage'),
            'filters' => ['stage' => $stage, 'job_opening_id' => $openingId],
            'isHr' => $actor->isHr(),
        ]);
    }

    public function show(JobApplication $application)
    {
        $actor = $this->authorizeViewer($application);

        $application->load([
            'opening.department', 'employee', 'converter',
            'stageHistories.changer', 'notes.author',
            'interviews.interviewer',
        ]);

        return view('recruitment.applications.show', [
            'application' => $application,
            'isHr' => $actor->isHr(),
            'roles' => Role::orderBy('title')->get(),
            'interviewers' => Employee::query()->working()
                ->orderBy('fullname')->get(['id', 'fullname', 'position']),
            'supervisors' => Employee::query()->working()
                ->orderBy('fullname')->get(['id', 'fullname', 'position']),
        ]);
    }

    /** Ubah tahap pipeline + penilaian: HR saja. */
    public function updateStage(Request $request, JobApplication $application)
    {
        abort_unless($this->hasPermission('recruitment.manage'), 403);

        $validated = $request->validate([
            'stage' => ['required', Rule::in(array_keys(JobApplication::STAGES))],
            'note' => ['nullable', 'string', 'max:2000'],
            'rating' => ['nullable', 'integer', 'min:1', 'max:5'],
        ]);

        $this->recruitment->changeStage(
            $application,
            $validated['stage'],
            $this->currentEmployee(),
            $validated['note'] ?? null,
            isset($validated['rating']) ? (int) $validated['rating'] : null,
        );

        return redirect()->route('recruitment.applications.show', $application)
            ->with('success', 'Tahap kandidat berhasil diubah.');
    }

    /** Tambah catatan: HR atau Manager departemen terkait. */
    public function storeNote(Request $request, JobApplication $application)
    {
        $actor = $this->authorizeViewer($application);

        $validated = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
        ]);

        $application->notes()->create([
            'employee_id' => $actor->id,
            'body' => $validated['body'],
        ]);

        return redirect()->route('recruitment.applications.show', $application)
            ->with('success', 'Catatan berhasil ditambahkan.');
    }

    /** Jadwalkan interview: HR saja. */
    public function storeInterview(Request $request, JobApplication $application)
    {
        abort_unless($this->hasPermission('recruitment.manage'), 403);

        $validated = $request->validate([
            'scheduled_at' => ['required', 'date'],
            'interviewer_id' => ['nullable', 'integer', 'exists:employees,id'],
            'location' => ['nullable', 'string', 'max:255'],
            'meeting_link' => ['nullable', 'url', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $this->recruitment->scheduleInterview(
            $application, $validated, $this->currentEmployee());

        return redirect()->route('recruitment.applications.show', $application)
            ->with('success', 'Interview berhasil dijadwalkan.');
    }

    /** Perbarui hasil/status interview: HR saja. */
    public function updateInterview(Request $request, Interview $interview)
    {
        abort_unless($this->hasPermission('recruitment.manage'), 403);

        $validated = $request->validate([
            'scheduled_at' => ['required', 'date'],
            'interviewer_id' => ['nullable', 'integer', 'exists:employees,id'],
            'location' => ['nullable', 'string', 'max:255'],
            'meeting_link' => ['nullable', 'url', 'max:255'],
            'status' => ['required', Rule::in(array_keys(Interview::STATUSES))],
            'result' => ['nullable', 'string', 'max:2000'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $this->recruitment->updateInterview(
            $interview, $validated, $this->currentEmployee());

        return redirect()->route('recruitment.applications.show', $interview->job_application_id)
            ->with('success', 'Interview berhasil diubah.');
    }

    /** Konversi kandidat hired menjadi karyawan: HR saja, sekali saja. */
    public function convert(Request $request, JobApplication $application)
    {
        abort_unless($this->hasPermission('recruitment.manage'), 403);

        $validated = $request->validate([
            'hire_date' => ['required', 'date'],
            'role_id' => ['required', 'integer', 'exists:roles,id'],
            'salary' => ['nullable', 'numeric', 'min:0'],
            'supervisor_id' => ['nullable', 'integer', 'exists:employees,id'],
        ]);

        $employee = $this->recruitment->convertToEmployee(
            $application,
            $this->currentEmployee(),
            $validated['hire_date'],
            (int) $validated['role_id'],
            isset($validated['salary']) ? (float) $validated['salary'] : null,
            isset($validated['supervisor_id']) ? (int) $validated['supervisor_id'] : null,
        );

        return redirect()->route('employees.show', $employee)
            ->with('success', 'Kandidat berhasil dikonversi menjadi karyawan; checklist onboarding dibuat.');
    }

    /** Unduh CV dari disk private: HR atau Manager terkait saja. */
    public function downloadCv(JobApplication $application)
    {
        $actor = $this->authorizeViewer($application);

        abort_unless(
            Storage::disk(RecruitmentService::CV_DISK)->exists($application->cv_path),
            404
        );

        $this->audit->log('downloaded', $application,
            "CV kandidat {$application->name} diunduh",
            null, null, $actor);

        return Storage::disk(RecruitmentService::CV_DISK)->download(
            $application->cv_path,
            $application->cv_original_name ?: basename($application->cv_path)
        );
    }

    /** HR semua; Manager hanya kandidat lowongan departemennya. */
    private function authorizeViewer(JobApplication $application): Employee
    {
        $actor = $this->currentEmployee();
        $application->loadMissing('opening.department');

        abort_unless($actor !== null
            && $application->opening !== null
            && $this->recruitment->isRelatedManager($actor, $application->opening), 403);

        return $actor;
    }
}
