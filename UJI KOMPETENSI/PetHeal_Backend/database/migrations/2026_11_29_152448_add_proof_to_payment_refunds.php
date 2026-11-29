<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Bukti transfer refund untuk pembayaran Pet Shop / Midtrans.
     * Booking punya tabel refund sendiri; kolom ini hanya dipakai
     * PaymentRefund agar bukti tidak tercampur dengan data booking.
     */
    public function up(): void
    {
        Schema::table('payment_refunds', function (Blueprint $table) {
            $table->string('proof_path')->nullable()->after('note');
            $table->string('proof_type', 20)->nullable()->after('proof_path');
        });
    }

    public function down(): void
    {
        Schema::table('payment_refunds', function (Blueprint $table) {
            $table->dropColumn(['proof_path', 'proof_type']);
        });
    }
};
