<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\ChatConversation;
use App\Models\ChatMessage;
use App\Models\Clinic;
use App\Models\Doctor;
use App\Models\DoctorScheduleException;
use App\Models\MedicalRecord;
use App\Models\Notification;
use App\Models\Pet;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Alur portal dokter yang tidak boleh berhenti di tengah jalan.
 *
 * Regresi yang dijaga:
 * - booking tidak boleh ditutup tanpa rekam medis atau tanpa pelunasan
 *   kecuali dokter menyatakannya secara sadar (sama seperti panel admin);
 * - akun dokter yang dinonaktifkan langsung kehilangan akses;
 * - halaman jadwal tetap bisa dirender saat ada banyak pengecualian;
 * - label tombol dasbor tidak lagi berisi teks ganda "Semua Booking=".
 */
class DoctorPortalFlowTest extends TestCase
{
    use DatabaseTransactions;

    private string $suffix;

    private Clinic $clinic;

    private User $doctorUser;

    private Doctor $doctor;

    private User $owner;

    private Pet $pet;

    private Service $service;

    private Booking $booking;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        $this->suffix = strtolower(Str::random(6));

        $this->clinic = Clinic::create([
            'name' => 'Flow '.$this->suffix,
            'slug' => 'flow-'.$this->suffix,
            'address' => 'Jl. Flow',
            'is_active' => true,
        ]);

        $this->doctorUser = User::create([
            'name' => 'dr. Flow '.$this->suffix,
            'email' => 'drflow'.$this->suffix.'@flow.test',
            'password' => Hash::make('UjiKuat2026'),
            'role' => 'doctor',
            'clinic_id' => $this->clinic->id,
        ]);

        $this->doctor = Doctor::create([
            'user_id' => $this->doctorUser->id,
            'clinic_id' => $this->clinic->id,
            'name' => 'dr. Flow '.$this->suffix,
            'specialization' => 'Umum',
            'email' => $this->doctorUser->email,
            'is_active' => true,
            'available_days' => ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'],
            'start_time' => '08:00',
            'end_time' => '17:00',
        ]);

        $this->owner = User::create([
            'name' => 'Owner Flow '.$this->suffix,
            'email' => 'ownerflow'.$this->suffix.'@flow.test',
            'password' => Hash::make('UjiKuat2026'),
            'role' => 'user',
            'clinic_id' => $this->clinic->id,
        ]);

        $this->pet = Pet::create([
            'user_id' => $this->owner->id,
            'name' => 'Mochi '.$this->suffix,
            'species' => 'Cat',
            'gender' => 'male',
        ]);

        $this->service = Service::create([
            'name' => 'Konsultasi '.$this->suffix,
            'price' => 100000,
            'is_active' => true,
            'clinic_id' => $this->clinic->id,
        ]);

