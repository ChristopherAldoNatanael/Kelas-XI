<?php

namespace Tests\Feature;

use App\Models\Bank;
use App\Models\Booking;
use App\Models\Clinic;
use App\Models\Doctor;
use App\Models\Pet;
use App\Models\Service;
use App\Models\User;
use App\Models\UserRefundAccount;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Nomor rekening tujuan refund di halaman booking admin.
 *
 * Aturan yang dijaga test ini:
 *  1. Halaman detail hanya memuat nomor TERSAMAR; nomor utuh tidak ikut di HTML.
 *  2. Nomor utuh hanya keluar lewat aksi eksplisit, dan aksi itu tercatat di
 *     `audit_logs`.
 *  3. Rekening yang sudah ditolak atau dinonaktifkan tidak pernah ditawarkan
 *     sebagai tujuan transfer.
 *  4. Admin klinik lain tidak bisa membuka rekening booking di luar kliniknya.
 */
class AdminBookingRefundAccountTest extends TestCase
{
    use DatabaseTransactions;

    private const ACCOUNT_NUMBER = '1234567890';

    private Clinic $clinic;

    private User $admin;

    private User $owner;

    private Booking $booking;

    private Bank $bank;

    protected function setUp(): void
    {
        parent::setUp();

        $suffix = Str::lower(Str::random(6));

        $this->clinic = Clinic::create([
            'name' => 'Refund Reveal '.$suffix,
            'slug' => 'refund-reveal-'.$suffix,
            'address' => 'Jl. Refund Reveal No. 2',
            'is_active' => true,
        ]);

        $this->admin = User::create([
            'name' => 'refundrevealadmin'.$suffix,
            'email' => 'refundrevealadmin'.$suffix.'@refundreveal.test',
            'password' => Hash::make('UjiKuat2026'),
            'role' => 'clinic_admin',
            'clinic_id' => $this->clinic->id,
        ]);

        $this->owner = User::create([
            'name' => 'Pemilik Reveal '.$suffix,
            'email' => 'refundrevealowner'.$suffix.'@refundreveal.test',
            'password' => Hash::make('UjiKuat2026'),
            'role' => 'user',
            'phone' => '081200000001',
        ]);

        $doctorUser = User::create([
            'name' => 'refundrevealdoctor'.$suffix,
            'email' => 'refundrevealdoctor'.$suffix.'@refundreveal.test',
            'password' => Hash::make('UjiKuat2026'),
            'role' => 'doctor',
            'clinic_id' => $this->clinic->id,
        ]);

        $doctor = Doctor::create([
            'user_id' => $doctorUser->id,
            'name' => 'Dr Reveal '.$suffix,
            'email' => $doctorUser->email,
            'specialization' => 'Umum',
            'is_active' => true,
            'clinic_id' => $this->clinic->id,
            'available_days' => ['monday', 'tuesday', 'wednesday', 'thursday', 'friday'],
            'start_time' => '08:00:00',
            'end_time' => '17:00:00',
        ]);

        $service = Service::create([
            'name' => 'Konsultasi Reveal '.$suffix,
            'price' => 100000,
            'is_active' => true,
            'clinic_id' => $this->clinic->id,
        ]);

        $pet = Pet::create([
            'user_id' => $this->owner->id,
            'name' => 'RevealPet',
            'species' => 'Cat',
            'gender' => 'male',
        ]);

        $this->booking = Booking::create([
            'user_id' => $this->owner->id,
            'pet_id' => $pet->id,
            'doctor_id' => $doctor->id,
            'service_id' => $service->id,
            'clinic_id' => $this->clinic->id,
            'booking_date' => Carbon::tomorrow()->format('Y-m-d'),
            'booking_time' => '09:00:00',
            'status' => 'cancelled',
            'payment_type' => 'full',
            'payment_method' => 'QRIS',
            'payment_status' => Booking::PAYMENT_REFUND_PENDING,
            'total_amount' => 100000,
            'paid_amount' => 100000,
            'remaining_amount' => 0,
        ]);

        $this->bank = Bank::create([
            'code' => 'reveal_bank_'.$suffix,
            'name' => 'Bank Reveal '.$suffix,
            'short_name' => 'RVL',
            'bank_category' => Bank::CATEGORY_SWASTA,
            'account_number_min_length' => 10,
            'account_number_max_length' => 12,
            'validation_rule_status' => Bank::RULE_FALLBACK,
            'validation_source' => 'Kebijakan uji',
            'is_active' => true,
            'sort_order' => 1,
        ]);
    }

