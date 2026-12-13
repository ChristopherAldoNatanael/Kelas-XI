<?php

namespace Tests\Feature;

use App\Services\HumanVerificationGate;
use App\Services\TurnstileService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Pengerasan verifikasi manusia: penguncian tombol di sisi tampilan hanya UX,
 * keputusan sebenarnya ada di server (siteverify Cloudflare).
 *
 * Yang dijaga:
 * - token tidak bisa diputar ulang (replay) walau Cloudflare menjawab sukses;
 * - token yang diterbitkan untuk aksi/hostname lain ditolak;
 * - halaman login bersama (admin & dokter) tetap lolos karena alias aksi;
 * - semua form ber-Turnstile memuat kartu + pengunci tombol;
 * - secret key tidak pernah bocor ke HTML.
 */
class TurnstileHardeningTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        config([
            'services.turnstile.site_key' => '0x4AAAAAAA_production_site',
            'services.turnstile.secret' => '0x4AAAAAAA_production_secret',
            'services.turnstile.allow_test_keys' => true,
            'services.turnstile.allowed_hostnames' => ['petheal.test'],
            'services.turnstile.extra_actions' => ['auth'],
            'security.human_verification_enabled' => true,
        ]);
    }

    private function fakeSuccess(array $extra = []): void
    {
        Http::fake([
            '*' => Http::response(array_merge(['success' => true], $extra), 200),
        ]);
    }

    public function test_successful_verification_is_accepted_once(): void
    {
        $this->fakeSuccess(['action' => 'login', 'hostname' => 'petheal.test']);

        $service = app(TurnstileService::class);

        $first = $service->verify('token-sekali', '127.0.0.1', ['login'], ['petheal.test']);
        $this->assertTrue($first['ok']);
        $this->assertNull($first['reason']);
    }

    public function test_replayed_token_is_rejected_without_calling_cloudflare_again(): void
    {
        $calls = 0;
        Http::fake(function () use (&$calls) {
            $calls++;

            return Http::response(['success' => true, 'action' => 'login', 'hostname' => 'petheal.test'], 200);
        });

        $service = app(TurnstileService::class);

        $this->assertTrue($service->verify('token-replay', '127.0.0.1', ['login'], ['petheal.test'])['ok']);

        $second = $service->verify('token-replay', '127.0.0.1', ['login'], ['petheal.test']);

        $this->assertFalse($second['ok']);
        $this->assertSame(TurnstileService::REASON_REPLAYED, $second['reason']);
        $this->assertSame(1, $calls, 'Token yang diputar ulang tidak boleh memanggil siteverify lagi.');
    }

    public function test_token_for_another_action_is_rejected(): void
    {
        $this->fakeSuccess(['action' => 'register_google', 'hostname' => 'petheal.test']);

        $result = app(TurnstileService::class)->verify(
            'token-aksi-lain',
            '127.0.0.1',
            ['admin_login'],
            ['petheal.test']
        );

        $this->assertFalse($result['ok']);
        $this->assertSame(TurnstileService::REASON_ACTION_MISMATCH, $result['reason']);
    }

    public function test_token_for_another_hostname_is_rejected(): void
    {
        $this->fakeSuccess(['action' => 'login', 'hostname' => 'penyusup.test']);

        $result = app(TurnstileService::class)->verify(
            'token-host-lain',
            '127.0.0.1',
            ['login'],
            ['petheal.test']
        );

        $this->assertFalse($result['ok']);
        $this->assertSame(TurnstileService::REASON_HOSTNAME_MISMATCH, $result['reason']);
    }

    public function test_missing_action_or_hostname_in_cloudflare_reply_does_not_block_legitimate_tokens(): void
    {
        $this->fakeSuccess();

        $result = app(TurnstileService::class)->verify(
            'token-tanpa-metadata',
            '127.0.0.1',
            ['login'],
            ['petheal.test']
        );

        $this->assertTrue($result['ok']);
    }

    public function test_admin_login_purpose_accepts_the_shared_login_page_action(): void
    {
        // Tanpa daftar hostname eksplisit, host request + host APP_URL yang
        // dianggap sah (jalur lokal/ngrok/produksi).
        config(['services.turnstile.allowed_hostnames' => []]);
        $this->fakeSuccess(['action' => 'login', 'hostname' => 'localhost']);

        $request = Request::create('/admin/login', 'POST', ['turnstile_token' => 'token-halaman-login']);
        $request->headers->set('Host', 'localhost');

        $result = app(HumanVerificationGate::class)->verify($request, 'admin_login');

        $this->assertTrue($result['ok'], 'Token dari halaman login bersama tidak boleh ditolak.');
    }

    public function test_android_auth_action_is_accepted_for_api_login(): void
    {
        config(['services.turnstile.allowed_hostnames' => []]);
        $this->fakeSuccess(['action' => 'auth', 'hostname' => 'localhost']);

        $request = Request::create('/api/auth/login', 'POST', ['turnstile_token' => 'token-aplikasi']);
        $request->headers->set('Host', 'localhost');

        $result = app(HumanVerificationGate::class)->verify($request, 'login');

        $this->assertTrue($result['ok']);
    }

    public function test_invalid_token_is_rejected_with_a_generic_reason(): void
    {
        Http::fake([
            '*' => Http::response(['success' => false, 'error-codes' => ['invalid-input-response']], 200),
        ]);

        $result = app(TurnstileService::class)->verify('token-palsu');

        $this->assertFalse($result['ok']);
        $this->assertSame(TurnstileService::REASON_INVALID, $result['reason']);
    }

    public function test_login_page_locks_submit_until_verification_completes(): void
    {
        $response = $this->get(route('admin.login'))->assertOk();

        // Tombol harus SUDAH mati dari server, bukan hanya oleh JavaScript.
        $response->assertSee('id="submitBtn" disabled data-hv-locked', false);
        $response->assertSee('data-hv-card', false);
        $response->assertSee('data-hv-uid', false);
        $response->assertSee('data-callback="hvOk', false);
        $response->assertSee('data-expired-callback="hvExpired', false);
        $response->assertSee('data-hv-gate', false);
        $response->assertSee('data-hv-error', false);
    }

    public function test_forgot_password_page_locks_submit_until_verification_completes(): void
    {
        $response = $this->get(route('admin.password.request'))->assertOk();

        $response->assertSee('disabled data-hv-locked', false);
        $response->assertSee('data-hv-card', false);
        $response->assertSee('data-hv-gate', false);
    }

    /**
     * Semua form ber-Turnstile harus memakai pola yang sama: tombol lahir dalam
     * keadaan mati (`disabled data-hv-locked`) lalu dibuka skrip setelah
     * verifikasi. Diperiksa langsung pada berkas Blade supaya halaman yang butuh
     * token (aktivasi staf/dokter/pasien) ikut terjaga tanpa harus membuat
     * datanya di database.
     */
    public function test_every_turnstile_form_ships_a_server_disabled_submit_button(): void
    {
        $forms = [
            'resources/views/admin/auth/login.blade.php',
            'resources/views/admin/auth/forgot-password.blade.php',
            'resources/views/admin/auth/join-request.blade.php',
            'resources/views/admin/auth/staff-activate.blade.php',
            'resources/views/auth/patient-activate.blade.php',
            'resources/views/doctor/auth/activate.blade.php',
        ];

        foreach ($forms as $relative) {
            $blade = (string) file_get_contents(base_path($relative));

            $this->assertStringContainsString('human-verification', $blade, $relative.' harus memuat kartu verifikasi.');
            $this->assertStringContainsString('disabled data-hv-locked', $blade, $relative.' belum mengunci tombol dari server.');
        }
    }

    /**
     * Regresi nyata (ditemukan lewat browser headless): kartu dan blok skrip
     * pengunci adalah SAUDARA, dan tombol submit baru muncul SETELAH partial.
     * Dua hal itu membuat `closest('.hv-card')` dan query tombol mengembalikan
     * null/kosong sehingga tombol tidak pernah terkunci. Test ini mengunci
     * struktur yang diperlukan skrip: uid kartu harus sama dengan nama callback,
     * kartu berada di dalam form yang sama, dan tombolnya ada di form itu.
     */
    public function test_gating_script_matches_card_uid_and_form_structure(): void
    {
        $html = $this->get(route('admin.login'))->assertOk()->getContent();

        $this->assertSame(1, preg_match('/<div class="hv-card"[^>]*data-hv-uid="([a-z0-9]+)"/', $html, $m));
        $uid = $m[1];

        // Nama callback global harus memakai uid kartu yang sama.
        $this->assertStringContainsString('data-callback="hvOk'.$uid.'"', $html);
        $this->assertStringContainsString('window[\'hvOk\' + uid]', $html);

        // Kartu berada di dalam <form>, dan tombol submit berada di form yang sama.
        $formStart = strpos($html, 'id="loginForm"');
        $cardPos = strpos($html, 'data-hv-card');
        $scriptPos = strpos($html, 'var script = document.currentScript;');
        $buttonPos = strpos($html, 'id="submitBtn"');

        $this->assertNotFalse($formStart);
        $this->assertGreaterThan($formStart, $cardPos, 'Kartu harus di dalam form login.');
        $this->assertGreaterThan($cardPos, $scriptPos, 'Skrip pengunci harus setelah kartu.');
        $this->assertGreaterThan($scriptPos, $buttonPos, 'Tombol submit sengaja datang setelah partial.');

        // Skrip harus mencari kartu lewat elemen sebelumnya, bukan closest().
        $this->assertStringContainsString('function nearestCard(', $html);
        $this->assertStringContainsString('nearestCard(script, form)', $html);
        // Tombol diambil ulang setiap kali (partial berada sebelum tombol).
        $this->assertStringContainsString('function submitButtons()', $html);
    }

    public function test_secret_key_never_reaches_the_browser(): void
    {
        $html = $this->get(route('admin.login'))->assertOk()->getContent();

        $this->assertStringNotContainsString('0x4AAAAAAA_production_secret', $html);
        $this->assertStringNotContainsString('siteverify', $html);
    }
}
