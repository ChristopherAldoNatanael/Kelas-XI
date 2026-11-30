<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingRefund;
use App\Models\Clinic;
use App\Models\Doctor;
use App\Models\Notification;
use App\Models\Pet;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Kontrak P0/P1 pemilik hewan:
 * - refund terbaca di booking;
 * - pusat notifikasi membawa deep link layanan/Pet Shop;
 * - foto permintaan layanan privat;
 * - ulasan klinik hanya dari kunjungan selesai.
 */
class OwnerFlowGapTest extends TestCase
{
    use DatabaseTransactions;

    private Clinic $clinic;
    private User $owner;
    private Pet $pet;
    private Doctor $doctor;
    private Service $service;

    protected function setUp(): void
    {
        parent::setUp();

        $suffix = strtolower(Str::random(6));
        $this->clinic = Clinic::create([
            'name' => 'Klinik Gap ' . $suffix,
            'slug' => 'klinik-gap-' . $suffix,
            'address' => 'Jl. Uji',
            'is_active' => true,
        ]);
        $this->owner = User::create([
            'name' => 'Pemilik Gap',
            'email' => 'gap-' . $suffix . '@test.local',
            'password' => Hash::make('password123'),
            'role' => 'user',
        ]);
        $this->pet = Pet::create([
            'user_id' => $this->owner->id,
            'name' => 'Mochi Gap',
            'species' => 'Cat',
            'gender' => 'female',
        ]);
        $this->doctor = Doctor::create([
            'name' => 'Dr Gap ' . $suffix,
            'specialization' => 'Umum',
            'is_active' => true,
            'clinic_id' => $this->clinic->id,
            'start_time' => '08:00:00',
            'end_time' => '17:00:00',
            'available_days' => ['monday'],
        ]);
        $this->service = Service::create([
            'name' => 'Layanan Gap ' . $suffix,
            'price' => 100000,
            'is_active' => true,
            'clinic_id' => $this->clinic->id,
        ]);
    }

    private function booking(array $overrides = []): Booking
    {
        return Booking::create(array_merge([
            'user_id' => $this->owner->id,
            'pet_id' => $this->pet->id,
            'doctor_id' => $this->doctor->id,
            'service_id' => $this->service->id,
            'clinic_id' => $this->clinic->id,
            'booking_date' => now()->subDay()->toDateString(),
            'booking_time' => '09:00:00',
            'status' => 'completed',
            'payment_method' => 'online',
            'payment_type' => 'full',
            'payment_status' => 'paid',
            'total_amount' => 100000,
            'paid_amount' => 100000,
            'remaining_amount' => 0,
            'completed_at' => now(),
        ], $overrides));
    }

    private function token(User $user): string
    {
        return $user->createToken('flow-gap')->plainTextToken;
    }

