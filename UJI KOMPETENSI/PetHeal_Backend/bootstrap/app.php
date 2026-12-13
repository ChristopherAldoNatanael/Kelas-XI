<?php

use App\Http\Middleware\AdminAuth;
use App\Http\Middleware\CachePolicy;
use App\Http\Middleware\CacheStaticAssets;
use App\Http\Middleware\CompressResponse;
use App\Http\Middleware\DoctorAuth;
use App\Http\Middleware\EnsureSuperAdmin;
use App\Http\Middleware\RequireSuperAdminManagementAccess;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use App\Http\Middleware\UseRequestAssetOrigin;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Sentry\Laravel\Integration;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Backend berjalan di belakang reverse proxy (ngrok) yang mengakhiri TLS,
        // sehingga request dari browser sebenarnya HTTPS tetapi PHP hanya melihat
        // HTTP. Tanpa ini route()/url() menghasilkan http://... dan Chrome
        // menampilkan "informasi yang akan dikirim tidak aman" setiap submit form.
        //
        // Daftar proxy yang dipercaya TIDAK lagi `*`. Header X-Forwarded-* dipakai
        // sebagai sumber `$request->ip()`, dan IP itu menjadi kunci rate limiter
        // (login/OTP/webhook) sekaligus isi audit_logs. Dengan `*`, siapa pun bisa
        // memalsukan IP lewat satu header dan melewati seluruh batas tersebut.
        // Default sekarang hanya loopback: agent ngrok/nginx di mesin yang sama
        // tetap terdeteksi benar, sedangkan request langsung dari internet tidak.
        // Untuk deployment dengan load balancer, isi TRUSTED_PROXIES di .env
        // dengan daftar CIDR/IP proxy (dipisah koma).
        $configuredProxies = array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('TRUSTED_PROXIES', ''))
        )));

        $middleware->trustProxies(
            at: $configuredProxies !== [] ? $configuredProxies : ['127.0.0.1', '::1'],
            headers: Request::HEADER_X_FORWARDED_FOR
                | Request::HEADER_X_FORWARDED_HOST
                | Request::HEADER_X_FORWARDED_PORT
                | Request::HEADER_X_FORWARDED_PROTO
        );

        // Register custom middleware aliases
        $middleware->alias([
            'admin.auth' => AdminAuth::class,
            'doctor.auth' => DoctorAuth::class,
            'super_admin' => EnsureSuperAdmin::class,
            'superadmin.management' => RequireSuperAdminManagementAccess::class,
        ]);

        // Add locale middleware to web group
        $middleware->web(prepend: [
            SetLocale::class,
        ]);

        // Kompresi gzip untuk HTML/JSON/CSS/SVG (Android OkHttp otomatis
        // men-decompress). Global agar halaman web ikut ringan.
        $middleware->append(CompressResponse::class);

        // Selaraskan origin aset dengan host request saat ASSET_URL masih
        // menunjuk loopback (mis. dibuka lewat ngrok).
        $middleware->append(UseRequestAssetOrigin::class);
        $middleware->append(CacheStaticAssets::class);
        $middleware->append(SecurityHeaders::class);
        $middleware->append(CachePolicy::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Sentry: laporkan exception yang tidak tertangani. Bila SENTRY_LARAVEL_DSN
        // kosong, SDK tidak melakukan apa pun (tanpa overhead jaringan).
        Integration::handles($exceptions);

        // Midtrans Server Key tidak boleh ikut ter-flash ke session saat
        // validasi form gagal (mis. Merchant ID salah format).
        $exceptions->dontFlash(['server_key']);

        // PHASE 2 (contract freeze): single canonical 401 for all API auth
        // failures. Behavior unchanged (still 401); only the message text is
        // unified. Android branches on status code, never on this string.
        $exceptions->render(function (AuthenticationException $e, $request) {
            if ($request->is('api/*')) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthenticated.',
                ], 401);
            }

            return null;
        });
        // PHASE 2: canonical validation envelope. Laravel default is
        // {message, errors} without `success`; Android enveloped guards treat
        // it the same, but the frozen contract guarantees `success: false`.
        // Shape of message/errors is Laravel-standard (additive `success`).
        $exceptions->render(function (ValidationException $e, $request) {
            if ($request->is('api/*')) {
                return response()->json([
                    'success' => false,
                    'message' => $e->getMessage(),
                    'errors' => $e->errors(),
                ], 422);
            }

            return null;
        });
        // PHASE 2: canonical 404 envelope for model/route misses on API
        // (findOrFail paths previously leaked framework HTML/JSON shapes).
        $exceptions->render(function (NotFoundHttpException $e, $request) {
            if ($request->is('api/*')) {
                return response()->json([
                    'success' => false,
                    'message' => 'Resource not found.',
                ], 404);
            }

            return null;
        });
        $exceptions->render(function (ModelNotFoundException $e, $request) {
            if ($request->is('api/*')) {
                return response()->json([
                    'success' => false,
                    'message' => 'Resource not found.',
                ], 404);
            }

            return null;
        });
        // PHASE 3 (E-01): sanitize 500s on API. Several controllers echo
        // $e->getMessage() (SQLSTATE/paths) and APP_DEBUG may be true behind
        // a public URL. Generic envelope here; details stay server-side logs.
        // Sub-500 HTTP exceptions (405/429/...) pass through untouched.
        $exceptions->render(function (Throwable $e, $request) {
            if (! $request->is('api/*')) {
                return null;
            }
            if ($e instanceof HttpExceptionInterface
                && $e->getStatusCode() < 500) {
                return null;
            }

            return response()->json([
                'success' => false,
                'message' => 'Internal server error.',
            ], 500);
        });
    })
    ->create();
