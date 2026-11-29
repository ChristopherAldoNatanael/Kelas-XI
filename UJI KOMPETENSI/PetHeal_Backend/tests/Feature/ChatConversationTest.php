<?php

namespace Tests\Feature;

use App\Models\Clinic;
use App\Models\ChatConversation;
use App\Models\ChatMessage;
use App\Models\Doctor;
use App\Models\Pet;
use App\Models\User;
use App\Services\FCMService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Percakapan dokter: hanya pemilik yang boleh membuka, pesan tersimpan,
 * dan daftar membawa jumlah belum dibaca.
 */
class ChatConversationTest extends TestCase
{
    use DatabaseTransactions;

    private User $owner;
    private User $other;
    private Pet $pet;
    private Clinic $clinic;
    private Doctor $doctor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->mock(FCMService::class, function ($mock) {
            $mock->shouldReceive('sendChatMessage')->andReturn(true);
        });

        $suffix = strtolower(Str::random(6));
        $this->clinic = Clinic::create([
            'name' => 'Klinik Chat ' . $suffix,
            'slug' => 'klinik-chat-' . $suffix,
            'address' => 'Jl. Chat',
            'is_active' => true,
        ]);
        $this->owner = User::create([
            'name' => 'Pemilik Chat',
            'email' => 'chat-' . $suffix . '@test.local',
            'password' => Hash::make('password123'),
            'role' => 'user',
        ]);
        $this->other = User::create([
            'name' => 'Pemilik Lain',
            'email' => 'chat-other-' . $suffix . '@test.local',
            'password' => Hash::make('password123'),
            'role' => 'user',
        ]);
        $this->pet = Pet::create([
            'user_id' => $this->owner->id,
            'name' => 'Mochi Chat',
            'species' => 'Cat',
            'gender' => 'female',
        ]);
        $this->doctor = Doctor::create([
            'name' => 'Dr Chat ' . $suffix,
            'specialization' => 'Umum',
            'is_active' => true,
            'clinic_id' => $this->clinic->id,
            'start_time' => '08:00:00',
            'end_time' => '17:00:00',
            'available_days' => ['monday'],
        ]);
    }

    private function api(User $user)
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeaders([
            'Authorization' => 'Bearer ' . $user->createToken('chat-test')->plainTextToken,
            'Accept' => 'application/json',
        ]);
    }

    public function test_owner_can_start_conversation_and_exchange_messages(): void
    {
        $start = $this->api($this->owner)->postJson('/api/chat/conversations', [
            'doctor_id' => $this->doctor->id,
            'pet_id' => $this->pet->id,
        ])->assertCreated();

        $conversationId = $start->json('data.id');
        $this->assertNotNull($conversationId);

        $this->api($this->owner)
            ->postJson('/api/chat/conversations/' . $conversationId . '/messages', [
                'body' => 'Dokter, obat Mochi sudah habis. Apakah perlu kontrol?',
            ])
            ->assertCreated()
            ->assertJsonPath('data.sender_role', ChatMessage::ROLE_OWNER);

        $this->api($this->owner)
            ->getJson('/api/chat/conversations/' . $conversationId . '/messages')
            ->assertOk()
            ->assertJsonPath('data.messages.0.sender_role', ChatMessage::ROLE_OWNER)
            ->assertJsonPath('data.conversation.pet.name', 'Mochi Chat');

        $this->api($this->owner)
            ->getJson('/api/chat/conversations')
            ->assertOk()
            ->assertJsonPath('data.0.id', $conversationId)
            ->assertJsonPath('data.0.unread_count', 0);
    }

    public function test_doctor_reply_is_stored_and_counted_as_unread_for_owner(): void
    {
        $conversation = ChatConversation::create([
            'clinic_id' => $this->clinic->id,
            'owner_id' => $this->owner->id,
            'doctor_id' => $this->doctor->id,
            'pet_id' => $this->pet->id,
            'status' => ChatConversation::STATUS_OPEN,
        ]);

        $doctorUser = User::create([
            'name' => $this->doctor->name,
            'email' => 'doctor-chat-' . strtolower(Str::random(6)) . '@test.local',
            'password' => Hash::make('password123'),
            'role' => 'doctor',
            'clinic_id' => $this->clinic->id,
        ]);
        $this->doctor->forceFill(['user_id' => $doctorUser->id])->save();

        $this->actingAs($doctorUser)
            ->postJson('/doctor/chats/' . $conversation->id . '/messages', [
                'body' => 'Iya, bawa kontrol minggu ini ya.',
            ])
            ->assertCreated();

        $this->api($this->owner)
            ->getJson('/api/chat/conversations')
            ->assertOk()
            ->assertJsonPath('data.0.unread_count', 1);

        $this->api($this->owner)
            ->getJson('/api/chat/conversations/' . $conversation->id . '/messages')
            ->assertOk();

        $this->api($this->owner)
            ->getJson('/api/chat/conversations')
            ->assertOk()
            ->assertJsonPath('data.0.unread_count', 0);
    }

    public function test_other_owner_cannot_open_or_send_to_conversation(): void
    {
        $conversation = ChatConversation::create([
            'clinic_id' => $this->clinic->id,
            'owner_id' => $this->owner->id,
            'doctor_id' => $this->doctor->id,
            'pet_id' => $this->pet->id,
            'status' => ChatConversation::STATUS_OPEN,
        ]);

        $this->api($this->other)
            ->getJson('/api/chat/conversations/' . $conversation->id . '/messages')
            ->assertNotFound();

        $this->api($this->other)
            ->postJson('/api/chat/conversations/' . $conversation->id . '/messages', ['body' => 'Halo'])
            ->assertNotFound();
    }

    public function test_stream_token_is_issued_for_owned_conversation_only(): void
    {
        $conversation = ChatConversation::create([
            'clinic_id' => $this->clinic->id,
            'owner_id' => $this->owner->id,
            'doctor_id' => $this->doctor->id,
            'pet_id' => $this->pet->id,
            'status' => ChatConversation::STATUS_OPEN,
        ]);

        $this->api($this->owner)
            ->postJson('/api/chat/conversations/' . $conversation->id . '/stream-token')
            ->assertOk()
            ->assertJsonStructure(['token', 'expires_in']);

        $this->api($this->other)
            ->postJson('/api/chat/conversations/' . $conversation->id . '/stream-token')
            ->assertNotFound();
    }

    public function test_doctor_portal_renders_inbox_and_conversation(): void
    {
        $conversation = ChatConversation::create([
            'clinic_id' => $this->clinic->id,
            'owner_id' => $this->owner->id,
            'doctor_id' => $this->doctor->id,
            'pet_id' => $this->pet->id,
            'status' => ChatConversation::STATUS_OPEN,
            'last_message_at' => now(),
            'last_message_preview' => 'Apakah perlu kontrol?',
        ]);
        ChatMessage::create([
            'conversation_id' => $conversation->id,
            'sender_id' => $this->owner->id,
            'sender_role' => ChatMessage::ROLE_OWNER,
            'body' => 'Apakah perlu kontrol?',
        ]);

        $doctorUser = User::create([
            'name' => $this->doctor->name,
            'email' => 'doctor-page-' . strtolower(Str::random(6)) . '@test.local',
            'password' => Hash::make('password123'),
            'role' => 'doctor',
            'clinic_id' => $this->clinic->id,
        ]);
        $this->doctor->forceFill(['user_id' => $doctorUser->id])->save();

        $this->actingAs($doctorUser)
            ->get('/doctor/chats')
            ->assertOk()
            ->assertSee('Pesan Pemilik');

        $this->actingAs($doctorUser)
            ->get('/doctor/chats/' . $conversation->id)
            ->assertOk()
            ->assertSee('Apakah perlu kontrol?');
    }


    public function test_long_poll_returns_new_messages_after_cursor(): void
    {
        $conversation = ChatConversation::create([
            'clinic_id' => $this->clinic->id,
            'owner_id' => $this->owner->id,
            'doctor_id' => $this->doctor->id,
            'pet_id' => $this->pet->id,
            'status' => ChatConversation::STATUS_OPEN,
        ]);
        $message = ChatMessage::create([
            'conversation_id' => $conversation->id,
            'sender_id' => $this->owner->id,
            'sender_role' => ChatMessage::ROLE_OWNER,
            'body' => 'Apakah Mochi boleh makan lagi?',
        ]);

        $this->api($this->owner)
            ->getJson('/api/chat/conversations/' . $conversation->id . '/poll?after_id=0')
            ->assertOk()
            ->assertJsonPath('data.messages.0.id', $message->id)
            ->assertJsonPath('data.messages.0.body', 'Apakah Mochi boleh makan lagi?')
            ->assertJsonPath('data.last_id', $message->id);

        $this->api($this->owner)
            ->getJson('/api/chat/conversations/' . $conversation->id . '/poll?after_id=' . $message->id)
            ->assertOk()
            ->assertJsonPath('data.messages', []);
    }


    public function test_owner_sees_read_receipt_and_time_after_doctor_opens_chat(): void
    {
        $conversation = ChatConversation::create([
            'clinic_id' => $this->clinic->id,
            'owner_id' => $this->owner->id,
            'doctor_id' => $this->doctor->id,
            'pet_id' => $this->pet->id,
            'status' => ChatConversation::STATUS_OPEN,
        ]);
        $message = ChatMessage::create([
            'conversation_id' => $conversation->id,
            'sender_id' => $this->owner->id,
            'sender_role' => ChatMessage::ROLE_OWNER,
            'body' => 'Dokter, ini pertanyaan terakhir saya.',
        ]);

        $doctorUser = User::create([
            'name' => $this->doctor->name,
            'email' => 'doctor-read-' . strtolower(Str::random(6)) . '@test.local',
            'password' => Hash::make('password123'),
            'role' => 'doctor',
            'clinic_id' => $this->clinic->id,
        ]);
        $this->doctor->forceFill(['user_id' => $doctorUser->id])->save();

        $this->api($this->owner)
            ->getJson('/api/chat/conversations')
            ->assertOk()
            ->assertJsonPath('data.0.last_message_read', false);

        $this->actingAs($doctorUser)
            ->get('/doctor/chats/' . $conversation->id)
            ->assertOk();

        $this->api($this->owner)
            ->getJson('/api/chat/conversations')
            ->assertOk()
            ->assertJsonPath('data.0.last_message_read', true)
            ->assertJsonPath('data.0.peer_last_read_message_id', $message->id);

        $this->assertNotNull($conversation->fresh()->doctor_read_at);
    }

}
