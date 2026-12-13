<?php

namespace Tests\Feature;

use App\Models\Clinic;
use App\Models\User;
use App\Rules\StrongPassword;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Kebijakan kata sandi harus satu sumber: aturan server, checklist web, dan
 * checklist Android menampilkan syarat yang sama.
 */
class PasswordPolicyConsistencyTest extends TestCase
{
    use DatabaseTransactions;

    private function failMessage(string $password): ?string
    {
        $message = null;

        (new StrongPassword)->validate('password', $password, function (string $text) use (&$message) {
            $message = $text;
        });

        return $message;
    }

    public function test_setiap_syarat_ditegakkan_dengan_pesannya(): void
    {
        $cases = [
            'Pendek1' => 'minimal 8',
            'tanpabesar1' => 'huruf besar',
            'TANPAKECIL1' => 'huruf kecil',
            'TanpaAngka' => 'angka',
            'Password123' => 'terlalu umum',
            'Harimau1111Kuat' => 'berulang',
        ];

        foreach ($cases as $password => $expected) {
            $message = $this->failMessage($password);

            $this->assertNotNull($message, "Sandi '{$password}' seharusnya ditolak.");
            $this->assertStringContainsStringIgnoringCase($expected, $message, "Pesan untuk '{$password}' tidak sesuai.");
        }

        $this->assertNull($this->failMessage('HarimauTerbang7'), 'Sandi yang memenuhi semua syarat harus lolos.');
    }

    public function test_daftar_aturan_ui_sama_dengan_aturan_server(): void
    {
        $this->assertSame(
            ['length', 'upper', 'lower', 'digit', 'common'],
            array_keys(StrongPassword::uiRules())
        );

        $this->assertGreaterThan(20, count(StrongPassword::commonPasswords()));
        $this->assertContains('password', StrongPassword::commonPasswords());
    }

    public function test_komponen_kekuatan_sandi_memakai_daftar_aturan_yang_sama(): void
    {
        $html = view('components.password-strength', ['for' => 'new_password'])->render();

        foreach (array_keys(StrongPassword::uiRules()) as $key) {
            $this->assertStringContainsString('data-pws-rule="'.$key.'"', $html);
        }

        $this->assertStringContainsString('data-pws-for="new_password"', $html);
        $this->assertStringContainsString((string) StrongPassword::MIN_LENGTH, $html);

        preg_match('/data-pws-common>(.*?)<\/script>/s', $html, $match);
        $embedded = json_decode($match[1] ?? '', true);

        $this->assertSame(StrongPassword::commonPasswords(), $embedded);
    }

    public function test_halaman_ganti_sandi_admin_memakai_komponen_yang_sama(): void
    {
        Mail::fake();

        $suffix = Str::lower(Str::random(6));

        $clinic = Clinic::create([
            'name' => 'Klinik Sandi '.$suffix,
            'slug' => 'klinik-sandi-'.$suffix,
            'address' => 'Jl. Sandi No. 1',
            'is_active' => true,
        ]);

        $admin = User::create([
            'name' => 'adminsandi'.$suffix,
            'email' => 'adminsandi'.$suffix.'@passwordpolicy.test',
            'password' => Hash::make('UjiKuat2026'),
            'role' => 'clinic_admin',
            'clinic_id' => $clinic->id,
            'password_policy_version' => StrongPassword::POLICY_VERSION,
        ]);

        $this->actingAs($admin)
            ->post('/admin/settings/password/otp')
            ->assertRedirect();

        $this->actingAs($admin)
            ->get('/admin/settings?tab=keamanan')
            ->assertOk()
            ->assertSee('data-pws-for="new_password"', false)
            ->assertSee('data-pws-rule="upper"', false)
            ->assertSee('data-pws-rule="common"', false);
    }
}
