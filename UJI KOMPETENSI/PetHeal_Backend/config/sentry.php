<?php

use Illuminate\Auth\AuthenticationException;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

/*
|--------------------------------------------------------------------------
| Konfigurasi SDK Sentry (backend Laravel)
|--------------------------------------------------------------------------
|
| DSN dibaca dari SENTRY_LARAVEL_DSN. Bila kosong, SDK tidak mengirim apa pun
| dan aplikasi berjalan seperti biasa (tidak ada overhead jaringan).
|
| NILAI RAHASIA TIDAK BOLEH ADA DI SINI. Auth token untuk dashboard monitoring
| berada di config/monitoring.php dan hanya dipakai server-side.
|
| @see https://docs.sentry.io/platforms/php/guides/laravel/configuration/options/
|
*/

$sentryRelease = env('SENTRY_RELEASE');

return [

    // DSN publik (kunci ingest). Bukan credential baca data.
    'dsn' => env('SENTRY_LARAVEL_DSN', env('SENTRY_DSN')),

    // Release dipakai untuk menghubungkan error dengan deploy. Isi dengan SHA
    // commit atau versi rilis (mis. petheal@2026.12.01).
    'release' => $sentryRelease,

    // Sentry memakai APP_ENV bila kosong.
    'environment' => env('SENTRY_ENVIRONMENT'),

    'sample_rate' => env('SENTRY_SAMPLE_RATE') === null ? 1.0 : (float) env('SENTRY_SAMPLE_RATE'),

    // Performance monitoring: 0 = mati (default aman untuk free tier). Nyalakan
    // bertahap, mis. 0.05 (5% request) setelah kuota dipahami.
    'traces_sample_rate' => env('SENTRY_TRACES_SAMPLE_RATE') === null
        ? 0.0
        : (float) env('SENTRY_TRACES_SAMPLE_RATE'),

    'profiles_sample_rate' => env('SENTRY_PROFILES_SAMPLE_RATE') === null
        ? null
        : (float) env('SENTRY_PROFILES_SAMPLE_RATE'),

    // Jangan mengirim PII (IP, email, cookies) secara otomatis. Data klinik
    // dan pemilik hewan tidak boleh meninggalkan server tanpa keputusan sadar.
    'send_default_pii' => false,

    /*
    | Data collection bawaan dimatikan untuk data yang sensitif. Skema ini
    | mengikuti DataCollectionOptions SDK Sentry; nilai yang tidak valid akan
    | membuat boot gagal saat DSN diisi.
    */
    'data_collection' => [
        'user_info' => false,
        'cookies' => ['mode' => 'off'],
        'http_headers' => [
            'request' => ['mode' => 'off'],
            'response' => ['mode' => 'off'],
        ],
        'http_bodies' => [],
        'url_query_params' => ['mode' => 'off'],
        'gen_ai' => ['inputs' => false, 'outputs' => false],
        'database_query_data' => false,
        'queues' => false,
        'stack_frame_variables' => ['mode' => 'off'],
        'frame_context_lines' => 0,
    ],

    /*
    | Exception yang tidak perlu dikirim: kegagalan yang merupakan bagian dari
    | alur normal (validasi, 404, CSRF, autentikasi) hanya akan membanjiri
    | kuota dan menyamarkan error nyata.
    */
    'ignore_exceptions' => [
        AuthenticationException::class,
        ValidationException::class,
        TokenMismatchException::class,
        NotFoundHttpException::class,
        MethodNotAllowedHttpException::class,
        AccessDeniedHttpException::class,
        TooManyRequestsHttpException::class,
    ],

    // Health check dan route internal tidak perlu menjadi transaksi.
    'ignore_transactions' => [
        '/up',
        '/^\/admin\/system-monitoring/',
        // Endpoint polling berfrekuensi tinggi: jangan memenuhi kuota span.
        // Error di route ini tetap dilaporkan.
        '/^\/admin\/notifications\/feed/',
        '/^\/admin\/search/',
        '/^\/(horizon|telescope|_debugbar)(\/|$)/',
    ],

    /*
    | Catatan: hook before_send / before_breadcrumb TIDAK ditulis sebagai
    | closure di sini karena `php artisan config:cache` tidak dapat
    | menyerialkan closure. Penyaringan data dilakukan oleh
    | App\Support\Monitoring\SentrySanitizer yang didaftarkan sebagai global
    | event processor di AppServiceProvider::boot().
    */

    'breadcrumbs' => [
        'logs' => true,
        'cache' => false,
        'livewire' => false,
        'sql_queries' => true,
        // Binding query memuat data pasien (nama hewan, nomor telepon, isi SOAP).
        'sql_bindings' => false,
        'queue_info' => true,
        'command_info' => true,
        'http_client_requests' => true,
        'notifications' => false,
    ],

    'tracing' => [
        'queue_job_transactions' => env('SENTRY_TRACE_QUEUE_ENABLED', false),
        'queue_jobs' => env('SENTRY_TRACE_QUEUE_JOBS_ENABLED', false),
        'sql_queries' => env('SENTRY_TRACE_SQL_QUERIES_ENABLED', true),
        'sql_bindings' => false,
        'sql_origin' => true,
        'sql_origin_threshold_ms' => 250,
        'views' => env('SENTRY_TRACE_VIEWS_ENABLED', false),
        'livewire' => false,
        'http_client_requests' => env('SENTRY_TRACE_HTTP_CLIENT_REQUESTS_ENABLED', true),
        'http_client_requests_origin' => true,
        'http_client_requests_origin_threshold_ms' => 500,
        'cache' => false,
        'redis_commands' => false,
        'redis_origin' => false,
        'notifications' => false,
        'missing_routes' => false,
        'continue_after_response' => true,
        'default_integrations' => true,
        'gen_ai' => false,
        'gen_ai_invoke_agent' => false,
        'gen_ai_chat' => false,
        'gen_ai_execute_tool' => false,
        'gen_ai_embeddings' => false,
        'gen_ai_evaluate' => false,
    ],

];
