<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * Pemeriksaan kesehatan publik untuk load balancer/monitoring
 * (Fase 6D). Sengaja hanya melaporkan status aplikasi dan koneksi
 * database — tanpa versi, path, host, atau data sensitif lain.
 * Detail operasional ada di halaman Status Sistem (HR saja).
 */
class HealthController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $databaseOk = $this->databaseIsReachable();

        return response()->json([
            'status' => $databaseOk ? 'ok' : 'error',
            'database' => $databaseOk ? 'ok' : 'error',
        ], $databaseOk ? 200 : 503);
    }

    private function databaseIsReachable(): bool
    {
        try {
            DB::connection()->getPdo();
            DB::select('select 1');

            return true;
        } catch (\Throwable) {
            return false;
        }
    }
}
