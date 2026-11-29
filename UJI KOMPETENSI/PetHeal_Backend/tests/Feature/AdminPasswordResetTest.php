<?php

namespace Tests\Feature;

use App\Mail\OtpMail;
use App\Models\Clinic;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Alur "lupa kata sandi" dari halaman login admin.
 *
 * Regresi yang dijaga: akun dokter sempat tidak dilayani sama sekali (kode
 * tidak pernah dikirim karena filter peran hanya staf), sehingga pengguna
 * melihat pesan "kode dikirim" tetapi tidak ada email apa pun.
 */
class AdminPasswordResetTest extends TestCase
{
    use RefreshDatabase;

    private string $suffix;
    private Clinic $clinic;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->suffix = strtolower(Str::random(6));

        $this->clinic = Clinic::create([
            'name' => 'Reset ' . $this->suffix,
            'slug' => 'reset-' . $this->suffix,
            'address' => 'Jl. Reset',
            'is_active' => true,
        ]);
    }

    private function makeUser(string $role, string $email, array $extra = []): User
    {
        return User::create(array_merge([
            'name' => ucfirst($role) . ' ' . $this->suffix,
            'email' => $email,
            'password' => Hash::make('password123'),
            'role' => $role,
            'clinic_id' => $this->clinic->id,
        ], $extra));
    }

    public function test_staff_receives_code_and_can_sign_in_with_new_password(): void
    {
        $staff = $this->makeUser('clinic_admin', 'staff' . $this->suffix . '@reset.test');

        $this->post(route('admin.password.send'), ['email' => $staff->email])
            ->assertRedirect(route('admin.password.reset', ['email' => $staff->email]))
            ->assertSessionHas('success');

        $mail = Mail::sent(OtpMail::class)->first();
        $this->assertNotNull($mail, 'Email OTP tidak dikirim untuk akun staf.');
        $this->assertSame(6, strlen($mail->code));

        $this->post(route('admin.password.update'), [
            'email' => $staff->email,
            'code' => str_split($mail->code),
            'password' => 'sandi-baru-123',
            'password_confirmation' => 'sandi-baru-123',
        ])->assertRedirect(route('admin.login'));

        $this->assertTrue(Hash::check('sandi-baru-123', $staff->fresh()->password));
    }

    public function test_doctor_is_served_by_the_same_page_and_sent_to_doctor_login(): void
    {
        $doctor = $this->makeUser('doctor', 'dr' . $this->suffix . '@reset.test');

        $this->post(route('admin.password.send'), ['email' => $doctor->email])
            ->assertRedirect()
            ->assertSessionHas('success');

        $mail = Mail::sent(OtpMail::class)->first();
        $this->assertNotNull($mail, 'Akun dokter tidak menerima email reset.');

        $this->post(route('admin.password.update'), [
            'email' => $doctor->email,
            'code' => str_split($mail->code),
            'password' => 'sandi-dokter-123',
            'password_confirmation' => 'sandi-dokter-123',
        ])->assertRedirect(route('doctor.login'));

        $this->assertTrue(Hash::check('sandi-dokter-123', $doctor->fresh()->password));
    }

    public function test_unknown_email_gets_the_same_generic_answer_without_sending(): void
    {
        $email = 'tidak-ada' . $this->suffix . '@reset.test';

        $this->post(route('admin.password.send'), ['email' => $email])
            ->assertRedirect(route('admin.password.reset', ['email' => $email]))
            ->assertSessionHas('success');

        Mail::assertNothingSent();
    }

    public function test_disabled_staff_is_not_emailed(): void
    {
        $staff = $this->makeUser('admin', 'off' . $this->suffix . '@reset.test', [
            'disabled_at' => now()->subDay(),
        ]);

        $this->post(route('admin.password.send'), ['email' => $staff->email])
            ->assertRedirect();

        Mail::assertNothingSent();
    }
}
