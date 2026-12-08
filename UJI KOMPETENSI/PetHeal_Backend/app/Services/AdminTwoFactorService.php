<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Status sementara antara "kata sandi benar" dan "sesi admin terbuka"
 * (audit A7).
 *
 * Sebelum autentikasi dua faktor selesai, user BELUM login. Data yang
 * dibutuhkan untuk langkah kedua disimpan di session dengan batas waktu,
 * bukan sebagai cookie atau token.
 */
class AdminTwoFactorService
{
    private const SESSION_PENDING = 'admin.2fa.pending';

    /** Batas waktu menyelesaikan langkah kedua, detik. */
    private const PENDING_TTL = 600;

    public function begin(Request $request, User $user, bool $remember, TotpService $totp): void
    {
        // Secret baru hanya dibuat bila akun belum pernah mengaktifkan 2FA.
        // Kalau sudah aktif, secret lama yang dipakai — jangan sampai
        // pendaftaran ulang diam-diam mengganti kunci yang sudah dipindai.
        $secret = $user->two_factor_confirmed_at === null && $user->two_factor_secret
            ? $user->two_factor_secret
            : ($user->two_factor_secret ?: $totp->generateSecret());

        $request->session()->put(self::SESSION_PENDING, [
            'user_id' => $user->id,
            'secret' => $secret,
            'remember' => $remember,
            'started_at' => now()->timestamp,
        ]);
    }

    /**
     * @return array{user:User,secret:string,remember:bool}|null
     */
    public function pending(Request $request): ?array
    {
        $data = $request->session()->get(self::SESSION_PENDING);

        if (! is_array($data) || empty($data['user_id']) || empty($data['secret'])) {
            return null;
        }

        if ((int) ($data['started_at'] ?? 0) < now()->subSeconds(self::PENDING_TTL)->timestamp) {
            $this->clear($request);

            return null;
        }

        $user = User::find($data['user_id']);

        if (! $user || $user->disabled_at !== null) {
            $this->clear($request);

            return null;
        }

        return [
            'user' => $user,
            'secret' => (string) $data['secret'],
            'remember' => (bool) ($data['remember'] ?? false),
        ];
    }

    public function complete(Request $request, User $user, bool $remember): void
    {
        Auth::login($user, $remember);
        $request->session()->regenerate();
        $request->session()->forget(self::SESSION_PENDING);

        $user->forceFill([
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
        ])->save();
    }

    public function clear(Request $request): void
    {
        $request->session()->forget(self::SESSION_PENDING);
    }
}
