<?php

namespace App\Services;

use App\Models\Announcement;
use App\Models\AnnouncementRead;
use App\Models\Employee;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Pengumuman perusahaan (Fase 5): tayang terjadwal, sasaran semua
 * departemen atau satu departemen, lampiran di disk privat, dan
 * tanda sudah dibaca per karyawan.
 */
class AnnouncementService
{
    private const DISK = 'private';

    public function __construct(private AuditLogger $audit) {}

    /**
     * Query pengumuman untuk karyawan ini. Pengelola (HR/pemilik izin
     * announcements.manage) melihat semua termasuk yang terjadwal,
     * kedaluwarsa, dan sasaran departemen lain agar dapat dikelola.
     */
    public function visibleFor(Employee $employee, bool $forManager = false): Builder
    {
        $query = Announcement::query()->with(['department', 'creator']);

        if ($forManager) {
            return $query->orderByDesc('pinned')->orderByDesc('publish_at');
        }

        return $query->visibleFor($employee);
    }

    /** Query pengumuman tayang untuk karyawan ini yang belum dibaca. */
    public function unreadFor(Employee $employee): Builder
    {
        return Announcement::query()
            ->visibleFor($employee)
            ->whereDoesntHave('reads', fn (Builder $reads) => $reads
                ->where('employee_id', $employee->id));
    }

    public function unreadCountFor(Employee $employee): int
    {
        return $this->unreadFor($employee)->count();
    }

    /**
     * Tandai sudah dibaca (idempoten). Hanya pengumuman yang memang
     * ditujukan dan sedang tayang untuk karyawan ini yang dapat
     * ditandai, agar hitungan pembaca tidak tercemar pengelola.
     *
     * @throws AuthorizationException
     */
    public function markRead(Employee $employee, Announcement $announcement): AnnouncementRead
    {
        if (! $announcement->isVisibleTo($employee)) {
            throw new AuthorizationException('Pengumuman ini tidak ditujukan untuk Anda.');
        }

        return AnnouncementRead::firstOrCreate(
            [
                'announcement_id' => $announcement->id,
                'employee_id' => $employee->id,
            ],
            ['read_at' => now()]
        );
    }

    /**
     * @param  array{title: string, body: string, category?: string, department_id?: int|null, pinned?: bool, publish_at?: string|null, expire_at?: string|null}  $data
     */
    public function create(
        array $data,
        Employee $creator,
        ?UploadedFile $attachment = null,
    ): Announcement {
        $announcement = Announcement::create([
            'title' => $data['title'],
            'body' => $data['body'],
            'category' => $data['category'] ?? 'umum',
            'department_id' => $data['department_id'] ?? null,
            'pinned' => (bool) ($data['pinned'] ?? false),
            'publish_at' => filled($data['publish_at'] ?? null)
                ? Carbon::parse($data['publish_at'])
                : now(),
            'expire_at' => filled($data['expire_at'] ?? null)
                ? Carbon::parse($data['expire_at'])
                : null,
            'attachment_path' => $attachment?->store(
                'announcements/'.now()->format('Y/m'),
                self::DISK
            ),
            'attachment_name' => $attachment?->getClientOriginalName(),
            'created_by' => $creator->id,
        ]);

        $this->audit->log('announcement_created', $announcement,
            "Pengumuman \"{$announcement->title}\" ({$announcement->categoryLabel()}) "
                ."dibuat untuk {$announcement->targetLabel()}",
            null,
            [
                'category' => $announcement->category,
                'department_id' => $announcement->department_id,
                'pinned' => $announcement->pinned,
            ],
            $creator);

        return $announcement;
    }

    public function delete(Announcement $announcement, ?Employee $actor = null): void
    {
        if ($announcement->hasAttachment()) {
            Storage::disk(self::DISK)->delete($announcement->attachment_path);
        }

        $this->audit->log('announcement_deleted', $announcement,
            "Pengumuman \"{$announcement->title}\" dihapus",
            ['title' => $announcement->title, 'category' => $announcement->category],
            null,
            $actor);

        $announcement->delete();
    }
}
