<?php

namespace App\Http\Controllers\Doctor;

use App\Http\Controllers\Controller;
use App\Models\Notification;
use App\Services\AdminNotificationService;
use Illuminate\Http\Request;

/**
 * Lonceng notifikasi portal dokter.
 *
 * Memakai tabel `notifications` yang sama dengan staf; yang membedakan hanya
 * `user_id` penerima dan tautan tujuan (route `doctor.*`). Dengan begitu dokter
 * mendapat kabar booking baru, pesan pemilik, dan permintaan layanan tanpa
 * harus membuka menu satu per satu.
 */
class DoctorNotificationController extends Controller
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
            'all_url' => route('doctor.notifications.index'),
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
        $this->notifications->markAllRead($request->user());

        return response()->json(['success' => true]);
    }
}
