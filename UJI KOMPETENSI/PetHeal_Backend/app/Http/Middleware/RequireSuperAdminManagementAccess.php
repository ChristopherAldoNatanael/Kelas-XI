<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\SuperAdminManagementService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * Penjaga halaman pengelolaan akun super admin (/admin/super-admins).
 *
 * Berlapis dan sengaja "gagal tertutup" (fail closed):
 *
 *  1. Bukan `super_admin` → **404**, bukan 403. Halaman ini tidak boleh
 *     mengumumkan keberadaannya kepada akun klinik/dokter yang sesinya bocor.
 *  2. Akun nonaktif → sesi dihancurkan.
 *  3. Permintaan pengubah data wajib same-origin (tolak `Sec-Fetch-Site:
 *     cross-site` dan Origin/Referer host lain). CSRF token tetap wajib.
 *  4. Daftar IP/CIDR opsional (`SUPERADMIN_ALLOWED_IPS`) → hanya jaringan
 *     kantor/VPN yang boleh membuka.
 *  5. 2FA wajib sudah aktif. Tanpa TOTP, akun tidak boleh mengelola super admin
 *     lain walau sandinya benar.
 *  6. "Langkah tambahan" (sandi + kode TOTP diketik ulang) harus masih segar;
 *     kalau lewat TTL, halaman terkunci lagi.
 *  7. Respons tidak boleh di-cache (no-store) dan tidak boleh diindeks.
 */
class RequireSuperAdminManagementAccess
{
    public function __construct(private readonly SuperAdminManagementService $service) {}

    public function handle(Request $request, Closure $next): Response
    {
        /** @var User|null $user */
        $user = $request->user();

        if (! $user || $user->role !== 'super_admin') {
            abort(404);
        }

        if ($user->disabled_at !== null) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            abort(404);
        }

        if (! $request->isMethodSafe() && ! $this->sameOrigin($request)) {
            $this->service->logDenied($user, 'super_admin.management.denied', 'origin_mismatch');

            abort(403, 'Permintaan ditolak: asal permintaan tidak dikenal.');
        }

        if (! $this->ipAllowed($request)) {
            $this->service->logDenied($user, 'super_admin.management.denied', 'ip_not_allowed', [
                'ip' => $request->ip(),
            ]);

            abort(403, 'Halaman ini hanya dapat dibuka dari jaringan yang diizinkan.');
        }

        if ($user->two_factor_confirmed_at === null || ! $user->two_factor_secret) {
            $this->service->logDenied($user, 'super_admin.management.denied', 'two_factor_required');

            abort(403, 'Aktifkan verifikasi dua faktor pada akun ini sebelum mengelola super admin.');
        }

        if (! $this->service->isUnlocked($request)) {
            if ($request->expectsJson()) {
                abort(403, 'Sesi pengelolaan terkunci. Buka kuncinya terlebih dahulu.');
            }

            $this->service->logDenied($user, 'super_admin.management.denied', 'step_up_required');

            return redirect()->route('admin.super-admins.unlock');
        }

        $response = $next($request);

        $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, private');
        $response->headers->set('Pragma', 'no-cache');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow, noarchive');
        $response->headers->set('Referrer-Policy', 'same-origin');

        return $response;
    }

    /**
     * Origin/Referer harus menunjuk host yang sama. Permintaan tanpa keduanya
     * (CLI, beberapa klien API) tetap lolos ke pemeriksaan CSRF Laravel.
     */
    private function sameOrigin(Request $request): bool
    {
        $fetchSite = strtolower((string) $request->headers->get('Sec-Fetch-Site', ''));

        if ($fetchSite === 'cross-site') {
            return false;
        }

        $origin = $request->headers->get('Origin') ?: $request->headers->get('Referer');

        if (! $origin) {
            return true;
        }

        $host = parse_url($origin, PHP_URL_HOST);

        return is_string($host) && strcasecmp($host, $request->getHost()) === 0;
    }

    private function ipAllowed(Request $request): bool
    {
        $allowed = (array) config('superadmin.allowed_ips', []);

        if ($allowed === []) {
            return true;
        }

        $ip = (string) $request->ip();

        return $ip !== '' && IpUtils::checkIp($ip, $allowed);
    }
}
