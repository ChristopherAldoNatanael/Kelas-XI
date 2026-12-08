<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Captcha mandiri, tanpa layanan pihak ketiga (audit A1).
 *
 * Kenapa tidak memakai Turnstile/hCaptcha: aplikasi berjalan di ngrok tanpa
 * domain tetap, jadi kunci situs tidak bisa didaftarkan. Captcha ini tidak
 * butuh akun, tidak mengirim data pengguna ke pihak luar, dan bisa diuji penuh
 * di emulator.
 *
 * Captcha di sini adalah lapisan tambahan di atas rate limit, bukan pengganti:
 * soal aritmetika mudah dipecahkan bot khusus, tetapi cukup untuk menahan
 * pendaftaran massal dan email bombing dari skrip sederhana.
 */
class CaptchaService
{
    public const TTL_SECONDS = 300;

    public const MAX_ATTEMPTS = 3;

    private const PREFIX = 'captcha:';

    /**
     * @return array{captcha_id:string,prompt:string,expires_in:int}
     */
    public function issue(string $purpose = 'generic'): array
    {
        $a = random_int(3, 9);
        $b = random_int(2, 9);

        if (random_int(0, 1) === 0) {
            $answer = $a + $b;
            $prompt = "{$a} + {$b} = ?";
        } else {
            // Selalu positif supaya pengguna tidak perlu menulis tanda minus.
            [$big, $small] = $a >= $b ? [$a, $b] : [$b, $a];
            $answer = $big - $small;
            $prompt = "{$big} - {$small} = ?";
        }

        $id = Str::random(48);

        Cache::put(self::PREFIX.$id, [
            'answer' => $answer,
            'attempts' => 0,
            'purpose' => $purpose,
        ], self::TTL_SECONDS);

        return [
            'captcha_id' => $id,
            'prompt' => $prompt,
            'expires_in' => self::TTL_SECONDS,
        ];
    }

    /**
     * @return array{ok:bool,reason:?string} reason: null|expired|wrong
     */
    public function verify(?string $id, mixed $answer, string $purpose = 'generic'): array
    {
        if (! is_string($id) || $id === '' || ! is_numeric($answer)) {
            return ['ok' => false, 'reason' => 'expired'];
        }

        $key = self::PREFIX.$id;
        $record = Cache::get($key);

        if (! is_array($record) || ($record['purpose'] ?? null) !== $purpose) {
            return ['ok' => false, 'reason' => 'expired'];
        }

        if ((int) $record['answer'] === (int) $answer) {
            Cache::forget($key);

            return ['ok' => true, 'reason' => null];
        }

        $attempts = (int) ($record['attempts'] ?? 0) + 1;

        if ($attempts >= self::MAX_ATTEMPTS) {
            Cache::forget($key);
        } else {
            $record['attempts'] = $attempts;
            Cache::put($key, $record, self::TTL_SECONDS);
        }

        return ['ok' => false, 'reason' => 'wrong'];
    }

    /**
     * Validasi siap pakai untuk controller: mengembalikan respons error bila
     * captcha salah, atau null bila lolos.
     */
    public function guard($request, string $purpose): ?array
    {
        $check = $this->verify($request->input('captcha_id'), $request->input('captcha_answer'), $purpose);

        if ($check['ok']) {
            return null;
        }

        $message = $check['reason'] === 'expired'
            ? 'Verifikasi keamanan sudah kedaluwarsa. Muat ulang soal captcha.'
            : 'Jawaban captcha salah. Coba lagi.';

        return [
            'message' => $message,
            'captcha' => $this->issue($purpose),
            'reason' => $check['reason'],
        ];
    }
}
