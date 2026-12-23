<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 5 (sebagian): penilaian kinerja/KPI, pengumuman, dan dokumen
 * perusahaan (SOP/kebijakan/formulir).
 *
 * Skor penilaian disimpan sebagai snapshot angka (task/attendance/
 * reviewer/final) beserta rincian metrik JSON pada saat dihitung,
 * agar hasil periode lama tidak berubah bila data tugas/presensi
 * sesudahnya dikoreksi. Lampiran pengumuman dan berkas SOP berada di
 * disk privat, hanya diunduh lewat controller.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('performance_periods', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->date('starts_on');
            $table->date('ends_on');
            // draft -> active (setelah generate penilaian) -> closed.
            $table->string('status')->default('draft');
            $table->timestamps();
            $table->index(['status', 'starts_on']);
        });

        Schema::create('performance_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('period_id')->constrained('performance_periods')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            // Penilai: atasan langsung, atau HR bila tidak punya atasan.
            // Nullable bila tidak ada HR lain yang dapat menilai.
            $table->foreignId('reviewer_id')->nullable()
                ->constrained('employees')->nullOnDelete();
            // draft -> submitted (penilaian diri) -> reviewed -> acknowledged.
            $table->string('status')->default('draft');
            $table->text('self_assessment')->nullable();
            // Skor penilai skala 1-5.
            $table->unsignedTinyInteger('quality')->nullable();
            $table->unsignedTinyInteger('responsibility')->nullable();
            $table->unsignedTinyInteger('teamwork')->nullable();
            $table->unsignedTinyInteger('initiative')->nullable();
            $table->text('reviewer_notes')->nullable();
            $table->text('employee_comment')->nullable();
            // Rincian metrik tugas/presensi/lembur/cuti saat dihitung.
            $table->json('metrics')->nullable();
            // task_score null bila tidak ada tugas pada periode;
            // bobotnya didistribusikan ulang ke komponen lain.
            $table->decimal('task_score', 5, 2)->nullable();
            $table->decimal('attendance_score', 5, 2)->nullable();
            $table->decimal('reviewer_score', 5, 2)->nullable();
            $table->decimal('final_score', 5, 2)->nullable();
            $table->string('category')->nullable();
            $table->dateTime('submitted_at')->nullable();
            $table->dateTime('reviewed_at')->nullable();
            $table->dateTime('acknowledged_at')->nullable();
            $table->timestamps();
            $table->unique(['period_id', 'employee_id']);
            $table->index(['reviewer_id', 'status']);
        });

        Schema::create('announcements', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->text('body');
            // umum | kebijakan | acara | darurat
            $table->string('category')->default('umum');
            // Null berarti untuk semua departemen.
            $table->foreignId('department_id')->nullable()
                ->constrained('departments')->nullOnDelete();
            $table->boolean('pinned')->default(false);
            $table->dateTime('publish_at');
            $table->dateTime('expire_at')->nullable();
            $table->string('attachment_path')->nullable();
            $table->string('attachment_name')->nullable();
            $table->foreignId('created_by')->nullable()
                ->constrained('employees')->nullOnDelete();
            $table->timestamps();
            $table->index(['pinned', 'publish_at']);
            $table->index(['department_id', 'publish_at']);
        });

        Schema::create('announcement_reads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('announcement_id')->constrained('announcements')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->dateTime('read_at');
            $table->timestamps();
            $table->unique(['announcement_id', 'employee_id']);
        });

        Schema::create('company_documents', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            // sop | kebijakan | formulir | lainnya
            $table->string('category')->default('sop');
            $table->string('version')->default('1');
            $table->text('description')->nullable();
            $table->string('file_path');
            $table->string('file_name');
            $table->unsignedBigInteger('file_size')->nullable();
            // aktif | arsip (versi lama otomatis diarsipkan).
            $table->string('status')->default('aktif');
            $table->foreignId('previous_document_id')->nullable()
                ->constrained('company_documents')->nullOnDelete();
            $table->foreignId('uploaded_by')->nullable()
                ->constrained('employees')->nullOnDelete();
            $table->timestamps();
            $table->index(['category', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_documents');
        Schema::dropIfExists('announcement_reads');
        Schema::dropIfExists('announcements');
        Schema::dropIfExists('performance_reviews');
        Schema::dropIfExists('performance_periods');
    }
};
