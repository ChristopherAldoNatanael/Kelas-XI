<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingRefund;
use App\Models\Clinic;
use App\Models\Doctor;
use App\Models\Pet;
use App\Models\PetCaregiver;
use App\Models\Service;
use App\Models\User;
use App\Services\FCMService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Izin pengasuh per hewan.
 *
 * Yang dijaga di sini bukan hanya "bisa akses", tetapi juga batas akses:
 * pengasuh tidak boleh melihat nominal pembayaran, rekam medis penuh, atau
 * mengelola undangan milik pemilik.
 */
class PetCaregiverTest extends TestCase
{
    use DatabaseTransactions;

    private User $owner;
    private User $caregiver;
    private Pet $pet;
    private Clinic $clinic;
    private Doctor $doctor;
    private Service $service;

    protected function setUp(): void
    {
        parent::setUp();

        $suffix = strtolower(Str::random(6));
        $this->mock(FCMService::class, function ($mock) {
            $mock->shouldReceive('sendCaregiverInvitation')->andReturn(true);
            $mock->shouldReceive('sendCaregiverUpdate')->andReturn(true);
            $mock->shouldReceive('sendBookingStatusUpdate')->andReturn(true);
            $mock->shouldReceive('sendToUser')->andReturn(true);
            $mock->shouldReceive('sendServiceRequestEvent')->andReturn(true);
        });

        $this->owner = $this->user('Pemilik ' . $suffix, 'owner-' . $suffix . '@test.local');
        $this->caregiver = $this->user('Pengasuh ' . $suffix, 'care-' . $suffix . '@test.local');

        $this->pet = Pet::create([
            'user_id' => $this->owner->id,
            'name' => 'Milo ' . $suffix,
            'species' => 'Cat',
            'gender' => 'male',
        ]);

        $this->clinic = Clinic::create([
            'name' => 'Klinik Caregiver ' . $suffix,
            'slug' => 'klinik-caregiver-' . $suffix,
            'address' => 'Jl. Uji',
            'is_active' => true,
        ]);
        $this->doctor = Doctor::create([
            'name' => 'Dr Caregiver ' . $suffix,
            'specialization' => 'Umum',
            'is_active' => true,
            'clinic_id' => $this->clinic->id,
            'start_time' => '08:00:00',
            'end_time' => '17:00:00',
            'available_days' => ['monday'],
        ]);
        $this->service = Service::create([
            'name' => 'Layanan Caregiver ' . $suffix,
            'price' => 150000,
            'is_active' => true,
            'clinic_id' => $this->clinic->id,
        ]);
    }

    private function user(string $name, string $email): User
    {
        return User::create([
            'name' => $name,
            'email' => $email,
            'password' => Hash::make('password123'),
            'role' => 'user',
        ]);
    }

    private function token(User $user): string
    {
        return $user->createToken('caregiver-test')->plainTextToken;
    }

