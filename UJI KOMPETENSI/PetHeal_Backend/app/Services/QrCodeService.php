<?php

namespace App\Services;

use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QROutputInterface;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Throwable;

/**
 * QR code untuk pendaftaran TOTP di halaman aktivasi dua langkah.
 *
 * Ditampilkan supaya admin memindai kode, bukan mengetik 32 karakter base32 —
 * salah ketik atau ikut menempelkan spasi adalah penyebab tersering kode
 * authenticator tidak cocok.
 *
 * Digambar di server (pustaka `chillerlan/php-qrcode` yang sudah ada): kunci
 * TOTP tidak pernah dikirim ke layanan QR pihak ketiga.
 */
class QrCodeService
{
    /** Piksel per modul: tajam di layar biasa/retina, tetap kecil di HTML. */
    private const SCALE = 5;

    /**
     * @return string|null data URI PNG, atau null bila pustaka/GD tidak tersedia
     */
    public function pngDataUri(string $contents): ?string
    {
        if (! class_exists(QRCode::class) || ! function_exists('imagecreatefromstring')) {
            return null;
        }

        try {
            return (new QRCode(new QROptions([
                'outputType' => QROutputInterface::GDIMAGE_PNG,
                // M: tahan sedikit layar kotor/tidak fokus, ukuran tetap wajar.
                'eccLevel' => EccLevel::M,
                'scale' => self::SCALE,
            ])))->render($contents);
        } catch (Throwable $e) {
            // Halaman aktivasi tetap bisa dipakai lewat kunci manual.
            report($e);

            return null;
        }
    }
}
