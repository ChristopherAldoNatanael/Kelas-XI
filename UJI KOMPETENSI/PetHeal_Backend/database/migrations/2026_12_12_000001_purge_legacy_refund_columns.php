<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Membersihkan kolom rekening versi lama di tabel `users`.
 *
 * Nomor rekening sekarang tinggal di `user_refund_accounts` dan disimpan
 * terenkripsi (cast `encrypted` di model). Kolom `users.refund_account_number`
 * masih plaintext dari versi sebelumnya, jadi isinya dikosongkan setelah
 * dipastikan pengguna tersebut sudah punya salinan di tabel baru.
 *
 * Aturan penting:
 * - Hanya baris yang SUDAH punya rekening di `user_refund_accounts` yang
 *   dibersihkan. Pengguna yang gagal dimigrasikan (mis. banknya tidak ada di
 *   katalog) dibiarkan utuh supaya tidak ada data yang hilang.
 * - `refund_bank_code`, `refund_account_verified_name`, dan
 *   `refund_account_verified_at` TIDAK disentuh: itu jejak audit, bukan nomor
 *   rekening.
 * - Migrasi ini tidak bisa dibatalkan (isi lama tidak disimpan), dan itu
 *   memang tujuannya: data sensitif tidak boleh tertinggal dalam dua bentuk.
 */
return new class extends Migration
{
    public function up(): void
    {
        $hasMigratedCopy = function ($query) {
            $query->select(DB::raw('1'))
                ->from('user_refund_accounts')
                ->whereColumn('user_refund_accounts.user_id', 'users.id');
        };

        DB::table('users')
            ->where(function ($query) {
                $query->where(function ($inner) {
                    $inner->whereNotNull('refund_account_number')
                        ->where('refund_account_number', '!=', '');
                })->orWhere(function ($inner) {
                    $inner->whereNotNull('refund_bank_name')
                        ->where('refund_bank_name', '!=', '');
                });
            })
            ->whereExists($hasMigratedCopy)
            ->update([
                'refund_account_number' => null,
                'refund_bank_name' => null,
                'refund_account_holder' => null,
            ]);
    }

    public function down(): void
    {
        // Sengaja kosong: nomor rekening plaintext tidak dipulihkan.
    }
};
