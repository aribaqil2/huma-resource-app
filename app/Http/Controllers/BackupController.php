<?php

namespace App\Http\Controllers;

use App\Services\AuditLogger;
use App\Services\DatabaseBackupService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Halaman Backup database (HR): daftar, buat sekarang, unduh, hapus. */
class BackupController extends Controller
{
    public function __construct(
        private DatabaseBackupService $backups,
        private AuditLogger $audit,
    ) {}

    public function index(): View
    {
        return view('backups.index', [
            'backups' => $this->backups->list(),
            'retention' => max(1, (int) config('backup.retention', 7)),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        try {
            $path = $this->backups->create();
        } catch (\Throwable $e) {
            return back()->with('warning', 'Backup gagal: '.$e->getMessage());
        }

        $user = $request->user();
        $this->audit->log('backup_created', null,
            'Backup database dibuat: '.basename($path),
            null, null, $user->employee, $user);

        return redirect()->route('backups.index')
            ->with('success', 'Backup berhasil dibuat: '.basename($path));
    }

    public function download(Request $request, string $filename): BinaryFileResponse
    {
        $path = $this->backups->pathFor($filename);
        abort_if($path === null, 404);

        $user = $request->user();
        $this->audit->log('downloaded', null,
            "Backup database diunduh: {$filename}",
            null, null, $user->employee, $user);

        return response()->download($path, $filename);
    }

    public function destroy(Request $request, string $filename): RedirectResponse
    {
        abort_unless($this->backups->delete($filename), 404);

        $user = $request->user();
        $this->audit->log('backup_deleted', null,
            "Backup database dihapus: {$filename}",
            null, null, $user->employee, $user);

        return redirect()->route('backups.index')
            ->with('success', "Backup {$filename} dihapus.");
    }
}
