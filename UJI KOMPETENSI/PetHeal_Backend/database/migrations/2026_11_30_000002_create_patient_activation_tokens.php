<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Token aktivasi akun pasien hasil walk-in.
 *
 * Walk-in pasien baru membuat akun dengan email acak `walkin.xxx@petheal.local`
 * sehingga pasien tidak pernah bisa login, dan riwayat medisnya akan terbelah
 * bila ia mendaftar sendiri dengan email asli (audit P2-14). Token ini
 * memungkinkan staf mengirim satu tautan; pasien mengisi email asli + kata
 * sandi, lalu akun yang sama dipakai seterusnya.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('patient_activation_tokens')) {
            return;
        }

        Schema::create('patient_activation_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('clinic_id')->nullable()->constrained()->nullOnDelete();
            $table->string('token_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('consumed_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'consumed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_activation_tokens');
    }
};
