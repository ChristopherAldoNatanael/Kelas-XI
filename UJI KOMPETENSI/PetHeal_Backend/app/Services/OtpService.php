<?php

namespace App\Services;

use App\Mail\OtpMail;
use App\Support\VerificationMailer;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Satu-satunya tempat kode OTP dibuat dan diperiksa — dipakai alur registrasi
 * email/sandi DAN reset kata sandi, supaya tidak ada dua mekanisme verifikasi
 * yang jalan sendiri-sendiri.
 *
 * Kode disimpan sebagai hash (bukan plaintext), punya masa berlaku, dan
 * maksimal 5 percobaan salah. Kode baru untuk email+tujuan yang sama menimpa
 * kode lama (updateOrInsert), jadi selalu hanya satu kode aktif.
 */
class OtpService
{
    public const PURPOSE_REGISTER = 'register';

    public const PURPOSE_RESET = 'reset';

    /**
     * Kode untuk aksi sensitif di aplikasi pet owner. Dipisah dari
     * `register`/`reset` supaya kode tidak bisa dipakai silang alur.
     */
    public const PURPOSE_DELETE_ACCOUNT = 'delete_account';

    public const PURPOSE_EMAIL_CHANGE = 'email_change';

    /**
     * Tujuan khusus dashboard admin. Sengaja dipisah dari `register`/`reset`
     * milik aplikasi pet owner: kode admin punya masa berlaku, template email,
     * dan teks sendiri, serta tidak bisa dipakai di alur aplikasi (dan sebaliknya).
     */
    public const PURPOSE_ADMIN_REGISTER = 'admin_register';

    public const PURPOSE_ADMIN_PASSWORD = 'admin_password';

    /**
     * Reset kata sandi dari halaman login (belum punya sesi). Dipisah dari
     * `admin_password` supaya kode tidak bisa dipakai silang: kode reset hanya
     * sah di halaman reset, kode ganti sandi hanya sah di halaman Keamanan.
     */
    public const PURPOSE_ADMIN_RESET = 'admin_reset';

    /**
     * Konfirmasi alamat email baru untuk akun STAF dashboard. Dipisah dari
     * `email_change` milik aplikasi pet owner agar teks email menyebut
     * dashboard, bukan aplikasi.
     */
    public const PURPOSE_ADMIN_EMAIL_CHANGE = 'admin_email_change';

    /**
     * Ganti kata sandi portal dokter. Dipisah dari `admin_password` supaya
     * kode admin tidak bisa dipakai di portal dokter (dan sebaliknya), serta
     * template emailnya menyebut peran yang benar.
     */
    public const PURPOSE_DOCTOR_PASSWORD = 'doctor_password';

    private const MAX_ATTEMPTS = 5;

    /** Masa berlaku kode per tujuan (menit). */
    private const TTL_MINUTES = [
        self::PURPOSE_REGISTER => 10,
        self::PURPOSE_RESET => 15,
        self::PURPOSE_DELETE_ACCOUNT => 10,
        self::PURPOSE_EMAIL_CHANGE => 10,
        self::PURPOSE_ADMIN_REGISTER => 10,
        self::PURPOSE_ADMIN_PASSWORD => 10,
        self::PURPOSE_ADMIN_RESET => 15,
        self::PURPOSE_ADMIN_EMAIL_CHANGE => 15,
        self::PURPOSE_DOCTOR_PASSWORD => 10,
    ];

    /**
     * Tujuan yang memakai template email "staf dashboard" (bukan aplikasi
     * pet owner). Dipakai OtpMail untuk memilih keluarga teks yang benar.
     */
    public static function isDashboardPurpose(string $purpose): bool
    {
        return in_array($purpose, [
            self::PURPOSE_ADMIN_REGISTER,
            self::PURPOSE_ADMIN_PASSWORD,
            self::PURPOSE_ADMIN_RESET,
            self::PURPOSE_ADMIN_EMAIL_CHANGE,
            self::PURPOSE_DOCTOR_PASSWORD,
        ], true);
    }

    /** Apakah tujuan ini milik dashboard admin (bukan aplikasi pet owner). */
    public static function isAdminPurpose(string $purpose): bool
    {
        return in_array($purpose, [
            self::PURPOSE_ADMIN_REGISTER,
            self::PURPOSE_ADMIN_PASSWORD,
            self::PURPOSE_ADMIN_RESET,
            self::PURPOSE_ADMIN_EMAIL_CHANGE,
        ], true);
    }

    public function ttlMinutes(string $purpose): int
    {
        return self::TTL_MINUTES[$purpose] ?? self::TTL_MINUTES[self::PURPOSE_REGISTER];
    }

    public function maxAttempts(): int
    {
        return self::MAX_ATTEMPTS;
    }

