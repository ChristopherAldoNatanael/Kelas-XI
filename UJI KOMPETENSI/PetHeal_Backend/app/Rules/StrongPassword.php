<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Kebijakan kata sandi PetHeal (audit A2).
 *
 * Panjang minimal 8 karakter (sama untuk superadmin, admin, dokter, staf, dan
 * aplikasi Android). Kombinasi huruf besar, huruf kecil, dan angka wajib;
 * kata sandi umum serta sandi yang memuat nama/email sendiri ditolak.
 * Satu-satunya sumber aturan: jangan menulis ulang syarat di tempat lain.
 *
 * Simbol TIDAK diwajibkan: di keyboard ponsel, memaksa simbol menurunkan
 * kualitas sandi (pengguna memilih "Password1!" yang justru ada di daftar
 * kebocoran). Menambah panjang lebih berdampak daripada menambah simbol.
 */
class StrongPassword implements ValidationRule
{
    public const MIN_LENGTH = 8;

    public const MAX_LENGTH = 128;

    /** Versi kebijakan. Naikkan bila aturan diperketat → pengguna lama dipaksa ganti. */
    public const POLICY_VERSION = 1;

    /** Kata sandi yang paling sering muncul di kebocoran data. */
    private const COMMON = [
        'password', 'passw0rd', 'qwerty', 'qwertyuiop', '123456', '1234567',
        '12345678', '123456789', '1234567890', '111111', '000000', 'iloveyou',
        'admin', 'administrator', 'letmein', 'welcome', 'monkey', 'dragon',
        'sunshine', 'princess', 'football', 'baseball', 'abc123', 'abcd1234',
        'petheal', 'klinik', 'dokter', 'hewan', 'kucing', 'anjing', 'rahasia',
        'sayang', 'indonesia', 'jakarta', 'bismillah',
    ];

    public function __construct(
        private readonly ?string $identityName = null,
        private readonly ?string $identityEmail = null,
    ) {}

    /**
     * Syarat kebijakan dalam urutan tampil, dipakai semua indikator kekuatan
     * sandi di web. Label sengaja disimpan di sini supaya checklist di halaman
     * mana pun tidak pernah berbeda dari aturan yang benar-benar ditegakkan.
     *
     * @return array<string, string>
     */
    public static function uiRules(): array
    {
        return [
            'length' => 'Minimal '.self::MIN_LENGTH.' karakter',
            'upper' => 'Ada huruf besar',
            'lower' => 'Ada huruf kecil',
            'digit' => 'Ada angka',
            'common' => 'Bukan kata sandi umum',
        ];
    }

    /**
     * Daftar kata sandi umum (huruf kecil) untuk pemeriksaan cepat di peramban.
     * Server tetap menjadi penentu akhir.
     *
     * @return list<string>
     */
    public static function commonPasswords(): array
    {
        return self::COMMON;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            $fail('Kata sandi tidak valid.');

            return;
        }

        if (mb_strlen($value) < self::MIN_LENGTH) {
            $fail('Kata sandi minimal '.self::MIN_LENGTH.' karakter.');

            return;
        }

        if (mb_strlen($value) > self::MAX_LENGTH) {
            $fail('Kata sandi maksimal '.self::MAX_LENGTH.' karakter.');

            return;
        }

        if (! preg_match('/[a-z]/', $value)) {
            $fail('Kata sandi harus mengandung huruf kecil.');

            return;
        }

        if (! preg_match('/[A-Z]/', $value)) {
            $fail('Kata sandi harus mengandung huruf besar.');

            return;
        }

        if (! preg_match('/[0-9]/', $value)) {
            $fail('Kata sandi harus mengandung angka.');

            return;
        }

        $lower = mb_strtolower($value);

        foreach (self::COMMON as $common) {
            if (str_contains($lower, $common)) {
                $fail('Kata sandi terlalu umum dan mudah ditebak. Pilih kombinasi lain.');

                return;
            }
        }

        // Sandi tidak boleh dibentuk dari nama atau email sendiri.
        $flat = preg_replace('/[^a-z0-9]/i', '', $value) ?? '';
        $parts = array_filter([
            $this->identityName ? preg_replace('/[^a-z0-9]/i', '', $this->identityName) : null,
            $this->identityEmail ? strstr($this->identityEmail, '@', true) : null,
        ]);

        foreach ($parts as $part) {
            if ($part && mb_strlen($part) >= 4 && str_contains(mb_strtolower($flat), mb_strtolower($part))) {
                $fail('Kata sandi tidak boleh memuat nama atau email Anda.');

                return;
            }
        }

        // Urutan berulang / berurutan ("abcd1234", "111222333") mudah ditebak.
        if (preg_match('/(.)\1{3,}/', $value)) {
            $fail('Hindari karakter yang berulang empat kali atau lebih.');
        }
    }
}
