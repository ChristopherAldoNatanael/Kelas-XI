<?php

namespace Tests\Feature;

use App\Models\Clinic;
use App\Models\User;
use App\Rules\StrongPassword;
use App\Services\SuperAdminManagementService;
use App\Services\TotpService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Pengelolaan akun super admin dari web.
 *
 * Yang dijaga (semuanya lapisan server, bukan tampilan):
 *  1. Halaman tidak mengumumkan keberadaannya: akun klinik/dokter mendapat 404.
 *  2. Super admin tanpa 2FA tidak boleh mengelola super admin lain.
 *  3. Halaman terkunci sampai sandi + kode TOTP diketik ulang (langkah tambahan).
 *  4. Akun baru selalu role super_admin, 2FA kosong, dan sandinya dibuat server.
 *  5. Tidak ada aksi destruktif pada akun sendiri.
 *  6. Setiap aksi berhasil meninggalkan jejak di audit_logs.
 */
class SuperAdminManagementTest extends TestCase
{
    use DatabaseTransactions;

    private const USER_AGENT = 'phpunit-superadmin';

    private const PASSWORD = 'SandiUjiKuat2026';

    // -----------------------------------------------------------------
    // 1. Penyembunyian halaman
    // -----------------------------------------------------------------

    public function test_clinic_admin_gets_404_not_403(): void
    {
        $clinic = Clinic::create([
            'name' => 'Klinik Uji '.Str::random(4),
            'slug' => 'klinik-uji-'.Str::lower(Str::random(6)),
            'address' => 'Jl. Uji No. 1',
            'is_active' => true,
        ]);

        $admin = $this->makeUser('clinic_admin', ['clinic_id' => $clinic->id]);

        $this->actingAs($admin)
            ->withHeader('User-Agent', self::USER_AGENT)
            ->get('/admin/super-admins')
            ->assertNotFound();

        // Halaman kunci juga tidak boleh mengumumkan dirinya.
        $this->actingAs($admin)
            ->withHeader('User-Agent', self::USER_AGENT)
            ->get('/admin/super-admins/unlock')
            ->assertNotFound();
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/admin/super-admins')->assertRedirect('/admin/login');
    }

    // -----------------------------------------------------------------
    // 2 & 3. 2FA wajib + langkah tambahan
    // -----------------------------------------------------------------

    public function test_super_admin_without_two_factor_is_rejected(): void
    {
        $admin = $this->makeUser('super_admin', [
            'two_factor_secret' => null,
            'two_factor_confirmed_at' => null,
        ]);

        $this->actingAs($admin)
            ->withHeader('User-Agent', self::USER_AGENT)
            ->get('/admin/super-admins')
            ->assertForbidden();
    }

    public function test_page_is_locked_without_step_up_session(): void
    {
        $admin = $this->makeUser('super_admin');

        $this->actingAs($admin)
            ->withHeader('User-Agent', self::USER_AGENT)
            ->get('/admin/super-admins')
            ->assertRedirect(route('admin.super-admins.unlock'));

        $this->actingAs($admin)
            ->withHeader('User-Agent', self::USER_AGENT)
            ->get('/admin/super-admins/unlock')
            ->assertOk();
    }

    public function test_unlock_requires_both_password_and_totp(): void
    {
        $admin = $this->makeUser('super_admin');
        $totp = app(TotpService::class);
        $validCode = $totp->codeAt((string) $admin->two_factor_secret);

        // Sandi benar, kode salah.
        $this->actingAs($admin)
            ->withHeader('User-Agent', self::USER_AGENT)
            ->post('/admin/super-admins/unlock', [
                'password' => self::PASSWORD,
                'code' => '000000',
            ])
            ->assertSessionHasErrors('password');

        // Kode TOTP yang sah tidak bisa dipakai bila sandinya salah.
        $this->actingAs($admin)
            ->withHeader('User-Agent', self::USER_AGENT)
            ->post('/admin/super-admins/unlock', [
                'password' => 'SandiSalahSekali2026',
                'code' => $validCode,
            ])
            ->assertSessionHasErrors('password');
    }

