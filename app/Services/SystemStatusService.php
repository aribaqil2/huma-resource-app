<?php

namespace App\Services;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Ringkasan status operasional untuk halaman Status Sistem HR
 * (Fase 6D): versi runtime, koneksi database, antrean, ruang disk
 * storage, backup terakhir, dan jadwal terjadwal berikutnya.
 *
 * Waktu jalan terakhir scheduler tidak dicatat aplikasi, jadi yang
 * ditampilkan adalah ekspresi cron dan waktu jalan berikutnya.
 */
class SystemStatusService
{
    public function __construct(private DatabaseBackupService $backups) {}

    /** @return array<string, mixed> */
    public function summary(): array
    {
        return [
            'php_version' => PHP_VERSION,
            'laravel_version' => app()->version(),
            'environment' => app()->environment(),
            'debug' => (bool) config('app.debug'),
            'database' => $this->databaseStatus(),
            'queue' => [
                'connection' => (string) config('queue.default'),
                'pending_jobs' => $this->tableCount('jobs'),
                'failed_jobs' => $this->tableCount('failed_jobs'),
            ],
            'cache_store' => (string) config('cache.default'),
            'session_driver' => (string) config('session.driver'),
            'disk' => $this->diskStatus(),
            'latest_backup' => $this->backups->list()[0] ?? null,
            'scheduled_tasks' => $this->scheduledTasks(),
        ];
    }

    /** @return array{connection: string, driver: string, ok: bool} */
    private function databaseStatus(): array
    {
        $connection = (string) config('database.default');
        $driver = (string) config("database.connections.{$connection}.driver", $connection);

        try {
            DB::connection()->getPdo();
            DB::select('select 1');
            $ok = true;
        } catch (\Throwable) {
            $ok = false;
        }

        return ['connection' => $connection, 'driver' => $driver, 'ok' => $ok];
    }

    /** Jumlah baris tabel antrean; null bila tabelnya belum ada. */
    private function tableCount(string $table): ?int
    {
        try {
            return Schema::hasTable($table) ? DB::table($table)->count() : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Ruang disk partisi yang menampung storage aplikasi.
     *
     * @return array{path: string, total: int|null, free: int|null, used_percent: float|null}
     */
    private function diskStatus(): array
    {
        $path = storage_path();
        $total = @disk_total_space($path);
        $free = @disk_free_space($path);

        return [
            'path' => $path,
            'total' => $total === false ? null : (int) $total,
            'free' => $free === false ? null : (int) $free,
            'used_percent' => ($total && $free !== false)
                ? round(($total - $free) / $total * 100, 1)
                : null,
        ];
    }

    /**
     * Daftar tugas terjadwal (routes/console.php) beserta waktu
     * jalan berikutnya menurut ekspresi cron-nya.
     *
     * @return list<array{command: string, expression: string, next_run: Carbon|null}>
     */
    private function scheduledTasks(): array
    {
        try {
            $events = app(Schedule::class)->events();
        } catch (\Throwable) {
            return [];
        }

        return collect($events)->map(fn ($event) => [
            'command' => $this->eventLabel($event),
            'expression' => (string) $event->expression,
            'next_run' => $this->nextRun($event),
        ])->values()->all();
    }

    private function eventLabel(object $event): string
    {
        $command = (string) ($event->command ?? '');

        // Perintah artisan tampil sebagai "'php' 'artisan' reminders:daily";
        // cukup tampilkan nama perintahnya.
        if (preg_match("/artisan'?\s+([a-z0-9:_-]+)/i", $command, $matches)) {
            return 'php artisan '.$matches[1];
        }

        return $command !== '' ? $command : (string) ($event->description ?? 'Tugas terjadwal');
    }

    private function nextRun(object $event): ?Carbon
    {
        try {
            return Carbon::instance($event->nextRunDate());
        } catch (\Throwable) {
            return null;
        }
    }
}
