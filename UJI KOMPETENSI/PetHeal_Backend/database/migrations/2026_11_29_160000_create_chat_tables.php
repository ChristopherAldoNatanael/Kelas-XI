<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Percakapan pemilik dengan dokter.
     *
     * Satu percakapan terikat pada klinik, hewan, dan dokter. Bila dimulai
     * dari booking, `booking_id` ikut disimpan agar konteks kunjungan jelas.
     * Pesan disimpan permanen untuk audit; tidak ada pesan yang hanya hidup
     * di perangkat.
     */
    public function up(): void
    {
        Schema::create('chat_conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('clinic_id')->constrained()->cascadeOnDelete();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('doctor_id')->constrained('doctors')->cascadeOnDelete();
            $table->foreignId('pet_id')->constrained('pets')->cascadeOnDelete();
            $table->foreignId('booking_id')->nullable()->constrained('bookings')->nullOnDelete();
            $table->string('status', 20)->default('open');
            $table->timestamp('last_message_at')->nullable();
            $table->string('last_message_preview', 160)->nullable();
            $table->unsignedBigInteger('owner_last_read_message_id')->nullable();
            $table->unsignedBigInteger('doctor_last_read_message_id')->nullable();
            $table->timestamps();

            $table->unique(['owner_id', 'doctor_id', 'pet_id', 'booking_id'], 'chat_conversations_context_unique');
            $table->index(['doctor_id', 'last_message_at'], 'chat_conversations_doctor_inbox');
            $table->index(['owner_id', 'last_message_at'], 'chat_conversations_owner_inbox');
        });

        Schema::create('chat_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained('chat_conversations')->cascadeOnDelete();
            $table->foreignId('sender_id')->constrained('users')->cascadeOnDelete();
            $table->string('sender_role', 16);
            $table->text('body');
            $table->timestamps();

            $table->index(['conversation_id', 'id'], 'chat_messages_conversation_cursor');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_messages');
        Schema::dropIfExists('chat_conversations');
    }
};
