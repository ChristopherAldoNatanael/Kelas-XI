<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Izin caregiver per hewan.
 *
 * Caregiver BUKAN role akun. Satu akun dapat menjadi pemilik hewan sendiri
 * sekaligus pengasuh hewan orang lain. Karena itu izin disimpan sebagai relasi
 * (pet_id + user_id), bukan kolom role di tabel users.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pet_caregivers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pet_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('permission', 32)->default('schedule_only');
            $table->string('status', 20)->default('invited');
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->unique(['pet_id', 'user_id']);
            $table->index(['user_id', 'status']);
            $table->index(['pet_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pet_caregivers');
    }
};
