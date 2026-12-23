<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->foreignId('created_by')->nullable()->after('assigned_to')
                ->constrained('employees')->nullOnDelete();
            $table->string('priority')->default('medium')->after('status');
            $table->string('submission_type')->default('file_or_link')->after('priority');
            $table->text('submission_instruction')->nullable()->after('submission_type');
            $table->boolean('requires_review')->default(true)->after('submission_instruction');
            $table->timestamp('started_at')->nullable()->after('requires_review');
            $table->timestamp('submitted_at')->nullable()->after('started_at');
            $table->timestamp('completed_at')->nullable()->after('submitted_at');
        });

        // Normalisasi nilai status lama agar konsisten memakai snake_case.
        DB::table('tasks')->where('status', 'on progress')->update(['status' => 'on_progress']);

        Schema::create('task_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('task_id')->constrained('tasks')->cascadeOnDelete();
            $table->foreignId('submitted_by')->constrained('employees');
            $table->unsignedInteger('version');
            $table->text('notes')->nullable();
            $table->string('link_url', 2048)->nullable();
            $table->string('file_path')->nullable();
            $table->string('original_filename')->nullable();
            $table->string('mime_type')->nullable();
            $table->unsignedBigInteger('file_size')->nullable();
            $table->string('status')->default('submitted');
            $table->foreignId('reviewed_by')->nullable()->constrained('employees')->nullOnDelete();
            $table->text('review_comment')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->unique(['task_id', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('task_submissions');

        Schema::table('tasks', function (Blueprint $table) {
            $table->dropConstrainedForeignId('created_by');
            $table->dropColumn([
                'priority',
                'submission_type',
                'submission_instruction',
                'requires_review',
                'started_at',
                'submitted_at',
                'completed_at',
            ]);
        });

        DB::table('tasks')
            ->whereIn('status', ['on_progress', 'submitted', 'revision'])
            ->update(['status' => 'on progress']);
    }
};
