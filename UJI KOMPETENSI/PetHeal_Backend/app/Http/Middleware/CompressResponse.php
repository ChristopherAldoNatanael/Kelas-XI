<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Kompresi respons teks dengan gzip bila klien mendukung.
 *
 * Sebelumnya hanya JSON API. Halaman admin memuat HTML 150-170 KB dan ikut
 * dikirim tanpa kompresi saat aplikasi dijalankan lewat `php artisan serve`
 * atau tunnel yang tidak memasang mod_deflate. Gzip level 5 memotong ukuran
 * itu sekitar 80% dengan biaya CPU 1-3 ms per request.
 *
 * Yang tidak disentuh:
 * - respons yang sudah dikompres (Apache/nginx) -> tidak dobel,
 * - SSE (`text/event-stream`) dan file biner,
 * - respons non-2xx (halaman error tetap apa adanya).
 */
class CompressResponse
{
    private const MIN_BYTES = 1024;

    private const COMPRESSIBLE = [
        'text/html',
        'text/plain',
        'text/css',
        'text/xml',
        'application/json',
        'application/javascript',
        'application/xml',
        'image/svg+xml',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($response instanceof BinaryFileResponse || $response instanceof StreamedResponse) {
            return $response;
        }

        if (! $request->isMethod('GET') && ! $request->isMethod('HEAD')) {
            return $response;
        }

        if (! str_contains(strtolower((string) $request->header('Accept-Encoding', '')), 'gzip')) {
            return $response;
        }

        if ((int) $response->getStatusCode() !== 200) {
            return $response;
        }

        if ($response->headers->has('Content-Encoding')) {
            return $response;
        }

        $contentType = strtolower((string) $response->headers->get('Content-Type', ''));

        if ($contentType === '' || ! $this->isCompressible($contentType)) {
            return $response;
        }

        $content = (string) $response->getContent();

        if (strlen($content) < self::MIN_BYTES || ! function_exists('gzencode')) {
            return $response;
        }

        $compressed = gzencode($content, 5);

        if ($compressed === false) {
            return $response;
        }

        $response->setContent($compressed);
        $response->headers->set('Content-Encoding', 'gzip');
        $response->headers->set('Content-Length', (string) strlen($compressed));
        $response->headers->set('Vary', 'Accept-Encoding', false);

        return $response;
    }

    private function isCompressible(string $contentType): bool
    {
        foreach (self::COMPRESSIBLE as $type) {
            if (str_contains($contentType, $type)) {
                return true;
            }
        }

        return false;
    }
}
