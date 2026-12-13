<?php

$midtransIsProduction = filter_var(env('MIDTRANS_IS_PRODUCTION', false), FILTER_VALIDATE_BOOLEAN);

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Firebase Configuration
    |--------------------------------------------------------------------------
    | FCM V1 API uses Service Account JSON (not legacy server key)
    |--------------------------------------------------------------------------
    */
    'firebase' => [
        'project_id' => env('FIREBASE_PROJECT_ID', 'petheal-d8c3d'),
        'credentials' => env('FIREBASE_CREDENTIALS', storage_path('app/firebase-service-account.json')),
        // Toleransi selisih jam (detik) saat verifikasi ID token.
        // Tanpa leeway, token dengan iat "di masa depan" beberapa detik
        // (jam HP > jam server) gagal → login Google 401.
        'token_leeway' => env('FIREBASE_TOKEN_LEEWAY', 60),
    ],

    /*
    |--------------------------------------------------------------------------
    | FCM (Firebase Cloud Messaging) Configuration
    |--------------------------------------------------------------------------
    | NOTE: This project uses the FCM V1 API with Service Account JWT
    | authentication (`services.firebase.credentials`). There is deliberately
    | no legacy server key: the FCM legacy API is shut down and the key was
    | never read by FCMService.
    |--------------------------------------------------------------------------
    */
    'fcm' => [
        'sender_id' => env('FCM_SENDER_ID'),      // Used for Android client-side registration
        'project_id' => env('FIREBASE_PROJECT_ID', 'petheal-d8c3d'),
        // Kirim notifikasi lewat antrian (`jobs`) alih-alih di dalam request.
        // Hanya aktifkan bila worker benar-benar berjalan (`start-queue.bat`),
        // kalau tidak notifikasi akan menumpuk tanpa terkirim.
        'queue' => env('FCM_QUEUE', false),
    ],

    /*
    |--------------------------------------------------------------------------
    | Midtrans Configuration
    |--------------------------------------------------------------------------
    */
    'midtrans' => [
        'server_key' => env('MIDTRANS_SERVER_KEY'),
        'client_key' => env('MIDTRANS_CLIENT_KEY'),
        'is_production' => filter_var(env('MIDTRANS_IS_PRODUCTION', false), FILTER_VALIDATE_BOOLEAN),
        'snap_url' => filter_var(env('MIDTRANS_IS_PRODUCTION', false), FILTER_VALIDATE_BOOLEAN)
            ? 'https://app.midtrans.com/snap/v1/transactions'
            : 'https://app.sandbox.midtrans.com/snap/v1/transactions',
        'api_url' => filter_var(env('MIDTRANS_IS_PRODUCTION', false), FILTER_VALIDATE_BOOLEAN)
            ? 'https://api.midtrans.com/v2'
            : 'https://api.sandbox.midtrans.com/v2',

        // Environment logis untuk snapshot transaksi & gating merchant klinik.
        'environment' => $midtransIsProduction ? 'production' : 'sandbox',

        /*
         * Akun Midtrans Pusat (fallback).
         *
         * Kredensial TIDAK diisi dari database dan tidak dapat diubah oleh
         * Clinic Admin. Nilai lama MIDTRANS_SERVER_KEY / MIDTRANS_CLIENT_KEY
         * tetap dipakai sebagai default supaya instalasi yang sudah berjalan
         * tidak putus.
         */
        'central' => [
            'sandbox' => [
                'merchant_id' => env('MIDTRANS_CENTRAL_SANDBOX_MERCHANT_ID', env('MIDTRANS_MERCHANT_ID')),
                'client_key' => env('MIDTRANS_CENTRAL_SANDBOX_CLIENT_KEY', env('MIDTRANS_CLIENT_KEY')),
                'server_key' => env('MIDTRANS_CENTRAL_SANDBOX_SERVER_KEY', env('MIDTRANS_SERVER_KEY')),
            ],
            'production' => [
                'merchant_id' => env('MIDTRANS_CENTRAL_PRODUCTION_MERCHANT_ID', env('MIDTRANS_MERCHANT_ID')),
                'client_key' => env('MIDTRANS_CENTRAL_PRODUCTION_CLIENT_KEY', env('MIDTRANS_CLIENT_KEY')),
                'server_key' => env('MIDTRANS_CENTRAL_PRODUCTION_SERVER_KEY', env('MIDTRANS_SERVER_KEY')),
            ],
        ],

        /*
         * Fallback ke akun pusat HANYA untuk klinik yang belum pernah
         * mengonfigurasi pembayaran online. Default: aktif di sandbox,
         * nonaktif di production (butuh persetujuan eksplisit).
         */
        'central_fallback' => [
            'enabled' => filter_var(
                env('MIDTRANS_CENTRAL_FALLBACK_ENABLED', ! $midtransIsProduction),
                FILTER_VALIDATE_BOOLEAN
            ),
            'production_approved' => filter_var(
                env('MIDTRANS_CENTRAL_FALLBACK_PRODUCTION_APPROVED', false),
                FILTER_VALIDATE_BOOLEAN
            ),
        ],

        /*
         * Midtrans Partner Solutions.
         *
         * Default NONAKTIF. Pembayaran online Pet Shop hanya dibuat bila
         * partner mode aktif DAN merchant klinik berstatus active+verified.
         * Kredensial partner TIDAK PERNAH dikirim ke Android.
         */
        'partner' => [
            'enabled' => filter_var(env('MIDTRANS_PARTNER_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
            'partner_id' => env('MIDTRANS_PARTNER_ID'),
            'server_key' => env('MIDTRANS_PARTNER_SERVER_KEY'),
            'client_key' => env('MIDTRANS_PARTNER_CLIENT_KEY'),
            'platform_merchant_id' => env('MIDTRANS_PARTNER_MERCHANT_ID'),
            // Pembagian dana (komisi platform) per transaksi. Hanya boleh
            // diaktifkan setelah Midtrans Partner menyetujui split untuk
            // merchant tersebut — bila belum, Snap akan menolak transaksi.
            'split_enabled' => filter_var(env('MIDTRANS_SPLIT_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
            'snap_url' => env('MIDTRANS_PARTNER_SNAP_URL') ?: (filter_var(env('MIDTRANS_IS_PRODUCTION', false), FILTER_VALIDATE_BOOLEAN)
                ? 'https://app.midtrans.com/snap/v1/transactions'
                : 'https://app.sandbox.midtrans.com/snap/v1/transactions'),
            'api_url' => env('MIDTRANS_PARTNER_API_URL') ?: (filter_var(env('MIDTRANS_IS_PRODUCTION', false), FILTER_VALIDATE_BOOLEAN)
                ? 'https://api.midtrans.com/v2'
                : 'https://api.sandbox.midtrans.com/v2'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Brevo (pembacaan statistik pengiriman email verifikasi)
    |--------------------------------------------------------------------------
    |
    | Hanya untuk `php artisan petheal:brevo-events`. Pengiriman email tetap
    | memakai SMTP relay (BREVO_SMTP_*). Kunci API berbeda dari SMTP key.
    |
    */

    'brevo' => [
        'key' => env('BREVO_API_KEY'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Cloudflare Turnstile — verifikasi manusia (audit A1)
    |--------------------------------------------------------------------------
    |
    | Diisi → aplikasi memakai Turnstile sebagai verifikasi utama.
    | Kosong → otomatis kembali ke captcha mandiri (CaptchaService), sehingga
    | pendaftaran tetap bisa dilakukan di lingkungan demo tanpa domain tetap.
    |
    | Kunci uji resmi Cloudflare (aman untuk lokal/CI):
    |   site key 1x00000000000000000000AA (selalu lolos, tampil)
    |   secret   1x0000000000000000000000000000000AA (selalu lolos)
    |
    */
    'turnstile' => [
        'site_key' => env('TURNSTILE_SITE_KEY'),
        'secret' => env('TURNSTILE_SECRET_KEY'),
        'verify_url' => env('TURNSTILE_VERIFY_URL', 'https://challenges.cloudflare.com/turnstile/v0/siteverify'),
        'timeout' => (int) env('TURNSTILE_TIMEOUT', 2),

        // Bila Cloudflare tidak bisa dihubungi, izinkan captcha mandiri agar
        // pengguna tidak terkunci karena gangguan pihak ketiga.
        'allow_native_fallback' => (bool) env('TURNSTILE_ALLOW_NATIVE_FALLBACK', true),

        // Kunci uji resmi Cloudflare (1x../2x../3x..) selalu menampilkan banner
        // "hanya untuk pengujian" di widget dan tidak memverifikasi apa pun.
        // Default: ditolak, apa pun environment-nya.
        'allow_test_keys' => (bool) env('TURNSTILE_ALLOW_TEST_KEYS', false),

        // Hostname tempat token Turnstile diterbitkan. Kosong = host request +
        // host APP_URL/ASSET_URL (lokal, ngrok, dan domain produksi sekaligus).
        // Isi eksplisit bila aplikasi dilayani lewat beberapa domain.
        'allowed_hostnames' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('TURNSTILE_ALLOWED_HOSTNAMES', ''))
        ))),

        // Aksi widget tambahan yang tetap dianggap sah. `auth` dipakai widget
        // Turnstile aplikasi Android (ui/components/TurnstileBox.kt).
        'extra_actions' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('TURNSTILE_EXTRA_ACTIONS', 'auth'))
        ))),
    ],

];
