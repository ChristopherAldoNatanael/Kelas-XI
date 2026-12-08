<?php

namespace Tests\Concerns;

use App\Models\User;
use App\Services\TotpService;

/**
 * Login staf (admin/super admin) LENGKAP dengan langkah 2FA.
 *
 * Sejak audit A7, kata sandi yang benar tidak langsung membuka sesi: user
 * diarahkan ke /admin/2fa/setup (pertama kali) atau /admin/2fa/challenge.
 * Test yang ingin memeriksa perilaku "setelah login" harus menyelesaikan
 * langkah itu, bukan mem-bypass middleware.
 *
 * Kode TOTP dihitung dari secret yang disimpan di session oleh
 * AdminTwoFactorService::begin(), jadi tidak perlu email atau aplikasi
 * authenticator.
 */
trait LogsInAsStaff
{
    protected function loginStaff(string $email, string $password = 'UjiKuat2026', bool $remember = false)
    {
        $payload = ['email' => $email, 'password' => $password];

        if ($remember) {
            $payload['remember'] = '1';
        }

        $response = $this->post('/admin/login', $payload);

        $pending = session('admin.2fa.pending');

        if (! is_array($pending) || empty($pending['secret'])) {
            return $response;
        }

        $confirmed = User::where('email', $email)->value('two_factor_confirmed_at') !== null;

        $code = app(TotpService::class)->codeAt((string) $pending['secret']);

        return $this->post($confirmed ? '/admin/2fa/challenge' : '/admin/2fa/setup', [
            'code' => $code,
            'remember' => $remember ? '1' : null,
        ]);
    }
}
