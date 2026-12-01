<?php

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Penjaga percobaan login (audit A3, B5).
 *
 * Rate limiter Laravel membatasi per email+IP. Itu tidak menahan penyerang
 * yang memutar IP. Karena itu kegagalan juga dihitung **per akun**:
 *
 *   ≥ 3 gagal  → login wajib captcha
 *   ≥ 10 gagal  → akun ditahan sementara (15 menit)
 *
 * Semua kegagalan ditulis ke audit_logs supaya bisa ditelusuri (sebelumnya
 * tidak ada catatan sama sekali).
 */
class LoginSecurityService
{
    public const CAPTCHA_AFTER = 3;

    public const LOCK_AFTER = 10;

    public const WINDOW_MINUTES = 15;

    private function failKey(string $email): string
    {
        return 'login:fail:' . hash('sha256', mb_strtolower(trim($email)));
    }

    private function lockKey(string $email): string
    {
        return 'login:lock:' . hash('sha256', mb_strtolower(trim($email)));
    }

    public function failures(string $email): int
    {
        return (int) Cache::get($this->failKey($email), 0);
    }

    public function requiresCaptcha(string $email): bool
    {
        return $this->failures($email) >= self::CAPTCHA_AFTER;
    }

    public function isLocked(string $email): bool
    {
        return Cache::has($this->lockKey($email));
    }

    public function lockedUntilMinutes(string $email): int
    {
        $expiresAt = Cache::get($this->lockKey($email));
        if (!is_int($expiresAt)) {
            return 0;
        }

        return max(1, (int) ceil(($expiresAt - time()) / 60));
    }

    public function recordFailure(Request $request, string $email, ?int $userId = null, string $reason = 'invalid_credentials'): void
    {
        $key = $this->failKey($email);
        $count = (int) Cache::get($key, 0) + 1;

        Cache::put($key, $count, now()->addMinutes(self::WINDOW_MINUTES));

        if ($count >= self::LOCK_AFTER) {
            Cache::put(
                $this->lockKey($email),
                time() + self::WINDOW_MINUTES * 60,
                now()->addMinutes(self::WINDOW_MINUTES)
            );
        }

        // Jangan simpan email mentah di deskripsi: cukup domainnya, supaya
        // audit log tidak menjadi daftar alamat email yang bisa dipanen.
        $masked = $this->mask($email);

        AuditLog::create([
            'user_id' => $userId,
            'action' => 'auth.login_failed',
            'description' => "Login gagal ({$reason}) untuk {$masked} — percobaan ke-{$count}",
            'ip_address' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 500),
        ]);
    }

    public function clear(string $email): void
    {
        Cache::forget($this->failKey($email));
        Cache::forget($this->lockKey($email));
    }

    private function mask(string $email): string
    {
        $parts = explode('@', $email, 2);
        $local = $parts[0] ?? '';
        $domain = $parts[1] ?? '';

        $visible = mb_substr($local, 0, 2);

        return $visible . str_repeat('*', max(2, mb_strlen($local) - 2)) . ($domain !== '' ? '@' . $domain : '');
    }
}
