<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Manajemen perangkat & pemantauan aktivitas akun.
 *
 * `auth_devices` menyimpan satu baris per perangkat yang pernah masuk ke akun.
 * Satu perangkat bisa berganti token (login ulang), jadi `token_id` menunjuk
 * token Sanctum yang sedang aktif. `device_key` (UUID dari aplikasi) yang
 * membuat perangkat dikenali walau IP berubah.
 *
 * `security_events` adalah catatan aktivitas yang perlu perhatian pengguna:
 * login dari perangkat baru, beberapa IP dalam sehari, percobaan masuk gagal
 * berulang, sesi dicabut, dan sejenisnya. Ditulis server, bukan klien.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('auth_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // personal_access_tokens.id sengaja tanpa FK: token bisa dihapus
            // Sanctum kapan saja, sedangkan riwayat perangkat tetap disimpan.
            $table->unsignedBigInteger('token_id')->nullable();
            $table->string('device_key', 64);
            $table->string('name', 80)->default('Perangkat');
            $table->string('platform', 20)->default('android');
            $table->string('app_version', 30)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->boolean('is_trusted')->default(false);
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'device_key']);
            $table->index(['user_id', 'last_seen_at']);
            $table->index(['token_id']);
        });

        Schema::create('security_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 40);
            $table->string('severity', 12)->default('info');
            $table->string('title', 120);
            $table->string('description', 500)->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('device_name', 80)->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
            $table->index(['user_id', 'severity']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('security_events');
        Schema::dropIfExists('auth_devices');
    }
};
