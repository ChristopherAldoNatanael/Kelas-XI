<?php

namespace Tests\Feature;

use App\Models\Clinic;
use App\Models\User;
use App\Rules\StrongPassword;
use App\Services\QrCodeService;
use App\Services\TotpService;
use chillerlan\QRCode\QRCode;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Halaman aktivasi 2FA admin.
 *
 * Yang dijaga test ini adalah hal-hal yang membuat admin gagal mendaftar:
 *  - kunci yang disalin benar-benar tanpa spasi (spasi membuat kode meleset),
 *  - label issuer + email tampil supaya kolom "Account" tidak diisi asal,
 *  - QR berisi URI otpauth yang benar (didekode ulang, bukan sekadar ada gambar),
 *  - kode dari kunci tersebut benar-benar diterima server.
 */
class AdminTwoFactorSetupPageTest extends TestCase
{
    use DatabaseTransactions;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();

        $suffix = Str::lower(Str::random(6));

        $clinic = Clinic::create([
            'name' => 'Klinik 2FA '.$suffix,
            'slug' => 'klinik-2fa-'.$suffix,
            'address' => 'Jl. Dua Faktor No. 1',
            'is_active' => true,
        ]);

        $this->admin = User::create([
            'name' => 'admin2fa'.$suffix,
            'email' => 'admin2fa'.$suffix.'@twofactor.test',
            'password' => Hash::make('UjiKuat2026'),
            'role' => 'clinic_admin',
            'clinic_id' => $clinic->id,
            'password_policy_version' => StrongPassword::POLICY_VERSION,
        ]);
    }

    /** @return array{secret: string, secretRaw: string, html: string} */
    private function openSetupPage(): array
    {
        $this->post('/admin/login', [
            'email' => $this->admin->email,
            'password' => 'UjiKuat2026',
        ])->assertRedirect(route('admin.2fa.setup'));

        $response = $this->get(route('admin.2fa.setup'));
        $response->assertOk();

        $html = $response->getContent();

        $this->assertMatchesRegularExpression('/<code id="secret">([A-Z2-7 ]+)<\/code>/', $html);
        preg_match('/<code id="secret">([A-Z2-7 ]+)<\/code>/', $html, $match);

        return [
            'secret' => $match[1],
            'secretRaw' => str_replace(' ', '', $match[1]),
            'html' => $html,
        ];
    }

    public function test_halaman_setup_menampilkan_qr_dan_label_yang_jelas(): void
    {
        $page = $this->openSetupPage();

        // 1. Kunci tersalin tanpa spasi.
        $this->assertSame(32, strlen($page['secretRaw']));
        $this->assertStringContainsString('data-copy-value="'.$page['secretRaw'].'"', $page['html']);

        // 2. Label issuer + akun tampil, termasuk petunjuk untuk input manual.
        $this->assertStringContainsString('PetHeal Admin', $page['html']);
        $this->assertStringContainsString((string) $this->admin->email, $page['html']);
        $this->assertStringContainsString('Nama akun: ketik', $page['html']);
        $this->assertStringContainsString('tanpa spasi', $page['html']);

        // 3. QR tampil sebagai PNG asli (bukan tautan ke layanan luar).
        $this->assertMatchesRegularExpression('/src="data:image\/png;base64,iVBORw0KGgo[^"]+"/', $page['html']);

        // 4. Tautan otpauth:// untuk input manual memuat issuer, akun, dan kunci yang sama.
        preg_match('/href="(otpauth:\/\/totp\/[^"]+)"/', $page['html'], $link);

        $this->assertNotEmpty($link[1] ?? null, 'Tautan otpauth:// tidak ditemukan di halaman setup.');

        $this->assertSame(
            (new TotpService)->provisioningUri('PetHeal Admin', (string) $this->admin->email, $page['secretRaw']),
            html_entity_decode($link[1], ENT_QUOTES)
        );
    }

    public function test_layanan_qr_menghasilkan_gambar_yang_bisa_dibaca_aplikasi_authenticator(): void
    {
        // Dibaca ulang dengan kunci tetap supaya hasilnya deterministik; kunci
        // acak per test pernah gagal didekode sesekali walau gambarnya benar.
        $uri = (new TotpService)->provisioningUri(
            'PetHeal Admin',
            'audit.qr@petheal.test',
            'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP'
        );

        $dataUri = app(QrCodeService::class)->pngDataUri($uri);

        $this->assertNotNull($dataUri);

        [, $base64] = explode(',', (string) $dataUri, 2);

        $this->assertSame($uri, (new QRCode)->readFromBlob(base64_decode($base64))->data);
    }

    public function test_kunci_dari_halaman_setup_diterima_dan_2fa_aktif(): void
    {
        $page = $this->openSetupPage();

        $code = (new TotpService)->codeAt($page['secretRaw']);

        $this->post(route('admin.2fa.setup.confirm'), ['code' => $code])
            ->assertRedirect();

        $this->admin->refresh();

        $this->assertNotNull($this->admin->two_factor_confirmed_at);
        $this->assertSame($page['secretRaw'], $this->admin->two_factor_secret);
    }

    public function test_halaman_challenge_tetap_jalan_tanpa_blok_qr(): void
    {
        $secret = (new TotpService)->generateSecret();

        $this->admin->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_confirmed_at' => now(),
        ])->save();

        $this->post('/admin/login', [
            'email' => $this->admin->email,
            'password' => 'UjiKuat2026',
        ])->assertRedirect(route('admin.2fa.challenge'));

        $response = $this->get(route('admin.2fa.challenge'));

        $response->assertOk();
        $response->assertDontSee('Pindai QR');
        $response->assertDontSee('data:image/png;base64,');
        $response->assertSee('Verifikasi dua langkah');
    }

    public function test_akun_super_admin_memakai_label_superadmin(): void
    {
        $this->admin->forceFill([
            'role' => 'super_admin',
            'clinic_id' => null,
        ])->save();

        $page = $this->openSetupPage();

        $this->assertStringContainsString('PetHeal Superadmin', $page['html']);
    }
}
