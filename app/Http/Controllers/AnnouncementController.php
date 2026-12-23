<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\CurrentEmployee;
use App\Models\Announcement;
use App\Models\Department;
use App\Models\Employee;
use App\Services\AnnouncementService;
use App\Services\NotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * Pengumuman perusahaan (Fase 5). Karyawan melihat yang tayang dan
 * ditujukan kepadanya; pengelola (HR/announcements.manage) melihat
 * dan mengelola semuanya. Lampiran di disk privat.
 */
class AnnouncementController extends Controller
{
    use CurrentEmployee;

    private const DISK = 'private';

    public function __construct(
        private AnnouncementService $announcements,
        private NotificationService $notifications,
    ) {}

    public function index()
    {
        $employee = $this->currentEmployee();
        abort_unless($employee !== null && $this->canView(), 403);

        $canManage = $this->canManage();
        $announcements = $this->announcements
            ->visibleFor($employee, $canManage)
            ->with(['reads' => fn ($reads) => $reads
                ->where('employee_id', $employee->id)])
            ->withCount('reads')
            ->paginate(15);

        return view('announcements.index', [
            'announcements' => $announcements,
            'employee' => $employee,
            'canManage' => $canManage,
            'unreadCount' => $this->announcements->unreadCountFor($employee),
        ]);
    }

    public function create()
    {
        abort_unless($this->canManage(), 403);

        return view('announcements.create', [
            'categories' => Announcement::CATEGORIES,
            'departments' => Department::orderBy('name')->get(),
        ]);
    }

    public function store(Request $request)
    {
        abort_unless($this->canManage(), 403);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:10000'],
            'category' => ['required', Rule::in(array_keys(Announcement::CATEGORIES))],
            'department_id' => ['nullable', 'exists:departments,id'],
            'pinned' => ['nullable', 'boolean'],
            'publish_at' => ['nullable', 'date'],
            'expire_at' => ['nullable', 'date', 'after:publish_at'],
            'attachment' => ['nullable', 'file', 'max:5120',
                'mimes:pdf,jpg,jpeg,png,doc,docx,xls,xlsx'],
        ], [
            'expire_at.after' => 'Tanggal kedaluwarsa harus setelah tanggal terbit.',
            'attachment.max' => 'Lampiran maksimal 5 MB.',
            'attachment.mimes' => 'Lampiran harus berupa PDF, gambar, Word, atau Excel.',
        ]);

        $announcement = $this->announcements->create(
            $validated,
            $this->currentEmployee(),
            $request->file('attachment')
        );

        // Beri tahu karyawan yang menjadi target pengumuman tayang.
        if ($announcement->publish_at === null || $announcement->publish_at->lte(now())) {
            $targets = Employee::working()
                ->when($announcement->department_id,
                    fn ($q) => $q->where('department_id', $announcement->department_id))
                ->where('id', '!=', $this->employeeId())
                ->pluck('id');
            $this->notifications->notifyMany($targets, 'announcement',
                'Pengumuman baru: '.$announcement->title,
                'Ada pengumuman perusahaan baru untuk Anda.',
                '/announcements/'.$announcement->id);
        }

        return redirect()->route('announcements.show', $announcement)
            ->with('success', 'Pengumuman berhasil dibuat.');
    }

    public function show(Announcement $announcement)
    {
        $employee = $this->currentEmployee();
        abort_unless($employee !== null && $this->canView()
            && ($this->canManage() || $announcement->isVisibleTo($employee)), 403);

        $announcement->load(['department', 'creator'])->loadCount('reads');

        // Membuka pengumuman yang ditujukan kepada karyawan ini
        // sekaligus menandainya sudah dibaca.
        $isRead = $announcement->isReadBy($employee);
        if (! $isRead && $announcement->isVisibleTo($employee)) {
            $this->announcements->markRead($employee, $announcement);
            $isRead = true;
        }

        return view('announcements.show', [
            'announcement' => $announcement,
            'canManage' => $this->canManage(),
            'isRead' => $isRead,
        ]);
    }

    public function markRead(Announcement $announcement)
    {
        $employee = $this->currentEmployee();
        abort_unless($employee !== null && $this->canView(), 403);

        $this->announcements->markRead($employee, $announcement);

        return redirect()->route('announcements.index')
            ->with('success', 'Pengumuman ditandai sudah dibaca.');
    }

    public function attachment(Announcement $announcement)
    {
        $employee = $this->currentEmployee();
        abort_unless($employee !== null && $this->canView()
            && ($this->canManage() || $announcement->isVisibleTo($employee)), 403);
        abort_unless($announcement->hasAttachment()
            && Storage::disk(self::DISK)->exists($announcement->attachment_path), 404);

        return Storage::disk(self::DISK)->download(
            $announcement->attachment_path,
            $announcement->attachment_name ?: basename($announcement->attachment_path)
        );
    }

    public function destroy(Announcement $announcement)
    {
        abort_unless($this->canManage(), 403);

        $this->announcements->delete($announcement, $this->currentEmployee());

        return redirect()->route('announcements.index')
            ->with('success', 'Pengumuman berhasil dihapus.');
    }

    private function canView(): bool
    {
        $employee = $this->currentEmployee();

        return $employee !== null && (
            $employee->isHr()
            || $employee->hasPermission('announcements.view')
            || $employee->hasPermission('announcements.manage')
        );
    }

    private function canManage(): bool
    {
        $employee = $this->currentEmployee();

        return $employee !== null && (
            $employee->isHr() || $employee->hasPermission('announcements.manage')
        );
    }
}
