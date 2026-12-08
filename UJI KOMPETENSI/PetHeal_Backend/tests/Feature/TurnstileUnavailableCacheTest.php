<?php

namespace Tests\Feature;

use App\Services\TurnstileService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Turnstile yang tidak dapat dihubungi tidak boleh membuat setiap percobaan
 * login menunggu timeout penuh. Kegagalan di-cache singkat (60 detik) dan
 * pemanggil langsung diarahkan ke captcha mandiri.
 */
class TurnstileUnavailableCacheTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        config([
            'services.turnstile.site_key' => '0x4AAAAAAA_production_key',
            'services.turnstile.secret' => '0x4AAAAAAA_production_secret',
            'services.turnstile.timeout' => 2,
            'services.turnstile.allow_test_keys' => true,
        ]);
    }

    public function test_failure_is_cached_and_skips_the_next_http_call(): void
    {
        $calls = 0;

        Http::fake(function () use (&$calls) {
            $calls++;
            throw new ConnectionException('Cloudflare unreachable');
        });

        $service = app(TurnstileService::class);

        $first = $service->verify('token-one');
        $this->assertFalse($first['ok']);
        $this->assertSame(TurnstileService::REASON_UNAVAILABLE, $first['reason']);

        // Panggilan kedua tidak boleh menyentuh jaringan lagi.
        $second = $service->verify('token-two');
        $this->assertFalse($second['ok']);
        $this->assertSame(TurnstileService::REASON_UNAVAILABLE, $second['reason']);

        $this->assertSame(1, $calls, 'Cloudflare hanya boleh dicoba sekali saat tidak tersedia.');
    }

    public function test_success_clears_the_unavailable_cache(): void
    {
        Http::fake([
            '*' => Http::response(['success' => true], 200),
        ]);

        $service = app(TurnstileService::class);
        $result = $service->verify('valid-token');

        $this->assertTrue($result['ok']);
        $this->assertNull(Cache::get('turnstile:unavailable'));
    }

    public function test_missing_token_does_not_call_cloudflare(): void
    {
        Http::fake();

        $service = app(TurnstileService::class);
        $result = $service->verify(null);

        $this->assertSame(TurnstileService::REASON_MISSING, $result['reason']);
        Http::assertNothingSent();
    }
}
