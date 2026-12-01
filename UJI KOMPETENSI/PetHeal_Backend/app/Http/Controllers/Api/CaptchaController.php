<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\CaptchaService;
use App\Services\HumanVerificationGate;
use Illuminate\Http\JsonResponse;

/**
 * Penerbit soal captcha (audit A1).
 *
 * Endpoint dipisah dari endpoint aksi supaya soal bisa dimuat lebih awal:
 * pengguna langsung melihat soal saat form terbuka, bukan setelah menekan
 * tombol kirim.
 */
class CaptchaController extends Controller
{
    public function __construct(
        private readonly CaptchaService $captcha,
        private readonly HumanVerificationGate $gate,
    ) {
    }

    /**
     * Provider verifikasi yang aktif + site key Turnstile (bila ada).
     * Klien memutuskan mau merender widget Turnstile atau captcha mandiri.
     */
    public function config(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $this->gate->clientConfig(),
        ]);
    }

    public function show(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $this->captcha->issue('generic'),
        ]);
    }
}
