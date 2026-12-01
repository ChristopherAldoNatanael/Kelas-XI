<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Validasi nama orang (audit A5).
 *
 * Sebelumnya: `required|string|max:255`, sehingga "Admin Klinik 1" atau nama
 * berisi simbol bisa masuk ke rekam medis, invoice, dan tanda tangan dokumen.
 * Aturan ini hanya mengizinkan huruf (termasuk aksen), spasi, titik, apostrof,
 * dan tanda hubung.
 */
class PersonName implements ValidationRule
{
    public const MIN_LENGTH = 2;

    public const MAX_LENGTH = 60;

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (!is_string($value)) {
            $fail('Nama tidak valid.');
            return;
        }

        // Rapatkan spasi ganda dan buang spasi pinggir sebelum diperiksa.
        $name = trim(preg_replace('/\s+/u', ' ', $value) ?? '');

        if (mb_strlen($name) < self::MIN_LENGTH) {
            $fail('Nama minimal ' . self::MIN_LENGTH . ' karakter.');
            return;
        }

        if (mb_strlen($name) > self::MAX_LENGTH) {
            $fail('Nama maksimal ' . self::MAX_LENGTH . ' karakter.');
            return;
        }

        if (preg_match('/\d/u', $name)) {
            $fail('Nama tidak boleh mengandung angka.');
            return;
        }

        // \p{L} = semua huruf (Latin, Arab, Han, dst). Karakter lain yang
        // diizinkan hanya pemisah nama yang lazim.
        if (!preg_match("/^[\p{L}\p{M}][\p{L}\p{M}'.\- ]*$/u", $name)) {
            $fail('Nama hanya boleh berisi huruf, spasi, titik, apostrof, atau tanda hubung.');
            return;
        }

        // Minimal satu huruf sungguhan (bukan hanya titik/tanda hubung).
        if (!preg_match('/\p{L}/u', $name)) {
            $fail('Nama harus mengandung huruf.');
        }
    }

    /** Normalisasi yang dipakai controller sebelum menyimpan. */
    public static function normalize(string $value): string
    {
        return trim(preg_replace('/\s+/u', ' ', $value) ?? '');
    }
}