    /**
     * Buat kode baru (menimpa kode lama untuk email+tujuan yang sama) dan
     * kembalikan kode plaintext-nya untuk dikirim lewat email.
     */
    public function issue(string $email, string $purpose, array $payload = []): string
    {
        $email = $this->normalize($email);
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        $this->prune();

        DB::table('otp_codes')->updateOrInsert(
            ['email' => $email, 'purpose' => $purpose],
            [
                'code_hash' => Hash::make($code),
                'payload' => $payload === [] ? null : json_encode($payload),
                'attempts' => 0,
                'expires_at' => now()->addMinutes($this->ttlMinutes($purpose)),
                'consumed_at' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );

        return $code;
    }

    /**
     * Kirim kode lewat email. Kegagalan TIDAK memblokir alur user, tetapi
     * selalu tercatat di log dan dilaporkan lewat nilai balik `false`, supaya
     * pemanggil bisa jujur bilang "email gagal dikirim" alih-alih mengklaim
     * kode sudah terkirim padahal tidak ada email yang keluar.
     */
    public function send(string $email, string $purpose, string $code, array $context = []): bool
    {
        // Jalur kirim dipilih di VerificationMailer (Brevo bila terkonfigurasi),
        // dan kegagalannya sudah dicatat di sana lengkap dengan Message-ID.
        return VerificationMailer::send(
            $email,
            new OtpMail(
                $code,
                $purpose,
                $this->ttlMinutes($purpose),
                $context['clinic_name'] ?? null,
                $context['recipient_name'] ?? null,
            ),
            ['purpose' => $purpose],
        );
    }

    /** Payload pendaftaran yang tersimpan — dipakai saat kirim ulang kode. */
    public function payload(string $email, string $purpose): array
    {
        $record = DB::table('otp_codes')
            ->where('email', $this->normalize($email))
            ->where('purpose', $purpose)
            ->first();

        return $record ? $this->decodePayload($record->payload) : [];
    }

    /**
     * Periksa kode. Sengaja TIDAK menghapus baris apa pun saat gagal, supaya
     * kirim ulang masih bisa memakai payload pendaftaran yang sama.
     *
     * @return array{ok: bool, status: int, message: string, payload: array}
     */
    public function verify(string $email, string $purpose, string $code, string $label = 'Kode OTP'): array
    {
        $email = $this->normalize($email);

        $record = DB::table('otp_codes')
            ->where('email', $email)
            ->where('purpose', $purpose)
            ->first();

        if (! $record) {
            return $this->fail("{$label} tidak ditemukan. Silakan minta kode baru.");
        }

        if ($record->consumed_at !== null) {
            return $this->fail("{$label} sudah dipakai. Silakan minta kode baru.");
        }

        if (now()->greaterThan(Carbon::parse($record->expires_at))) {
            return $this->fail("{$label} sudah kedaluwarsa. Silakan minta kode baru.");
        }

        if ((int) $record->attempts >= self::MAX_ATTEMPTS) {
            return $this->fail('Terlalu banyak percobaan salah. Silakan minta kode baru.', 429);
        }

        if (! Hash::check($code, $record->code_hash)) {
            DB::table('otp_codes')->where('id', $record->id)->increment('attempts');
            $remaining = self::MAX_ATTEMPTS - ((int) $record->attempts + 1);

            return $this->fail(
                $remaining > 0
                    ? "{$label} yang Anda masukkan salah. Sisa percobaan: {$remaining}."
                    : "{$label} yang Anda masukkan salah. Silakan minta kode baru."
            );
        }

        return [
            'ok' => true,
            'status' => 200,
            'message' => 'Kode OTP valid',
            'payload' => $this->decodePayload($record->payload),
        ];
    }

    /**
     * Waktu kedaluwarsa kode aktif (null jika tidak ada / sudah dipakai /
     * kedaluwarsa). Dipakai halaman admin untuk memutuskan menampilkan form
     * kode atau tombol "kirim kode" tanpa membocorkan isi kode.
     */
    public function activeUntil(string $email, string $purpose): ?Carbon
    {
        $record = DB::table('otp_codes')
            ->where('email', $this->normalize($email))
            ->where('purpose', $purpose)
            ->whereNull('consumed_at')
            ->first();

        if (! $record) {
            return null;
        }

        $expiresAt = Carbon::parse($record->expires_at);

        return $expiresAt->isFuture() ? $expiresAt : null;
    }

    /** Hapus kode setelah dipakai — satu kode hanya berlaku sekali. */
    public function consume(string $email, string $purpose): void
    {
        DB::table('otp_codes')
            ->where('email', $this->normalize($email))
            ->where('purpose', $purpose)
            ->delete();
    }

    public function normalize(string $email): string
    {
        return strtolower(trim($email));
    }

    private function fail(string $message, int $status = 400): array
    {
        return ['ok' => false, 'status' => $status, 'message' => $message, 'payload' => []];
    }

    private function decodePayload($raw): array
    {
        if (! $raw) {
            return [];
        }

        $decoded = json_decode((string) $raw, true);

        return is_array($decoded) ? $decoded : [];
    }

    /** Housekeeping: buang kode yang kedaluwarsa lebih dari sehari. */
    private function prune(): void
    {
        DB::table('otp_codes')->where('expires_at', '<', now()->subDay())->delete();
    }
}
