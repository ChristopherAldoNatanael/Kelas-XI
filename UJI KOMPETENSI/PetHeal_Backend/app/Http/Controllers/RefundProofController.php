<?php

namespace App\Http\Controllers;

use App\Models\BookingRefund;
use App\Models\PaymentRefund;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Menyajikan bukti transfer refund lewat URL bertanda tangan.
 *
 * Bukti transfer memuat nama pemilik, nomor rekening, dan nominal. Karena itu
 * berkas tidak disimpan di disk `public`: tautan `/storage/...` dapat dibuka
 * siapa pun yang mengetahui namanya. Signature berumur pendek (30 menit)
 * dibuat oleh model, sehingga tautan tidak dapat ditebak atau dipakai selamanya.
 */
class RefundProofController extends Controller
{
    public function show(Request $request, string $type, int $id): StreamedResponse
    {
        $refund = match ($type) {
            'booking' => BookingRefund::find($id),
            'petshop' => PaymentRefund::find($id),
            default => null,
        };

        abort_if($refund === null || blank($refund->proof_path), 404);

        $disk = Storage::disk('local');
        abort_unless($disk->exists($refund->proof_path), 404);

        return $disk->response($refund->proof_path, basename($refund->proof_path), [
            'Content-Type' => $disk->mimeType($refund->proof_path) ?: 'application/octet-stream',
            'Cache-Control' => 'private, max-age=0, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
