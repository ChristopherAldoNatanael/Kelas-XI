<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Memindahkan rekening refund dari rencana Midtrans Iris ke **Bank Account
 * Inquiry** berbasis daftar bank penyedia (sekarang Xendit; nama berkas
 * dipertahankan karena migrasi ini sudah dijalankan di database lokal).
 *
 * Sifat migrasi: menambah & mengganti nama kolom, menyinkronkan master bank,
 * lalu memperbaiki kode bank lama milik pengguna. Tidak ada tabel atau data
 * pengguna yang dihapus.
 */
return new class extends Migration
{
    /**
     * Kode bank versi daftar awal → kode master yang dipakai sekarang.
     * Hanya berisi bank yang namanya sama, bukan tebakan.
     */
    private const CODE_ALIASES = [
        'seabank' => 'kesejahteraan_ekonomi',
        'neo' => 'yudha_bakti',
        'blu' => 'royal',
        'raya' => 'agroniaga',
        'jago' => 'artos',
        'maybank' => 'bii',
        'bsi' => 'bsm',
        'jtrust' => 'mutiara',
        'allo' => 'harda',
        'superbank' => 'super_bank',
        'mnc' => 'mnc_internasional',
        'sahabat' => 'sahabat_sampoerna',
        'index' => 'index_selindo',
        'ina' => 'ina_perdana',
        'mestika' => 'mestika_dharma',
        'sulutgo' => 'sulut',
        'sulteng' => 'sulawesi',
        'sultra' => 'sulawesi_tenggara',
        'sumselbabel' => 'sumsel_dan_babel',
        'nagari' => 'sumatera_barat',
        'jateng' => 'jawa_tengah',
        'jatim' => 'jawa_timur',
        'kaltimtara' => 'kalimantan_timur',
        'kalteng' => 'kalimantan_tengah',
        'kalbar' => 'kalimantan_barat',
        'ntb' => 'nusa_tenggara_barat',
        'dki' => 'dki',
        'bca_syariah' => 'bca_syr',
        'mega_syariah' => 'mega_syr',
        'victoria' => 'victoria_internasional',
        'capital' => 'capital',
    ];

    public function up(): void
    {
        if (Schema::hasColumn('banks', 'iris_code')) {
            Schema::table('banks', function (Blueprint $table) {
                $table->renameColumn('iris_code', 'provider_code');
            });
        }

        Schema::table('users', function (Blueprint $table) {
            // pending | verified | failed | inactive
            $table->string('refund_account_status', 16)->nullable()->after('refund_account_verified_at');
            $table->string('refund_account_provider', 24)->nullable()->after('refund_account_status');
            $table->string('refund_account_provider_ref', 100)->nullable()->after('refund_account_provider');
        });

        $this->syncOfficialBanks();
        $this->remapSavedAccounts();

        DB::table('users')
            ->whereNotNull('refund_account_verified_at')
            ->update(['refund_account_status' => 'verified']);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'refund_account_status',
                'refund_account_provider',
                'refund_account_provider_ref',
            ]);
        });

        if (Schema::hasColumn('banks', 'provider_code')) {
            Schema::table('banks', function (Blueprint $table) {
                $table->renameColumn('provider_code', 'iris_code');
            });
        }
    }

    /** Samakan tabel `banks` dengan master data lokal (idempoten). */
    private function syncOfficialBanks(): void
    {
        $rows = require database_path('data/indonesian_banks.php');
        $now = now();

        foreach ($rows as $bank) {
            DB::table('banks')->updateOrInsert(
                ['code' => $bank['code']],
                [
                    'name' => $bank['name'],
                    'type' => $bank['category'],
                    'digits_min' => $bank['account_number_min_length'],
                    'digits_max' => $bank['account_number_max_length'],
                    'provider_code' => null,
                    'is_active' => (bool) $bank['is_active'],
                    'sort_order' => $bank['sort_order'],
                    'updated_at' => $now,
                    'created_at' => $now,
                ]
            );
        }

        DB::table('banks')
            ->whereNotIn('code', array_column($rows, 'code'))
            ->update(['is_active' => false, 'updated_at' => $now]);
    }

    /** Rekening pengguna yang sudah tersimpan memakai kode lama → kode master. */
    private function remapSavedAccounts(): void
    {
        foreach (self::CODE_ALIASES as $old => $new) {
            if ($old === $new) {
                continue;
            }

            DB::table('users')
                ->where('refund_bank_code', $old)
                ->update(['refund_bank_code' => $new]);
        }

        // Nama bank disegarkan dari master supaya ringkasan tidak menampilkan
        // nama lama setelah kode berubah.
        $names = DB::table('banks')->pluck('name', 'code');

        DB::table('users')
            ->whereNotNull('refund_bank_code')
            ->select('refund_bank_code')
            ->distinct()
            ->pluck('refund_bank_code')
            ->each(function (string $code) use ($names) {
                if ($names->has($code)) {
                    DB::table('users')
                        ->where('refund_bank_code', $code)
                        ->update(['refund_bank_name' => $names[$code]]);
                }
            });
    }
};
