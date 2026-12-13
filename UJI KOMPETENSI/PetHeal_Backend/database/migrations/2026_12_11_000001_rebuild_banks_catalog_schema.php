<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Katalog bank lokal untuk rekening pengembalian dana.
 *
 * Perubahan struktur:
 * - `type` → `bank_category` (bumn, swasta_nasional, bpd, syariah, asing,
 *   digital, ewallet);
 * - `digits_min`/`digits_max` → `account_number_min_length`/`_max_length`;
 * - tambah `short_name`, `validation_rule_status`, `validation_source`;
 * - hapus `provider_code` karena tidak ada lagi penyedia inquiry eksternal.
 *
 * Data disinkronkan dari `database/data/indonesian_banks.php`. Bank yang tidak
 * ada di berkas dinonaktifkan, bukan dihapus, agar rekening pengguna lama tetap
 * memiliki referensi.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('banks', 'type') && ! Schema::hasColumn('banks', 'bank_category')) {
            Schema::table('banks', function (Blueprint $table) {
                $table->renameColumn('type', 'bank_category');
            });
        }

        // Kolom lama hanya 12 karakter; kategori baru lebih panjang.
        if (Schema::hasColumn('banks', 'bank_category')) {
            Schema::table('banks', function (Blueprint $table) {
                $table->string('bank_category', 24)->change();
            });
        }

        if (Schema::hasColumn('banks', 'digits_min') && ! Schema::hasColumn('banks', 'account_number_min_length')) {
            Schema::table('banks', function (Blueprint $table) {
                $table->renameColumn('digits_min', 'account_number_min_length');
            });
        }

        if (Schema::hasColumn('banks', 'digits_max') && ! Schema::hasColumn('banks', 'account_number_max_length')) {
            Schema::table('banks', function (Blueprint $table) {
                $table->renameColumn('digits_max', 'account_number_max_length');
            });
        }

        Schema::table('banks', function (Blueprint $table) {
            if (! Schema::hasColumn('banks', 'short_name')) {
                $table->string('short_name', 60)->nullable()->after('name');
            }
            if (! Schema::hasColumn('banks', 'validation_rule_status')) {
                // fallback | verified | unverified
                $table->string('validation_rule_status', 20)->default('fallback')->after('account_number_max_length');
            }
            if (! Schema::hasColumn('banks', 'validation_source')) {
                $table->string('validation_source', 255)->nullable()->after('validation_rule_status');
            }
        });

        if (Schema::hasColumn('banks', 'provider_code')) {
            Schema::table('banks', function (Blueprint $table) {
                $table->dropColumn('provider_code');
            });
        }

        $this->syncCatalog();
    }

    public function down(): void
    {
        Schema::table('banks', function (Blueprint $table) {
            $table->string('provider_code', 30)->nullable()->after('account_number_max_length');
        });

        Schema::table('banks', function (Blueprint $table) {
            $table->dropColumn(['short_name', 'validation_rule_status', 'validation_source']);
        });

        if (Schema::hasColumn('banks', 'bank_category')) {
            Schema::table('banks', function (Blueprint $table) {
                $table->renameColumn('bank_category', 'type');
            });
        }

        if (Schema::hasColumn('banks', 'account_number_min_length')) {
            Schema::table('banks', function (Blueprint $table) {
                $table->renameColumn('account_number_min_length', 'digits_min');
                $table->renameColumn('account_number_max_length', 'digits_max');
            });
        }
    }

    private function syncCatalog(): void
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

        DB::table('banks')
            ->whereNotIn('code', array_column($rows, 'code'))
            ->update(['is_active' => false, 'updated_at' => $now]);
    }
};