    private function api(User $user)
    {
        // Guard auth menyimpan user dari request sebelumnya; lupakan agar
        // pergantian token di dalam satu test tidak memakai identitas lama.
        $this->app['auth']->forgetGuards();

        return $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->token($user),
            'Accept' => 'application/json',
        ]);
    }

    private function invite(User $user = null, string $permission = 'schedule_only')
    {
        return $this->api($user ?? $this->owner)->postJson(
            '/api/pets/' . $this->pet->id . '/caregivers',
            ['email' => $this->caregiver->email, 'permission' => $permission]
        );
    }

    private function acceptInvitation(): PetCaregiver
    {
        $this->invite();

        $link = PetCaregiver::where('pet_id', $this->pet->id)
            ->where('user_id', $this->caregiver->id)
            ->firstOrFail();

        $this->api($this->caregiver)
            ->postJson('/api/caregivers/invitations/' . $link->id . '/accept')
            ->assertOk();

        return $link->refresh();
    }

    public function test_invitation_is_not_access_until_accepted(): void
    {
        $response = $this->invite()->assertCreated();

        $response->assertJsonPath('data.status', 'invited')
            ->assertJsonPath('data.permission', 'schedule_only');

        $this->api($this->caregiver)->getJson('/api/pets/' . $this->pet->id)
            ->assertNotFound();

        $this->api($this->caregiver)->getJson('/api/caregivers/invitations')
            ->assertOk()
            ->assertJsonCount(1, 'data.invitations')
            ->assertJsonPath('data.invitations.0.pet.id', $this->pet->id)
            ->assertJsonPath('data.active', []);

        $this->api($this->caregiver)
            ->postJson('/api/caregivers/invitations/'
                . PetCaregiver::where('pet_id', $this->pet->id)->value('id') . '/accept')
            ->assertOk();

        $this->api($this->caregiver)->getJson('/api/pets/' . $this->pet->id)
            ->assertOk()
            ->assertJsonPath('data.is_caregiver', true)
            ->assertJsonPath('data.caregiver_permission', 'schedule_only')
            ->assertJsonPath('data.medical_records', []);
    }

    public function test_caregiver_sees_booking_without_payment_amounts(): void
    {
        $this->acceptInvitation();

        $booking = Booking::create([
            'user_id' => $this->owner->id,
            'pet_id' => $this->pet->id,
            'doctor_id' => $this->doctor->id,
            'service_id' => $this->service->id,
            'clinic_id' => $this->clinic->id,
            'booking_date' => now()->addDay()->toDateString(),
            'booking_time' => '09:00:00',
            'status' => 'confirmed',
            'payment_method' => 'online',
            'payment_type' => 'full',
            'payment_status' => 'paid',
            'total_amount' => 150000,
            'paid_amount' => 150000,
            'remaining_amount' => 0,
        ]);

        BookingRefund::create([
            'booking_id' => $booking->id,
            'clinic_id' => $this->clinic->id,
            'amount' => 50000,
            'method' => 'transfer',
            'reference' => 'TRF-CAREGIVER-1',
            'proof_path' => 'refund-proofs/bukti-privat.jpg',
            'reason' => 'Uji privasi pengasuh',
            'recorded_by' => $this->owner->id,
        ]);

        $this->api($this->caregiver)->getJson('/api/bookings/' . $booking->id)
            ->assertOk()
            ->assertJsonPath('data.refund_proofs', [])
            ->assertJsonPath('data.is_caregiver_booking', true)
            ->assertJsonPath('data.caregiver_permission', 'schedule_only')
            ->assertJsonPath('data.total_amount', null)
            ->assertJsonPath('data.paid_amount', null)
            ->assertJsonPath('data.payment_method', null)
            ->assertJsonPath('data.medical_record', null);
    }

    public function test_caregiver_cannot_manage_invitations_or_pet_profile(): void
    {
        $this->acceptInvitation();

        $this->api($this->caregiver)->getJson('/api/pets/' . $this->pet->id . '/caregivers')
            ->assertNotFound();

        $this->api($this->caregiver)->postJson('/api/pets/' . $this->pet->id . '/caregivers', [
            'email' => $this->owner->email,
            'permission' => 'schedule_and_care',
        ])->assertNotFound();

        $this->api($this->caregiver)->putJson('/api/pets/' . $this->pet->id, [
            'name' => 'Diubah Pengasuh',
        ])->assertNotFound();
    }

    public function test_care_summary_requires_schedule_and_care_permission(): void
    {
        $link = $this->acceptInvitation();

        $this->api($this->caregiver)->getJson('/api/pets/' . $this->pet->id . '/care-summary')
            ->assertNotFound();

        $this->api($this->owner)->patchJson(
            '/api/pets/' . $this->pet->id . '/caregivers/' . $link->id,
            ['permission' => 'schedule_and_care']
        )->assertOk();

        $this->api($this->caregiver)->getJson('/api/pets/' . $this->pet->id . '/care-summary')
            ->assertOk()
            ->assertJsonPath('data.permission', 'schedule_and_care')
            ->assertJsonStructure([
                'data' => ['pet' => ['name', 'owner_name'], 'prescriptions', 'next_visit_date', 'clinic'],
            ])
            ->assertJsonMissingPath('data.diagnosis');
    }

    public function test_owner_revoke_removes_access_immediately(): void
    {
        $link = $this->acceptInvitation();

        $this->api($this->owner)->deleteJson(
            '/api/pets/' . $this->pet->id . '/caregivers/' . $link->id
        )->assertOk();

        $this->api($this->caregiver)->getJson('/api/pets/' . $this->pet->id)
            ->assertNotFound();

        $this->api($this->caregiver)->getJson('/api/caregivers/invitations')
            ->assertOk()
            ->assertJsonPath('data.active', []);
    }

    public function test_caregiver_can_leave_by_them_selves(): void
    {
        $link = $this->acceptInvitation();

        $this->api($this->caregiver)->deleteJson('/api/caregivers/' . $link->id)
            ->assertOk();

        $this->api($this->caregiver)->getJson('/api/pets/' . $this->pet->id)
            ->assertNotFound();
    }

    public function test_invite_validation_blocks_self_unknown_and_full_quota(): void
    {
        $this->api($this->owner)->postJson('/api/pets/' . $this->pet->id . '/caregivers', [
            'email' => $this->owner->email,
            'permission' => 'schedule_only',
        ])->assertStatus(422);

        $this->api($this->owner)->postJson('/api/pets/' . $this->pet->id . '/caregivers', [
            'email' => 'tidak-terdaftar@test.local',
            'permission' => 'schedule_only',
        ])->assertStatus(422);

        for ($i = 0; $i < 5; $i++) {
            $extra = $this->user('Pengasuh Tambahan ' . $i, 'extra-' . $i . '-' . Str::random(5) . '@test.local');
            PetCaregiver::create([
                'pet_id' => $this->pet->id,
                'user_id' => $extra->id,
                'invited_by' => $this->owner->id,
                'permission' => 'schedule_only',
                'status' => PetCaregiver::STATUS_INVITED,
                'expires_at' => now()->addDays(14),
            ]);
        }

        $this->invite()->assertStatus(422);
    }

    public function test_caregiver_can_create_booking_and_service_request_for_shared_pet(): void
    {
        $this->acceptInvitation();

        $bookingDate = now()->next('Monday')->toDateString();

        $booking = $this->api($this->caregiver)->postJson('/api/bookings', [
            'pet_id' => $this->pet->id,
            'doctor_id' => $this->doctor->id,
            'service_id' => $this->service->id,
            'booking_date' => $bookingDate,
            'booking_time' => '09:00',
            'payment_type' => 'full',
            'clinic_slug' => $this->clinic->slug,
        ]);

        $booking->assertCreated();
        $bookingId = $booking->json('data.id');
        $this->assertNotNull($bookingId);

        $this->assertDatabaseHas('bookings', [
            'id' => $bookingId,
            'user_id' => $this->owner->id,
            'created_by_user_id' => $this->caregiver->id,
            'pet_id' => $this->pet->id,
        ]);

        $request = $this->api($this->caregiver)->postJson('/api/service-requests', [
            'clinic_id' => $this->clinic->id,
            'pet_id' => $this->pet->id,
            'need_type' => 'consultation',
            'complaint' => 'Mochi perlu kontrol lanjutan setelah obat habis.',
        ]);

        $request->assertCreated();
        $requestId = $request->json('data.id');
        $this->assertNotNull($requestId);

        $this->assertDatabaseHas('service_requests', [
            'id' => $requestId,
            'user_id' => $this->owner->id,
            'created_by_user_id' => $this->caregiver->id,
            'pet_id' => $this->pet->id,
        ]);

        $this->api($this->caregiver)->getJson('/api/service-requests')
            ->assertOk()
            ->assertJsonFragment(['id' => $requestId]);
    }


    public function test_owner_can_resend_pending_invitation(): void
    {
        $this->invite()->assertCreated();

        $link = PetCaregiver::where('pet_id', $this->pet->id)
            ->where('user_id', $this->caregiver->id)
            ->firstOrFail();

        $link->forceFill(['expires_at' => now()->addDay()])->save();

        $this->api($this->owner)
            ->postJson('/api/pets/' . $this->pet->id . '/caregivers/' . $link->id . '/resend')
            ->assertOk();

        $link->refresh();
        $this->assertTrue(
            $link->expires_at->greaterThan(now()->addDays(10)),
            'Kirim ulang harus memperpanjang masa berlaku undangan.'
        );
    }

public function test_caregiver_can_cancel_booking_for_shared_pet(): void
    {
        $this->acceptInvitation();

        $booking = Booking::create([
            'user_id' => $this->owner->id,
            'created_by_user_id' => $this->caregiver->id,
            'pet_id' => $this->pet->id,
            'doctor_id' => $this->doctor->id,
            'service_id' => $this->service->id,
            'clinic_id' => $this->clinic->id,
            'booking_date' => now()->next('Monday')->toDateString(),
            'booking_time' => '09:00',
            'status' => 'pending',
            'total_amount' => 150000,
            'paid_amount' => 0,
            'remaining_amount' => 150000,
            'payment_status' => 'unpaid',
            'payment_type' => 'full',
        ]);

        $this->api($this->caregiver)
            ->postJson('/api/bookings/' . $booking->id . '/cancel', ['reason' => 'Pengasuh berhalangan'])
            ->assertOk();

        $this->assertSame('cancelled', $booking->fresh()->status);
    }
}
