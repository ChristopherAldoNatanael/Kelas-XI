<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Cross-Origin Resource Sharing (CORS) — audit C2
    |--------------------------------------------------------------------------
    |
    | Sebelumnya file ini tidak ada, sehingga Laravel memakai bawaan
    | `allowed_origins: ['*']` (situs mana pun boleh memanggil API dari browser).
    |
    | Aplikasi ini adalah klien mobile + panel admin satu domain, jadi CORS
    | dibatasi: hanya origin panel yang diizinkan, dan hanya untuk route web.
    | Klien Android tidak terpengaruh karena bukan browser (tidak mengirim
    | header Origin dan tidak menjalankan preflight).
    |
    */

    'paths' => ['api/*', 'sanctum/csrf-cookie'],

    'allowed_methods' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'],

    'allowed_origins' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('CORS_ALLOWED_ORIGINS', ''))
    ))),

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['Accept', 'Authorization', 'Content-Type', 'Origin', 'X-Requested-With', 'X-Clinic-Slug'],

    'exposed_headers' => [],

    'max_age' => 3600,

    // Token Bearer dikirim eksplisit oleh klien, bukan cookie. Karena itu
    // credentials tidak perlu diizinkan (dan mematikannya mengurangi risiko).
    'supports_credentials' => false,

];