    private function makeAccount(string $status, bool $primary = true): UserRefundAccount
    {
        return UserRefundAccount::create([
            'user_id' => $this->owner->id,
            'bank_id' => $this->bank->id,
            'account_number' => self::ACCOUNT_NUMBER,
            'account_number_hash' => hash('sha256', $this->bank->id.':'.self::ACCOUNT_NUMBER),
            'account_holder_name' => $this->owner->name,
            'verification_status' => $status,
            'is_primary' => $primary,
            'ownership_confirmed_at' => now(),
            'last_validated_at' => now(),
        ]);
    }

    private function revealUrl(): string
    {
        return route('admin.bookings.refund-account.reveal', $this->booking->id);
    }

    public function test_halaman_booking_hanya_memuat_nomor_tersamar(): void
    {
        $this->makeAccount(UserRefundAccount::STATUS_FORMAT_VALID);

        $response = $this->actingAs($this->admin)->get(route('admin.bookings.show', $this->booking->id));

        $response->assertOk();
        // Empat digit terakhir boleh tampil sebagai pengenal, nomor utuh tidak.
        $response->assertSee('7890');
        $response->assertDontSee(self::ACCOUNT_NUMBER);
        $response->assertSee(__('admin.refund_account_reveal_button'));
    }

    public function test_nomor_penuh_hanya_keluar_lewat_aksi_eksplisit_dan_tercatat(): void
    {
        $this->makeAccount(UserRefundAccount::STATUS_FORMAT_VALID);

        $response = $this->actingAs($this->admin)->postJson($this->revealUrl());

        $response->assertOk();
        $response->assertJsonPath('data.account_number', self::ACCOUNT_NUMBER);
        $response->assertJsonPath('data.bank_name', $this->bank->name);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'refund_account.reveal',
            'model_id' => $this->booking->id,
            'user_id' => $this->admin->id,
        ]);
    }

    public function test_rekening_yang_ditolak_tidak_ditawarkan_sebagai_tujuan_transfer(): void
    {
        $this->makeAccount(UserRefundAccount::STATUS_REJECTED);

        $page = $this->actingAs($this->admin)->get(route('admin.bookings.show', $this->booking->id));
        $page->assertOk();
        $page->assertDontSee(self::ACCOUNT_NUMBER);
        $page->assertSee(__('admin.refund_account_blocked_title'));
        $page->assertDontSee(__('admin.refund_account_reveal_button'));

        $this->actingAs($this->admin)
            ->postJson($this->revealUrl())
            ->assertNotFound()
            ->assertJsonPath('code', 'no_refund_account');
    }

    public function test_rekening_utama_diutamakan_dan_yang_ditolak_dilewati(): void
    {
        $rejectedPrimary = $this->makeAccount(UserRefundAccount::STATUS_REJECTED, true);
        $usableSecondary = UserRefundAccount::create([
            'user_id' => $this->owner->id,
            'bank_id' => $this->bank->id,
            'account_number' => '9990001112',
            'account_number_hash' => hash('sha256', $this->bank->id.':9990001112'),
            'account_holder_name' => $this->owner->name,
            'verification_status' => UserRefundAccount::STATUS_ADMIN_CONFIRMED,
            'is_primary' => false,
            'ownership_confirmed_at' => now(),
            'last_validated_at' => now(),
        ]);

        $response = $this->actingAs($this->admin)->postJson($this->revealUrl());

        $response->assertOk();
        $response->assertJsonPath('data.account_number', '9990001112');
        $this->assertNotSame($rejectedPrimary->id, $usableSecondary->id);
    }

    public function test_admin_klinik_lain_tidak_bisa_membuka_nomor_rekening(): void
    {
        $this->makeAccount(UserRefundAccount::STATUS_FORMAT_VALID);

        $suffix = Str::lower(Str::random(6));
        $otherClinic = Clinic::create([
            'name' => 'Klinik Lain '.$suffix,
            'slug' => 'klinik-lain-'.$suffix,
            'address' => 'Jl. Lain No. 3',
            'is_active' => true,
        ]);

        $otherAdmin = User::create([
            'name' => 'adminlain'.$suffix,
            'email' => 'adminlain'.$suffix.'@refundreveal.test',
            'password' => Hash::make('UjiKuat2026'),
            'role' => 'clinic_admin',
            'clinic_id' => $otherClinic->id,
        ]);

        $this->actingAs($otherAdmin)->postJson($this->revealUrl())->assertNotFound();

        $this->assertDatabaseMissing('audit_logs', [
            'action' => 'refund_account.reveal',
            'user_id' => $otherAdmin->id,
        ]);
    }
}
