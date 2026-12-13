<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Menyamakan tabel `banks` dengan `database/data/indonesian_banks.php`.
 *
 * Idempoten: bank yang sudah ada diperbarui, yang baru ditambahkan, dan bank
 * yang dihapus dari berkas data dinonaktifkan (bukan dihapus) agar rekening
 * pengguna lama tidak kehilangan referensi.
 */
class BankSeeder extends Seeder
{
    public function run(): void
    {
        $rows = require database_path('data/indonesian_banks.php');
        $now = now();

        foreach ($rows as $bank) {
            DB::table('banks')->updateOrInsert(
                ['code' => $bank['code']],
                [
                    'name' => $bank['name'],
                    'short_name' => $bank['short_name'],
                    'bank_category' => $bank['category'],
                    'account_number_min_length' => $bank['account_number_min_length'],
                    'account_number_max_length' => $bank['account_number_max_length'],
                    'validation_rule_status' => $bank['validation_rule_status'],
                    'validation_source' => $bank['validation_source'],
                    'is_active' => (bool) $bank['is_active'],
                    'sort_order' => $bank['sort_order'],
                    'updated_at' => $now,
                    'created_at' => $now,
                ]
            );
        }

        $codes = array_column($rows, 'code');

        DB::table('banks')
            ->whereNotIn('code', $codes)
            ->update(['is_active' => false, 'updated_at' => $now]);
    }
}
