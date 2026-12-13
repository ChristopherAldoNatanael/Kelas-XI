<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Bank master data + status verifikasi rekening refund.
 *
 * Alasan bank disimpan di tabel, bukan di kode Android: daftar bank berubah
 * (bank digital baru, penggabungan bank) dan aplikasi yang sudah terpasang di
 * pengguna tidak bisa dipaksa update. Dengan tabel + endpoint, daftar bisa
 * diperbarui tanpa rilis APK.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('banks', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 100);
            // Diperlebar karena kategori baru (bumn, swasta_nasional, bpd, …).
            $table->string('type', 24)->default('bank');
            $table->unsignedTinyInteger('digits_min')->default(6);
            $table->unsignedTinyInteger('digits_max')->default(20);
            // Kode bank pada penyedia inquiry (Xendit). Null = belum
            // didukung verifikasi nama otomatis.
            $table->string('provider_code', 30)->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(999);
            $table->timestamps();

            $table->index(['is_active', 'type', 'sort_order']);
        });

        Schema::table('users', function (Blueprint $table) {
            // Kode bank dari tabel `banks`; `refund_bank_name` tetap diisi nama
            // tampilan agar laporan lama tidak berubah.
            $table->string('refund_bank_code', 30)->nullable()->after('refund_bank_name');
            // Nama pemilik menurut bank (hasil verifikasi), terpisah dari nama
            // yang diketik pengguna supaya selisihnya bisa diaudit.
            $table->string('refund_account_verified_name', 150)->nullable()->after('refund_account_holder');
            $table->timestamp('refund_account_verified_at')->nullable()->after('refund_account_verified_name');
        });

        $rows = require database_path('data/indonesian_banks.php');
        $now = now();
        // Berkas data kini memakai nama kolom baru; migrasi ini tetap
        // memetakan ke struktur lama karena migrasi 2026_12_11 yang
        // mengganti nama kolom.
        $insert = array_map(fn (array $bank) => [
            'code' => $bank['code'],
            'name' => $bank['name'],
            'type' => $bank['category'],
            'digits_min' => $bank['account_number_min_length'],
            'digits_max' => $bank['account_number_max_length'],
            'provider_code' => null,
            'is_active' => (bool) $bank['is_active'],
            'sort_order' => $bank['sort_order'],
            'created_at' => $now,
            'updated_at' => $now,
        ], $rows);

        DB::table('banks')->insert($insert);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'refund_bank_code',
                'refund_account_verified_name',
                'refund_account_verified_at',
            ]);
        });

        Schema::dropIfExists('banks');
    }
};
