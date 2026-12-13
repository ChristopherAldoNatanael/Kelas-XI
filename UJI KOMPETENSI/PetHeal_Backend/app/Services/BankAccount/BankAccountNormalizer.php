<?php

namespace App\Services\BankAccount;

/**
 * Normalisasi nomor rekening dan nama pemilik.
 *
 * Nomor rekening diperlakukan sebagai string agar nol di depan tidak hilang.
 * Hanya angka yang diterima; spasi, titik, dan tanda hubung dibuang karena
 * umum dipakai saat menyalin dari buku rekening. Huruf dan simbol lain
 * ditolak, bukan dibuang diam-diam.
 */
class BankAccountNormalizer
{
    private const SEPARATORS = [' ', "\t", "\u{00A0}", '-', '.', '_'];

    /**
     * @return array{number: string, invalid: bool}
     */
    public function normalizeNumber(string $raw): array
    {
        $value = trim($raw);
        $value = str_replace(self::SEPARATORS, '', $value);

        if ($value === '') {
            return ['number' => '', 'invalid' => false];
        }

        if (! ctype_digit($value)) {
            return ['number' => '', 'invalid' => true];
        }

        return ['number' => $value, 'invalid' => false];
    }

    public function normalizeName(string $raw): string
    {
        $clean = trim(preg_replace('/\s+/', ' ', $raw) ?? '');
        $clean = preg_replace('/[^\p{L}\p{N}\s\.\'\-]/u', '', $clean) ?? $clean;

        return mb_convert_case($clean, MB_CASE_TITLE, 'UTF-8');
    }

    /** Nama kosong atau hanya berisi simbol dianggap tidak diisi. */
    public function nameIsFilled(string $name): bool
    {
        return preg_match('/\p{L}/u', $name) === 1;
    }

    /**
     * Bandingkan dua nama tanpa memperhatikan huruf besar/kecil, spasi, dan
     * tanda baca umum. Beda satu huruf tetap dianggap berbeda.
     */
    public function namesMatch(string $first, string $second): bool
    {
        $normalize = static function (string $value): string {
            $value = mb_strtolower($value, 'UTF-8');

            return preg_replace('/[^\p{L}\p{N}]/u', '', $value) ?? '';
        };

        $a = $normalize($first);
        $b = $normalize($second);

        return $a !== '' && $a === $b;
    }

    public static function mask(string $number): string
    {
        if ($number === '') {
            return '';
        }

        if (strlen($number) <= 4) {
            return str_repeat('•', strlen($number));
        }

        return str_repeat('•', max(4, strlen($number) - 4)).substr($number, -4);
    }

    /** Hash untuk mencegah duplikat; bukan untuk pencarian nomor. */
    public function numberHash(?int $bankId, string $number): string
    {
        return hash('sha256', ($bankId ?? '0').':'.$number);
    }
}
