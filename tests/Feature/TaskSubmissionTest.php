<?php

use App\Models\Department;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\Presence;
use App\Models\Role;
use App\Models\Task;
use App\Models\TaskSubmission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

function makeTaskUser(string $roleTitle): array
{
    $employee = Employee::factory()->create([
        'department_id' => Department::factory()->create()->id,
        'role_id' => Role::factory()->create(['title' => $roleTitle])->id,
    ]);

    $user = User::factory()->create();
    $user->forceFill(['employee_id' => $employee->id])->save();

    return [$user, $employee];
}

function makeTaskFor(Employee $creator, Employee $assignee, array $attributes = []): Task
{
    return Task::factory()->create(array_merge([
        'created_by' => $creator->id,
        'assigned_to' => $assignee->id,
    ], $attributes));
}

test('assignee can submit a file as version 1 and task waits for review', function () {
    Storage::fake('private');
    [, $creator] = makeTaskUser('Manager');
    [$assigneeUser, $assignee] = makeTaskUser('Developer');
    $task = makeTaskFor($creator, $assignee, ['submission_type' => 'file']);

    $this->actingAs($assigneeUser)
        ->post(route('tasks.submit', $task), [
            'notes' => 'Laporan selesai.',
            'file' => UploadedFile::fake()->create('laporan.pdf', 120, 'application/pdf'),
        ])
        ->assertRedirect(route('tasks.show', $task));

    $submission = TaskSubmission::first();
    expect($task->fresh()->status)->toBe(Task::STATUS_SUBMITTED)
        ->and($submission->version)->toBe(1)
        ->and($submission->status)->toBe(TaskSubmission::STATUS_SUBMITTED)
        ->and($submission->original_filename)->toBe('laporan.pdf');
    Storage::disk('private')->assertExists($submission->file_path);
});

test('submission evidence is validated according to submission type', function () {
    Storage::fake('private');
    [, $creator] = makeTaskUser('Manager');
    [$assigneeUser, $assignee] = makeTaskUser('Developer');

    $linkTask = makeTaskFor($creator, $assignee, ['submission_type' => 'link']);
    $this->actingAs($assigneeUser)
        ->post(route('tasks.submit', $linkTask), ['notes' => 'tanpa link'])
        ->assertSessionHasErrors('link_url');

    $fileTask = makeTaskFor($creator, $assignee, ['submission_type' => 'file']);
    $this->actingAs($assigneeUser)
        ->post(route('tasks.submit', $fileTask), ['link_url' => 'https://example.com/hasil'])
        ->assertSessionHasErrors('file');

    $textTask = makeTaskFor($creator, $assignee, ['submission_type' => 'text']);
    $this->actingAs($assigneeUser)
        ->post(route('tasks.submit', $textTask), [])
        ->assertSessionHasErrors('notes');

    expect(TaskSubmission::count())->toBe(0);
});

test('only the assignee can start and submit a task', function () {
    [, $creator] = makeTaskUser('Manager');
    [, $assignee] = makeTaskUser('Developer');
    [$otherUser] = makeTaskUser('Developer');
    $task = makeTaskFor($creator, $assignee);

    $this->actingAs($otherUser)->post(route('tasks.start', $task))->assertForbidden();
    $this->actingAs($otherUser)
        ->post(route('tasks.submit', $task), ['link_url' => 'https://example.com/hasil'])
        ->assertForbidden();

    expect($task->fresh()->status)->toBe(Task::STATUS_PENDING)
        ->and(TaskSubmission::count())->toBe(0);
});

