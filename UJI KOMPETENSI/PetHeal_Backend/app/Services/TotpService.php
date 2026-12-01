<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;

/**
 * TOTP (RFC 6238) untuk autentikasi dua faktor admin (audit A7).
 *
 * Implementasi sendiri agar tidak menambah dependency: hanya HMAC-SHA1 +
 * base32, keduanya sudah tersedia di PHP.
 *
 * Keputusan:
 * - Jendela verifikasi ±1 langkah (30 detik), mentoleransi jam perangkat yang
 *   meleset sedikit tanpa membuka celah besar.
 * - Kode yang sudah dipakai dicatat di cache sampai jendelanya lewat, sehingga
 *   kode yang sama tidak bisa dipakai dua kali (replay).
 */
class TotpService
{
    public const PERIOD = 30;

    public const DIGITS = 6;

    public const WINDOW = 1;

    private const BASE32_ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    /** Panjang secret 32 karakter base32 = 160 bit (standar yang lazim). */
    public function generateSecret(): string
    {
        $bytes = random_bytes(20);
        return $this->base32Encode($bytes);
    }

    /** URI untuk didaftarkan ke aplikasi authenticator. */
    public function provisioningUri(string $issuer, string $account, string $secret): string
    {
        $label = rawurlencode($issuer . ':' . $account);

        return sprintf(
            'otpauth://totp/%s?secret=%s&issuer=%s&algorithm=SHA1&digits=%d&period=%d',
            $label,
            $secret,
            rawurlencode($issuer),
            self::DIGITS,
            self::PERIOD
        );
    }

    public function codeAt(string $secret, ?int $timestamp = null): string
    {
        $counter = intdiv($timestamp ?? time(), self::PERIOD);
        return $this->hotp($secret, $counter);
    }

    /**
     * @return bool true bila kode sah dan belum pernah dipakai.
     */
    public function verify(string $secret, string $code, ?int $timestamp = null): bool
    {
        $code = preg_replace('/\D/', '', $code) ?? '';

        if (strlen($code) !== self::DIGITS) {
            return false;
        }

        $now = $timestamp ?? time();

        for ($offset = -self::WINDOW; $offset <= self::WINDOW; $offset++) {
            $slice = intdiv($now, self::PERIOD) + $offset;
            $expected = $this->hotp($secret, $slice);

            if (hash_equals($expected, $code)) {
                $replayKey = 'totp:used:' . hash('sha256', $secret . '|' . $slice . '|' . $code);

                if (Cache::has($replayKey)) {
                    return false; // kode sudah dipakai
                }

                // Simpan sampai dua jendela ke depan lewat.
                Cache::put($replayKey, true, self::PERIOD * (self::WINDOW + 2));
                return true;
            }
        }

        return false;
    }

    private function hotp(string $secret, int $counter): string
    {
        $key = $this->base32Decode($secret);
        $binaryCounter = pack('J', $counter); // 64-bit big-endian
        $hash = hash_hmac('sha1', $binaryCounter, $key, true);

        $offset = ord($hash[19]) & 0x0F;
        $value = (
            ((ord($hash[$offset]) & 0x7F) << 24) |
            ((ord($hash[$offset + 1]) & 0xFF) << 16) |
            ((ord($hash[$offset + 2]) & 0xFF) << 8) |
            (ord($hash[$offset + 3]) & 0xFF)
        ) % (10 ** self::DIGITS);

        return str_pad((string) $value, self::DIGITS, '0', STR_PAD_LEFT);
    }

    private function base32Encode(string $data): string
    {
        $bits = '';
        foreach (str_split($data) as $char) {
            $bits .= str_pad(decbin(ord($char)), 8, '0', STR_PAD_LEFT);
        }

        $out = '';
        foreach (str_split($bits, 5) as $chunk) {
            $out .= self::BASE32_ALPHABET[bindec(str_pad($chunk, 5, '0'))];
        }

        return $out;
    }

    private function base32Decode(string $secret): string
    {
        $secret = strtoupper(preg_replace('/[^A-Z2-7]/i', '', $secret) ?? '');
        $bits = '';

        foreach (str_split($secret) as $char) {
            $index = strpos(self::BASE32_ALPHABET, $char);
            if ($index === false) {
                continue;
            }
            $bits .= str_pad(decbin($index), 5, '0', STR_PAD_LEFT);
        }

        $out = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $out .= chr(bindec($byte));
            }
        }

        return $out;
    }
}
