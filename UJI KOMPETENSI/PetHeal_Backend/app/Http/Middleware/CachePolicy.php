<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Kebijakan cache HTTP untuk seluruh route.
 *
 * Tujuan:
 * 1. Halaman publik boleh di-cache browser/proxy sebentar supaya navigasi
 *    berulang tidak menyentuh PHP/DB sama sekali.
 * 2. Halaman admin, portal dokter, dan API terautentikasi WAJIB `no-store`
 *    agar data medis/pribadi tidak tersimpan di cache browser atau proxy.
 *
 * Middleware ini tidak mengubah isi respons dan tidak berjalan untuk aset
 * statis (aset ditangani CacheStaticAssets / web server).
 */
class CachePolicy
{
    /** path => [max-age, stale-while-revalidate|null] */
    private const PUBLIC_CACHE = [
        '/api/health' => [30, null],
        '/up' => [30, null],
        '/api/payment-methods' => [3600, 600],
        '/api/services' => [300, 60],
        '/api/public' => [60, 120],
        '/klinik' => [120, 300],
        '/privasi' => [3600, 600],
        '/' => [60, 120],
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $request->isMethod('GET') && ! $request->isMethod('HEAD')) {
            return $response;
        }

        // Kebijakan publik selalu menang atas header default Symfony
        // (`no-cache, private`) yang dipasang untuk semua respons.
        $policy = $this->publicPolicy($request);

        if ($policy !== null) {
            [$maxAge, $swr] = $policy;
            $value = 'public, max-age=' . $maxAge;
            if ($swr !== null) {
                $value .= ', stale-while-revalidate=' . $swr;
            }
            $response->headers->set('Cache-Control', $value);

            return $response;
        }

        if ($this->isPrivate($request)) {
            $response->headers->set('Cache-Control', 'no-store, private');
        }

        return $response;
    }

    private function publicPolicy(Request $request): ?array
    {
        $path = '/' . ltrim($request->path(), '/');
        $path = $path === '/' ? '/' : rtrim($path, '/');

        foreach (self::PUBLIC_CACHE as $prefix => $policy) {
            $cleanPrefix = rtrim($prefix, '/');
            if ($cleanPrefix === '') {
                $cleanPrefix = '/';
            }

            if ($path === $cleanPrefix || str_starts_with($path, $cleanPrefix . '/')) {
                return $policy;
            }
        }

        return null;
    }

    private function isPrivate(Request $request): bool
    {
        $path = '/' . ltrim($request->path(), '/');

        foreach (['/admin', '/doctor', '/api', '/akun'] as $prefix) {
            if ($path === $prefix || str_starts_with($path, $prefix . '/')) {
                return true;
            }
        }

        return str_starts_with($path, '/refund-proofs') || str_starts_with($path, '/medical-records');
    }
}