        $this->booking = Booking::create([
            'user_id' => $this->owner->id,
            'pet_id' => $this->pet->id,
            'doctor_id' => $this->doctor->id,
            'service_id' => $this->service->id,
            'clinic_id' => $this->clinic->id,
            'booking_date' => Carbon::today()->format('Y-m-d'),
            'booking_time' => '09:00',
            'status' => 'confirmed',
            'payment_type' => 'full',
            'payment_status' => 'unpaid',
            'total_amount' => 100000,
            'paid_amount' => 0,
            'remaining_amount' => 100000,
        ]);
    }

    public function test_complete_is_blocked_without_record_and_unpaid_confirmation(): void
    {
        $this->actingAs($this->doctorUser)
            ->post(route('doctor.bookings.complete', $this->booking->id))
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertSame('confirmed', $this->booking->fresh()->status);
    }

    public function test_complete_requires_payment_confirmation_even_with_record(): void
    {
        MedicalRecord::create([
            'booking_id' => $this->booking->id,
            'pet_id' => $this->pet->id,
            'doctor_id' => $this->doctor->id,
            'clinic_id' => $this->clinic->id,
            'diagnosis' => 'Sehat',
            'treatment' => 'Observasi',
        ]);

        $this->actingAs($this->doctorUser)
            ->post(route('doctor.bookings.complete', $this->booking->id))
            ->assertSessionHas('error');

        $this->assertSame('confirmed', $this->booking->fresh()->status);
    }

    public function test_complete_succeeds_with_explicit_confirmations_and_is_audited(): void
    {
        $this->actingAs($this->doctorUser)
            ->post(route('doctor.bookings.complete', $this->booking->id), [
                'confirm_no_record' => 1,
                'confirm_unpaid' => 1,
            ])
            ->assertRedirect();

        $this->assertSame('completed', $this->booking->fresh()->status);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'doctor.booking.complete',
            'model_id' => $this->booking->id,
        ]);
    }

    public function test_disabled_doctor_cannot_login_and_loses_existing_session(): void
    {
        $this->actingAs($this->doctorUser)
            ->get(route('doctor.dashboard'))
            ->assertOk();

        $this->doctorUser->forceFill(['disabled_at' => now()])->save();

        $this->actingAs($this->doctorUser)
            ->get(route('doctor.dashboard'))
            ->assertRedirect(route('doctor.login'));

        auth()->logout();

        $this->post(route('doctor.login.post'), [
            'email' => $this->doctorUser->email,
            'password' => 'UjiKuat2026',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_schedule_page_counts_conflicts_and_renders(): void
    {
        $date = Carbon::tomorrow()->toDateString();

        DoctorScheduleException::create([
            'doctor_id' => $this->doctor->id,
            'clinic_id' => $this->clinic->id,
            'date' => $date,
            'is_closed' => true,
            'reason' => 'Cuti keluarga',
        ]);

        Booking::create([
            'user_id' => $this->owner->id,
            'pet_id' => $this->pet->id,
            'doctor_id' => $this->doctor->id,
            'service_id' => $this->service->id,
            'clinic_id' => $this->clinic->id,
            'booking_date' => $date,
            'booking_time' => '09:00',
            'status' => 'confirmed',
            'payment_type' => 'full',
            'payment_status' => 'unpaid',
            'total_amount' => 100000,
            'paid_amount' => 0,
            'remaining_amount' => 100000,
        ]);

        $this->actingAs($this->doctorUser)
            ->get(route('doctor.schedule.index'))
            ->assertOk()
            ->assertSee('1 booking di luar jadwal', false);
    }

    public function test_doctor_pages_render_with_new_actions(): void
    {
        $record = MedicalRecord::create([
            'booking_id' => $this->booking->id,
            'pet_id' => $this->pet->id,
            'doctor_id' => $this->doctor->id,
            'clinic_id' => $this->clinic->id,
            'diagnosis' => 'Sehat',
            'treatment' => 'Observasi',
        ]);

        $this->actingAs($this->doctorUser)
            ->get(route('doctor.bookings.show', $this->booking->id))
            ->assertOk()
            ->assertSee('Pesan pemilik', false)
            ->assertSee('Pembayaran', false);

        $this->actingAs($this->doctorUser)
            ->get(route('doctor.medical-records.show', $record->id))
            ->assertOk()
            ->assertSee('Ajukan pembatalan rekam medis', false);

        $this->actingAs($this->doctorUser)
            ->get(route('doctor.queue.index'))
            ->assertOk()
            ->assertSee('Daftarkan ke antrian', false);

        $this->actingAs($this->doctorUser)
            ->get(route('doctor.profile.edit'))
            ->assertOk()
            ->assertSee('Simpan Profil', false);

        $this->actingAs($this->doctorUser)
            ->get(route('doctor.notifications.index'))
            ->assertOk();
    }

    public function test_dashboard_shows_clean_all_bookings_button(): void
    {
        $this->actingAs($this->doctorUser)
            ->get(route('doctor.dashboard'))
            ->assertOk()
            ->assertDontSee('Semua Booking=', false);
    }

    public function test_new_booking_notifies_doctor_and_feed_lists_it(): void
    {
        // Booking pada setUp sudah memicu notifikasi ke dokter yang ditugaskan.
        $this->assertDatabaseHas('notifications', [
            'user_id' => $this->doctorUser->id,
            'clinic_id' => $this->clinic->id,
            'type' => 'booking',
        ]);

        $feed = $this->actingAs($this->doctorUser)
            ->getJson(route('doctor.notifications.feed'))
            ->assertOk()
            ->json();

        $this->assertGreaterThanOrEqual(1, $feed['unread']);
        $urls = array_column($feed['items'], 'url');
        $this->assertTrue(
            collect($urls)->contains(fn ($url) => is_string($url) && str_contains($url, '/doctor/bookings/'.$this->booking->id)),
            'Tautan notifikasi dokter harus menuju detail booking.'
        );
    }

    public function test_doctor_can_check_in_patient_and_restore_skipped_queue(): void
    {
        $this->assertNull($this->booking->fresh()->queue_number);

        $this->actingAs($this->doctorUser)
            ->post(route('doctor.queue.check-in', $this->booking->id), ['date' => Carbon::today()->toDateString()])
            ->assertRedirect();

        $booking = $this->booking->fresh();
        $this->assertNotNull($booking->queue_number);
        $this->assertSame('waiting', $booking->queue_status);

        $this->actingAs($this->doctorUser)
            ->post(route('doctor.queue.skip', $booking->id), ['reason' => 'Tidak merespons'])
            ->assertRedirect();
        $this->assertSame('no_show', $booking->fresh()->queue_status);

        $this->actingAs($this->doctorUser)
            ->post(route('doctor.queue.restore', $booking->id))
            ->assertRedirect();
        $this->assertSame('waiting', $booking->fresh()->queue_status);
    }

    public function test_doctor_can_request_void_and_admin_approval_completes_it(): void
    {
        $record = MedicalRecord::create([
            'booking_id' => $this->booking->id,
            'pet_id' => $this->pet->id,
            'doctor_id' => $this->doctor->id,
            'clinic_id' => $this->clinic->id,
            'diagnosis' => 'Salah pasien',
            'treatment' => 'Koreksi',
        ]);

        $this->actingAs($this->doctorUser)
            ->post(route('doctor.medical-records.void-request', $record->id), [
                'reason' => 'Salah memilih pasien saat mengisi rekam medis.',
            ])
            ->assertRedirect();

        $this->assertNotNull($record->fresh()->void_requested_at);

        // Pengajuan kedua tidak menimpa; status tetap menunggu tinjauan.
        $this->actingAs($this->doctorUser)
            ->post(route('doctor.medical-records.void-request', $record->id), [
                'reason' => 'Percobaan kedua yang tidak boleh menimpa.',
            ])
            ->assertSessionHas('warning');

        $admin = User::create([
            'name' => 'Admin Flow',
            'email' => 'adminflow'.$this->suffix.'@flow.test',
            'password' => Hash::make('UjiKuat2026'),
            'role' => 'clinic_admin',
            'clinic_id' => $this->clinic->id,
        ]);

        $this->actingAs($admin)
            ->delete(route('admin.medical-records.destroy', $record->id), [
                'void_reason' => 'Salah memilih pasien saat mengisi rekam medis.',
            ])
            ->assertRedirect();

        $record->refresh();
        $this->assertTrue($record->isVoided());
        $this->assertNull($record->void_requested_at);
    }

    public function test_doctor_can_open_chat_from_booking_and_owner_reply_notifies(): void
    {
        $response = $this->actingAs($this->doctorUser)
            ->post(route('doctor.bookings.chat', $this->booking->id));

        $conversation = ChatConversation::where('booking_id', $this->booking->id)->firstOrFail();
        $response->assertRedirect(route('doctor.chats.show', $conversation->id));

        $before = Notification::where('user_id', $this->doctorUser->id)->count();

        ChatMessage::create([
            'conversation_id' => $conversation->id,
            'sender_id' => $this->owner->id,
            'sender_role' => ChatMessage::ROLE_OWNER,
            'body' => 'Dokter, kucing saya masih muntah.',
        ]);

        $this->assertGreaterThan(
            $before,
            Notification::where('user_id', $this->doctorUser->id)->count()
        );
    }
}
