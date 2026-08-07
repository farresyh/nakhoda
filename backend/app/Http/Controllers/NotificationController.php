<?php

namespace App\Http\Controllers;

use App\Models\Notification;

/**
 * Notification infra minimum (docs/adr.md ADR-016, ADR-024 #7/#9) — agent+
 * leader accessible (both receive notifications: leaders for new questions,
 * agents for resolutions). `BelongsToOrganization`'s global scope already
 * confines queries to the caller's organization; `user_id` is filtered
 * explicitly on top of that so one user never sees or marks another's
 * notifications, even within the same org.
 */
class NotificationController extends Controller
{
    public function index()
    {
        $notifications = Notification::where('user_id', auth()->id())
            ->orderByDesc('created_at')
            ->limit(20)
            ->get();

        return response()->json([
            'notifications' => $notifications,
            'unread_count' => Notification::where('user_id', auth()->id())->whereNull('read_at')->count(),
        ]);
    }

    public function markRead(Notification $notification)
    {
        abort_if($notification->user_id !== auth()->id(), 403);

        $notification->update(['read_at' => now()]);

        return response()->json(['notification' => $notification]);
    }

    // NOTI-5 (docs/adr.md ADR-035) — bulk mark-read, the one piece of full
    // notification polish this ADR adds; individual mark-read (above) has
    // existed since Phase 5.
    public function markAllRead()
    {
        Notification::where('user_id', auth()->id())->whereNull('read_at')->update(['read_at' => now()]);

        return response()->json(['status' => 'ok']);
    }
}
