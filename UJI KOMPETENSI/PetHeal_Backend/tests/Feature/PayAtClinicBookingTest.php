<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Clinic;
use App\Models\Doctor;
use App\Models\Payment;
use App\Models\Pet;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Pelunasan tunai di klinik dari aplikasi pemilik.
 *
 * Aplikasi hanya mencatat niat. Uang baru diakui setelah kasir menekan
 * konfirmasi pembayaran di admin, sehingga laporan keuangan tidak pernah
 * mendahului uang yang benar-benar diterima.
 */
class PayAtClinicBookingTest extends TestCase
{
    use DatabaseTransactions;

    private Clinic $clinic;
    private User $owner;
    private User $admin;
    private Booking $booking;

    protected function setUp(): void
    {
        parent::setUp();

        $suffix = strtolower(Str::random(6));

        $this->clinic = Clinic::create([
            'name' => 'Klinik Tunai ' . $suffix,
            'slug' => 'klinik-tunai-' . $suffix,
            'address' => 'Jl. Tunai',
            'is_active' => true,
        ]);

        $this->owner = User::create([
            'name' => 'Pemilik Tunai',
            'email' => 'owner-tunai-' . $suffix . '@test.local',
            'password' => Hash::make('password123'),
            'role' => 'user',
            'clinic_id' => $this->clinic->id,
        ]);

        $this->admin = User::create([
            'name' => 'Admin Tunai',
            'email' => 'admin-tunai-' . $suffix . '@test.local',
            'password' => Hash::make('password123'),
            'role' => 'clinic_admin',
            'clinic_id' => $this->clinic->id,
        ]);

        $doctor = Doctor::create([
            'name' => 'Dr Tunai ' . $suffix,
            'specialization' => 'Umum',
            'is_active' => true,
            'clinic_id' => $this->clinic->id,
            'start_time' => '08:00:00',
            'end_time' => '17:00:00',
            'available_days' => ['monday'],
        ]);

        $service = Service::create([
            'name' => 'Layanan Tunai ' . $suffix,
            'price' => 100000,
            'is_active' => true,
            'clinic_id' => $this->clinic->id,
        ]);

        $pet = Pet::create([
            'user_id' => $this->owner->id,
            'name' => 'Pet Tunai ' . $suffix,
            'species' => 'Cat',
            'gender' => 'male',
        ]);

        $this->booking = Booking::create([
            'user_id' => $this->owner->id,
            'pet_id' => $pet->id,
            'doctor_id' => $doctor->id,
            'service_id' => $service->id,
            'clinic_id' => $this->clinic->id,
            'booking_date' => now()->addDay()->toDateString(),
            'booking_time' => '09:00:00',
            'status' => 'confirmed',
            'payment_method' => 'online',
            'payment_type' => 'dp',
            'payment_status' => 'dp_paid',
            'total_amount' => 100000,
            'dp_amount' => 30000,
            'paid_amount' => 30000,
            'remaining_amount' => 70000,
        ]);
    }

    public function test_owner_can_request_pay_at_clinic_without_being_marked_paid(): void
    {
        $pending = Payment::create([
            'payment_code' => Payment::generatePaymentCode(),
            'provider' => 'midtrans',
            'payment_type' => Payment::TYPE_CONSULTATION,
            'clinic_id' => $this->clinic->id,
            'user_id' => $this->owner->id,
            'payable_type' => Booking::class,
            'payable_id' => $this->booking->id,
            'provider_order_id' => 'BOOKING-' . $this->booking->id . '-OLD',
            'environment' => 'sandbox',
            'gross_amount' => 70000,
            'currency' => 'IDR',
            'payment_method' => 'qris',
            'status' => Payment::STATUS_PENDING,
            'provider_status' => 'pending',
        ]);

        $token = $this->owner->createToken('pay-at-clinic')->plainTextToken;

        $this->withHeaders([
            'Authorization' => 'Bearer ' . $token,
            'Accept' => 'application/json',
        ])->postJson('/api/bookings/' . $this->booking->id . '/pay-at-clinic')
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->booking->refresh();

        $this->assertSame('cash', $this->booking->payment_method);

        $this->actingAs($this->admin)
            ->get('/admin/payments')
            ->assertOk()
            ->assertSee('Tunai');
        $this->assertSame('dp_paid', $this->booking->payment_status);
        $this->assertSame(70000.0, (float) $this->booking->remaining_amount);
        $this->assertSame(Payment::STATUS_CANCELLED, $pending->fresh()->status);
    }

    public function test_admin_confirmation_is_the_only_step_that_marks_booking_paid(): void
    {
        $token = $this->owner->createToken('pay-at-clinic-confirm')->plainTextToken;

        $this->withHeaders([
            'Authorization' => 'Bearer ' . $token,
            'Accept' => 'application/json',
        ])->postJson('/api/bookings/' . $this->booking->id . '/pay-at-clinic')
            ->assertOk();

        $this->actingAs($this->admin)
            ->post('/admin/payments/' . $this->booking->id . '/confirm', [
                'amount' => 70000,
                'notes' => 'Lunas tunai di kasir',
            ])
            ->assertRedirect();

        $this->booking->refresh();

        $this->assertSame('paid', $this->booking->payment_status);
        $this->assertSame(0.0, (float) $this->booking->remaining_amount);
    }

    public function test_owner_cannot_request_cash_for_another_users_booking(): void
    {
        $other = User::create([
            'name' => 'Pemilik Lain',
            'email' => 'lain-' . Str::random(6) . '@test.local',
            'password' => Hash::make('password123'),
            'role' => 'user',
            'clinic_id' => $this->clinic->id,
        ]);

        $token = $other->createToken('pay-at-clinic-other')->plainTextToken;

        $this->withHeaders([
            'Authorization' => 'Bearer ' . $token,
            'Accept' => 'application/json',
        ])->postJson('/api/bookings/' . $this->booking->id . '/pay-at-clinic')
            ->assertNotFound();
    }

    public function test_cash_is_rejected_while_dp_is_still_unpaid(): void
    {
        $this->booking->forceFill([
            'payment_status' => 'pending',
            'paid_amount' => 0,
            'remaining_amount' => 100000,
        ])->save();

        $token = $this->owner->createToken('pay-at-clinic-dp-unpaid')->plainTextToken;

        $this->withHeaders([
            'Authorization' => 'Bearer ' . $token,
            'Accept' => 'application/json',
        ])->postJson('/api/bookings/' . $this->booking->id . '/pay-at-clinic')
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath(
                'message',
                'Bayar DP 50% terlebih dahulu sebelum memilih pembayaran tunai di klinik.'
            );

        $this->assertSame('online', $this->booking->fresh()->payment_method);
    }
}
