<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Permintaan pembatalan rekam medis dari dokter.
 *
 * Dokter tidak diberi hak membatalkan rekam medis (kewenangan admin, terikat
 * aturan legal hold). Yang dibutuhkan hanyalah jalur "ajukan pembatalan":
 * dokter menulis alasan, admin meninjau lalu memakai tombol void yang sudah
 * ada. Kolom di sini menyimpan usulan tersebut sehingga tidak hilang.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('medical_records', function (Blueprint $table) {
            $table->timestamp('void_requested_at')->nullable()->after('voided_by');
            $table->unsignedBigInteger('void_requested_by')->nullable()->after('void_requested_at');
            $table->string('void_request_reason', 500)->nullable()->after('void_requested_by');
        });
    }

    public function down(): void
    {
        Schema::table('medical_records', function (Blueprint $table) {
            $table->dropColumn(['void_requested_at', 'void_requested_by', 'void_request_reason']);
        });
    }
};
