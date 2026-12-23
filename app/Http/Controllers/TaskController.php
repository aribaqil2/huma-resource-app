<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\CurrentEmployee;
use App\Models\Employee;
use App\Models\Task;
use App\Models\TaskSubmission;
use App\Services\AuditLogger;
use App\Services\NotificationService;
use App\Services\TaskWorkflowService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class TaskController extends Controller
{
    use CurrentEmployee;

    public function __construct(
        private readonly TaskWorkflowService $workflow,
        private readonly AuditLogger $audit,
        private readonly NotificationService $notifications,
    ) {}

    public function index()
    {
        $query = Task::with(['employee', 'creator'])->latest();

        // Lingkup: HR semua; Manager tugas tim + dirinya (penerima
        // maupun pembuat); selain itu hanya tugasnya sendiri.
        $visibleIds = $this->visibleEmployeeIds('tasks.view_team');
        if ($visibleIds !== null) {
            $query->where(fn ($q) => $q
                ->whereIn('assigned_to', $visibleIds)
                ->orWhereIn('created_by', $visibleIds));
        }

        return view('tasks.index', ['tasks' => $query->get()]);
    }

    public function create()
    {
        return view('tasks.create', ['employees' => Employee::all()]);
    }

    public function store(Request $request)
    {
        $validated = $this->validatedTaskData($request);

        $task = Task::create(array_merge($validated, [
            'created_by' => $this->employeeId(),
            'started_at' => $validated['status'] === Task::STATUS_ON_PROGRESS ? now() : null,
        ]));

        if ((int) $task->assigned_to !== (int) $this->employeeId()) {
            $this->notifications->notify($task->assigned_to, 'task_assigned',
                'Tugas baru untuk Anda',
                "Tugas \"{$task->title}\" ditugaskan kepada Anda.",
                '/tasks/'.$task->id);
        }

        return redirect()->route('tasks.index')->with('success', 'Tugas berhasil dibuat.');
    }

    public function show(Task $task)
    {
        $this->authorizeVisible($task);

        $task->load(['employee', 'creator', 'submissions.submitter', 'submissions.reviewer']);

        return view('tasks.show', [
            'task' => $task,
            'canStart' => $this->isAssignee($task)
                && in_array($task->status, [Task::STATUS_PENDING, Task::STATUS_REVISION], true),
            'canSubmit' => $this->isAssignee($task)
                && in_array($task->status, [Task::STATUS_PENDING, Task::STATUS_ON_PROGRESS, Task::STATUS_REVISION], true),
            'canReview' => $this->canReview($task),
            'canManage' => $task->isManageableBy($this->employeeId(), $this->isHr()),
        ]);
    }

    public function edit(Task $task)
    {
        abort_unless($task->isManageableBy($this->employeeId(), $this->isHr()), 403);

        return view('tasks.edit', ['task' => $task, 'employees' => Employee::all()]);
    }

    public function update(Request $request, Task $task)
    {
        abort_unless($task->isManageableBy($this->employeeId(), $this->isHr()), 403);

        $validated = $this->validatedTaskData($request);

        // Status hasil alur submit/review tidak diubah lewat form edit;
        // form hanya boleh menggerakkan pending <-> on_progress.
        if (! in_array($task->status, [Task::STATUS_PENDING, Task::STATUS_ON_PROGRESS], true)) {
            unset($validated['status']);
        } elseif ($validated['status'] === Task::STATUS_ON_PROGRESS && $task->started_at === null) {
            $validated['started_at'] = now();
        }

        $task->update($validated);

        return redirect()->route('tasks.index')->with('success', 'Tugas berhasil diperbarui.');
    }

    public function destroy(Task $task)
    {
        abort_unless($task->isManageableBy($this->employeeId(), $this->isHr()), 403);

        $task->delete();

        return redirect()->route('tasks.index')->with('success', 'Tugas berhasil dihapus.');
    }

    public function start(Task $task)
    {
        abort_unless($this->isAssignee($task), 403);

        $this->workflow->start($task);

        return redirect()->route('tasks.show', $task)->with('success', 'Tugas mulai dikerjakan.');
    }

    public function submit(Request $request, Task $task)
    {
        abort_unless($this->isAssignee($task), 403);

        $validated = $request->validate([
            'notes' => ['nullable', 'string', 'max:10000'],
            'link_url' => ['nullable', 'url', 'max:2048'],
            'file' => [
                'nullable', 'file', 'max:10240',
                'mimes:pdf,doc,docx,xls,xlsx,ppt,pptx,zip,png,jpg,jpeg,txt,csv',
            ],
        ]);

        $this->workflow->submit(
            $task,
            $this->employeeId(),
            ['notes' => $validated['notes'] ?? null, 'link_url' => $validated['link_url'] ?? null],
            $request->file('file')
        );

        return redirect()->route('tasks.show', $task)->with(
            'success',
            $task->fresh()->status === Task::STATUS_DONE
                ? 'Hasil tugas terkirim dan tugas selesai.'
                : 'Hasil tugas terkirim dan menunggu review.'
        );
    }

    public function review(Request $request, Task $task)
    {
        abort_unless($this->canReview($task), 403);

        $validated = $request->validate([
            'action' => ['required', Rule::in(['approve', 'revision'])],
            'review_comment' => [
                Rule::requiredIf(fn () => $request->input('action') === 'revision'),
                'nullable', 'string', 'max:10000',
            ],
        ]);

        $this->workflow->review(
            $task,
            $this->employeeId(),
            $validated['action'],
            $validated['review_comment'] ?? null
        );

        $this->audit->log(
            $validated['action'] === 'approve' ? 'approved' : 'rejected',
            $task,
            "Review tugas \"{$task->title}\": "
                .($validated['action'] === 'approve' ? 'disetujui' : 'revisi diminta'),
            ['status' => Task::STATUS_SUBMITTED],
            ['status' => $task->fresh()->status,
                'review_comment' => $validated['review_comment'] ?? null],
            $this->currentEmployee(),
        );

        $this->notifications->notify($task->assigned_to,
            $validated['action'] === 'approve' ? 'task_approved' : 'task_revision',
            $validated['action'] === 'approve' ? 'Tugas disetujui' : 'Revisi tugas diminta',
            $validated['action'] === 'approve'
                ? "Hasil tugas \"{$task->title}\" disetujui dan selesai."
                : "Hasil tugas \"{$task->title}\" perlu revisi. Lihat catatan reviewer.",
            '/tasks/'.$task->id);

        return redirect()->route('tasks.show', $task)->with(
            'success',
            $validated['action'] === 'approve'
                ? 'Hasil tugas disetujui. Tugas selesai.'
                : 'Revisi diminta. Penerima tugas dapat mengirim ulang hasil.'
        );
    }

    public function downloadSubmission(Task $task, TaskSubmission $submission)
    {
        $this->authorizeVisible($task);
        abort_unless($submission->task_id === $task->id, 404);

        return $this->workflow->download($submission);
    }

    private function validatedTaskData(Request $request): array
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'assigned_to' => ['required', 'exists:employees,id'],
            'due_date' => ['required', 'date'],
            'status' => ['nullable', Rule::in([Task::STATUS_PENDING, Task::STATUS_ON_PROGRESS])],
            'priority' => ['nullable', Rule::in(Task::PRIORITIES)],
            'submission_type' => ['nullable', Rule::in(Task::SUBMISSION_TYPES)],
            'submission_instruction' => ['nullable', 'string', 'max:5000'],
            'requires_review' => ['nullable', 'boolean'],
        ]);

        return array_merge([
            'status' => Task::STATUS_PENDING,
            'priority' => 'medium',
            'submission_type' => 'file_or_link',
            'requires_review' => true,
        ], $validated, [
            'requires_review' => $request->boolean('requires_review', true),
        ]);
    }

    private function authorizeVisible(Task $task): void
    {
        abort_unless($this->canViewTask($task), 403);
    }

    /**
     * Tugas terlihat oleh HR, penerima, pembuat, atasan langsung
     * penerima, dan Manager pemilik izin tugas tim untuk bawahannya.
     */
    private function canViewTask(Task $task): bool
    {
        if ($task->isVisibleTo($this->employeeId(), $this->isHr())) {
            return true;
        }

        $assignee = $task->employee;
        if ($assignee !== null && $this->employeeId() === $assignee->supervisor_id) {
            return true;
        }

        $visibleIds = $this->visibleEmployeeIds('tasks.view_team');

        return $visibleIds === null
            || in_array($task->assigned_to, $visibleIds, true);
    }

    private function isAssignee(Task $task): bool
    {
        return $this->employeeId() !== null && $this->employeeId() === $task->assigned_to;
    }

    /**
     * Review oleh pembuat tugas, atasan langsung penerima, atau HR,
     * dan tidak pernah oleh penerima sendiri (tanpa self-review,
     * termasuk bila ia HR). Bila pembuat = penerima, atasan/HR lain
     * yang harus mereview.
     */
    private function canReview(Task $task): bool
    {
        if ($task->status !== Task::STATUS_SUBMITTED || $this->isAssignee($task)) {
            return false;
        }

        return $this->isHr()
            || $this->employeeId() === $task->created_by
            || $this->employeeId() === $task->employee?->supervisor_id;
    }
}
