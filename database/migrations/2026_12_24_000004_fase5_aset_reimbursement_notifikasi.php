<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 5 (D/E/F): inventaris aset perusahaan, reimbursement karyawan
 * dengan approval berjenjang, dan notifikasi dalam aplikasi.
 *
 * Tabel notifikasi bernama app_notifications agar tidak bentrok dengan
 * tabel notifications bawaan Laravel (Notifiable).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assets', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('name');
            // laptop|hp|kendaraan|peralatan|lainnya
            $table->string('category')->default('lainnya');
            $table->string('brand')->nullable();
            $table->string('model')->nullable();
            $table->string('serial_number')->nullable();
            $table->date('purchased_at')->nullable();
            $table->decimal('purchase_price', 15, 2)->default(0);
            // baik|rusak|perbaikan|hilang
            $table->string('condition')->default('baik');
            // tersedia|dipinjam|perbaikan|dihapuskan
            $table->string('status')->default('tersedia');
            $table->string('branch')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['status', 'category']);
        });

        Schema::create('asset_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('asset_id')->constrained('assets')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->dateTime('assigned_at');
            $table->date('due_at')->nullable();
            $table->dateTime('returned_at')->nullable();
            $table->string('condition_out')->default('baik');
            $table->string('condition_in')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('assigned_by')->nullable()
                ->constrained('employees')->nullOnDelete();
            $table->foreignId('received_by')->nullable()
                ->constrained('employees')->nullOnDelete();
            $table->timestamps();
            $table->index(['employee_id', 'returned_at']);
            $table->index(['returned_at', 'due_at']);
        });

        Schema::create('reimbursements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            // transport|makan|penginapan|peralatan|lainnya
            $table->string('category')->default('lainnya');
            $table->date('expense_date');
            $table->decimal('amount', 15, 2);
            $table->text('description')->nullable();
            // Bukti wajib, disimpan di disk private (bukan public).
            $table->string('receipt_path');
            $table->string('receipt_name')->nullable();
            // pending_supervisor|pending_hr|approved|rejected|paid|cancelled
            $table->string('status')->default('pending_hr');
            // payroll|transfer, ditetapkan HR pada persetujuan final.
            $table->string('payment_method')->nullable();
            $table->foreignId('supervisor_approved_by')->nullable()
                ->constrained('employees')->nullOnDelete();
            $table->dateTime('supervisor_approved_at')->nullable();
            $table->foreignId('hr_approved_by')->nullable()
                ->constrained('employees')->nullOnDelete();
            $table->dateTime('hr_approved_at')->nullable();
            $table->foreignId('rejected_by')->nullable()
                ->constrained('employees')->nullOnDelete();
            $table->string('rejected_stage')->nullable();
            $table->text('rejection_reason')->nullable();
            // Penanda klaim sudah masuk payroll periode tertentu agar
            // generate ulang tidak menggandakan komponen.
            $table->foreignId('payroll_period_id')->nullable()
                ->constrained('payroll_periods')->nullOnDelete();
            $table->dateTime('paid_at')->nullable();
            $table->timestamps();
            $table->index(['employee_id', 'status']);
            $table->index(['status', 'payment_method', 'payroll_period_id']);
        });

        Schema::create('app_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->string('type');
            $table->string('title');
            $table->text('message');
            $table->string('url')->nullable();
            $table->dateTime('read_at')->nullable();
            // Metadata bebas; pengingat harian menyimpan dedupe_key
            // bertanggal di sini agar jalan dua kali tidak dobel.
            $table->json('data')->nullable();
            $table->timestamps();
            $table->index(['employee_id', 'read_at']);
            $table->index(['employee_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('app_notifications');
        Schema::dropIfExists('reimbursements');
        Schema::dropIfExists('asset_assignments');
        Schema::dropIfExists('assets');
    }
};
