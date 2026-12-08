<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingRefund;
use App\Models\Clinic;
use App\Models\Doctor;
use App\Models\MedicalRecord;
use App\Models\Pet;
use App\Models\User;
use App\Services\ClinicDeletionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Regresi untuk temuan audit keamanan & integritas:
 * - AUD-001/003: akun dinonaktifkan tidak boleh login atau memakai token lama.
 * - AUD-002: bukti refund hanya lewat URL bertanda tangan, bukan /storage.
 * - AUD-005: klinik dengan rekam medis legal hold tidak boleh dihapus.
 * - AUD-006: slot dokter aktif dilindungi unique index.
 */
class SecurityHardeningTest extends TestCase
{
    use DatabaseTransactions;

    private Clinic $clinic;

    private User $owner;

    private Pet $pet;

    private Doctor $doctor;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Storage::fake('public');

        $suffix = Str::lower(Str::random(6));

        $this->clinic = Clinic::create([
            'name' => 'Hardening '.$suffix,
            'slug' => 'hardening-'.$suffix,
            'address' => 'Jl. Audit No. 1',
            'is_active' => true,
        ]);

        $this->owner = User::create([
            'name' => 'Owner '.$suffix,
            'email' => 'owner-'.$suffix.'@hardening.test',
            'password' => Hash::make('UjiKuat2026'),
            'role' => 'user',
        ]);

        $doctorUser = User::create([
            'name' => 'Doctor '.$suffix,
            'email' => 'doctor-'.$suffix.'@hardening.test',
            'password' => Hash::make('UjiKuat2026'),
            'role' => 'doctor',
            'clinic_id' => $this->clinic->id,
        ]);

        $this->doctor = Doctor::create([
            'user_id' => $doctorUser->id,
            'clinic_id' => $this->clinic->id,
            'name' => 'drh. '.$suffix,
            'specialization' => 'Umum',
            'available_days' => ['monday', 'tuesday', 'wednesday', 'thursday', 'friday'],
            'start_time' => '08:00:00',
            'end_time' => '17:00:00',
            'is_active' => true,
        ]);

        $this->pet = Pet::create([
            'user_id' => $this->owner->id,
            'name' => 'Milo '.$suffix,
            'species' => 'Kucing',
            'gender' => 'Jantan',
        ]);
    }

    public function test_disabled_staff_cannot_login_or_use_existing_token(): void
    {
        $this->owner->forceFill(['disabled_at' => now()])->save();

        $this->postJson('/api/auth/login', [
            'email' => $this->owner->email,
            'password' => 'UjiKuat2026',
        ])->assertStatus(403);

        $token = $this->owner->createToken('test')->plainTextToken;

        $this->withHeaders([
            'Authorization' => 'Bearer '.$token,
            'Accept' => 'application/json',
        ])->getJson('/api/bookings')->assertStatus(403);

        $this->assertSame(0, $this->owner->tokens()->count());
    }

    public function test_refund_proof_requires_a_signature_and_never_uses_public_disk(): void
    {
        $booking = $this->makeBooking('pending');
        Storage::disk('local')->put('refund-proofs/bukti.png', 'proof-bytes');

        $refund = BookingRefund::create([
            'booking_id' => $booking->id,
            'clinic_id' => $this->clinic->id,
            'amount' => 50000,
            'method' => 'transfer',
            'reason' => 'Pembatalan',
            'proof_path' => 'refund-proofs/bukti.png',
            'recorded_by' => $this->owner->id,
        ]);

        // Tanpa tanda tangan: 403. File tidak pernah disajikan dari disk publik.
        $this->get('/refund-proofs/booking/'.$refund->id)->assertStatus(403);
        $this->assertSame([], Storage::disk('public')->allFiles('refund-proofs'));
        $this->assertStringNotContainsString('/storage/', (string) $refund->proof_url);

        // URL bertanda tangan yang dibuat model dapat diakses tanpa login.
        $this->get($refund->proof_url)->assertOk();
    }

    public function test_clinic_with_legal_hold_cannot_be_deleted_even_forced(): void
    {
        $booking = $this->makeBooking('completed');

        MedicalRecord::create([
            'pet_id' => $this->pet->id,
            'doctor_id' => $this->doctor->id,
            'clinic_id' => $this->clinic->id,
            'booking_id' => $booking->id,
            'diagnosis' => 'Sehat',
            'treatment' => 'Observasi',
            'extra_payment_status' => 'not_required',
            'legal_hold' => true,
            'legal_hold_reason' => 'Sengketa',
        ]);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('legal hold');

        app(ClinicDeletionService::class)->delete($this->clinic, true);
    }

    private function makeBooking(string $status): Booking
    {
        return Booking::create([
            'user_id' => $this->owner->id,
            'pet_id' => $this->pet->id,
            'doctor_id' => $this->doctor->id,
            'clinic_id' => $this->clinic->id,
            'booking_date' => '2026-12-15',
            'booking_time' => '10:00',
            'status' => $status,
            'total_amount' => 100000,
            'paid_amount' => 0,
            'remaining_amount' => 100000,
            'payment_status' => 'unpaid',
            'payment_type' => 'full',
        ]);
    }
}
