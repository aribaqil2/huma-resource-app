<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\CurrentEmployee;
use App\Services\NotificationService;
use Illuminate\Http\Request;

/** Notifikasi dalam aplikasi milik karyawan login (Fase 5F). */
class NotificationController extends Controller
{
    use CurrentEmployee;

    public function __construct(private NotificationService $notificationService) {}

    public function index(Request $request)
    {
        abort_unless($this->hasPermission('notifications.view'), 403);
        $actor = $this->currentEmployee();
        abort_unless($actor !== null, 403);

        return view('notifications.index', [
            'notifications' => $this->notificationService->listFor(
                $actor, onlyUnread: $request->boolean('unread')),
            'unreadCount' => $this->notificationService->unreadCount($actor),
            'onlyUnread' => $request->boolean('unread'),
        ]);
    }

    /** Tandai dibaca lalu buka tujuan notifikasi bila ada. */
    public function markRead(int $notification)
    {
        abort_unless($this->hasPermission('notifications.view'), 403);
        $actor = $this->currentEmployee();
        abort_unless($actor !== null, 403);

        $found = $this->notificationService->markRead($actor, $notification);
        abort_if($found === null, 404);

        return $found->url !== null
            ? redirect($found->url)
            : back()->with('success', 'Notifikasi ditandai sudah dibaca.');
    }

    public function markAllRead()
    {
        abort_unless($this->hasPermission('notifications.view'), 403);
        $actor = $this->currentEmployee();
        abort_unless($actor !== null, 403);

        $count = $this->notificationService->markAllRead($actor);

        return back()->with('success', "{$count} notifikasi ditandai sudah dibaca.");
    }
}
