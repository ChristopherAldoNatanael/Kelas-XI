<?php

/*
|--------------------------------------------------------------------------
| Konfigurasi System Monitoring (Sentry)
|--------------------------------------------------------------------------
|
| Berkas ini HANYA berisi konfigurasi untuk integrasi Sentry, baik SDK
| aplikasi (DSN) maupun dashboard Super Admin (Sentry Web API).
|
| Pemisahan credential (penting):
| - `SENTRY_LARAVEL_DSN`  : DSN backend, boleh diketahui publik (hanya kunci
|                           ingest, tidak bisa membaca data).
| - `SENTRY_FRONTEND_DSN` : DSN browser, juga publik. Dipakai untuk
|                           mengirim error JavaScript, bukan untuk membaca.
| - `SENTRY_AUTH_TOKEN`   : token API dengan scope baca (event:read,
|                           project:read, org:read). RAHASIA. Hanya dibaca
|                           server-side oleh App\Services\Monitoring.
|
| DSN bukan pengganti Auth Token. Jangan pernah mengirim token ke browser,
| view, log, atau APK Android.
|
*/

return [

    'sentry' => [

        /*
        | Master switch untuk halaman System Monitoring. Bila false, seluruh
        | request ke Sentry API dimatikan dan halaman menampilkan empty state
        | konfigurasi (bukan error).
        */
        'enabled' => (bool) env('SENTRY_MONITORING_ENABLED', true),

        /*
        | Host API Sentry. Untuk Sentry SaaS: https://sentry.io/api/0
        | Untuk self-hosted sesuaikan dengan domain instalasi.
        */
        'api_base' => rtrim((string) env('SENTRY_API_BASE', 'https://sentry.io/api/0'), '/'),

        /*
        | Token API (Bearer). Dibuat di Sentry → Settings → Auth Tokens.
        | Scope minimum: event:read, project:read, org:read.
        */
        'auth_token' => env('SENTRY_AUTH_TOKEN'),

        'organization' => env('SENTRY_ORG'),
        'project' => env('SENTRY_PROJECT'),

        /*
        | Environment default. Sentry memakai nama environment dari SDK
        | (SENTRY_ENVIRONMENT, atau APP_ENV bila kosong).
        */
        'default_environment' => env('SENTRY_ENVIRONMENT', env('APP_ENV', 'production')),

        /*
        | Environment yang boleh dipilih di dashboard. Daftar terpisah karena
        | UI Sentry tetap menyimpan environment lama (mis. `local`) yang tidak
        | perlu ditampilkan ke Super Admin.
        */
        'environments' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env(
                'SENTRY_MONITORING_ENVIRONMENTS',
                (string) env('SENTRY_ENVIRONMENT', env('APP_ENV', 'production'))
            ))
        ))),

        /*
        | Timeout HTTP (detik) untuk setiap panggilan Sentry API. Dashboard
        | harus tetap cepat walau Sentry lambat: permintaan dibatalkan dan
        | halaman menampilkan status "tidak tersedia", bukan menggantung.
        */
        'timeout' => (int) env('SENTRY_API_TIMEOUT', 6),
        'connect_timeout' => (int) env('SENTRY_API_CONNECT_TIMEOUT', 3),

        /*
        | Cache respons API (detik). Sentry API punya rate limit; dashboard
        | Super Admin dipakai bergantian, jadi cache singkat ini mencegah
        | satu halaman menghasilkan puluhan request. 0 = tanpa cache.
        */
        'cache_ttl' => (int) env('SENTRY_API_CACHE_TTL', 60),
        'cache_prefix' => 'sentry-monitoring',

        /*
        | Jumlah issue per halaman dan batas pemindaian saat menghitung
        | ringkasan status bila Sentry tidak mengirim header total.
        */
        'issue_page_size' => (int) env('SENTRY_ISSUE_PAGE_SIZE', 25),
        'issue_scan_limit' => (int) env('SENTRY_ISSUE_SCAN_LIMIT', 500),

        /*
        | Rentang waktu yang boleh dipilih di UI. Nilai mengikuti format
        | `statsPeriod` Sentry (mis. 24h, 7d, 14d, 30d).
        */
        'stats_periods' => ['24h', '7d', '14d', '30d'],
        'default_stats_period' => env('SENTRY_DEFAULT_STATS_PERIOD', '24h'),

        /*
        | Konfigurasi yang diteruskan ke browser (resources/js/sentry.js).
        | Hanya berisi nilai publik; tidak pernah memuat auth token.
        */
        'frontend' => [
            'dsn' => env('SENTRY_FRONTEND_DSN'),
            'environment' => env('SENTRY_ENVIRONMENT', env('APP_ENV', 'production')),
            'traces_sample_rate' => (float) env('SENTRY_FRONTEND_TRACES_SAMPLE_RATE', 0.05),
            'enabled' => (bool) env('SENTRY_FRONTEND_ENABLED', true),
            // Dipakai sebagai `release` (harus sama dengan backend) supaya
            // error frontend & backend bisa dikorelasikan.
            'release' => env('SENTRY_RELEASE'),
        ],

        /*
        | Release yang dikirim SDK Laravel. Bila kosong, SDK tidak mengirim
        | release dan Sentry memakai "latest".
        */
        'release' => env('SENTRY_RELEASE'),
    ],

];
