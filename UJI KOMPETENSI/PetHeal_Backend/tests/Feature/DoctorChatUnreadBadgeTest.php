<?php

namespace Tests\Feature;

use App\Models\ChatConversation;
use App\Models\ChatMessage;
use App\Models\Clinic;
use App\Models\Doctor;
use App\Models\Pet;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Lencana "belum dibaca" pada sidebar dokter ("Pesan Pemilik").
 *
 * Yang dijaga:
 * - angka berasal dari server dan hanya menghitung pesan PEMILIK;
 * - pesan dokter sendiri tidak pernah dihitung sebagai belum dibaca;
 * - percakapan dokter/klinik lain tidak bocor ke angka ini;
 * - membuka percakapan menurunkan angka (status baca memakai satu service).
 */
class DoctorChatUnreadBadgeTest extends TestCase
{
    use DatabaseTransactions;

    private string $suffix;

    private Clinic $clinic;

    private User $doctorUser;

    private Doctor $doctor;

    private User $owner;

    private Pet $pet;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        $this->suffix = strtolower(Str::random(6));

        $this->clinic = Clinic::create([
            'name' => 'Badge '.$this->suffix,
            'slug' => 'badge-'.$this->suffix,
            'address' => 'Jl. Badge',
            'is_active' => true,
        ]);

        $this->doctorUser = User::create([
            'name' => 'dr. Badge '.$this->suffix,
            'email' => 'drbadge'.$this->suffix.'@badge.test',
            'password' => Hash::make('UjiKuat2026'),
            'role' => 'doctor',
            'clinic_id' => $this->clinic->id,
        ]);

        $this->doctor = Doctor::create([
            'user_id' => $this->doctorUser->id,
            'clinic_id' => $this->clinic->id,
            'name' => 'dr. Badge '.$this->suffix,
            'specialization' => 'Umum',
            'email' => $this->doctorUser->email,
            'is_active' => true,
            'available_days' => ['monday', 'tuesday', 'wednesday', 'thursday', 'friday'],
            'start_time' => '08:00',
            'end_time' => '17:00',
        ]);

        $this->owner = User::create([
            'name' => 'Owner Badge '.$this->suffix,
            'email' => 'ownerbadge'.$this->suffix.'@badge.test',
            'password' => Hash::make('UjiKuat2026'),
            'role' => 'user',
            'clinic_id' => null,
        ]);

