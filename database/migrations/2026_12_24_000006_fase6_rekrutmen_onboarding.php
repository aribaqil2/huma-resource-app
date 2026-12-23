<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 6 (A+B): rekrutmen ATS (lowongan publik, lamaran, pipeline
 * kandidat, interview) serta onboarding/offboarding checklist.
 *
 * - CV kandidat disimpan di disk private; hanya path-nya di sini.
 * - Satu email hanya boleh melamar satu lowongan sekali (unique).
 * - Konversi kandidat menjadi karyawan ditandai employee_id agar
 *   tidak bisa dikonversi dua kali.
 * - users.is_active: akun karyawan resign/terminated dinonaktifkan
 *   dan login ditolak (lihat AuthenticatedSessionController).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'is_active')) {
            Schema::table('users', function (Blueprint $table) {
                $table->boolean('is_active')->default(true);
            });
        }

        if (! Schema::hasTable('job_openings')) {
            Schema::create('job_openings', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->foreignId('department_id')->constrained('departments');
            // Lokasi/cabang penempatan, teks bebas (mis. "Cilacap", "Remote").
            $table->string('location')->nullable();
            // full-time|part-time|kontrak|magang
            $table->string('employment_type')->default('full-time');
            $table->text('description')->nullable();
            $table->text('qualifications')->nullable();
            $table->decimal('salary_min', 15, 2)->nullable();
            $table->decimal('salary_max', 15, 2)->nullable();
            // Rentang gaji hanya tampil di halaman publik bila flag ini aktif.
            $table->boolean('show_salary')->default(false);
            $table->unsignedInteger('quota')->default(1);
            $table->date('closing_date')->nullable();
            // draft|published|closed
            $table->string('status')->default('draft');
            $table->foreignId('created_by')->nullable()
                ->constrained('employees')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['status', 'closing_date']);
            $table->index(['department_id', 'status']);
            });
        }

        if (! Schema::hasTable('job_applications')) {
            Schema::create('job_applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_opening_id')->constrained('job_openings')
                ->cascadeOnDelete();
            $table->string('name');
            $table->string('email');
            $table->string('phone');
            // Path CV di disk private, tidak pernah URL publik.
            $table->string('cv_path');
            $table->string('cv_original_name')->nullable();
            $table->text('cover_letter')->nullable();
            $table->string('portfolio_url')->nullable();
            $table->dateTime('privacy_consent_at');
            // applied|screening|interview|offering|hired|rejected
            $table->string('stage')->default('applied');
            // Penilaian HR 1-5, opsional.
            $table->unsignedTinyInteger('rating')->nullable();
            // Terisi sekali saat kandidat hired dikonversi jadi karyawan.
            $table->foreignId('employee_id')->nullable()
                ->constrained('employees')->nullOnDelete();
            $table->dateTime('converted_at')->nullable();
            $table->foreignId('converted_by')->nullable()
                ->constrained('employees')->nullOnDelete();
            $table->timestamps();
            $table->unique(['job_opening_id', 'email']);
            $table->index(['stage', 'created_at']);
            });
        }

        if (! Schema::hasTable('application_stage_histories')) {
            Schema::create('application_stage_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_application_id')->constrained('job_applications')
                ->cascadeOnDelete();
            $table->string('from_stage')->nullable();
            $table->string('to_stage');
            $table->foreignId('changed_by')->nullable()
                ->constrained('employees')->nullOnDelete();
            $table->text('note')->nullable();
            $table->timestamps();
            $table->index(['job_application_id', 'created_at']);
            });
        }

        if (! Schema::hasTable('application_notes')) {
            Schema::create('application_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_application_id')->constrained('job_applications')
                ->cascadeOnDelete();
            $table->foreignId('employee_id')->nullable()
                ->constrained('employees')->nullOnDelete();
            $table->text('body');
            $table->timestamps();
            $table->index(['job_application_id', 'created_at']);
            });
        }

        if (! Schema::hasTable('interviews')) {
            Schema::create('interviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_application_id')->constrained('job_applications')
                ->cascadeOnDelete();
            $table->dateTime('scheduled_at');
            $table->foreignId('interviewer_id')->nullable()
                ->constrained('employees')->nullOnDelete();
            $table->string('location')->nullable();
            $table->string('meeting_link')->nullable();
            // scheduled|completed|cancelled
            $table->string('status')->default('scheduled');
            $table->text('result')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()
                ->constrained('employees')->nullOnDelete();
            $table->timestamps();
            $table->index(['job_application_id', 'scheduled_at']);
            });
        }

        if (! Schema::hasTable('onboarding_templates')) {
            Schema::create('onboarding_templates', function (Blueprint $table) {
            $table->id();
            // onboarding|offboarding
            $table->string('type')->default('onboarding');
            $table->string('title');
            $table->text('description')->nullable();
            // hr|supervisor|employee|it
            $table->string('responsible_role')->default('hr');
            $table->integer('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['type', 'title']);
            $table->index(['type', 'is_active', 'sort_order']);
            });
        }

        if (! Schema::hasTable('onboarding_checklists')) {
            Schema::create('onboarding_checklists', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')
                ->cascadeOnDelete();
            // onboarding|offboarding
            $table->string('type')->default('onboarding');
            // in_progress|completed
            $table->string('status')->default('in_progress');
            $table->date('started_at')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->foreignId('created_by')->nullable()
                ->constrained('employees')->nullOnDelete();
            $table->timestamps();
            $table->index(['employee_id', 'type']);
            $table->index(['type', 'status']);
            });
        }

        if (! Schema::hasTable('onboarding_checklist_items')) {
            Schema::create('onboarding_checklist_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('onboarding_checklist_id')
                ->constrained('onboarding_checklists')->cascadeOnDelete();
            $table->foreignId('onboarding_template_id')->nullable()
                ->constrained('onboarding_templates')->nullOnDelete();
            // Snapshot judul/penanggung jawab template saat checklist
            // dibuat, agar perubahan template tidak mengubah checklist
            // yang sedang berjalan.
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('responsible_role')->default('hr');
            $table->integer('sort_order')->default(0);
            $table->dateTime('completed_at')->nullable();
            $table->foreignId('completed_by')->nullable()
                ->constrained('employees')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['onboarding_checklist_id', 'sort_order'], 'oci_checklist_sort_idx');
            });
        }
        // Pemulihan bila migrasi pernah gagal di MySQL karena nama index
        // bawaan terlalu panjang: tabelnya sudah ada, index-nya belum.
        if (DB::connection()->getDriverName() === 'mysql') {
            $indexExists = DB::table('information_schema.statistics')
                ->where('table_schema', DB::connection()->getDatabaseName())
                ->where('table_name', 'onboarding_checklist_items')
                ->where('index_name', 'oci_checklist_sort_idx')
                ->exists();

            if (! $indexExists) {
                Schema::table('onboarding_checklist_items', function (Blueprint $table) {
                    $table->index(['onboarding_checklist_id', 'sort_order'], 'oci_checklist_sort_idx');
                });
            }
        }

    }

    public function down(): void
    {
        Schema::dropIfExists('onboarding_checklist_items');
        Schema::dropIfExists('onboarding_checklists');
        Schema::dropIfExists('onboarding_templates');
        Schema::dropIfExists('interviews');
        Schema::dropIfExists('application_notes');
        Schema::dropIfExists('application_stage_histories');
        Schema::dropIfExists('job_applications');
        Schema::dropIfExists('job_openings');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('is_active');
        });
    }
};
