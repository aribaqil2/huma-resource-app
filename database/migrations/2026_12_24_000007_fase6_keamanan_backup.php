<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 6C: keamanan akun (2FA TOTP, riwayat login, kewajiban 2FA
 * untuk HR) — backup database sendiri tidak butuh tabel (berkas di
 * storage/app/private/backups, lihat config/backup.php).
 *
 * - two_factor_secret & two_factor_recovery_codes disimpan terenkripsi
 *   lewat cast model User; recovery codes isinya daftar hash, bukan
 *   kode aslinya.
 * - login_histories mencatat sukses/gagal/logout termasuk percobaan
 *   email yang tidak terdaftar (user_id null).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->text('two_factor_secret')->nullable();
            $table->text('two_factor_recovery_codes')->nullable();
            $table->timestamp('two_factor_confirmed_at')->nullable();
        });

        Schema::table('company_settings', function (Blueprint $table) {
            // Bila aktif, HR tanpa 2FA diarahkan ke halaman Keamanan
            // untuk aktivasi (middleware RequireTwoFactorForHr).
            $table->boolean('require_two_factor_for_hr')->default(false);
        });

        Schema::create('login_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()
                ->constrained('users')->nullOnDelete();
            $table->string('email');
            // success|failed|logout
            $table->string('status');
            // True bila login melewati tantangan 2FA (atau gagal di sana).
            $table->boolean('two_factor')->default(false);
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['user_id', 'created_at']);
            $table->index(['email', 'status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('login_histories');

        Schema::table('company_settings', function (Blueprint $table) {
            $table->dropColumn('require_two_factor_for_hr');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'two_factor_secret',
                'two_factor_recovery_codes',
                'two_factor_confirmed_at',
            ]);
        });
    }
};
