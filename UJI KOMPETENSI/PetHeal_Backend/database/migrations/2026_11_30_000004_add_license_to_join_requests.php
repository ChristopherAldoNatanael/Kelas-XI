<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Nomor izin klinik diminta sejak pendaftaran (audit P2-4 / C-5).
 *
 * Sebelumnya nomor izin hanya bisa diisi setelah login. Akibatnya klinik bisa
 * menerima puluhan booking dengan `license_number = NULL`, padahal nomor itu
 * tercetak pada kop resume medis.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clinic_join_requests', function (Blueprint $table) {
            if (! Schema::hasColumn('clinic_join_requests', 'requested_license_number')) {
                $table->string('requested_license_number', 100)->nullable()->after('requested_description');
            }
            if (! Schema::hasColumn('clinic_join_requests', 'requested_license_expiry')) {
                $table->date('requested_license_expiry')->nullable()->after('requested_license_number');
            }
        });
    }

    public function down(): void
    {
        Schema::table('clinic_join_requests', function (Blueprint $table) {
            foreach (['requested_license_number', 'requested_license_expiry'] as $column) {
                if (Schema::hasColumn('clinic_join_requests', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
