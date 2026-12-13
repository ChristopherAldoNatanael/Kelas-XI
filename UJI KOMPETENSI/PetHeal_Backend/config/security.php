<?php

return [
    /*
    | Verifikasi manusia (Turnstile / captcha mandiri) dapat dimatikan HANYA
    | untuk lingkungan pengujian otomatis. `.env.testing` menyetelnya false
    | supaya 776 test tidak bergantung jaringan Cloudflare. Di produksi nilai
    | ini wajib true; `petheal:security-check` akan menandainya FATAL bila
    | dimatikan di luar environment testing/local.
    */
    'human_verification_enabled' => (bool) env('HUMAN_VERIFICATION_ENABLED', true),
    /*
    | Panel masih memiliki script inline (Blade) dan memuat font/peta/frame
    | pembayaran eksternal. Karena itu CSP dikirim sebagai report-only sampai
    | inline script dipindahkan ke bundle. Set false untuk enforcement.
    */
    'csp_report_only' => (bool) env('SECURITY_CSP_REPORT_ONLY', true),

    'csp' => env(
        'SECURITY_CSP',
        "default-src 'self'; "
        ."base-uri 'self'; "
        ."object-src 'none'; "
        ."frame-ancestors 'self'; "
        ."form-action 'self'; "
        // Cloudflare Turnstile wajib diizinkan di sini: skrip widget, iframe
        // tantangan, dan panggilan siteverify dari browser. Tanpa entri ini CSP
        // (saat mulai ditegakkan) akan mematikan verifikasi manusia.
        ."script-src 'self' 'unsafe-inline' https://app.midtrans.com https://app.sandbox.midtrans.com https://challenges.cloudflare.com; "
        ."style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; "
        ."font-src 'self' data: https://fonts.gstatic.com; "
        ."img-src 'self' data: blob: https:; "
        ."connect-src 'self' https:; "
        ."frame-src 'self' https://app.midtrans.com https://app.sandbox.midtrans.com https://challenges.cloudflare.com;"
    ),
];
