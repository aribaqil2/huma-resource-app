<?php

use App\Models\AuditLog;
use App\Models\CompanySetting;
use App\Models\Department;
use App\Models\Employee;
use App\Models\LoginHistory;
use App\Models\Role;
use App\Models\User;
use App\Services\TwoFactorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

/** @return array{0: User, 1: Employee} */
function fase6cUser(string $roleTitle = 'Developer'): array
{
    $employee = Employee::factory()->create([
        'department_id' => Department::factory()->create()->id,
        'role_id' => Role::factory()->create(['title' => $roleTitle])->id,
        'status' => 'active',
    ]);

    $user = User::factory()->create([
        'name' => $employee->fullname,
        'email' => $employee->email,
        'employee_id' => $employee->id,
    ]);

    return [$user, $employee];
}

/** Aktifkan 2FA langsung lewat service; kembalikan recovery codes polos. */
function fase6cEnableTwoFactor(User $user): array
{
    $service = app(TwoFactorService::class);
    $secret = $service->beginSetup($user);

    return $service->confirmSetup($user, $service->codeForSecret($secret));
}

test('vektor TOTP RFC 6238 dan toleransi satu langkah', function () {
    $service = app(TwoFactorService::class);

    // Vektor RFC 6238 (SHA1): kunci ASCII ini pada T=59 -> 94287082
    // (8 digit), jadi 6 digitnya 287082.
    expect($service->totp('12345678901234567890', 59))->toBe('287082');

    $secret = $service->base32Encode('12345678901234567890');
    expect($service->base32Decode($secret))->toBe('12345678901234567890')
        ->and($service->codeForSecret($secret, 59))->toBe('287082')
        // Langkah berikutnya masih diterima (toleransi ±1)...
        ->and($service->verify($secret, '287082', 89))->toBeTrue()
        // ...tetapi dua langkah sesudahnya tidak.
        ->and($service->verify($secret, '287082', 119))->toBeFalse()
        ->and($service->verify($secret, '000000', 59))->toBeFalse()
        ->and($service->verify($secret, 'bukan-angka', 59))->toBeFalse();

    [$user] = fase6cUser();
    expect($service->otpauthUrl($user, $secret))
        ->toStartWith('otpauth://totp/')
        ->toContain('secret='.$secret)
        ->toContain('digits=6');
});

test('aktivasi 2FA lalu login melewati tantangan kode', function () {
    [$user] = fase6cUser();
    $service = app(TwoFactorService::class);

    $this->actingAs($user)->post(route('security.two-factor.start'))
        ->assertRedirect(route('security.index'));

    $user->refresh();
    $secret = $user->two_factor_secret;
    expect($secret)->not->toBeNull()
        ->and($user->hasTwoFactorEnabled())->toBeFalse()
        // Secret tersimpan terenkripsi, bukan teks polos.
        ->and(DB::table('users')->where('id', $user->id)->value('two_factor_secret'))
        ->not->toContain($secret);

    $this->actingAs($user)->get(route('security.index'))
        ->assertOk()
        ->assertSee('Menunggu konfirmasi')
        ->assertSee('otpauth://totp/', false);

    // Password salah: aktivasi ditolak.
    $this->actingAs($user)->post(route('security.two-factor.confirm'), [
        'code' => $service->codeForSecret($secret),
        'password' => 'salah-password',
    ])->assertSessionHasErrors('password');
    expect($user->refresh()->hasTwoFactorEnabled())->toBeFalse();

    $response = $this->actingAs($user)->post(route('security.two-factor.confirm'), [
        'code' => $service->codeForSecret($secret),
        'password' => 'password',
    ]);
    $response->assertRedirect(route('security.index'))
        ->assertSessionHas('recovery_codes');
    expect(session('recovery_codes'))->toHaveCount(8)
        ->and($user->refresh()->hasTwoFactorEnabled())->toBeTrue()
        ->and($user->two_factor_recovery_codes)->toHaveCount(8);

    // Login berikutnya: password benar saja belum cukup.
    $this->post(route('logout'));
    $this->assertGuest();

    $this->post(route('login'), [
        'email' => $user->email,
        'password' => 'password',
    ])->assertRedirect(route('two-factor-challenge.create'));
    $this->assertGuest();

    $this->get(route('two-factor-challenge.create'))->assertOk();

    $this->post(route('two-factor-challenge.store'), ['code' => '000000'])
        ->assertSessionHasErrors('code');
    $this->assertGuest();
    expect(LoginHistory::where('user_id', $user->id)
        ->where('status', 'failed')->where('two_factor', true)->exists())->toBeTrue();

    $this->post(route('two-factor-challenge.store'), [
        'code' => $service->codeForSecret($user->refresh()->two_factor_secret),
    ])->assertRedirect(route('dashboard'));
    $this->assertAuthenticatedAs($user);
    expect(LoginHistory::where('user_id', $user->id)
        ->where('status', 'success')->where('two_factor', true)->exists())->toBeTrue();
});

