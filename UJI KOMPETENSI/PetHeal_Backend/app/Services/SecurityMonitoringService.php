<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\AuthDevice;
use App\Models\Notification;
use App\Models\SecurityEvent;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Manajemen perangkat + pemantauan aktivitas akun.
 *
 * Satu tempat untuk tiga hal agar tidak tersebar di controller:
 * 1. Mendaftarkan perangkat saat login (dan mengenali "perangkat baru").
 * 2. Mencatat kejadian keamanan yang layak dibaca pengguna.
 * 3. Mencabut sesi/perangkat dengan rapi.
 *
 * Aturan deteksi sengaja konservatif: tujuan utamanya memberi tahu pemilik akun,
 * bukan memblokir. Pemblokiran tetap tugas `LoginSecurityService` (lockout).
 */
class SecurityMonitoringService
{
    /** Perangkat dianggap "baru" bila belum pernah terlihat dalam N hari. */
    private const NEW_DEVICE_WINDOW_DAYS = 30;

    /** Jumlah IP berbeda dalam 24 jam yang memicu peringatan. */
    private const DISTINCT_IP_THRESHOLD = 3;

    /** Jumlah kegagalan masuk dalam 1 jam yang memicu peringatan. */
    private const FAILED_LOGIN_THRESHOLD = 5;

    /**
     * Daftarkan/segarkan perangkat pada login yang berhasil.
     *
     * @return array{device: AuthDevice, is_new: bool}
     */
    public function registerLogin(User $user, Request $request, ?PersonalAccessToken $token = null): array
    {
        $key = $this->deviceKey($request);
        $name = $this->deviceName($request);

        $device = AuthDevice::where('user_id', $user->id)
            ->where('device_key', $key)
            ->first();

        $isNew = $device === null
            || ($device->last_seen_at !== null
                && $device->last_seen_at->lt(now()->subDays(self::NEW_DEVICE_WINDOW_DAYS)));

        if ($device === null) {
            $device = new AuthDevice([
                'user_id' => $user->id,
                'device_key' => $key,
                'name' => $name,
            ]);
        }

        $device->fill([
            'token_id' => $token?->id,
            'name' => $device->name ?: $name,
            'platform' => $this->platform($request),
            'app_version' => $this->appVersion($request),
            'ip_address' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 500),
            'last_seen_at' => now(),
        ]);

        // Login ulang dari perangkat yang pernah dicabut mengaktifkannya lagi.
        $device->revoked_at = null;
        $device->save();

        if ($isNew) {
            $this->record(
                $user,
                SecurityEvent::TYPE_NEW_DEVICE,
                SecurityEvent::SEVERITY_WARNING,
                'Login dari perangkat baru',
                $device->name.' baru saja masuk ke akun Anda. Jika ini bukan Anda, keluarkan perangkat itu dan ganti kata sandi.',
                $request,
                $device->name
            );
        }

        $this->inspectAnomalies($user, $request, $device);

