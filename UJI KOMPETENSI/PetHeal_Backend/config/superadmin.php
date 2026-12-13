<?php

/*
|--------------------------------------------------------------------------
| Pengelolaan akun super admin
|--------------------------------------------------------------------------
|
| Halaman /admin/super-admins adalah pintu paling berharga di aplikasi: siapa
| pun yang berhasil membukanya dapat membuat akun dengan akses penuh ke semua
| klinik. Karena itu halaman tersebut tidak cukup dijaga oleh "sudah login".
|
| Nilai di bawah adalah lapisan tambahan yang berlaku untuk SEMUA permintaan:
|
|  - reauth_ttl_minutes : berapa lama "sesi langkah tambahan" (sandi + kode
|    TOTP yang diketik ulang) tetap dianggap sah. Setelah lewat, halaman
|    terkunci lagi dan meminta verifikasi ulang.
|  - allowed_ips        : daftar IP/CIDR yang boleh membuka halaman. Kosong =
|    semua IP boleh (default untuk demo lokal). Di server produksi isi dengan
|    IP kantor/VPN agar pencurian cookie saja tidak cukup.
|  - min_password_length: panjang kata sandi awal yang dibuat server. Sandi
|    awal selalu dibuat acak, tidak pernah dipilih manusia, dan wajib diganti
|    saat login pertama (password_policy_version = 0).
|  - max_accounts       : batas jumlah akun super admin. Mencegah penumpukan
|    akun "cadangan" yang tidak pernah dipakai.
|  - max_unlock_failures: jumlah salah sandi/TOTP sebelum sesi dikeluarkan.
|
*/

return [
    'reauth_ttl_minutes' => (int) env('SUPERADMIN_REAUTH_TTL', 15),

    'allowed_ips' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('SUPERADMIN_ALLOWED_IPS', ''))
    ))),

    'min_password_length' => max(16, (int) env('SUPERADMIN_MIN_PASSWORD_LENGTH', 20)),

    'max_accounts' => max(1, (int) env('SUPERADMIN_MAX_ACCOUNTS', 10)),

    'max_unlock_failures' => max(3, (int) env('SUPERADMIN_MAX_UNLOCK_FAILURES', 5)),
];