test('recovery code hanya bisa dipakai sekali', function () {
    [$user] = fase6cUser();
    $codes = fase6cEnableTwoFactor($user);

    $loginToChallenge = function () use ($user) {
        $this->post(route('login'), [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirect(route('two-factor-challenge.create'));
        $this->assertGuest();
    };

    $loginToChallenge();
    $this->post(route('two-factor-challenge.store'), [
        'recovery_code' => $codes[0],
    ])->assertRedirect(route('dashboard'));
    $this->assertAuthenticatedAs($user);
    expect($user->refresh()->two_factor_recovery_codes)->toHaveCount(7);

    $this->post(route('logout'));
    $loginToChallenge();

    // Kode yang sama ditolak pada pemakaian kedua.
    $this->post(route('two-factor-challenge.store'), [
        'recovery_code' => $codes[0],
    ])->assertSessionHasErrors('code');
    $this->assertGuest();

    // Kode lain yang belum dipakai tetap bisa.
    $this->post(route('two-factor-challenge.store'), [
        'recovery_code' => $codes[1],
    ])->assertRedirect(route('dashboard'));
    $this->assertAuthenticatedAs($user);
});

test('regenerasi recovery codes dan nonaktifkan 2FA dengan password', function () {
    [$user] = fase6cUser();
    $oldCodes = fase6cEnableTwoFactor($user);
    $service = app(TwoFactorService::class);

    $this->actingAs($user)
        ->post(route('security.two-factor.recovery-codes'), ['password' => 'password'])
        ->assertRedirect(route('security.index'))
        ->assertSessionHas('recovery_codes');
    expect(session('recovery_codes'))->toHaveCount(8)
        ->and($service->consumeRecoveryCode($user->refresh(), $oldCodes[0]))->toBeFalse();

    $this->actingAs($user)
        ->delete(route('security.two-factor.destroy'), ['password' => 'salah-password'])
        ->assertSessionHasErrors('password');
    expect($user->refresh()->hasTwoFactorEnabled())->toBeTrue();

    $this->actingAs($user)
        ->delete(route('security.two-factor.destroy'), ['password' => 'password'])
        ->assertRedirect(route('security.index'));
    $user->refresh();
    expect($user->hasTwoFactorEnabled())->toBeFalse()
        ->and($user->two_factor_secret)->toBeNull()
        ->and($user->two_factor_recovery_codes)->toBeNull();
});

test('HR mereset 2FA karyawan dan tercatat di audit', function () {
    [$hr] = fase6cUser('HR');
    [$developer] = fase6cUser('Developer');
    [$target, $targetEmployee] = fase6cUser('Developer');
    fase6cEnableTwoFactor($target);

    // Non-HR tidak boleh mereset.
    $this->actingAs($developer)
        ->post(route('employees.reset-two-factor', $targetEmployee))
        ->assertForbidden();
    expect($target->refresh()->hasTwoFactorEnabled())->toBeTrue();

    $this->actingAs($hr)
        ->post(route('employees.reset-two-factor', $targetEmployee))
        ->assertRedirect();
    $target->refresh();
    expect($target->hasTwoFactorEnabled())->toBeFalse()
        ->and($target->two_factor_secret)->toBeNull()
        ->and(AuditLog::where('action', 'two_factor_reset')
            ->where('auditable_id', $target->id)->exists())->toBeTrue();
});

test('akun nonaktif dengan 2FA tetap ditolak sebelum tantangan', function () {
    [$user] = fase6cUser();
    fase6cEnableTwoFactor($user);
    $user->forceFill(['is_active' => false])->save();

    $this->post(route('login'), [
        'email' => $user->email,
        'password' => 'password',
    ])->assertSessionHasErrors('email');
    $this->assertGuest();
    expect(session('two_factor_pending_user_id'))->toBeNull()
        ->and(LoginHistory::where('user_id', $user->id)
            ->where('status', 'failed')->exists())->toBeTrue();
});

test('riwayat login sukses gagal logout dan banner peringatan', function () {
    [$user] = fase6cUser();

    // Password lama yang lemah ('password' dari factory) tetap bisa login.
    $this->post(route('login'), [
        'email' => $user->email,
        'password' => 'salah-password',
    ])->assertSessionHasErrors('email');
    $this->post(route('login'), [
        'email' => 'tidak-ada@example.test',
        'password' => 'apa-saja-123',
    ])->assertSessionHasErrors('email');
    $this->post(route('login'), [
        'email' => $user->email,
        'password' => 'password',
    ])->assertRedirect(route('dashboard'));
    $this->post(route('logout'))->assertRedirect('/');

    expect(LoginHistory::where('user_id', $user->id)
        ->where('status', 'failed')->count())->toBe(1)
        ->and(LoginHistory::where('email', 'tidak-ada@example.test')
            ->whereNull('user_id')->where('status', 'failed')->exists())->toBeTrue()
        ->and(LoginHistory::where('user_id', $user->id)
            ->where('status', 'success')->exists())->toBeTrue()
        ->and(LoginHistory::where('user_id', $user->id)
            ->where('status', 'logout')->exists())->toBeTrue()
        ->and(LoginHistory::where('user_id', $user->id)
            ->whereNotNull('ip_address')->exists())->toBeTrue();

    $this->actingAs($user)->get(route('security.index'))
        ->assertOk()->assertSee('Riwayat Login Saya');

    // Lima kegagalan dalam sejam memunculkan banner peringatan.
    for ($i = 0; $i < 5; $i++) {
        LoginHistory::create([
            'user_id' => $user->id,
            'email' => $user->email,
            'status' => 'failed',
        ]);
    }
    $this->actingAs($user)->get(route('dashboard'))
        ->assertOk()->assertSee('Peringatan keamanan');
    $this->actingAs($user)->get(route('security.index'))
        ->assertOk()->assertSee('percobaan');

    // HR melihat riwayat semua pengguna; non-HR tidak.
    [$hr] = fase6cUser('HR');
    $this->actingAs($hr)->get(route('login-histories.index'))
        ->assertOk()->assertSee($user->email);
    $this->actingAs($user)->get(route('login-histories.index'))->assertForbidden();
});

test('password baru yang lemah ditolak dan ganti password memutus sesi lain', function () {
    foreach (['abcdefghij', '1234567890', 'Pass123'] as $weak) {
        $this->post(route('register'), [
            'name' => 'Pengguna Lemah',
            'email' => 'lemah-'.$weak.'@example.test',
            'password' => $weak,
            'password_confirmation' => $weak,
        ])->assertSessionHasErrors('password');
        $this->assertGuest();
    }

    [$user] = fase6cUser();
    $this->actingAs($user)->from('/profile')->put('/password', [
        'current_password' => 'password',
        'password' => 'abcdefghij',
        'password_confirmation' => 'abcdefghij',
    ])->assertSessionHasErrorsIn('updatePassword', 'password');

    // Sesi perangkat lain di tabel sessions harus terputus.
    DB::table('sessions')->insert([
        'id' => 'sesi-perangkat-lain',
        'user_id' => $user->id,
        'ip_address' => '127.0.0.1',
        'user_agent' => 'Perangkat lain',
        'payload' => '',
        'last_activity' => now()->timestamp,
    ]);

    $this->actingAs($user)->from('/profile')->put('/password', [
        'current_password' => 'password',
        'password' => 'PasswordBaru123',
        'password_confirmation' => 'PasswordBaru123',
    ])->assertSessionHasNoErrors();

    expect(Hash::check('PasswordBaru123', $user->refresh()->password))->toBeTrue()
        ->and(DB::table('sessions')->where('id', 'sesi-perangkat-lain')->exists())->toBeFalse();
    $this->assertAuthenticatedAs($user);
});

test('backup SQLite sementara dan rotasi retensi', function () {
    $directory = sys_get_temp_dir().'/fase6c-backup-'.uniqid();
    mkdir($directory, 0755, true);
    $sqliteFile = $directory.'/sumber.sqlite';

    try {
        $pdo = new PDO('sqlite:'.$sqliteFile);
        $pdo->exec('CREATE TABLE contoh (id INTEGER PRIMARY KEY, nama TEXT)');
        $pdo->exec("INSERT INTO contoh (nama) VALUES ('data-backup')");
        $pdo = null;

        config([
            'backup.directory' => $directory.'/backups',
            'backup.retention' => 2,
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => $sqliteFile,
        ]);
        mkdir($directory.'/backups', 0755, true);

        // Dua backup lama; yang tertua harus terotasi keluar.
        foreach (['backup-20260101-000000-aaaaaa.sqlite.gz',
            'backup-20260102-000000-bbbbbb.sqlite.gz'] as $index => $old) {
            file_put_contents($directory.'/backups/'.$old, gzencode('lama'));
            touch($directory.'/backups/'.$old, now()->subDays(2 - $index)->timestamp);
        }

        expect(Artisan::call('backup:database'))->toBe(0);

        $files = glob($directory.'/backups/backup-*.gz');
        expect($files)->toHaveCount(2)
            ->and(file_exists($directory.'/backups/backup-20260101-000000-aaaaaa.sqlite.gz'))
            ->toBeFalse();

        $newest = collect($files)
            ->reject(fn ($file) => str_contains($file, 'bbbbbb'))->first();
        expect(file_get_contents('compress.zlib://'.$newest))
            ->toBe(file_get_contents($sqliteFile));
    } finally {
        foreach (glob($directory.'/backups/*') ?: [] as $file) {
            unlink($file);
        }
        @rmdir($directory.'/backups');
        @unlink($sqliteFile);
        @rmdir($directory);
    }
});

test('halaman backup HR: buat unduh hapus tercatat audit', function () {
    $directory = sys_get_temp_dir().'/fase6c-backup-hr-'.uniqid();
    mkdir($directory, 0755, true);
    $sqliteFile = $directory.'/sumber.sqlite';
    file_put_contents($sqliteFile, 'isi-database-sqlite');

    try {
        config([
            'backup.directory' => $directory.'/backups',
            'backup.retention' => 7,
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => $sqliteFile,
        ]);

        [$hr] = fase6cUser('HR');
        [$developer] = fase6cUser('Developer');

        $this->actingAs($developer)->get(route('backups.index'))->assertForbidden();

        $this->actingAs($hr)->post(route('backups.store'))
            ->assertRedirect(route('backups.index'));
        expect(AuditLog::where('action', 'backup_created')->exists())->toBeTrue();

        $filename = basename(glob($directory.'/backups/backup-*.gz')[0]);
        $this->actingAs($hr)->get(route('backups.index'))
            ->assertOk()->assertSee($filename);

        $this->actingAs($hr)->get(route('backups.download', $filename))->assertOk();
        expect(AuditLog::where('action', 'downloaded')
            ->where('description', 'like', "%{$filename}%")->exists())->toBeTrue();

        // Nama berkas di luar pola tidak bisa diunduh (anti path traversal).
        $this->actingAs($hr)->get(route('backups.download', '..%2F.env'))->assertNotFound();

        $this->actingAs($hr)->delete(route('backups.destroy', $filename))
            ->assertRedirect(route('backups.index'));
        expect(file_exists($directory.'/backups/'.$filename))->toBeFalse()
            ->and(AuditLog::where('action', 'backup_deleted')->exists())->toBeTrue();
    } finally {
        foreach (glob($directory.'/backups/*') ?: [] as $file) {
            unlink($file);
        }
        @rmdir($directory.'/backups');
        @unlink($sqliteFile);
        @rmdir($directory);
    }
});

test('header keamanan pada respons web', function () {
    $this->get(route('login'))
        ->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
        ->assertHeader('Referrer-Policy', 'same-origin')
        ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
});

test('wajib 2FA HR mengarahkan ke halaman keamanan', function () {
    CompanySetting::current()->update(['require_two_factor_for_hr' => true]);

    [$hr] = fase6cUser('HR');
    [$developer] = fase6cUser('Developer');

    // HR tanpa 2FA diarahkan aktivasi, halaman Keamanan tetap bisa.
    $this->actingAs($hr)->get(route('dashboard'))
        ->assertRedirect(route('security.index'));
    $this->actingAs($hr)->get(route('security.index'))
        ->assertOk()->assertSee('Aktifkan 2FA');
    // Logout tetap bisa.
    $this->actingAs($hr)->post(route('logout'))->assertRedirect('/');
    $this->assertGuest();

    // Non-HR tidak terpengaruh.
    $this->actingAs($developer)->get(route('dashboard'))->assertOk();

    // HR yang sudah mengaktifkan 2FA bebas masuk.
    fase6cEnableTwoFactor($hr);
    $this->actingAs($hr)->get(route('dashboard'))->assertOk();
});
