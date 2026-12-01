<?php

namespace Tests\Feature;

use App\Services\DeviceLockout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

/**
 * Kunci sementara per perangkat (meniru PIN ponsel) — audit A3 lanjutan.
 *
 * Aturan yang dikunci di sini:
 *   salah ke-1 dan ke-2  → tidak dikunci
 *   salah ke-3           → 1 menit
 *   salah ke-4           → 2 menit
 *   salah ke-5           → 5 menit
 *   salah ke-6           → 10 menit
 *   salah ke-7 dan seterusnya → 15 menit (batas atas)
 *
 * Identitas perangkat diuji lewat header `X-Device-Id` (dipakai aplikasi
 * Android) dan cookie `petheal_device` (dipakai portal web).
 */
class DeviceLockoutTest extends TestCase
{
    use RefreshDatabase;

    private function request(string $deviceId = 'device-uji'): Request
    {
        return Request::create(
            '/api/auth/login',
            'POST',
            [],
            [],
            [],
            ['HTTP_X_DEVICE_ID' => $deviceId]
        );
    }

    public function test_ladder_escalates_like_phone_pin(): void
    {
        $service = app(DeviceLockout::class);
        $request = $this->request('device-tangga');

        $expected = [1 => 0, 2 => 0, 3 => 1, 4 => 2, 5 => 5, 6 => 10, 7 => 15, 8 => 15];

        foreach ($expected as $attempt => $minutes) {
            $result = $service->recordFailure($request);

            $this->assertSame($minutes, $result['minutes'], "salah ke-{$attempt}");
            $this->assertSame($minutes > 0, $result['locked'], "salah ke-{$attempt}");
            $this->assertSame($minutes * 60, $service->lockedSeconds($request), "sisa waktu salah ke-{$attempt}");
        }
    }

    public function test_lock_is_per_device_not_per_email(): void
    {
        $service = app(DeviceLockout::class);
        $locked = $this->request('device-A');
        $other = $this->request('device-B');

        for ($i = 0; $i < 3; $i++) {
            $service->recordFailure($locked);
        }

        $this->assertTrue($service->isLocked($locked));
        $this->assertFalse($service->isLocked($other), 'perangkat lain tidak boleh ikut terkunci');
    }

    public function test_successful_login_clears_the_device_lock(): void
    {
        $service = app(DeviceLockout::class);
        $request = $this->request('device-bersih');

        for ($i = 0; $i < 3; $i++) {
            $service->recordFailure($request);
        }

        $this->assertTrue($service->isLocked($request));

        $service->clear($request);

        $this->assertFalse($service->isLocked($request));
        $this->assertSame(0, $service->lockedSeconds($request));
    }

    public function test_api_login_is_blocked_after_three_wrong_passwords_from_same_device(): void
    {
        $headers = ['X-Device-Id' => 'device-http-uji'];

        // Dua percobaan pertama: masih 401 biasa (email berbeda-beda agar yang
        // diuji benar-benar kunci perangkat, bukan ambang captcha per akun).
        foreach ([1, 2] as $i) {
            $this->postJson('/api/auth/login', [
                'email' => "tidak-ada-{$i}@example.com",
                'password' => 'SalahSekali9',
            ], $headers)->assertStatus(401);
        }

        // Percobaan ketiga: perangkat dikunci 1 menit.
        $response = $this->postJson('/api/auth/login', [
            'email' => 'tidak-ada-3@example.com',
            'password' => 'SalahSekali9',
        ], $headers)->assertStatus(429);

        $response->assertJsonPath('code', 'device_locked');
        $this->assertSame(60, $response->json('retry_after'));

        // Perangkat lain tetap boleh mencoba.
        $this->postJson('/api/auth/login', [
            'email' => 'tidak-ada-4@example.com',
            'password' => 'SalahSekali9',
        ], ['X-Device-Id' => 'device-http-lain'])->assertStatus(401);
    }
}
