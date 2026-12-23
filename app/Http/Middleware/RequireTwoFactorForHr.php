<?php

namespace App\Http\Middleware;

use App\Models\CompanySetting;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Bila company_settings.require_two_factor_for_hr aktif, HR yang belum
 * mengaktifkan 2FA diarahkan ke halaman Keamanan untuk aktivasi.
 * Halaman Keamanan dan logout tetap bisa diakses agar tidak terkunci.
 */
class RequireTwoFactorForHr
{
    /** Route yang tetap boleh diakses sebelum 2FA aktif. */
    private const ALLOWED_ROUTES = [
        'security.index',
        'security.two-factor.start',
        'security.two-factor.confirm',
        'security.two-factor.destroy',
        'security.two-factor.recovery-codes',
        'security.login-history',
        'logout',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null
            && ! $user->hasTwoFactorEnabled()
            && $user->isHr()
            && (bool) CompanySetting::query()->value('require_two_factor_for_hr')
            && ! in_array($request->route()?->getName(), self::ALLOWED_ROUTES, true)) {
            return redirect()->route('security.index')
                ->with('warning', 'Perusahaan mewajibkan 2FA untuk HR. '
                    .'Aktifkan autentikasi dua faktor untuk melanjutkan.');
        }

        return $next($request);
    }
}
