<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Validasi email yang lebih tegas dari aturan bawaan Laravel (audit A4/A6).
 *
 * Aturan `email` bawaan bersifat longgar (mengikuti RFC, sehingga `a@b` bisa
 * lolos). Akibatnya banyak alamat "tidak beraturan" masuk ke database dan
 * email OTP tidak pernah sampai.
 *
 * Aturan ini menolak:
 * - domain tanpa titik / TLD tidak wajar,
 * - titik berurutan atau titik di awal/akhir alamat lokal,
 * - domain email sekali-pakai (disposable),
 * - panjang berlebih.
 */
class StrictEmail implements ValidationRule
{
    public const MAX_LENGTH = 254;

    /** Domain sementara yang sering dipakai untuk membuat akun sekali pakai. */
    private const DISPOSABLE = [
        'mailinator.com', 'tempmail.com', 'temp-mail.org', 'guerrillamail.com',
        '10minutemail.com', 'yopmail.com', 'trashmail.com', 'sharklasers.com',
        'getnada.com', 'dispostable.com', 'maildrop.cc', 'throwawaymail.com',
    ];

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            $fail('Alamat email tidak valid.');

            return;
        }

        $email = self::normalize($value);

        if ($email === '' || mb_strlen($email) > self::MAX_LENGTH) {
            $fail('Alamat email tidak valid.');

            return;
        }

        if (! preg_match('/^[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,24}$/', $email)) {
            $fail('Format email tidak valid. Contoh: nama@email.com');

            return;
        }

        [$local, $domain] = explode('@', $email, 2);

        if (strlen($local) < 2
            || str_starts_with($local, '.')
            || str_ends_with($local, '.')
            || str_contains($local, '..')
            || str_contains($domain, '..')
            || str_starts_with($domain, '-')
            || str_ends_with($domain, '-')) {
            $fail('Format email tidak valid. Periksa kembali titik dan tanda hubung.');

            return;
        }

        if (in_array($domain, self::DISPOSABLE, true)) {
            $fail('Gunakan email yang aktif. Email sementara tidak diterima.');
        }
    }

    /** Normalisasi: buang spasi, jadikan huruf kecil. */
    public static function normalize(string $value): string
    {
        return mb_strtolower(trim($value));
    }
}
