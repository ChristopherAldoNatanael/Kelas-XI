<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Rekening tujuan pengembalian dana.
     *
     * Dipakai admin saat mencatat refund transfer. Dipisahkan dari data
     * pembayaran agar pemilik dapat memperbarui tanpa mengubah profil lain.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('refund_bank_name', 100)->nullable()->after('phone');
            $table->string('refund_account_number', 50)->nullable()->after('refund_bank_name');
            $table->string('refund_account_holder', 150)->nullable()->after('refund_account_number');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'refund_bank_name',
                'refund_account_number',
                'refund_account_holder',
            ]);
        });
    }
};
