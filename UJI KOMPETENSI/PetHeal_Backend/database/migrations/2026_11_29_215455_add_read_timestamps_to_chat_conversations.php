<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Waktu baca nyata untuk tanda "Dibaca".
     *
     * `*_last_read_message_id` saja cukup untuk unread count, tetapi tanda
     * centang di chat list butuh jam baca. Timestamp diisi bersamaan saat
     * pointer baca maju.
     */
    public function up(): void
    {
        Schema::table('chat_conversations', function (Blueprint $table) {
            $table->timestamp('owner_read_at')->nullable()->after('owner_last_read_message_id');
            $table->timestamp('doctor_read_at')->nullable()->after('doctor_last_read_message_id');
        });
    }

    public function down(): void
    {
        Schema::table('chat_conversations', function (Blueprint $table) {
            $table->dropColumn(['owner_read_at', 'doctor_read_at']);
        });
    }
};
