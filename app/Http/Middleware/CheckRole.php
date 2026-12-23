<?php

namespace App\Http\Middleware;

use App\Models\Employee;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckRole
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = auth()->user();
        $employee = $user?->employee_id
            ? Employee::with('role')->find($user->employee_id)
            : null;

        if (! $employee || ! $employee->role) {
            abort(403, 'Akun Anda belum terhubung ke data karyawan atau role. Hubungi HR untuk melengkapi data karyawan Anda.');
        }

        $request->session()->put('role', $employee->role->title);
        $request->session()->put('employee_id', $employee->id);

        if (! in_array($employee->role->title, $roles, true)) {
            abort(403, 'Unauthorized action.');
        }

        return $next($request);
    }
}
