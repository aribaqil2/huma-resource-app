<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Backup database terkompresi gzip ke direktori private.
 *
 * - SQLite: berkas database disalin lalu digzip (streaming, hemat memori).
 * - MySQL/MariaDB: mysqldump bila binernya ada; password diteruskan lewat
 *   variabel lingkungan MYSQL_PWD, tidak pernah sebagai argumen CLI
 *   (yang terlihat di daftar proses).
 *
 * Setelah backup baru dibuat, rotasi membuang berkas terlama hingga
 * tersisa config('backup.retention') berkas.
 */
class DatabaseBackupService
{
    public function directory(): string
    {
        return (string) config('backup.directory', storage_path('app/private/backups'));
    }

    /**
     * Buat satu backup baru lalu rotasi. Mengembalikan path berkasnya.
     *
     * @throws RuntimeException bila driver tidak didukung / dump gagal
     */
    public function create(): string
    {
        $connection = (string) config('database.default');
        $config = (array) config("database.connections.{$connection}", []);
        $driver = (string) ($config['driver'] ?? $connection);

        $directory = $this->directory();
        if (! is_dir($directory) && ! mkdir($directory, 0755, true) && ! is_dir($directory)) {
            throw new RuntimeException("Direktori backup tidak bisa dibuat: {$directory}");
        }

        $extension = $driver === 'sqlite' ? 'sqlite.gz' : 'sql.gz';
        $filename = 'backup-'.now()->format('Ymd-His').'-'.Str::lower(Str::random(6)).'.'.$extension;
        $path = $directory.DIRECTORY_SEPARATOR.$filename;

        try {
            match ($driver) {
                'sqlite' => $this->backupSqlite($config, $path),
                'mysql', 'mariadb' => $this->backupMysql($config, $path),
                default => throw new RuntimeException(
                    "Backup otomatis belum mendukung driver database '{$driver}'."
                ),
            };
        } catch (\Throwable $e) {
            // Jangan tinggalkan berkas setengah jadi yang tampak valid.
            if (is_file($path)) {
                unlink($path);
            }

            throw $e;
        }

        $this->prune();

        return $path;
    }

    /**
     * Daftar backup, terbaru dulu.
     *
     * @return list<array{name: string, size: int, modified_at: Carbon}>
     */
    public function list(): array
    {
        $directory = $this->directory();
        if (! is_dir($directory)) {
            return [];
        }

        $files = [];
        foreach (glob($directory.DIRECTORY_SEPARATOR.'backup-*.gz') ?: [] as $path) {
            if (! is_file($path)) {
                continue;
            }
            $files[] = [
                'name' => basename($path),
                'size' => (int) filesize($path),
                'modified_at' => Carbon::createFromTimestamp((int) filemtime($path)),
            ];
        }

        usort($files, fn (array $a, array $b) => [$b['modified_at']->timestamp, $b['name']]
            <=> [$a['modified_at']->timestamp, $a['name']]);

        return $files;
    }

    /** Path aman untuk nama berkas backup, atau null bila tidak valid/ada. */
    public function pathFor(string $filename): ?string
    {
        if (! preg_match('/^backup-[A-Za-z0-9._-]+\.gz$/', $filename)
            || str_contains($filename, '..')) {
            return null;
        }

        $path = $this->directory().DIRECTORY_SEPARATOR.$filename;

        return is_file($path) ? $path : null;
    }

    public function delete(string $filename): bool
    {
        $path = $this->pathFor($filename);

        return $path !== null && unlink($path);
    }

    /** Buang backup terlama hingga tersisa sebanyak retensi. */
    public function prune(): void
    {
        $retention = max(1, (int) config('backup.retention', 7));

        foreach (array_slice($this->list(), $retention) as $old) {
            $this->delete($old['name']);
        }
    }

    /** @param array<string, mixed> $config */
    private function backupSqlite(array $config, string $destination): void
    {
        $database = (string) ($config['database'] ?? '');

        if ($database === '' || $database === ':memory:' || ! is_file($database)) {
            throw new RuntimeException('Berkas database SQLite tidak ditemukan untuk dibackup.');
        }

        $source = fopen($database, 'rb');
        $target = gzopen($destination, 'wb9');
        if ($source === false || $target === false) {
            throw new RuntimeException('Backup SQLite gagal dibuka untuk ditulis.');
        }

        try {
            while (! feof($source)) {
                $chunk = fread($source, 8192);
                if ($chunk === false || $chunk === '') {
                    break;
                }
                gzwrite($target, $chunk);
            }
        } finally {
            fclose($source);
            gzclose($target);
        }
    }

    /** @param array<string, mixed> $config */
    private function backupMysql(array $config, string $destination): void
    {
        $binary = $this->findExecutable((string) config('backup.mysqldump_binary', 'mysqldump'));
        if ($binary === null) {
            throw new RuntimeException(
                'mysqldump tidak ditemukan di server; pasang mysql-client/mariadb-client '
                .'atau atur BACKUP_MYSQLDUMP_BINARY.'
            );
        }

        $command = [
            $binary,
            '--host='.(string) ($config['host'] ?? '127.0.0.1'),
            '--port='.(string) ($config['port'] ?? '3306'),
            '--user='.(string) ($config['username'] ?? 'root'),
            '--single-transaction',
            '--quick',
            '--routines',
            (string) ($config['database'] ?? ''),
        ];

        // Password hanya lewat MYSQL_PWD, bukan argumen.
        $process = new Process($command, null, [
            'MYSQL_PWD' => (string) ($config['password'] ?? ''),
        ]);
        $process->setTimeout(3600);

        $target = gzopen($destination, 'wb9');
        if ($target === false) {
            throw new RuntimeException('Berkas backup tidak bisa ditulis.');
        }

        try {
            $process->run(function (string $type, string $buffer) use ($target) {
                if ($type === Process::OUT) {
                    gzwrite($target, $buffer);
                }
            });
        } finally {
            gzclose($target);
        }

        if (! $process->isSuccessful()) {
            throw new RuntimeException(
                'mysqldump gagal: '.trim($process->getErrorOutput() ?: 'kode keluar '.$process->getExitCode())
            );
        }
    }

    private function findExecutable(string $binary): ?string
    {
        if (str_contains($binary, '/')) {
            return is_executable($binary) ? $binary : null;
        }

        foreach (explode(PATH_SEPARATOR, (string) getenv('PATH')) as $dir) {
            $candidate = $dir.DIRECTORY_SEPARATOR.$binary;
            if ($dir !== '' && is_executable($candidate)) {
                return $candidate;
            }
        }

        return null;
    }
}
