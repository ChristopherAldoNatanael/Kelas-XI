<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuthDevice;
use App\Models\SecurityEvent;
use App\Services\SecurityMonitoringService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Perangkat & aktivitas keamanan akun (aplikasi pemilik hewan).
 *
 * Semua endpoint di sini hanya menyentuh data milik pengguna yang sedang login;
 * tidak ada parameter user_id dari klien.
 */
class DeviceSecurityController extends Controller
{
    public function __construct(private readonly SecurityMonitoringService $security) {}

    /** Daftar perangkat yang masih aktif + ringkasan aktivitas belum dibaca. */
    public function index(Request $request)
    {
        $user = $request->user();
        $currentTokenId = $this->currentTokenId($request);

        $devices = AuthDevice::where('user_id', $user->id)
            ->whereNull('revoked_at')
            ->orderByRaw('COALESCE(last_seen_at, created_at) DESC')
            ->get();

        $payload = $devices->map(fn (AuthDevice $device) => $this->devicePayload(
            $device,
            (int) $device->token_id === $currentTokenId
        ))->values();

        return response()->json([
            'success' => true,
            'data' => [
                'devices' => $payload,
                'current_device_id' => optional(
                    $devices->first(fn (AuthDevice $d) => (int) $d->token_id === $currentTokenId)
                )->id,
                'unread_security_events' => $this->security->unreadCount($user),
            ],
        ]);
    }

    /** Ganti nama perangkat agar mudah dikenali ("HP Ibu", "Tablet Klinik"). */
    public function update(Request $request, AuthDevice $device)
    {
        $this->ensureOwnership($request, $device);

        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:60', Rule::notIn([' '])],
        ]);

        // Buang karakter kontrol & rapikan spasi ganda sebelum disimpan.
        $name = trim(preg_replace('/[\x00-\x1F\x7F]+/u', '', $validated['name']) ?? '');
        $name = preg_replace('/\s+/u', ' ', $name) ?? $name;

        $device->forceFill(['name' => mb_substr($name, 0, 60)])->save();

        return response()->json([
            'success' => true,
            'message' => 'Nama perangkat diperbarui.',
            'data' => $this->devicePayload($device, false),
        ]);
    }

    /** Keluarkan satu perangkat (token-nya langsung tidak berlaku). */
    public function destroy(Request $request, AuthDevice $device)
    {
        $this->ensureOwnership($request, $device);

        $currentTokenId = $this->currentTokenId($request);

        if ((int) $device->token_id === $currentTokenId) {
            return response()->json([
                'success' => false,
                'code' => 'current_device',
                'message' => 'Ini perangkat yang sedang Anda pakai. Gunakan "Keluar" untuk mengakhiri sesi ini.',
            ], 422);
        }

        if ($device->token_id) {
            PersonalAccessToken::where('id', $device->token_id)->delete();
        }

        $this->security->markDeviceRevoked($device, $request);

        return response()->json([
            'success' => true,
            'message' => 'Perangkat berhasil dikeluarkan.',
        ]);
    }

    /** Riwayat aktivitas keamanan (terbaru dulu). */
    public function events(Request $request)
    {
        $validated = $request->validate([
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
            'severity' => ['nullable', Rule::in([
                SecurityEvent::SEVERITY_INFO,
                SecurityEvent::SEVERITY_WARNING,
                SecurityEvent::SEVERITY_CRITICAL,
            ])],
        ]);

        $query = SecurityEvent::where('user_id', $request->user()->id)
            ->when(
                isset($validated['severity']),
                fn ($q) => $q->where('severity', $validated['severity'])
            )
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        $events = $query->paginate((int) ($validated['per_page'] ?? 20));

        return response()->json([
            'success' => true,
            'data' => $events->getCollection()->map(fn (SecurityEvent $event) => $this->eventPayload($event))->values(),
            'pagination' => [
                'current_page' => $events->currentPage(),
                'last_page' => $events->lastPage(),
                'per_page' => $events->perPage(),
                'total' => $events->total(),
            ],
            'meta' => [
                'unread' => $this->security->unreadCount($request->user()),
            ],
        ]);
    }

    /** Tandai semua aktivitas sudah dibaca. */
    public function markEventsRead(Request $request)
    {
        $count = $this->security->markAllRead($request->user());

        return response()->json([
            'success' => true,
            'message' => 'Aktivitas keamanan ditandai sudah dibaca.',
            'data' => ['updated' => $count],
        ]);
    }

    private function ensureOwnership(Request $request, AuthDevice $device): void
    {
        abort_if((int) $device->user_id !== (int) $request->user()->id, 404);
    }

    /**
     * Token Sanctum yang sedang dipakai request ini.
     * Semua route controller ini berada di grup `ApiAuthenticate`, jadi token
     * selalu ada (tidak ada sesi web di grup tersebut).
     */
    private function currentTokenId(Request $request): int
    {
        return (int) $request->user()->currentAccessToken()->id;
    }

    /** @return array<string, mixed> */
    private function devicePayload(AuthDevice $device, bool $isCurrent): array
    {
        return [
            'id' => $device->id,
            'name' => $device->name,
            'platform' => $device->platform,
            'app_version' => $device->app_version,
            'ip_address' => $this->maskIp($device->ip_address),
            'last_seen_at' => $device->last_seen_at?->toIso8601String(),
            'created_at' => $device->created_at?->toIso8601String(),
            'is_current' => $isCurrent,
            'is_trusted' => (bool) $device->is_trusted,
        ];
    }

    /** @return array<string, mixed> */
    private function eventPayload(SecurityEvent $event): array
    {
        return [
            'id' => $event->id,
            'type' => $event->type,
            'severity' => $event->severity,
            'title' => $event->title,
            'description' => $event->description,
            'device_name' => $event->device_name,
            'ip_address' => $this->maskIp($event->ip_address),
            'read' => $event->read_at !== null,
            'created_at' => $event->created_at?->toIso8601String(),
        ];
    }

    /**
     * IP disamarkan sebelum dikirim ke aplikasi: cukup untuk mengenali
     * "jaringan yang sama", tidak cukup untuk melacak orang lain.
     */
    private function maskIp(?string $ip): ?string
    {
        if ($ip === null || $ip === '') {
            return null;
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $parts = explode('.', $ip);
            $parts[2] = '*';
            $parts[3] = '*';

            return implode('.', $parts);
        }

        $groups = explode(':', $ip);

        return implode(':', array_slice($groups, 0, 4)).':****';
    }
}