    public function test_booking_payload_exposes_refund_amounts(): void
    {
        $booking = $this->booking([
            'status' => 'cancelled',
            'payment_status' => Booking::PAYMENT_REFUND_PENDING,
            'cancellation_reason' => 'Pasien membatalkan',
        ]);

        $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->token($this->owner),
            'Accept' => 'application/json',
        ])->getJson('/api/bookings/' . $booking->id)
            ->assertOk()
            ->assertJsonPath('data.refunded_amount', 0)
            ->assertJsonPath('data.refund_pending_amount', 100000);
    }

    public function test_notifications_expose_service_and_pet_shop_deep_links(): void
    {
        Notification::create([
            'user_id' => $this->owner->id,
            'clinic_id' => $this->clinic->id,
            'title' => 'Penawaran layanan',
            'body' => 'Ada penawaran baru.',
            'type' => 'service_request',
            'data' => ['service_request_id' => 41, 'status' => 'offered'],
        ]);
        Notification::create([
            'user_id' => $this->owner->id,
            'clinic_id' => $this->clinic->id,
            'title' => 'Pesanan siap',
            'body' => 'Pesanan bisa diambil.',
            'type' => 'pet_shop_order',
            'data' => ['pet_shop_order_id' => 77, 'status' => 'ready_for_pickup'],
        ]);

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->token($this->owner),
            'Accept' => 'application/json',
        ])->getJson('/api/notifications')->assertOk();

        $items = collect($response->json('data.notifications'));
        $this->assertSame(41, $items->firstWhere('type', 'service_request')['service_request_id']);
        $this->assertSame(77, $items->firstWhere('type', 'pet_shop_order')['pet_shop_order_id']);
    }

    public function test_service_request_photo_is_private_to_owner(): void
    {
        Storage::fake('local');

        $serviceRequest = ServiceRequest::create([
            'code' => 'SR-' . strtoupper(Str::random(6)),
            'user_id' => $this->owner->id,
            'pet_id' => $this->pet->id,
            'clinic_id' => $this->clinic->id,
            'need_type' => 'consultation',
            'complaint' => 'Ada luka kecil di kaki belakang sejak kemarin.',
            'status' => ServiceRequest::STATUS_SUBMITTED,
        ]);

        $upload = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->token($this->owner),
            'Accept' => 'application/json',
        ])->post('/api/service-requests/' . $serviceRequest->id . '/attachments', [
            'photo' => UploadedFile::fake()->image('luka.jpg', 600, 600),
        ]);

        $upload->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.name', 'luka.jpg');

        $attachmentId = $upload->json('data.id');
        $this->assertDatabaseHas('service_request_attachments', [
            'id' => $attachmentId,
            'service_request_id' => $serviceRequest->id,
        ]);

        $other = User::create([
            'name' => 'Pemilik Lain',
            'email' => 'other-' . Str::random(6) . '@test.local',
            'password' => Hash::make('password123'),
            'role' => 'user',
        ]);

        $this->app['auth']->forgetGuards();

        $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->token($other),
            'Accept' => 'application/json',
        ])->get('/api/service-requests/' . $serviceRequest->id . '/attachments/' . $attachmentId)
            ->assertNotFound();
    }

    public function test_clinic_review_requires_completed_booking_and_appears_publicly(): void
    {
        $booking = $this->booking();

        $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->token($this->owner),
            'Accept' => 'application/json',
        ])->postJson('/api/bookings/' . $booking->id . '/clinic-review', [
            'rating' => 5,
            'review' => 'Ruang tunggu bersih dan staf cepat.',
        ])->assertCreated()->assertJsonPath('success', true);

        $this->getJson('/api/public/clinics/' . $this->clinic->slug . '/reviews')
            ->assertOk()
            ->assertJsonPath('data.total_reviews', 1)
            ->assertJsonPath('data.average_rating', 5)
            ->assertJsonPath('data.reviews.0.rating', 5);

        $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->token($this->owner),
            'Accept' => 'application/json',
        ])->postJson('/api/bookings/' . $booking->id . '/clinic-review', [
            'rating' => 4,
        ])->assertStatus(409);
    }

    public function test_booking_detail_exposes_refund_transfer_proof_for_owner(): void
    {
        Storage::fake('public');

        $booking = $this->booking([
            'status' => 'cancelled',
            'payment_status' => Booking::PAYMENT_REFUNDED,
            'paid_amount' => 150000,
            'remaining_amount' => 0,
        ]);

        Storage::disk('local')->put('refund-proofs/bukti-transfer.jpg', 'fake-image');

        BookingRefund::create([
            'booking_id' => $booking->id,
            'clinic_id' => $this->clinic->id,
            'amount' => 150000,
            'method' => 'transfer',
            'reference' => 'TRF-2026-0001',
            'proof_path' => 'refund-proofs/bukti-transfer.jpg',
            'reason' => 'Pembatalan oleh pemilik',
            'recorded_by' => $this->owner->id,
        ]);

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->token($this->owner),
            'Accept' => 'application/json',
        ])->getJson('/api/bookings/' . $booking->id)
            ->assertOk()
            ->assertJsonCount(1, 'data.refund_proofs')
            ->assertJsonPath('data.refund_proofs.0.method', 'transfer')
            ->assertJsonPath('data.refund_proofs.0.method_label', 'Transfer bank')
            ->assertJsonPath('data.refund_proofs.0.proof_type', 'image')
            ->assertJsonPath('data.refund_proofs.0.reference', 'TRF-2026-0001')
            ->assertJsonPath('data.refund_proofs.0.amount', 150000);

        $proofUrl = (string) $response->json('data.refund_proofs.0.proof_url');
        $this->assertStringContainsString('/refund-proofs/booking/', $proofUrl);
        $this->assertStringContainsString('signature=', $proofUrl);
        $this->assertStringNotContainsString('/storage/', $proofUrl);

        // Lokasi disk tidak boleh ikut keluar ke aplikasi.
        $this->assertArrayNotHasKey('proof_path', $response->json('data.refund_proofs.0'));
    }

}
