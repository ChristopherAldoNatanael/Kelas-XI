<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Panjang slot booking per klinik (audit P2-7).
 *
 * Sebelumnya 30 menit di-hardcode di DoctorScheduleService, sehingga klinik
 * vaksinasi cepat dan klinik operasi dipaksa memakai panjang slot yang sama.
 * Default 30 mempertahankan perilaku lama; nilai di luar 10–60 menit ditolak
 * saat penyimpanan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clinics', function (Blueprint $table) {
            if (! Schema::hasColumn('clinics', 'slot_interval_minutes')) {
                $table->unsignedSmallInteger('slot_interval_minutes')->default(30)->after('operating_days');
            }
        });
    }

    public function down(): void
    {
        Schema::table('clinics', function (Blueprint $table) {
            if (Schema::hasColumn('clinics', 'slot_interval_minutes')) {
                $table->dropColumn('slot_interval_minutes');
            }
        });
    }
};
