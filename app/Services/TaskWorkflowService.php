<?php

namespace App\Services;

use App\Models\Task;
use App\Models\TaskSubmission;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Alur status tugas: pending -> on_progress -> submitted -> done/revision.
 *
 * Otorisasi (siapa boleh melakukan aksi) diperiksa di controller;
 * service ini menjaga transisi status dan penyimpanan submission tetap konsisten.
 */
class TaskWorkflowService
{
    public const FILE_DISK = 'private';

    public function start(Task $task): Task
    {
        if (! in_array($task->status, [Task::STATUS_PENDING, Task::STATUS_REVISION], true)) {
            throw ValidationException::withMessages([
                'status' => 'Tugas hanya bisa mulai dikerjakan dari status Pending atau Perlu Revisi.',
            ]);
        }

        $task->update([
            'status' => Task::STATUS_ON_PROGRESS,
            'started_at' => $task->started_at ?? now(),
        ]);

        return $task;
    }

    /**
     * @param  array{notes?: ?string, link_url?: ?string}  $data
     */
    public function submit(Task $task, int $submittedBy, array $data, ?UploadedFile $file): TaskSubmission
    {
        if (! in_array($task->status, [Task::STATUS_PENDING, Task::STATUS_ON_PROGRESS, Task::STATUS_REVISION], true)) {
            throw ValidationException::withMessages([
                'status' => 'Hasil tugas tidak bisa dikirim pada status saat ini.',
            ]);
        }

        $this->validateSubmissionEvidence($task, $data, $file);

        return DB::transaction(function () use ($task, $submittedBy, $data, $file) {
            $version = (int) $task->submissions()->max('version') + 1;

            $filePath = null;
            if ($file !== null) {
                $filePath = $file->store("task-submissions/{$task->id}", self::FILE_DISK);
            }

            $submission = $task->submissions()->create([
                'submitted_by' => $submittedBy,
                'version' => $version,
                'notes' => $data['notes'] ?? null,
                'link_url' => $data['link_url'] ?? null,
                'file_path' => $filePath,
                'original_filename' => $file?->getClientOriginalName(),
                'mime_type' => $file?->getClientMimeType(),
                'file_size' => $file?->getSize(),
                'status' => $task->requires_review
                    ? TaskSubmission::STATUS_SUBMITTED
                    : TaskSubmission::STATUS_APPROVED,
                'submitted_at' => now(),
            ]);

            $task->update([
                'status' => $task->requires_review ? Task::STATUS_SUBMITTED : Task::STATUS_DONE,
                'started_at' => $task->started_at ?? now(),
                'submitted_at' => now(),
                'completed_at' => $task->requires_review ? null : now(),
            ]);

            return $submission;
        });
    }

    public function review(Task $task, int $reviewedBy, string $action, ?string $comment): TaskSubmission
    {
        $submission = $task->latestSubmission;

        if ($task->status !== Task::STATUS_SUBMITTED
            || $submission === null
            || $submission->status !== TaskSubmission::STATUS_SUBMITTED) {
            throw ValidationException::withMessages([
                'status' => 'Tidak ada hasil tugas yang menunggu review.',
            ]);
        }

        if ($action === 'revision' && trim((string) $comment) === '') {
            throw ValidationException::withMessages([
                'review_comment' => 'Komentar wajib diisi saat meminta revisi.',
            ]);
        }

        return DB::transaction(function () use ($task, $submission, $reviewedBy, $action, $comment) {
            $approved = $action === 'approve';

            $submission->update([
                'status' => $approved
                    ? TaskSubmission::STATUS_APPROVED
                    : TaskSubmission::STATUS_REVISION_REQUESTED,
                'reviewed_by' => $reviewedBy,
                'review_comment' => $comment,
                'reviewed_at' => now(),
            ]);

            $task->update([
                'status' => $approved ? Task::STATUS_DONE : Task::STATUS_REVISION,
                'completed_at' => $approved ? now() : null,
            ]);

            return $submission;
        });
    }

    public function download(TaskSubmission $submission)
    {
        abort_unless(
            $submission->file_path !== null
                && Storage::disk(self::FILE_DISK)->exists($submission->file_path),
            404
        );

        return Storage::disk(self::FILE_DISK)->download(
            $submission->file_path,
            $submission->original_filename ?: basename($submission->file_path)
        );
    }

    /**
     * @param  array{notes?: ?string, link_url?: ?string}  $data
     */
    private function validateSubmissionEvidence(Task $task, array $data, ?UploadedFile $file): void
    {
        $hasFile = $file !== null;
        $hasLink = trim((string) ($data['link_url'] ?? '')) !== '';
        $hasNotes = trim((string) ($data['notes'] ?? '')) !== '';

        $message = match ($task->submission_type) {
            'file' => $hasFile ? null : ['file' => 'File hasil kerja wajib diunggah untuk tugas ini.'],
            'link' => $hasLink ? null : ['link_url' => 'Link hasil kerja wajib diisi untuk tugas ini.'],
            'text' => $hasNotes ? null : ['notes' => 'Catatan/laporan hasil kerja wajib diisi untuk tugas ini.'],
            'file_or_link' => ($hasFile || $hasLink)
                ? null
                : ['file' => 'Unggah file atau isi link hasil kerja untuk tugas ini.'],
            default => null,
        };

        if ($message !== null) {
            throw ValidationException::withMessages($message);
        }
    }
}
