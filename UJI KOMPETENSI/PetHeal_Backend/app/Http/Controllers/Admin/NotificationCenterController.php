<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Notification;
use App\Services\AdminNotificationService;
use Illuminate\Http\Request;

/**
 * Lonceng notifikasi staf klinik.
 *
 * Endpoint feed dipanggil berkala oleh JS (30 detik) dan mengembalikan hanya
 * notifikasi BELUM dibaca milik pengguna yang login — satu query ber-index.
 * Halaman /admin/notifications menampilkan riwayat lengkap.
 */
class NotificationCenterController extends Controller
{
    public function __construct(private readonly AdminNotificationService $notifications)
    {
    }

    public function feed(Request $request)
    {
        $user = $request->user();

        return response()->json([
            'success' => true,
            'unread' => $this->notifications->unreadCount($user),
            'items' => $this->notifications->feed($user, 8),
            'all_url' => route('admin.notifications.index'),
        ]);
    }

    public function index(Request $request)
    {
        $user = $request->user();

        $notifications = Notification::query()
            ->where('user_id', $user->id)
            ->when($user->clinic_id, fn ($query) => $query->where('clinic_id', $user->clinic_id))
            ->orderByDesc('id')
            ->paginate(30)
            ->withQueryString();

        return view('admin.notifications.index', [
            'notifications' => $notifications,
            'unread' => $this->notifications->unreadCount($user),
        ]);
    }

    public function markRead(Request $request, $id)
    {
        $this->notifications->markRead($request->user(), (int) $id);

        return response()->json(['success' => true]);
    }

    public function markAll(Request $request)
    {
        $count = $this->notifications->markAllRead($request->user());

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'marked' => $count]);
        }

        return back()->with('success', $count . ' notifikasi ditandai sudah dibaca.');
    }
}