        $this->pet = Pet::create([
            'user_id' => $this->owner->id,
            'name' => 'Badge Pet '.$this->suffix,
            'species' => 'Cat',
            'gender' => 'female',
        ]);
    }

    private function conversation(?Doctor $doctor = null, ?Clinic $clinic = null): ChatConversation
    {
        $doctor ??= $this->doctor;

        return ChatConversation::create([
            'clinic_id' => $clinic?->id ?? $doctor->clinic_id,
            'owner_id' => $this->owner->id,
            'doctor_id' => $doctor->id,
            'pet_id' => $this->pet->id,
            'booking_id' => null,
            'status' => ChatConversation::STATUS_OPEN,
        ]);
    }

    private function message(ChatConversation $conversation, string $role, string $body = 'Halo'): ChatMessage
    {
        return ChatMessage::create([
            'conversation_id' => $conversation->id,
            'sender_id' => $role === ChatMessage::ROLE_DOCTOR ? $this->doctorUser->id : $this->owner->id,
            'sender_role' => $role,
            'body' => $body,
        ]);
    }

    public function test_unauthenticated_doctor_is_redirected_to_login(): void
    {
        $this->get(route('doctor.chats.unread'))
            ->assertRedirect(route('doctor.login'));
    }

    public function test_owner_messages_are_counted_but_doctor_messages_are_not(): void
    {
        $conversation = $this->conversation();
        $this->message($conversation, ChatMessage::ROLE_OWNER, 'Satu');
        $this->message($conversation, ChatMessage::ROLE_OWNER, 'Dua');
        $this->message($conversation, ChatMessage::ROLE_DOCTOR, 'Balasan dokter');

        $response = $this->actingAs($this->doctorUser)
            ->getJson(route('doctor.chats.unread'))
            ->assertOk();

        $response->assertJsonPath('success', true);
        $response->assertJsonPath('unread', 2);
        $response->assertJsonCount(1, 'conversations');
        $response->assertJsonPath('conversations.0.unread', 2);
    }

    public function test_count_spans_multiple_conversations(): void
    {
        // Satu percakapan per hewan: hewan kedua membuat percakapan kedua yang
        // sah untuk dokter yang sama (unique key owner+doctor+pet+booking).
        $secondPet = Pet::create([
            'user_id' => $this->owner->id,
            'name' => 'Badge Pet 2 '.$this->suffix,
            'species' => 'Dog',
            'gender' => 'male',
        ]);

        $second = ChatConversation::create([
            'clinic_id' => $this->clinic->id,
            'owner_id' => $this->owner->id,
            'doctor_id' => $this->doctor->id,
            'pet_id' => $secondPet->id,
            'booking_id' => null,
            'status' => ChatConversation::STATUS_OPEN,
        ]);

        $first = $this->conversation();
        $this->message($first, ChatMessage::ROLE_OWNER, 'Pertama');
        $this->message($second, ChatMessage::ROLE_OWNER, 'Kedua');
        $this->message($second, ChatMessage::ROLE_OWNER, 'Ketiga');

        $this->actingAs($this->doctorUser)
            ->getJson(route('doctor.chats.unread'))
            ->assertOk()
            ->assertJsonPath('unread', 3);
    }

    public function test_reading_a_conversation_lowers_the_count(): void
    {
        $conversation = $this->conversation();
        $this->message($conversation, ChatMessage::ROLE_OWNER, 'Belum dibaca');

        $this->actingAs($this->doctorUser)
            ->getJson(route('doctor.chats.unread'))
            ->assertJsonPath('unread', 1);

        // Membuka percakapan menandai sudah dibaca lewat ChatService.
        $this->actingAs($this->doctorUser)
            ->get(route('doctor.chats.show', $conversation->id))
            ->assertOk();

        $this->actingAs($this->doctorUser)
            ->getJson(route('doctor.chats.unread'))
            ->assertOk()
            ->assertJsonPath('unread', 0)
            ->assertJsonCount(0, 'conversations');
    }

    public function test_other_doctor_conversations_are_never_counted(): void
    {
        $otherDoctorUser = User::create([
            'name' => 'dr. Lain '.$this->suffix,
            'email' => 'drlain'.$this->suffix.'@badge.test',
            'password' => Hash::make('UjiKuat2026'),
            'role' => 'doctor',
            'clinic_id' => $this->clinic->id,
        ]);

        $otherDoctor = Doctor::create([
            'user_id' => $otherDoctorUser->id,
            'clinic_id' => $this->clinic->id,
            'name' => 'dr. Lain '.$this->suffix,
            'specialization' => 'Umum',
            'email' => $otherDoctorUser->email,
            'is_active' => true,
            'available_days' => ['monday', 'tuesday', 'wednesday', 'thursday', 'friday'],
            'start_time' => '08:00',
            'end_time' => '17:00',
        ]);

        $mine = $this->conversation();
        $this->message($mine, ChatMessage::ROLE_OWNER, 'Milik saya');

        $theirs = $this->conversation($otherDoctor);
        $this->message($theirs, ChatMessage::ROLE_OWNER, 'Milik dokter lain');
        $this->message($theirs, ChatMessage::ROLE_OWNER, 'Milik dokter lain 2');

        $this->actingAs($this->doctorUser)
            ->getJson(route('doctor.chats.unread'))
            ->assertOk()
            ->assertJsonPath('unread', 1);

        $this->actingAs($otherDoctorUser)
            ->getJson(route('doctor.chats.unread'))
            ->assertOk()
            ->assertJsonPath('unread', 2);
    }

    public function test_conversation_from_another_clinic_is_not_counted(): void
    {
        $otherClinic = Clinic::create([
            'name' => 'Klinik Lain '.$this->suffix,
            'slug' => 'lain-'.$this->suffix,
            'address' => 'Jl. Lain',
            'is_active' => true,
        ]);

        // Percakapan yang menunjuk klinik lain untuk dokter yang sama tidak
        // boleh ikut terhitung (mis. data lama setelah dokter pindah klinik).
        $foreign = $this->conversation(null, $otherClinic);
        $this->message($foreign, ChatMessage::ROLE_OWNER, 'Dari klinik lain');

        $this->actingAs($this->doctorUser)
            ->getJson(route('doctor.chats.unread'))
            ->assertOk()
            ->assertJsonPath('unread', 0);
    }

    public function test_sidebar_renders_badge_container_with_endpoint(): void
    {
        $response = $this->actingAs($this->doctorUser)
            ->get(route('doctor.dashboard'))
            ->assertOk();

        $response->assertSee('data-chat-nav', false);
        $response->assertSee('data-chat-badge', false);
        $response->assertSee(route('doctor.chats.unread'), false);
    }
}
