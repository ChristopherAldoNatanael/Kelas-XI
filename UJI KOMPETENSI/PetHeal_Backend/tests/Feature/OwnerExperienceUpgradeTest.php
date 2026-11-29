<?php

namespace Tests\Feature;

use App\Mail\StaffInviteMail;
use App\Models\AuditLog;
use App\Models\Booking;
use App\Models\Clinic;
use App\Models\ClinicExperienceReview;
use App\Models\Doctor;
use App\Models\MedicalRecord;
use App\Models\Notification;
use App\Models\PatientActivationToken;
use App\Models\Pet;
use App\Models\Service;
use App\Models\StaffInvitation;
use App\Models\User;
use App\Services\ClinicReadinessService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Perbaikan dari AUDIT_WEB_PEMILIK_KLINIK.md.
 *
 * Setiap test mewakili satu sambungan yang sebelumnya putus:
 *  - undangan & nonaktifkan staf (P0-4),
 *  - checklist persiapan klinik (P0-6),
 *  - publikasi klinik draft/aktif (P1-5),
 *  - booking terjadwal & reschedule dari panel (P0-5, P1-8),
 *  - rekam medis wajib dikonfirmasi sebelum menyelesaikan kunjungan (P1-9),
 *  - legal hold menahan void (P1-11),
 *  - libur klinik menutup slot (P1-7),
 *  - filter audit log (P1-19),
 *  - balasan ulasan (P1-18),
 *  - aktivasi akun pasien walk-in (P2-14),
 *  - notifikasi internal staf (P1-10).
 */
class OwnerExperienceUpgradeTest extends TestCase
{
    use DatabaseTransactions;

    private string $suffix;
    private Clinic $clinic;
    private User $admin;
    private User $owner;
    private Pet $pet;
    private Doctor $doctor;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Mail::fake();

        $this->suffix = strtolower(Str::random(6));

        $this->clinic = Clinic::create([
            'name' => 'Klinik Upgrade ' . $this->suffix,
            'slug' => 'klinik-upgrade-' . $this->suffix,
            'address' => 'Jl. Upgrade 1',
            'phone' => '021-100',
            'email' => 'upgrade-' . $this->suffix . '@test.local',
            'city' => 'Bandung',
            'primary_color' => '#18C964',
            'is_active' => true,
            'opening_time' => '08:00',
            'closing_time' => '20:00',
            'operating_days' => ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'],
            'latitude' => -6.9,
            'longitude' => 107.6,
            'license_number' => 'IZIN-' . $this->suffix,
        ]);

        $this->admin = User::create([
            'name' => 'Admin Upgrade',
            'email' => 'admin-upgrade-' . $this->suffix . '@test.local',
            'password' => Hash::make('password123'),
            'role' => 'clinic_admin',
            'clinic_id' => $this->clinic->id,
        ]);

        $this->owner = User::create([
            'name' => 'Pemilik Upgrade',
            'email' => 'owner-upgrade-' . $this->suffix . '@test.local',
            'password' => Hash::make('password123'),
            'role' => 'user',
        ]);

        $this->pet = Pet::create([
            'user_id' => $this->owner->id,
            'name' => 'Mochi',
            'species' => 'cat',
        ]);

