<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Kunci sementara **per perangkat** setelah kata sandi salah berulang.
 *
 * Meniru perilaku PIN ponsel: percobaan pertama dan kedua masih bebas, lalu
 * kuncinya menaik bertahap. Berbeda dari LoginSecurityService (per akun),
 * kunci ini menempel pada perangkat sehingga penyerang yang mengganti-ganti
 * email dari satu HP/browser tetap tertahan.
 *
 * Identitas perangkat, berurutan:
 *   1. header `X-Device-Id` (aplikasi Android, UUID yang disimpan lokal);
 *   2. cookie `petheal_device` (portal web, dipasang saat halaman login dibuka);
 *   3. gabungan IP + User-Agent (cadangan bila keduanya tidak ada).
 *
 * Rumus tangga (menit): salah ke-3 = 1, ke-4 = 2, ke-5 = 5, ke-6 = 10,
 * ke-7 dan seterusnya = 15 (batas atas). Hitungan direset setelah login
 * berhasil atau setelah 30 menit tanpa percobaan.
 */
class DeviceLockout
{
    public const FREE_ATTEMPTS = 2;

    public const CAP_MINUTES = 15;

    public const RESET_WINDOW_MINUTES = 30;

    /** salah ke-N (mulai dari 3) => menit kunci */
    private const LADDER = [
        3 => 1,
        4 => 2,
        5 => 5,
        6 => 10,
        7 => self::CAP_MINUTES,
    ];

    public const COOKIE = 'petheal_device';

    public function fingerprint(Request $request): string
    {
        $deviceId = trim((string) $request->header('X-Device-Id', ''));

        if ($deviceId !== '' && mb_strlen($deviceId) <= 128) {
            return 'dev:' . hash('sha256', $deviceId);
        }

        $cookie = trim((string) $request->cookie(self::COOKIE));

        if ($cookie !== '' && mb_strlen($cookie) <= 128) {
            return 'web:' . hash('sha256', $cookie);
        }

        return 'ip:' . hash(
            'sha256',
            (string) $request->ip() . '|' . mb_substr((string) $request->userAgent(), 0, 200)
        );
    }

    private function lockKey(string $fingerprint): string
    {
        return 'device:lock:' . $fingerprint;
    }

    private function levelKey(string $fingerprint): string
    {
        return 'device:level:' . $fingerprint;
    }

    /** @return int detik tersisa, 0 bila tidak terkunci */
    public function lockedSeconds(Request $request): int
    {
        $until = Cache::get($this->lockKey($this->fingerprint($request)));

        if (!is_int($until)) {
            return 0;
        }

        return max(0, $until - time());
    }

    public function isLocked(Request $request): bool
    {
        return $this->lockedSeconds($request) > 0;
    }

    /**
     * Catat satu kegagalan kata sandi.
     *
     * @return array{level:int, locked:bool, seconds:int, minutes:int}
     */
    public function recordFailure(Request $request): array
    {
        $fingerprint = $this->fingerprint($request);
        $levelKey = $this->levelKey($fingerprint);
        $level = (int) Cache::get($levelKey, 0) + 1;

        Cache::put($levelKey, $level, now()->addMinutes(self::RESET_WINDOW_MINUTES));

        if ($level <= self::FREE_ATTEMPTS) {
            return ['level' => $level, 'locked' => false, 'seconds' => 0, 'minutes' => 0];
        }

        $minutes = $this->ladderMinutes($level);
        $until = time() + $minutes * 60;

        Cache::put($this->lockKey($fingerprint), $until, now()->addMinutes($minutes));

        return [
            'level' => $level,
            'locked' => true,
            'seconds' => $minutes * 60,
            'minutes' => $minutes,
        ];
    }

    public function ladderMinutes(int $level): int
    {
        $keys = array_keys(self::LADDER);
        $highest = max($keys);

        if ($level >= $highest) {
            return self::LADDER[$highest];
        }

        for ($i = count($keys) - 1; $i >= 0; $i--) {
            if ($level >= $keys[$i]) {
                return self::LADDER[$keys[$i]];
            }
        }

        return self::LADDER[3];
    }

    /** Login berhasil → perangkat kembali bersih. */
    public function clear(Request $request): void
    {
        $fingerprint = $this->fingerprint($request);

        Cache::forget($this->lockKey($fingerprint));
        Cache::forget($this->levelKey($fingerprint));
    }

    /**
     * Pastikan portal web punya identitas perangkat. Dipanggil saat halaman
     * login dibuka; cookie-nya bertahan 1 tahun dan bukan data pribadi.
     */
    public function ensureWebDeviceCookie(Request $request): void
    {
        if (trim((string) $request->cookie(self::COOKIE)) !== '') {
            return;
        }

        cookie()->queue(
            cookie(
                name: self::COOKIE,
                value: Str::random(40),
                minutes: 60 * 24 * 365,
                path: '/',
                secure: $request->isSecure(),
                httpOnly: true,
                sameSite: 'lax'
            )
        );
    }
}
