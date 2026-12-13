<?php

/**
 * Rekening pengembalian dana — validasi LOKAL, tanpa API bank.
 *
 * Tidak ada penyedia eksternal, tidak ada biaya, tidak ada panggilan jaringan
 * saat pengguna memvalidasi rekening. Yang diperiksa hanya format angka,
 * panjang sesuai aturan bank di tabel `banks`, nama pemilik, dan konfirmasi
 * kepemilikan.
 *
 * `fallback_min_length`/`fallback_max_length` dipakai saat aturan panjang resmi
 * bank tidak diketahui. Nilainya adalah KEBIJAKAN INTERNAL PetHeal, bukan
 * aturan resmi bank, dan dapat diubah per bank lewat panel admin.
 *
 * PetHeal TIDAK dapat memastikan rekening aktif atau nama pemilik terdaftar di
 * bank. Jangan pernah menampilkan klaim tersebut ke pengguna.
 */
return [

    /** Batas panggilan validasi/penyimpanan per pengguna per menit. */
    'rate_limit_per_minute' => (int) env('REFUND_ACCOUNT_RATE_LIMIT', 30),

    /** Batas cadangan (bukan aturan resmi bank). */
    'fallback_min_length' => (int) env('REFUND_ACCOUNT_FALLBACK_MIN', 6),
    'fallback_max_length' => (int) env('REFUND_ACCOUNT_FALLBACK_MAX', 20),

];