    public function test_unlock_opens_the_page_with_valid_credentials(): void
    {
        $admin = $this->makeUser('super_admin');
        $code = app(TotpService::class)->codeAt((string) $admin->two_factor_secret);

        $response = $this->actingAs($admin)
            ->withHeader('User-Agent', self::USER_AGENT)
            ->post('/admin/super-admins/unlock', [
                'password' => self::PASSWORD,
                'code' => $code,
            ]);

        $response->assertRedirect(route('admin.super-admins.index'));

        $payload = app(SuperAdminManagementService::class)->sessionPayload(
            Request::create('/admin/super-admins', 'GET', [], [], [], ['HTTP_USER_AGENT' => self::USER_AGENT]),
            $admin
        );

        // Baris akun lain ikut dirender: memastikan form aksi (reset sandi, reset
        // 2FA, nonaktifkan) benar-benar ada dan nama rutenya valid. Tanpa akun
        // kedua, seluruh baris adalah "akun Anda" dan form aksi tidak muncul.
        $other = $this->makeUser('super_admin');

        $this->actingAs($admin)
            ->withHeader('User-Agent', self::USER_AGENT)
            ->withSession([SuperAdminManagementService::SESSION_KEY => $payload])
            ->get('/admin/super-admins')
            ->assertOk()
            ->assertSee($admin->email)
            ->assertSee($other->email)
            ->assertSee(route('admin.super-admins.reset-password', $other), false)
            ->assertSee(route('admin.super-admins.reset-2fa', $other), false)
            ->assertSee(route('admin.super-admins.toggle-disabled', $other), false);
    }

    public function test_ip_allowlist_blocks_other_networks(): void
    {
        config(['superadmin.allowed_ips' => ['10.9.9.9']]);

        $admin = $this->makeUser('super_admin');

        $this->actingAs($admin)
            ->withHeader('User-Agent', self::USER_AGENT)
            ->withSession([SuperAdminManagementService::SESSION_KEY => $this->payloadFor($admin)])
            ->get('/admin/super-admins')
            ->assertForbidden();
    }

    // -----------------------------------------------------------------
    // 4. Pembuatan akun
    // -----------------------------------------------------------------

