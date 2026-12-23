<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\LoginHistory;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\LoginHistoryRecorder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AuthenticatedSessionController extends Controller
{
    public function __construct(
        private AuditLogger $audit,
        private LoginHistoryRecorder $histories,
    ) {}

    /**
     * Display the login view.
     */
    public function create(): View
    {
        return view('auth.login');
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        try {
            $request->authenticate();
        } catch (ValidationException $e) {
            // Catat login gagal (termasuk email tak dikenal) untuk
            // riwayat & peringatan percobaan berulang.
            $email = (string) $request->input('email');
            $this->histories->record($request, $email,
                LoginHistory::STATUS_FAILED,
                User::query()->where('email', $email)->first());

            throw $e;
        }

        $user = Auth::user();

        // Fase 6B: akun karyawan resign/terminated dinonaktifkan saat
        // offboarding; login ditolak sebelum sesi dianggap sukses dan
        // sebelum tantangan 2FA diterbitkan.
        if (! $user->is_active) {
            $this->histories->record($request, $user->email,
                LoginHistory::STATUS_FAILED, $user);

            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            throw ValidationException::withMessages([
                'email' => 'Akun Anda telah dinonaktifkan. Hubungi HR untuk informasi lebih lanjut.',
            ]);
        }

        // Fase 6C: password benar belum cukup bila 2FA aktif. Pengguna
        // dikeluarkan lagi dan id-nya disimpan sementara di sesi untuk
        // tantangan kode TOTP/recovery code.
        if ($user->hasTwoFactorEnabled()) {
            $remember = $request->boolean('remember');
            $intended = $request->session()->get('url.intended');

            Auth::guard('web')->logout();
            $request->session()->regenerate();
            if ($intended) {
                $request->session()->put('url.intended', $intended);
            }
            $request->session()->put(
                TwoFactorChallengeController::SESSION_USER_ID, $user->id);
            $request->session()->put(
                TwoFactorChallengeController::SESSION_REMEMBER, $remember);
            $request->session()->put(
                TwoFactorChallengeController::SESSION_EXPIRES_AT,
                now()->addMinutes(10)->timestamp);

            return redirect()->route('two-factor-challenge.create');
        }

        $request->session()->regenerate();
        $request->session()->put('two_factor_verified', false);

        $this->histories->record($request, $user->email,
            LoginHistory::STATUS_SUCCESS, $user);
        $this->audit->log('login', $user,
            "Pengguna {$user->email} login",
            null, null, $user->employee, $user);

        return redirect()->intended(route('dashboard', absolute: false));
    }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $user = Auth::user();
        if ($user !== null) {
            $this->histories->record($request, $user->email,
                LoginHistory::STATUS_LOGOUT, $user,
                twoFactor: (bool) $request->session()->get('two_factor_verified', false));
            $this->audit->log('logout', $user,
                "Pengguna {$user->email} logout",
                null, null, $user->employee, $user);
        }

        Auth::guard('web')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        return redirect('/');
    }
}
