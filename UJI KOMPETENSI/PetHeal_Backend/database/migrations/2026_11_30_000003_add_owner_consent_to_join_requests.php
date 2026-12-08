<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Persetujuan pemilik klinik untuk permintaan "gabung klinik".
 *
 * Sebelumnya siapa pun bisa mengajukan menjadi `clinic_admin` klinik mana pun
 * dan super admin yang memutuskan — pemilik data (rekam medis, pembayaran)
 * tidak punya suara (audit P0-3). Kolom ini mencatat persetujuan pemilik;
 * akun baru hanya dibuat setelah pemilik menyetujui.
 *
 * Permintaan klinik baru tidak terpengaruh: kliniknya belum ada, jadi tidak
 * ada pemilik yang bisa memberi izin.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clinic_join_requests', function (Blueprint $table) {
            if (! Schema::hasColumn('clinic_join_requests', 'owner_approved_at')) {
                $table->timestamp('owner_approved_at')->nullable()->after('reviewed_at');
            }
            if (! Schema::hasColumn('clinic_join_requests', 'owner_approved_by')) {
                $table->foreignId('owner_approved_by')->nullable()->after('owner_approved_at')
                    ->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('clinic_join_requests', 'owner_note')) {
                $table->text('owner_note')->nullable()->after('owner_approved_by');
            }
        });
    }

    public function down(): void
    {
        Schema::table('clinic_join_requests', function (Blueprint $table) {
            if (Schema::hasColumn('clinic_join_requests', 'owner_approved_by')) {
                $table->dropConstrainedForeignId('owner_approved_by');
            }
            foreach (['owner_approved_at', 'owner_note'] as $column) {
                if (Schema::hasColumn('clinic_join_requests', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