    public function test_super_admin_can_create_another_super_admin_with_server_generated_password(): void
    {
        $actor = $this->makeUser('super_admin');
        $email = 'baru-'.Str::lower(Str::random(6)).'@petheal.test';

        $response = $this->actingAs($actor)
            ->withHeader('User-Agent', self::USER_AGENT)
            ->withSession([SuperAdminManagementService::SESSION_KEY => $this->payloadFor($actor)])
            ->post('/admin/super-admins', [
                'name' => 'Super Admin Baru',
                'email' => $email,
                'acknowledge' => '1',
            ]);

        $response->assertRedirect(route('admin.super-admins.index'));
        $response->assertSessionHas('generated_password');

        $plain = (string) session('generated_password');
        $this->assertGreaterThanOrEqual(16, mb_strlen($plain));

        $created = User::where('email', $email)->firstOrFail();

        $this->assertSame('super_admin', $created->role);
        $this->assertNull($created->clinic_id);
        $this->assertNull($created->two_factor_confirmed_at);
        $this->assertNull($created->two_factor_secret);
        $this->assertSame(0, (int) $created->password_policy_version, 'Sandi awal wajib diganti saat login pertama.');
        $this->assertTrue(Hash::check($plain, (string) $created->password));

        // Sandi acak harus lolos kebijakan kata sandi aplikasi.
        $rule = new StrongPassword('Super Admin Baru', $email);
        $rule->validate('password', $plain, fn (string $message) => $this->fail($message));

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'super_admin.account.create',
            'result' => 'allowed',
            'model_id' => $created->id,
        ]);
    }

    public function test_creation_rejects_duplicate_and_weak_input(): void
    {
        $actor = $this->makeUser('super_admin');
        $existing = $this->makeUser('super_admin');

        $this->actingAs($actor)
            ->withHeader('User-Agent', self::USER_AGENT)
            ->withSession([SuperAdminManagementService::SESSION_KEY => $this->payloadFor($actor)])
            ->post('/admin/super-admins', [
                'name' => 'Duplikat',
                'email' => $existing->email,
                'acknowledge' => '1',
            ])
            ->assertSessionHasErrors('email');

        $this->actingAs($actor)
            ->withHeader('User-Agent', self::USER_AGENT)
            ->withSession([SuperAdminManagementService::SESSION_KEY => $this->payloadFor($actor)])
            ->post('/admin/super-admins', [
                'name' => 'Tanpa Konfirmasi',
                'email' => 'baru-'.Str::lower(Str::random(6)).'@petheal.test',
            ])
            ->assertSessionHasErrors('acknowledge');
    }

    public function test_creation_stops_at_account_limit(): void
    {
        config(['superadmin.max_accounts' => 1]);

        $actor = $this->makeUser('super_admin');

        $this->actingAs($actor)
            ->withHeader('User-Agent', self::USER_AGENT)
            ->withSession([SuperAdminManagementService::SESSION_KEY => $this->payloadFor($actor)])
            ->post('/admin/super-admins', [
                'name' => 'Keempat',
                'email' => 'batas-'.Str::lower(Str::random(6)).'@petheal.test',
                'acknowledge' => '1',
            ])
            ->assertSessionHasErrors('email');
    }

    // -----------------------------------------------------------------
    // 5. Perlindungan aksi destruktif
    // -----------------------------------------------------------------

    public function test_actor_cannot_reset_own_password_or_disable_self(): void
    {
        $actor = $this->makeUser('super_admin');

        $this->actingAs($actor)
            ->withHeader('User-Agent', self::USER_AGENT)
            ->withSession([SuperAdminManagementService::SESSION_KEY => $this->payloadFor($actor)])
            ->post('/admin/super-admins/'.$actor->id.'/reset-password', [
                'confirm_email' => $actor->email,
                'acknowledge' => '1',
            ])
            ->assertSessionHasErrors('target');

        $this->actingAs($actor)
            ->withHeader('User-Agent', self::USER_AGENT)
            ->withSession([SuperAdminManagementService::SESSION_KEY => $this->payloadFor($actor)])
            ->post('/admin/super-admins/'.$actor->id.'/toggle-disabled', [
                'confirm_email' => $actor->email,
                'acknowledge' => '1',
            ])
            ->assertSessionHasErrors('target');

        $this->assertNull($actor->fresh()->disabled_at);
    }

    public function test_target_email_must_be_retyped_exactly(): void
    {
        $actor = $this->makeUser('super_admin');
        $target = $this->makeUser('super_admin');

        $this->actingAs($actor)
            ->withHeader('User-Agent', self::USER_AGENT)
            ->withSession([SuperAdminManagementService::SESSION_KEY => $this->payloadFor($actor)])
            ->post('/admin/super-admins/'.$target->id.'/toggle-disabled', [
                'confirm_email' => 'salah@petheal.test',
                'acknowledge' => '1',
            ])
            ->assertSessionHasErrors('confirm_email');

        $this->assertNull($target->fresh()->disabled_at);
    }

    public function test_only_super_admin_accounts_can_be_managed(): void
    {
        $clinic = Clinic::create([
            'name' => 'Klinik Uji '.Str::random(4),
            'slug' => 'klinik-uji-'.Str::lower(Str::random(6)),
            'address' => 'Jl. Uji No. 2',
            'is_active' => true,
        ]);

        $actor = $this->makeUser('super_admin');
        $staff = $this->makeUser('clinic_admin', ['clinic_id' => $clinic->id]);

        $this->actingAs($actor)
            ->withHeader('User-Agent', self::USER_AGENT)
            ->withSession([SuperAdminManagementService::SESSION_KEY => $this->payloadFor($actor)])
            ->post('/admin/super-admins/'.$staff->id.'/reset-password', [
                'confirm_email' => $staff->email,
                'acknowledge' => '1',
            ])
            ->assertNotFound();
    }

    // -----------------------------------------------------------------
    // 6. Aksi yang sah tercatat dan memutus sesi target
    // -----------------------------------------------------------------

    public function test_disabling_target_revokes_sessions_and_audits(): void
    {
        $actor = $this->makeUser('super_admin');
        $target = $this->makeUser('super_admin');
        $target->forceFill(['remember_token' => 'token-lama'])->save();

        $this->actingAs($actor)
            ->withHeader('User-Agent', self::USER_AGENT)
            ->withSession([SuperAdminManagementService::SESSION_KEY => $this->payloadFor($actor)])
            ->post('/admin/super-admins/'.$target->id.'/toggle-disabled', [
                'confirm_email' => $target->email,
                'acknowledge' => '1',
            ])
            ->assertRedirect(route('admin.super-admins.index'));

        $target->refresh();

        $this->assertNotNull($target->disabled_at);
        $this->assertNotSame('token-lama', (string) $target->remember_token);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'super_admin.account.disabled',
            'result' => 'allowed',
            'model_id' => $target->id,
        ]);
    }

    public function test_reset_password_rotates_secret_and_forces_rotation(): void
    {
        $actor = $this->makeUser('super_admin');
        $target = $this->makeUser('super_admin');

        $response = $this->actingAs($actor)
            ->withHeader('User-Agent', self::USER_AGENT)
            ->withSession([SuperAdminManagementService::SESSION_KEY => $this->payloadFor($actor)])
            ->post('/admin/super-admins/'.$target->id.'/reset-password', [
                'confirm_email' => $target->email,
                'acknowledge' => '1',
            ]);

        $response->assertRedirect(route('admin.super-admins.index'));
        $response->assertSessionHas('generated_password');

        $plain = (string) session('generated_password');
        $target->refresh();

        $this->assertTrue(Hash::check($plain, (string) $target->password));
        $this->assertSame(0, (int) $target->password_policy_version);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'super_admin.account.password_reset',
            'result' => 'allowed',
            'model_id' => $target->id,
        ]);
    }

    public function test_reset_2fa_clears_secret_and_requires_new_setup(): void
    {
        $actor = $this->makeUser('super_admin');
        $target = $this->makeUser('super_admin');

        $this->actingAs($actor)
            ->withHeader('User-Agent', self::USER_AGENT)
            ->withSession([SuperAdminManagementService::SESSION_KEY => $this->payloadFor($actor)])
            ->post('/admin/super-admins/'.$target->id.'/reset-2fa', [
                'confirm_email' => $target->email,
                'acknowledge' => '1',
            ])
            ->assertRedirect(route('admin.super-admins.index'));

        $target->refresh();

        $this->assertNull($target->two_factor_secret);
        $this->assertNull($target->two_factor_confirmed_at);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'super_admin.account.2fa_reset',
            'result' => 'allowed',
            'model_id' => $target->id,
        ]);
    }

    // -----------------------------------------------------------------
    // Bantuan
    // -----------------------------------------------------------------

    private function payloadFor(User $user): array
    {
        return app(SuperAdminManagementService::class)->sessionPayload(
            Request::create('/admin/super-admins', 'GET', [], [], [], ['HTTP_USER_AGENT' => self::USER_AGENT]),
            $user
        );
    }

    private function makeUser(string $role, array $overrides = []): User
    {
        $suffix = Str::lower(Str::random(6));
        $totp = app(TotpService::class);
        $secret = $totp->generateSecret();

        // forceCreate: kolom 2FA dan versi kebijakan sandi sengaja tidak
        // mass-assignable pada model (lihat User::PRIVILEGED_ATTRIBUTES).
        return User::forceCreate(array_merge([
            'name' => 'Uji '.$suffix,
            'email' => 'uji-'.$suffix.'@petheal.test',
            'password' => Hash::make(self::PASSWORD),
            'role' => $role,
            'clinic_id' => null,
            'two_factor_secret' => $secret,
            'two_factor_confirmed_at' => now(),
            'password_policy_version' => StrongPassword::POLICY_VERSION,
        ], $overrides));
    }
}