test('creator can approve a submission and task becomes done', function () {
    [$creatorUser, $creator] = makeTaskUser('Manager');
    [$assigneeUser, $assignee] = makeTaskUser('Developer');
    $task = makeTaskFor($creator, $assignee, ['submission_type' => 'link']);

    $this->actingAs($assigneeUser)->post(route('tasks.start', $task));
    expect($task->fresh()->status)->toBe(Task::STATUS_ON_PROGRESS);

    $this->actingAs($assigneeUser)
        ->post(route('tasks.submit', $task), ['link_url' => 'https://example.com/hasil']);
    $this->actingAs($creatorUser)
        ->post(route('tasks.review', $task), ['action' => 'approve', 'review_comment' => 'Bagus.'])
        ->assertRedirect(route('tasks.show', $task));

    expect($task->fresh()->status)->toBe(Task::STATUS_DONE)
        ->and($task->fresh()->completed_at)->not->toBeNull()
        ->and(TaskSubmission::first()->status)->toBe(TaskSubmission::STATUS_APPROVED)
        ->and(TaskSubmission::first()->reviewed_by)->toBe($creator->id);
});

test('revision requires a comment and assignee can resubmit as version 2', function () {
    [$creatorUser, $creator] = makeTaskUser('Manager');
    [$assigneeUser, $assignee] = makeTaskUser('Developer');
    $task = makeTaskFor($creator, $assignee, ['submission_type' => 'text']);

    $this->actingAs($assigneeUser)
        ->post(route('tasks.submit', $task), ['notes' => 'Versi pertama.']);

    $this->actingAs($creatorUser)
        ->post(route('tasks.review', $task), ['action' => 'revision'])
        ->assertSessionHasErrors('review_comment');
    expect($task->fresh()->status)->toBe(Task::STATUS_SUBMITTED);

    $this->actingAs($creatorUser)
        ->post(route('tasks.review', $task), [
            'action' => 'revision',
            'review_comment' => 'Tambahkan ringkasan di awal.',
        ]);
    expect($task->fresh()->status)->toBe(Task::STATUS_REVISION);

    $this->actingAs($assigneeUser)
        ->post(route('tasks.submit', $task), ['notes' => 'Versi kedua dengan ringkasan.']);

    expect($task->fresh()->status)->toBe(Task::STATUS_SUBMITTED)
        ->and(TaskSubmission::count())->toBe(2)
        ->and(TaskSubmission::orderBy('version')->pluck('version')->all())->toBe([1, 2])
        ->and(TaskSubmission::where('version', 1)->first()->status)
        ->toBe(TaskSubmission::STATUS_REVISION_REQUESTED);
});

test('assignee cannot review their own submission, HR can', function () {
    [$hrUser] = makeTaskUser('HR');
    [$selfUser, $self] = makeTaskUser('Developer');
    // Pembuat = penerima: tetap tidak boleh self-review.
    $task = makeTaskFor($self, $self, ['submission_type' => 'link']);

    $this->actingAs($selfUser)
        ->post(route('tasks.submit', $task), ['link_url' => 'https://example.com/hasil']);

    $this->actingAs($selfUser)
        ->post(route('tasks.review', $task), ['action' => 'approve'])
        ->assertForbidden();
    expect($task->fresh()->status)->toBe(Task::STATUS_SUBMITTED);

    $this->actingAs($hrUser)
        ->post(route('tasks.review', $task), ['action' => 'approve'])
        ->assertRedirect(route('tasks.show', $task));
    expect($task->fresh()->status)->toBe(Task::STATUS_DONE);
});

test('other employees cannot view a task or download its submission file', function () {
    Storage::fake('private');
    [, $creator] = makeTaskUser('Manager');
    [$assigneeUser, $assignee] = makeTaskUser('Developer');
    [$otherUser] = makeTaskUser('Developer');
    $task = makeTaskFor($creator, $assignee, ['submission_type' => 'file']);

    $this->actingAs($assigneeUser)->post(route('tasks.submit', $task), [
        'file' => UploadedFile::fake()->create('rahasia.pdf', 50, 'application/pdf'),
    ]);
    $submission = TaskSubmission::first();

    $this->actingAs($otherUser)->get(route('tasks.show', $task))->assertForbidden();
    $this->actingAs($otherUser)
        ->get(route('tasks.submissions.download', [$task, $submission]))
        ->assertForbidden();

    $this->actingAs($assigneeUser)
        ->get(route('tasks.submissions.download', [$task, $submission]))
        ->assertOk()
        ->assertDownload('rahasia.pdf');
});