        $this->doctor = Doctor::create([
            'clinic_id' => $this->clinic->id,
            'name' => 'drh. Upgrade',
            'specialization' => 'Umum',
            'available_days' => ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'],
            'start_time' => '09:00',
            'end_time' => '12:00',
            'is_active' => true,
        ]);
    }

    private function tomorrow(): string
    {
        return now()->addDay()->toDateString();
    }

    private function makeBooking(array $overrides = []): Booking
    {
        return Booking::create(array_merge([
            'user_id' => $this->owner->id,
            'pet_id' => $this->pet->id,
            'doctor_id' => $this->doctor->id,
            'clinic_id' => $this->clinic->id,
            'booking_date' => $this->tomorrow(),
            'booking_time' => '09:00',
            'status' => 'confirmed',
            'payment_status' => 'paid',
            'total_amount' => 100000,
            'paid_amount' => 100000,
            'remaining_amount' => 0,
        ], $overrides));
    }

    // ── Staf ────────────────────────────────────────────────────────────────

    public function test_owner_can_invite_staff_and_staff_activates_own_password(): void
    {
        $email = 'staff-' . $this->suffix . '@test.local';

        $response = $this->actingAs($this->admin)->post(route('admin.staff.store'), [
            'name' => 'Resepsionis Baru',
            'email' => $email,
            'role' => 'admin',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('staff_invitations', [
            'clinic_id' => $this->clinic->id,
            'email' => $email,
            'role' => 'admin',
        ]);

        $token = null;
        Mail::assertSent(StaffInviteMail::class, function (StaffInviteMail $mail) use (&$token) {
            $token = basename(parse_url($mail->activationUrl, PHP_URL_PATH));

            return true;
        });

        $this->assertNotNull($token);

        $this->post(route('admin.staff.activate', ['token' => $token]), [
            'password' => 'sandi-baru-123',
            'password_confirmation' => 'sandi-baru-123',
        ])->assertRedirect(route('admin.login'));

        $staff = User::where('email', $email)->first();
        $this->assertNotNull($staff);
        $this->assertSame($this->clinic->id, $staff->clinic_id);
        $this->assertSame('admin', $staff->role);
        $this->assertTrue(Hash::check('sandi-baru-123', $staff->password));

        // Tautan yang sama tidak boleh membuat akun kedua.
        $this->post(route('admin.staff.activate', ['token' => $token]), [
            'password' => 'sandi-baru-456',
            'password_confirmation' => 'sandi-baru-456',
        ])->assertRedirect(route('admin.login'));

        $this->assertSame(1, User::where('email', $email)->count());
    }

    public function test_disabled_staff_loses_access_immediately(): void
    {
        $staff = User::create([
            'name' => 'Staf Nonaktif',
            'email' => 'nonaktif-' . $this->suffix . '@test.local',
            'password' => Hash::make('password123'),
            'role' => 'admin',
            'clinic_id' => $this->clinic->id,
            'disabled_at' => now(),
        ]);

        $this->actingAs($staff)
            ->get(route('admin.dashboard'))
            ->assertRedirect(route('admin.login'));
    }

    public function test_owner_cannot_disable_their_own_account(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.staff.toggle', $this->admin->id))
            ->assertSessionHas('error');

        $this->assertNull($this->admin->fresh()->disabled_at);
    }

    // ── Kesiapan & publikasi ────────────────────────────────────────────────

    public function test_readiness_checklist_reflects_missing_and_completed_steps(): void
    {
        $service = app(ClinicReadinessService::class);

        $fresh = Clinic::create([
            'name' => 'Klinik Kosong ' . $this->suffix,
            'slug' => 'klinik-kosong-' . $this->suffix,
            'address' => 'Jl. Kosong',
            'is_active' => true,
            'is_published' => false,
        ]);

        $before = $service->forClinic($fresh);
        $states = collect($before['steps'])->keyBy('key');

        $this->assertFalse($states['doctors']['done']);
        $this->assertFalse($states['services']['done']);
        $this->assertFalse($states['hours']['done']);
        $this->assertFalse($states['publish']['done']);
        $this->assertFalse($before['ready']);

        Cache::flush();

        Doctor::create([
            'clinic_id' => $fresh->id,
            'name' => 'drh. Siap',
            'specialization' => 'Umum',
            'available_days' => ['monday'],
            'start_time' => '09:00',
            'end_time' => '12:00',
            'is_active' => true,
        ]);
        Service::create([
            'clinic_id' => $fresh->id,
            'name' => 'Konsultasi',
            'price' => 100000,
            'is_active' => true,
        ]);

        $after = $service->forClinic($fresh->fresh());
        $statesAfter = collect($after['steps'])->keyBy('key');

        $this->assertTrue($statesAfter['doctors']['done']);
        $this->assertTrue($statesAfter['services']['done']);
        $this->assertFalse($statesAfter['publish']['done']);
    }

    public function test_payment_step_uses_demo_account_fallback_without_nagging(): void
    {
        config([
            'services.midtrans.environment' => 'sandbox',
            'services.midtrans.central_fallback.enabled' => true,
            'services.midtrans.central.sandbox.server_key' => 'SB-Mid-server-demo',
        ]);
        Cache::flush();

        $clinic = Clinic::create([
            'name' => 'Klinik Demo ' . $this->suffix,
            'slug' => 'klinik-demo-' . $this->suffix,
            'address' => 'Jl. Demo',
            'is_active' => true,
            'is_published' => true,
        ]);

        $readiness = app(ClinicReadinessService::class)->forClinic($clinic);
        $paymentStep = collect($readiness['steps'])->firstWhere('key', 'payment');

        $this->assertSame('demo', $readiness['meta']['payment_mode']);
        $this->assertTrue($paymentStep['done'], 'Langkah pembayaran harus selesai saat akun demo tersedia.');
        $this->assertNotContains('payment', collect($readiness['alerts'])->pluck('key')->all());

        $demoAdmin = User::create([
            'name' => 'Admin Demo',
            'email' => 'demo-' . $this->suffix . '@test.local',
            'password' => Hash::make('password123'),
            'role' => 'clinic_admin',
            'clinic_id' => $clinic->id,
        ]);

        $this->actingAs($demoAdmin)
            ->get(route('admin.payments.index'))
            ->assertOk()
            ->assertSee('akun Midtrans pusat', false)
            ->assertDontSee('Pembayaran online belum aktif', false);

        // Tanpa akun pusat, peringatan setup memang perlu muncul.
        config(['services.midtrans.central_fallback.enabled' => false]);
        Cache::flush();

        $withoutFallback = app(ClinicReadinessService::class)->forClinic($clinic);
        $this->assertSame('none', $withoutFallback['meta']['payment_mode']);
        $this->assertContains('payment', collect($withoutFallback['alerts'])->pluck('key')->all());
    }

    public function test_dashboard_shows_clinic_preparation_checklist(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Persiapan klinik');
    }

    public function test_publishing_requires_services_and_rejects_empty_clinic(): void
    {
        $empty = Clinic::create([
            'name' => 'Klinik Belum Siap ' . $this->suffix,
            'slug' => 'klinik-belum-siap-' . $this->suffix,
            'address' => 'Jl. Belum Siap',
            'is_active' => true,
            'is_published' => false,
            'opening_time' => '08:00',
            'closing_time' => '17:00',
        ]);

        $emptyAdmin = User::create([
            'name' => 'Admin Belum Siap',
            'email' => 'belumsiap-' . $this->suffix . '@test.local',
            'password' => Hash::make('password123'),
            'role' => 'clinic_admin',
            'clinic_id' => $empty->id,
        ]);

        $this->actingAs($emptyAdmin)
            ->post(route('admin.settings.clinic.publish'))
            ->assertSessionHas('error');

        $this->assertFalse((bool) $empty->fresh()->is_published);

        Doctor::create([
            'clinic_id' => $empty->id,
            'name' => 'drh. Siap',
            'specialization' => 'Umum',
            'available_days' => ['monday'],
            'start_time' => '09:00',
            'end_time' => '12:00',
            'is_active' => true,
        ]);
        Service::create([
            'clinic_id' => $empty->id,
            'name' => 'Konsultasi',
            'price' => 100000,
            'is_active' => true,
        ]);

        $this->actingAs($emptyAdmin)
            ->post(route('admin.settings.clinic.publish'))
            ->assertSessionHas('success');

        $this->assertTrue((bool) $empty->fresh()->is_published);
    }

    // ── Booking dari panel ──────────────────────────────────────────────────

    public function test_staff_can_create_scheduled_booking_from_panel(): void
    {
        $service = Service::create([
            'clinic_id' => $this->clinic->id,
            'name' => 'Konsultasi',
            'price' => 150000,
            'is_active' => true,
        ]);

        $this->actingAs($this->admin)->post(route('admin.bookings.store'), [
            'user_id' => $this->owner->id,
            'pet_id' => $this->pet->id,
            'doctor_id' => $this->doctor->id,
            'service_id' => $service->id,
            'booking_date' => $this->tomorrow(),
            'booking_time' => '10:00',
            'notes' => 'Booking lewat telepon',
            'confirm_now' => 1,
        ])->assertRedirect();

        $booking = Booking::where('clinic_id', $this->clinic->id)
            ->where('booking_time', '10:00')
            ->first();

        $this->assertNotNull($booking);
        $this->assertSame('confirmed', $booking->status);
        $this->assertSame($this->admin->id, $booking->created_by_user_id);
        $this->assertEquals(150000, (float) $booking->total_amount);
    }

    public function test_admin_booking_rejects_a_slot_that_is_already_taken(): void
    {
        $this->makeBooking(['booking_time' => '10:00']);

        $this->actingAs($this->admin)->post(route('admin.bookings.store'), [
            'user_id' => $this->owner->id,
            'pet_id' => $this->pet->id,
            'doctor_id' => $this->doctor->id,
            'booking_date' => $this->tomorrow(),
            'booking_time' => '10:00',
        ])->assertSessionHas('error');

        $this->assertSame(1, Booking::where('clinic_id', $this->clinic->id)->count());
    }

    public function test_reschedule_moves_booking_without_cancelling_it(): void
    {
        $booking = $this->makeBooking(['booking_time' => '09:00']);

        $response = $this->actingAs($this->admin)->post(route('admin.bookings.reschedule', $booking->id), [
            'booking_date' => $this->tomorrow(),
            'booking_time' => '11:00',
            'reason' => 'Permintaan pasien',
        ]);

        $response->assertRedirect();
        $this->assertSame('11:00', $booking->fresh()->booking_time);
        $this->assertSame('confirmed', $booking->fresh()->status);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'booking.reschedule',
            'model_id' => $booking->id,
        ]);
    }

    public function test_completing_without_medical_record_requires_explicit_confirmation(): void
    {
        $booking = $this->makeBooking();

        $this->actingAs($this->admin)
            ->post(route('admin.bookings.complete', $booking->id))
            ->assertSessionHas('error');

        $this->assertSame('confirmed', $booking->fresh()->status);

        $this->actingAs($this->admin)
            ->post(route('admin.bookings.complete', $booking->id), ['confirm_no_record' => 1])
            ->assertSessionHas('warning');

        $this->assertSame('completed', $booking->fresh()->status);
    }

    // ── Rekam medis & libur ─────────────────────────────────────────────────

    public function test_void_is_blocked_while_legal_hold_is_active(): void
    {
        $booking = $this->makeBooking();

        $record = MedicalRecord::create([
            'booking_id' => $booking->id,
            'pet_id' => $this->pet->id,
            'doctor_id' => $this->doctor->id,
            'clinic_id' => $this->clinic->id,
            'diagnosis' => 'Sehat',
            'treatment' => 'Observasi',
            'legal_hold' => true,
            'legal_hold_reason' => 'Sengketa pasien',
        ]);

        $this->actingAs($this->admin)
            ->delete(route('admin.medical-records.destroy', $record->id), [
                'void_reason' => 'Salah input data pemeriksaan',
            ])
            ->assertSessionHas('error');

        $this->assertNotSame(MedicalRecord::STATUS_VOID, $record->fresh()->status);
    }

    public function test_clinic_closure_removes_available_slots(): void
    {
        \App\Models\ClinicClosure::create([
            'clinic_id' => $this->clinic->id,
            'start_date' => $this->tomorrow(),
            'end_date' => $this->tomorrow(),
            'reason' => 'Libur nasional',
            'created_by' => $this->admin->id,
        ]);

        $response = $this->actingAs($this->admin)->getJson(route('admin.bookings.slots', [
            'doctor_id' => $this->doctor->id,
            'date' => $this->tomorrow(),
        ]));

        $response->assertOk()
            ->assertJsonPath('schedule.is_working_day', false);

        $this->assertSame([], $response->json('slots'));
    }

    // ── Audit, ulasan, pasien walk-in ───────────────────────────────────────

    public function test_audit_log_can_be_filtered_by_action(): void
    {
        AuditLog::create([
            'user_id' => $this->admin->id,
            'clinic_id' => $this->clinic->id,
            'action' => 'booking.confirm',
            'description' => 'Konfirmasi booking unik',
        ]);
        AuditLog::create([
            'user_id' => $this->admin->id,
            'clinic_id' => $this->clinic->id,
            'action' => 'payment.confirm',
            'description' => 'Konfirmasi pembayaran unik',
        ]);

        $this->actingAs($this->admin)
            ->get(route('admin.audit-logs', ['action' => base64_encode('booking.confirm')]))
            ->assertOk()
            ->assertSee('Konfirmasi booking unik');

        $this->actingAs($this->admin)
            ->get(route('admin.audit-logs', ['action' => base64_encode('booking.confirm')]))
            ->assertDontSee('Konfirmasi pembayaran unik');
    }

    public function test_owner_can_reply_to_clinic_review(): void
    {
        $booking = $this->makeBooking(['status' => 'completed']);

        $review = ClinicExperienceReview::create([
            'clinic_id' => $this->clinic->id,
            'user_id' => $this->owner->id,
            'booking_id' => $booking->id,
            'rating' => 4,
            'review' => 'Waktu tunggu agak lama.',
        ]);

        $this->actingAs($this->admin)
            ->post(route('admin.clinic-reviews.reply', $review->id), [
                'reply' => 'Terima kasih, kami sudah menambah petugas pada jam sibuk.',
            ])
            ->assertRedirect();

        $this->assertNotNull($review->fresh()->reply);
        $this->assertSame($this->admin->id, $review->fresh()->replied_by);
    }

    public function test_walk_in_patient_activation_replaces_internal_email(): void
    {
        $patient = User::create([
            'name' => 'Pasien Walkin',
            'email' => 'walkin.' . $this->suffix . '@petheal.local',
            'password' => Hash::make(Str::random(32)),
            'role' => 'user',
        ]);

        $token = PatientActivationToken::newToken();
        PatientActivationToken::create([
            'user_id' => $patient->id,
            'clinic_id' => $this->clinic->id,
            'token_hash' => PatientActivationToken::hashToken($token),
            'expires_at' => now()->addDays(7),
        ]);

        $email = 'pasien-asli-' . $this->suffix . '@test.local';

        $this->post(route('patient.activate', ['token' => $token]), [
            'email' => $email,
            'password' => 'sandi-pasien-1',
            'password_confirmation' => 'sandi-pasien-1',
        ])->assertOk();

        $this->assertSame($email, $patient->fresh()->email);
        $this->assertNotNull($patient->fresh()->email_verified_at);
        $this->assertNotNull(PatientActivationToken::first()->consumed_at);
    }

    public function test_slot_interval_follows_clinic_setting(): void
    {
        $this->clinic->update(['slot_interval_minutes' => 15]);

        $response = $this->actingAs($this->admin)->getJson(route('admin.bookings.slots', [
            'doctor_id' => $this->doctor->id,
            'date' => $this->tomorrow(),
        ]));

        $response->assertOk();

        $times = collect($response->json('slots'))->pluck('time')->all();

        $this->assertSame(['09:00', '09:15', '09:30'], array_slice($times, 0, 3));
        $this->assertCount(12, $times);
    }

    public function test_new_owner_pages_render_without_errors(): void
    {
        $this->clinic->update(['opening_time' => '08:00', 'closing_time' => '17:00']);

        foreach ([
            'admin.staff.index',
            'admin.clinic-reviews.index',
            'admin.reports.monthly',
            'admin.notifications.index',
            'admin.bookings.create',
            'admin.audit-logs',
        ] as $routeName) {
            $this->actingAs($this->admin)
                ->get(route($routeName))
                ->assertOk();
        }

        $this->actingAs($this->admin)
            ->get(route('admin.settings', ['tab' => 'klinik']))
            ->assertOk();

        $this->actingAs($this->admin)
            ->get(route('admin.settings', ['tab' => 'keamanan']))
            ->assertOk();

        $this->actingAs($this->admin)
            ->getJson(route('admin.notifications.feed'))
            ->assertOk()
            ->assertJsonStructure(['success', 'unread', 'items']);

        // Halaman publik (tanpa login) membaca data yang sama dari tabel klinik.
        $this->get(route('public.clinics'))->assertOk();
        $this->get(route('public.clinic', $this->clinic->slug))->assertOk();
        $this->get(route('public.queue', $this->clinic->slug))->assertOk();
    }

    public function test_new_booking_creates_internal_staff_notification(): void
    {
        $this->makeBooking();

        $this->assertTrue(
            Notification::where('user_id', $this->admin->id)
                ->where('clinic_id', $this->clinic->id)
                ->where('type', 'booking')
                ->exists()
        );
    }

    public function test_service_offer_expiry_command_marks_expired_offers(): void
    {
        $request = \App\Models\ServiceRequest::create([
            'code' => 'SR-' . strtoupper(Str::random(6)),
            'user_id' => $this->owner->id,
            'clinic_id' => $this->clinic->id,
            'pet_id' => $this->pet->id,
            'need_type' => 'consultation',
            'complaint' => 'Kontrol rutin',
            'status' => \App\Models\ServiceRequest::STATUS_OFFERED,
            'offer_valid_until' => Carbon::now()->subHour(),
        ]);

        $this->artisan('service-requests:expire-offers')->assertSuccessful();

        $this->assertSame(
            \App\Models\ServiceRequest::STATUS_EXPIRED,
            $request->fresh()->status
        );
    }
}
