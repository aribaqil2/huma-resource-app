<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\LoginHistory;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\TwoFactorService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Halaman Keamanan milik sendiri: aktivasi/penonaktifan 2FA TOTP,
 * recovery codes, dan riwayat login. HR juga bisa melihat riwayat
 * semua pengguna dan mereset 2FA karyawan yang terkunci.
 */
class SecurityController extends Controller
{
    public function __construct(
        private TwoFactorService $twoFactor,
        private AuditLogger $audit,
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $pendingSecret = ! $user->hasTwoFactorEnabled()
            ? $user->two_factor_secret
            : null;

        return view('security.index', [
            'user' => $user,
            'pendingSecret' => $pendingSecret,
            'otpauthUrl' => $pendingSecret
                ? $this->twoFactor->otpauthUrl($user, $pendingSecret)
                : null,
            'histories' => LoginHistory::query()
                ->where('user_id', $user->id)
                ->latest('created_at')->latest('id')
                ->limit(20)->get(),
            'recentFailed' => LoginHistory::recentFailedCount($user->email),
        ]);
    }

    /** Mulai aktivasi: buat secret pending untuk dimasukkan ke authenticator. */
    public function startTwoFactor(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user->hasTwoFactorEnabled()) {
            return back()->with('warning', '2FA sudah aktif untuk akun Anda.');
        }

        $this->twoFactor->beginSetup($user);

        return redirect()->route('security.index')
            ->with('success', 'Masukkan secret ke aplikasi authenticator, '
                .'lalu konfirmasi dengan kode 6 digit dan password Anda.');
    }

    /** Konfirmasi aktivasi dengan kode TOTP + password. */
    public function confirmTwoFactor(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string'],
            'password' => ['required', 'current_password'],
        ]);

        $user = $request->user();
        $recoveryCodes = $this->twoFactor->confirmSetup($user, $validated['code']);

        if ($recoveryCodes === null) {
            throw ValidationException::withMessages([
                'code' => 'Kode 2FA tidak valid. Periksa jam perangkat dan coba lagi.',
            ]);
        }

        $this->audit->log('two_factor_enabled', $user,
            "2FA diaktifkan untuk {$user->email}",
            null, null, $user->employee, $user);

        // Recovery codes polos hanya ditampilkan sekali lewat flash ini.
        return redirect()->route('security.index')
            ->with('success', '2FA berhasil diaktifkan. Simpan recovery codes '
                .'berikut di tempat aman; kode ini hanya ditampilkan sekali.')
            ->with('recovery_codes', $recoveryCodes);
    }

    /** Nonaktifkan 2FA sendiri dengan password. */
    public function destroyTwoFactor(Request $request): RedirectResponse
    {
        $request->validate([
            'password' => ['required', 'current_password'],
        ]);

        $user = $request->user();
        $this->twoFactor->disable($user);

        $this->audit->log('two_factor_disabled', $user,
            "2FA dinonaktifkan untuk {$user->email}",
            null, null, $user->employee, $user);

        return redirect()->route('security.index')
            ->with('success', '2FA telah dinonaktifkan.');
    }

    /** Regenerasi recovery codes (yang lama langsung tidak berlaku). */
    public function regenerateRecoveryCodes(Request $request): RedirectResponse
    {
        $request->validate([
            'password' => ['required', 'current_password'],
        ]);

        $user = $request->user();
        abort_unless($user->hasTwoFactorEnabled(), 403);

        $recoveryCodes = $this->twoFactor->regenerateRecoveryCodes($user);

        $this->audit->log('two_factor_recovery_regenerated', $user,
            "Recovery codes 2FA dibuat ulang untuk {$user->email}",
            null, null, $user->employee, $user);

        return redirect()->route('security.index')
            ->with('success', 'Recovery codes baru dibuat; kode lama tidak berlaku lagi. '
                .'Simpan kode berikut, hanya ditampilkan sekali.')
            ->with('recovery_codes', $recoveryCodes);
    }

    /** Riwayat login semua pengguna (HR). */
    public function loginHistories(Request $request): View
    {
        $filters = $request->validate([
            'email' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', 'in:success,failed,logout'],
        ]);

        $histories = LoginHistory::query()
            ->with('user')
            ->when($filters['email'] ?? null,
                fn ($query, $email) => $query->where('email', 'like', "%{$email}%"))
            ->when($filters['status'] ?? null,
                fn ($query, $status) => $query->where('status', $status))
            ->latest('created_at')->latest('id')
            ->paginate(50)->withQueryString();

        return view('security.login-histories', compact('histories', 'filters'));
    }

    /** HR mereset 2FA karyawan yang kehilangan authenticator. */
    public function resetEmployeeTwoFactor(Request $request, Employee $employee): RedirectResponse
    {
        $target = User::query()->where('employee_id', $employee->id)->first();

        if ($target === null) {
            return back()->with('warning',
                'Karyawan ini belum memiliki akun pengguna.');
        }

        $this->twoFactor->disable($target);

        $actor = $request->user();
        $this->audit->log('two_factor_reset', $target,
            "2FA {$target->email} direset oleh HR {$actor->email}",
            null, null, $actor->employee, $actor);

        return back()->with('success',
            "2FA {$employee->fullname} telah direset; karyawan dapat "
            .'mengaktifkannya kembali dari halaman Keamanan.');
    }
}
