<?php

namespace App\Services;

use Illuminate\Http\Request;

/**
 * Satu pintu verifikasi manusia (audit A1).
 *
 * Dipakai semua alur (register, login adaptif, login admin/dokter) supaya
 * aturan "provider mana yang aktif" hanya ditulis sekali.
 *
 * Urutan keputusan:
 * 1. Turnstile aktif? → verifikasi token Turnstile.
 * 2. Cloudflare tidak bisa dihubungi DAN fallback diizinkan → coba captcha
 *    mandiri (pengguna tidak terkunci karena gangguan pihak ketiga).
 * 3. Turnstile tidak aktif → captcha mandiri (perilaku lama, tetap didukung).
 */
class HumanVerificationGate
{
    public const PROVIDER_TURNSTILE = 'turnstile';

    public const PROVIDER_NATIVE = 'native';

    public function __construct(
        private readonly TurnstileService $turnstile,
        private readonly CaptchaService $native,
    ) {}

    public function provider(): string
    {
        return $this->turnstile->enabled() ? self::PROVIDER_TURNSTILE : self::PROVIDER_NATIVE;
    }

    /**
     * Konfigurasi untuk klien (dipakai endpoint GET /auth/captcha/config).
     *
     * @return array{provider:string,site_key:?string,native_available:bool,native_fallback:bool}
     */
    public function clientConfig(): array
    {
        return [
            'provider' => $this->provider(),
            'site_key' => $this->turnstile->siteKey(),
            'native_available' => true,
            'native_fallback' => (bool) config('services.turnstile.allow_native_fallback', true),
        ];
    }

    /**
     * Data siap pakai untuk view Blade (widget + jalur cadangan).
     *
     * Soal mandiri selalu diterbitkan: murah (cache 5 menit) dan membuat
     * tautan "verifikasi alternatif" langsung hidup tanpa request tambahan.
     *
     * @return array{captchaMode:string,turnstileSiteKey:?string,captcha:?array,captchaFallback:bool}
     */
    public function viewData(string $purpose): array
    {
        return [
            'captchaMode' => $this->provider(),
            'turnstileSiteKey' => $this->turnstile->siteKey(),
            'captcha' => $this->native->issue($purpose),
            'captchaFallback' => (bool) config('services.turnstile.allow_native_fallback', true),
        ];
    }

    /**
     * @return array{ok:bool,payload:?array}
     *                                       payload = data siap kirim ke klien saat gagal.
     */
    public function verify(Request $request, string $purpose): array
    {
        // Lingkungan uji otomatis tidak bisa menyelesaikan captcha (butuh
        // jaringan Cloudflare / jawaban soal). Matikan lewat
        // HUMAN_VERIFICATION_ENABLED=false di `.env.testing`; di produksi
        // nilai itu ditolak oleh `petheal:security-check`.
        if (! config('security.human_verification_enabled', true)) {
            return ['ok' => true, 'payload' => null];
        }

        $token = $request->input('turnstile_token') ?? $request->input('cf-turnstile-response');
        $hasNativeFields = $request->filled('captcha_id') && $request->filled('captcha_answer');

        if ($this->provider() === self::PROVIDER_TURNSTILE) {
            $result = $this->turnstile->verify(
                is_string($token) ? $token : null,
                $request->ip()
            );

            if ($result['ok']) {
                return ['ok' => true, 'payload' => null];
            }

            $canFallback = (bool) config('services.turnstile.allow_native_fallback', true);

            // Cloudflare tidak tersedia (timeout/5xx) ATAU klien memang memakai
            // jalur alternatif → coba captcha mandiri.
            $shouldTryNative = $hasNativeFields
                && $canFallback
                && in_array($result['reason'], [TurnstileService::REASON_MISSING, TurnstileService::REASON_UNAVAILABLE], true);

            if ($shouldTryNative) {
                $nativeError = $this->native->guard($request, $purpose);
                if ($nativeError === null) {
                    return ['ok' => true, 'payload' => null];
                }

                return ['ok' => false, 'payload' => $this->nativePayload($nativeError)];
            }

            if ($result['reason'] === TurnstileService::REASON_UNAVAILABLE && $canFallback) {
                return [
                    'ok' => false,
                    'payload' => [
                        'code' => 'verification_unavailable',
                        'turnstile' => true,
                        'fallback' => true,
                        'captcha' => $this->native->issue($purpose),
                        'message' => 'Layanan verifikasi sedang gangguan. Selesaikan verifikasi alternatif di bawah.',
                    ],
                ];
            }

            return [
                'ok' => false,
                'payload' => [
                    'code' => 'turnstile_invalid',
                    'turnstile' => true,
                    'fallback' => $canFallback,
                    'message' => $result['reason'] === TurnstileService::REASON_MISSING
                        ? 'Selesaikan verifikasi keamanan terlebih dahulu.'
                        : 'Verifikasi keamanan tidak valid atau sudah kedaluwarsa. Muat ulang lalu coba lagi.',
                ],
            ];
        }

        // Provider mandiri: perilaku lama, tetap didukung penuh.
        $nativeError = $this->native->guard($request, $purpose);

        if ($nativeError === null) {
            return ['ok' => true, 'payload' => null];
        }

        return ['ok' => false, 'payload' => $this->nativePayload($nativeError)];
    }

    private function nativePayload(array $error): array
    {
        return [
            'code' => 'captcha_invalid',
            'native' => true,
            'captcha' => $error['captcha'],
            'message' => $error['message'],
        ];
    }
}
