<?php

namespace App\Services;

use App\Models\LoginHistory;
use App\Models\User;
use Illuminate\Http\Request;

/** Pencatat riwayat login (sukses/gagal/logout) dari satu pintu. */
class LoginHistoryRecorder
{
    public function record(
        Request $request,
        string $email,
        string $status,
        ?User $user = null,
        bool $twoFactor = false,
    ): LoginHistory {
        return LoginHistory::create([
            'user_id' => $user?->id,
            'email' => $email,
            'status' => $status,
            'two_factor' => $twoFactor,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);
    }
}
