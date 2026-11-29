<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ulasan pengalaman klinik (kebersihan, waktu tunggu, pelayanan).
 *
 * Dipisahkan dari `doctor_reviews` karena menilai dokter dan menilai klinik
 * adalah dua hal berbeda. `clinics.rating` tetap agregat dokter; rata-rata
 * pengalaman dihitung dari tabel ini agar tidak saling menimpa.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clinic_experience_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('booking_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('rating');
            $table->text('review')->nullable();
            $table->timestamps();

            $table->index(['clinic_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('clinic_experience_reviews');
    }
};