        return ['device' => $device, 'is_new' => $isNew];
    }

    /** Perbarui "terakhir aktif" tanpa menulis setiap request. */
    public function touch(User $user, Request $request): void
    {
        // Route API selalu memakai Bearer token (dijaga ApiAuthenticate).
        $tokenId = (int) $request->user()->currentAccessToken()->id;

        // Cukup sekali per 5 menit per token: hemat tulis, tetap akurat.
        $cacheKey = 'auth-device-touch:'.$tokenId;

        if (Cache::has($cacheKey)) {
            return;
        }

        Cache::put($cacheKey, true, now()->addMinutes(5));

        AuthDevice::where('user_id', $user->id)
            ->where('token_id', $tokenId)
            ->update(['last_seen_at' => now(), 'ip_address' => $request->ip()]);
    }

    /**
     * Cabut beberapa sesi sekaligus (semua kecuali perangkat saat ini).
     *
     * @return int jumlah perangkat lain yang dicabut
     */
    public function revokeOtherDevices(User $user, ?int $keepTokenId, Request $request): int
    {
        $revoked = AuthDevice::where('user_id', $user->id)
            ->whereNull('revoked_at')
            ->when($keepTokenId, fn ($q) => $q->where(function ($q) use ($keepTokenId) {
                $q->whereNull('token_id')->orWhere('token_id', '!=', $keepTokenId);
            }))
            ->count();

        AuthDevice::where('user_id', $user->id)
            ->whereNull('revoked_at')
            ->when($keepTokenId, fn ($q) => $q->where(function ($q) use ($keepTokenId) {
                $q->whereNull('token_id')->orWhere('token_id', '!=', $keepTokenId);
            }))
            ->update(['revoked_at' => now(), 'token_id' => null]);

        if ($revoked > 0) {
            $this->record(
                $user,
                SecurityEvent::TYPE_SESSIONS_REVOKED,
                SecurityEvent::SEVERITY_INFO,
                'Sesi lain dikeluarkan',
                $revoked.' perangkat lain sudah dikeluarkan dari akun Anda.',
                $request,
                null,
                ['revoked_count' => $revoked]
            );
        }

        return $revoked;
    }

    /** Cabut satu perangkat. Token Sanctum-nya dihapus di controller. */
    public function markDeviceRevoked(AuthDevice $device, Request $request): void
    {
        $device->forceFill([
            'revoked_at' => now(),
            'token_id' => null,
        ])->save();

        $owner = User::find($device->user_id);

        if ($owner !== null) {
            $this->record(
                $owner,
                SecurityEvent::TYPE_DEVICE_REVOKED,
                SecurityEvent::SEVERITY_INFO,
                'Perangkat dikeluarkan',
                $device->name.' tidak lagi bisa mengakses akun Anda.',
                $request,
                $device->name
            );
        }
    }

    /** Catat perubahan kata sandi sebagai kejadian keamanan. */
    public function recordPasswordChanged(User $user, Request $request): void
    {
        $this->record(
            $user,
            SecurityEvent::TYPE_PASSWORD_CHANGED,
            SecurityEvent::SEVERITY_INFO,
            'Kata sandi diubah',
            'Kata sandi akun Anda baru saja diganti. Semua sesi lain sudah dikeluarkan.',
            $request,
            null
        );
    }

    public function markAllRead(User $user): int
    {
        return SecurityEvent::where('user_id', $user->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);
    }

    public function unreadCount(User $user): int
    {
        return SecurityEvent::where('user_id', $user->id)->whereNull('read_at')->count();
    }

    /**
     * Tulis satu kejadian + notifikasi in-app untuk yang berstatus warning.
     */
    public function record(
        User $user,
        string $type,
        string $severity,
        string $title,
        ?string $description = null,
        ?Request $request = null,
        ?string $deviceName = null,
        array $metadata = []
    ): SecurityEvent {
        $event = SecurityEvent::create([
            'user_id' => $user->id,
            'type' => $type,
            'severity' => $severity,
            'title' => $title,
            'description' => $description,
            'ip_address' => $request?->ip(),
            'device_name' => $deviceName,
            'metadata' => $metadata ?: null,
        ]);

        if ($severity !== SecurityEvent::SEVERITY_INFO) {
            try {
                Notification::create([
                    'user_id' => $user->id,
                    'title' => $title,
                    'body' => $description ?? '',
                    'type' => 'security',
                    'data' => ['security_event_id' => $event->id],
                ]);
            } catch (\Throwable $e) {
                // Notifikasi hanyalah pelengkap; kegagalan di sini tidak boleh
                // membatalkan login.
                Log::warning('Gagal membuat notifikasi keamanan: '.$e->getMessage());
            }
        }

        return $event;
    }

    /**
     * Dua pemeriksaan tambahan setelah login:
     * - banyak IP berbeda dalam 24 jam (indikasi akun dipakai di banyak tempat),
     * - percobaan masuk gagal berulang sebelum login ini berhasil.
     *
     * Keduanya dibatasi dengan cache agar tidak membuat satu event per login.
     */
    private function inspectAnomalies(User $user, Request $request, AuthDevice $device): void
    {
        $distinctIps = AuthDevice::where('user_id', $user->id)
            ->where('last_seen_at', '>=', now()->subDay())
            ->whereNotNull('ip_address')
            ->distinct()
            ->count('ip_address');

        if ($distinctIps >= self::DISTINCT_IP_THRESHOLD
            && Cache::add('security:ip-alert:'.$user->id, true, now()->addHours(6))) {
            $this->record(
                $user,
                SecurityEvent::TYPE_MULTIPLE_IPS,
                SecurityEvent::SEVERITY_WARNING,
                'Akun dipakai dari beberapa lokasi',
                'Dalam 24 jam terakhir akun Anda aktif dari '.$distinctIps.' alamat IP berbeda.',
                $request,
                $device->name,
                ['distinct_ips' => $distinctIps]
            );
        }

        $failed = AuditLog::where('user_id', $user->id)
            ->where('action', 'auth.login_failed')
            ->where('created_at', '>=', now()->subHour())
            ->count();

        if ($failed >= self::FAILED_LOGIN_THRESHOLD
            && Cache::add('security:failed-alert:'.$user->id, true, now()->addHour())) {
            $this->record(
                $user,
                SecurityEvent::TYPE_FAILED_LOGINS,
                SecurityEvent::SEVERITY_WARNING,
                'Percobaan masuk gagal berulang',
                'Ada '.$failed.' percobaan masuk gagal dalam satu jam terakhir sebelum login ini berhasil.',
                $request,
                $device->name,
                ['failed_attempts' => $failed]
            );
        }
    }

    /**
     * Kunci perangkat stabil. Klien Android mengirim UUID tersimpan lewat
     * header `X-Device-Id` (sudah dipakai untuk lockout perangkat) atau body
     * `device_id`; bila tidak ada (klien lama/web), pakai hash user-agent.
     */
    private function deviceKey(Request $request): string
    {
        $provided = trim((string) ($request->header('X-Device-Id') ?: $request->input('device_id', '')));

        if ($provided !== '' && preg_match('/^[A-Za-z0-9._:-]{8,64}$/', $provided)) {
            return $provided;
        }

        return 'ua-'.sha1((string) $request->userAgent());
    }

    private function deviceName(Request $request): string
    {
        $name = trim((string) ($request->header('X-Device-Name') ?: $request->input('device_name', '')));

        if ($name === '') {
            return 'Perangkat tanpa nama';
        }

        // Buang karakter kontrol & batasi panjang agar tampilan tetap rapi.
        $clean = preg_replace('/[\x00-\x1F\x7F]+/u', '', $name) ?? '';

        return mb_substr(trim($clean), 0, 80) ?: 'Perangkat tanpa nama';
    }

    private function platform(Request $request): string
    {
        $platform = strtolower(trim((string) ($request->header('X-Platform') ?: $request->input('platform', ''))));

        return in_array($platform, [AuthDevice::PLATFORM_ANDROID, AuthDevice::PLATFORM_WEB, AuthDevice::PLATFORM_IOS], true)
            ? $platform
            : AuthDevice::PLATFORM_WEB;
    }

    private function appVersion(Request $request): ?string
    {
        $version = trim((string) ($request->header('X-App-Version') ?: $request->input('app_version', '')));

        return $version === '' ? null : mb_substr($version, 0, 30);
    }
}
