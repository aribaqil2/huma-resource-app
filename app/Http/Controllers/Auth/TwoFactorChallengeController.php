<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\LoginHistory;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\LoginHistoryRecorder;
use App\Services\TwoFactorService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Tantangan 2FA setelah password benar. Pengguna belum login penuh:
 * id-nya hanya disimpan sementara di sesi (maks. 10 menit) sampai kode
 * TOTP atau satu recovery code terverifikasi.
 */
class TwoFactorChallengeController extends Controller
{
    public const SESSION_USER_ID = 'two_factor_pending_user_id';

    public const SESSION_REMEMBER = 'two_factor_pending_remember';

    public const SESSION_EXPIRES_AT = 'two_factor_pending_expires_at';

    public function __construct(
        private TwoFactorService $twoFactor,
        private LoginHistoryRecorder $histories,
        private AuditLogger $audit,
    ) {}

    public function create(Request $request): View|RedirectResponse
    {
        if ($this->pendingUser($request) === null) {
            return redirect()->route('login');
        }

        return view('auth.two-factor-challenge');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['nullable', 'string'],
            'recovery_code' => ['nullable', 'string'],
        ]);

        $user = $this->pendingUser($request);
        if ($user === null) {
            return redirect()->route('login')
                ->withErrors(['email' => 'Sesi verifikasi 2FA berakhir. Silakan login lagi.']);
        }

        $code = trim((string) ($validated['code'] ?? ''));
        $recoveryCode = trim((string) ($validated['recovery_code'] ?? ''));

        $verified = $code !== ''
            ? $this->twoFactor->verify((string) $user->two_factor_secret, $code)
            : ($recoveryCode !== ''
                && $this->twoFactor->consumeRecoveryCode($user, $recoveryCode));

        if (! $verified) {
            $this->histories->record($request, $user->email,
                LoginHistory::STATUS_FAILED, $user, twoFactor: true);

            throw ValidationException::withMessages([
                'code' => 'Kode verifikasi tidak valid atau sudah pernah dipakai.',
            ]);
        }

        $remember = (bool) $request->session()->get(self::SESSION_REMEMBER, false);
        $intended = $request->session()->get('url.intended');

        Auth::login($user, $remember);
        $request->session()->regenerate();
        if ($intended) {
            $request->session()->put('url.intended', $intended);
        }
        $request->session()->put('two_factor_verified', true);

        $this->histories->record($request, $user->email,
            LoginHistory::STATUS_SUCCESS, $user, twoFactor: true);
        $this->audit->log('login', $user,
            "Pengguna {$user->email} login dengan 2FA",
            null, null, $user->employee, $user);

        return redirect()->intended(route('dashboard', absolute: false));
    }

    /** Batalkan tantangan dan kembali ke login. */
    public function destroy(Request $request): RedirectResponse
    {
        $request->session()->forget([
            self::SESSION_USER_ID,
            self::SESSION_REMEMBER,
            self::SESSION_EXPIRES_AT,
        ]);

        return redirect()->route('login');
    }

    private function pendingUser(Request $request): ?User
    {
        $userId = $request->session()->get(self::SESSION_USER_ID);
        $expiresAt = (int) $request->session()->get(self::SESSION_EXPIRES_AT, 0);

        if (! $userId || $expiresAt < now()->timestamp) {
            return null;
        }

        $user = User::find($userId);

        // Akun yang dinonaktifkan di tengah tantangan tidak boleh lanjut.
        if ($user === null || ! $user->is_active || ! $user->hasTwoFactorEnabled()) {
            return null;
        }

        return $user;
    }
}