test('task without review requirement is done immediately after submit', function () {
    [, $creator] = makeTaskUser('Manager');
    [$assigneeUser, $assignee] = makeTaskUser('Developer');
    $task = makeTaskFor($creator, $assignee, [
        'submission_type' => 'none',
        'requires_review' => false,
    ]);

    $this->actingAs($assigneeUser)
        ->post(route('tasks.submit', $task), ['notes' => 'Sudah dikerjakan.'])
        ->assertRedirect(route('tasks.show', $task));

    expect($task->fresh()->status)->toBe(Task::STATUS_DONE)
        ->and($task->fresh()->completed_at)->not->toBeNull()
        ->and(TaskSubmission::first()->status)->toBe(TaskSubmission::STATUS_APPROVED);
});

test('old GET done route no longer changes task status', function () {
    [$assigneeUser, $assignee] = makeTaskUser('Developer');
    [, $creator] = makeTaskUser('Manager');
    $task = makeTaskFor($creator, $assignee);

    $this->actingAs($assigneeUser)->get("/tasks/done/{$task->id}")->assertNotFound();

    expect($task->fresh()->status)->toBe(Task::STATUS_PENDING);
});

test('only creator or HR can edit and delete a task, done tasks are locked for non-HR', function () {
    [$creatorUser, $creator] = makeTaskUser('Manager');
    [$assigneeUser, $assignee] = makeTaskUser('Developer');
    [$hrUser] = makeTaskUser('HR');
    $task = makeTaskFor($creator, $assignee);

    $this->actingAs($assigneeUser)->get(route('tasks.edit', $task))->assertForbidden();
    $this->actingAs($assigneeUser)->delete(route('tasks.destroy', $task))->assertForbidden();
    $this->actingAs($creatorUser)->get(route('tasks.edit', $task))->assertOk();

    $task->update(['status' => Task::STATUS_DONE]);
    $this->actingAs($creatorUser)->get(route('tasks.edit', $task))->assertForbidden();
    $this->actingAs($hrUser)->get(route('tasks.edit', $task))->assertOk();
});

test('presence and leave records can only be changed by owner or HR', function () {
    [$ownerUser, $owner] = makeTaskUser('Developer');
    [$otherUser] = makeTaskUser('Developer');
    [$hrUser] = makeTaskUser('HR');

    $presence = Presence::create([
        'employee_id' => $owner->id,
        'check_in' => now()->toDateString(),
        'check_out' => now()->toDateString(),
        'date' => now()->toDateString(),
        'status' => 'present',
    ]);
    $leave = LeaveRequest::create([
        'employee_id' => $owner->id,
        'leave_type' => 'annual',
        'reason' => 'Keperluan keluarga.',
        'start_date' => now()->addDay()->toDateString(),
        'end_date' => now()->addDays(2)->toDateString(),
        'status' => 'pending',
    ]);

    $this->actingAs($otherUser)->get(route('presences.edit', $presence))->assertForbidden();
    $this->actingAs($otherUser)->delete(route('presences.destroy', $presence))->assertForbidden();
    $this->actingAs($otherUser)->get(route('leave-requests.edit', $leave))->assertForbidden();
    $this->actingAs($otherUser)->delete(route('leave-requests.destroy', $leave))->assertForbidden();

    $this->actingAs($ownerUser)->get(route('presences.edit', $presence))->assertOk();
    $this->actingAs($hrUser)->get(route('leave-requests.edit', $leave))->assertOk();

    // Confirm/reject cuti sekarang POST, bukan GET.
    $this->actingAs($hrUser)->get("/leave-requests/confirm/{$leave->id}")->assertStatus(405);
    $this->actingAs($hrUser)
        ->post(route('leave-requests.confirm', $leave->id))
        ->assertRedirect(route('leave-requests.index'));
    expect($leave->fresh()->status)->toBe('approved');
});
