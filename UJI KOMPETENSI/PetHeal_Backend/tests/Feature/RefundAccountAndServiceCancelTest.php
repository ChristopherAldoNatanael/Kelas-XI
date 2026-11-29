<?php

namespace Tests\Feature;

use App\Models\Clinic;
use App\Models\Pet;
use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Dua alur uang/komunikasi yang sebelumnya berhenti:
 * - rekening refund harus bisa diisi pemilik;
 * - permintaan layanan harus bisa dibatalkan sebelum menjadi booking.
 */
class RefundAccountAndServiceCancelTest extends TestCase
{
    use DatabaseTransactions;

    private User $owner;
    private Pet $pet;
    private Clinic $clinic;

    protected function setUp(): void
    {
        parent::setUp();

        $suffix = strtolower(Str::random(6));
        $this->clinic = Clinic::create([
            'name' => 'Klinik Refund ' . $suffix,
            'slug' => 'klinik-refund-' . $suffix,
            'address' => 'Jl. Refund',
            'is_active' => true,
        ]);
        $this->owner = User::create([
            'name' => 'Pemilik Refund',
            'email' => 'owner-refund-' . $suffix . '@test.local',
            'password' => Hash::make('password123'),
            'role' => 'user',
        ]);
        $this->pet = Pet::create([
            'user_id' => $this->owner->id,
            'name' => 'Mochi Refund',
            'species' => 'Cat',
            'gender' => 'female',
        ]);
    }

    private function api()
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->owner->createToken('refund-account')->plainTextToken,
            'Accept' => 'application/json',
        ]);
    }

    public function test_owner_can_save_and_read_refund_account(): void
    {
        $this->api()->putJson('/api/auth/profile', [
            'refund_bank_name' => 'BCA',
            'refund_account_number' => '1234567890',
            'refund_account_holder' => 'Pemilik Refund',
        ])->assertOk()
            ->assertJsonPath('data.refund_bank_name', 'BCA')
            ->assertJsonPath('data.refund_account_complete', true);

        $this->assertDatabaseHas('users', [
            'id' => $this->owner->id,
            'refund_bank_name' => 'BCA',
            'refund_account_number' => '1234567890',
        ]);

        $this->api()->getJson('/api/auth/profile')
            ->assertOk()
            ->assertJsonPath('data.refund_account_holder', 'Pemilik Refund')
            ->assertJsonPath('data.refund_account_complete', true);
    }

    public function test_refund_account_cannot_be_saved_partially(): void
    {
        $this->api()->putJson('/api/auth/profile', [
            'refund_bank_name' => 'BCA',
            'refund_account_number' => '',
            'refund_account_holder' => '',
        ])->assertStatus(422);
    }

    public function test_owner_can_cancel_service_request_before_booking(): void
    {
        $serviceRequest = ServiceRequest::create([
            'code' => 'SR-CANCEL-' . strtoupper(Str::random(5)),
            'user_id' => $this->owner->id,
            'pet_id' => $this->pet->id,
            'clinic_id' => $this->clinic->id,
            'need_type' => 'consultation',
            'complaint' => 'Ingin menjadwalkan pemeriksaan rutin.',
            'status' => ServiceRequest::STATUS_SUBMITTED,
        ]);

        $this->api()->postJson('/api/service-requests/' . $serviceRequest->id . '/cancel')
            ->assertOk()
            ->assertJsonPath('data.status', ServiceRequest::STATUS_CANCELLED)
            ->assertJsonPath('data.can_cancel', false);

        $this->assertSame(
            ServiceRequest::STATUS_CANCELLED,
            $serviceRequest->fresh()->status
        );
    }
}
