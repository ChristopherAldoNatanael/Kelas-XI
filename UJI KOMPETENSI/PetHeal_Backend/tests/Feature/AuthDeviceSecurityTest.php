<?php

namespace Tests\Feature;

use App\Models\AuthDevice;
use App\Models\Notification;
use App\Models\SecurityEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Perangkat & aktivitas keamanan akun (aplikasi pemilik).
 *
 * Yang dibuktikan:
 * 1. Login mendaftarkan perangkat dan perangkat baru memicu peringatan.
 * 2. Daftar perangkat menandai perangkat saat ini dan menyamarkan IP.
 * 3. Mencabut perangkat benar-benar mematikan tokennya.
 * 4. "Keluarkan semua perangkat lain" menyisakan sesi yang sedang dipakai.
 * 5. Pemilik tidak bisa menyentuh perangkat akun lain.
 * 6. Aktivitas keamanan bisa dibaca & ditandai sudah dibaca.
 */
class AuthDeviceSecurityTest extends TestCase
{
    use DatabaseTransactions;

    private string $suffix;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->suffix = Str::random(6);

        $this->owner = User::create([
            'name' => 'Pemilik Perangkat',
            'email' => 'device-'.$this->suffix.'@int.test',
            'password' => Hash::make('UjiKuat2026'),
            'role' => 'user',
            'clinic_id' => null,
            'email_verified_at' => now(),
        ]);
    }

    /** Guard Laravel menyimpan user antar-request dalam satu test; reset dulu. */
    private function forgetAuth(): void
    {
        $this->app['auth']->forgetGuards();
    }

    private function login(array $overrides = []): string
    {
        $payload = array_merge([
            'email' => $this->owner->email,
            'password' => 'UjiKuat2026',
            'device_id' => 'dev-'.$this->suffix.'-1',
            'device_name' => 'Xiaomi Redmi Note 12',
            'platform' => 'android',
            'app_version' => '1.2.0',
        ], $overrides);

        $response = $this->postJson('/api/auth/login', $payload)->assertOk();

        return $response->json('data.token');
    }

    public function test_login_mendaftarkan_perangkat_dan_tidak_menggandakan_baris(): void
    {
        $this->login();

        $this->assertDatabaseCount('auth_devices', 1);

        $this->login(); // perangkat yang sama, login ulang

        $this->assertDatabaseCount('auth_devices', 1);
        $this->assertDatabaseHas('auth_devices', [
            'user_id' => $this->owner->id,
            'device_key' => 'dev-'.$this->suffix.'-1',
            'name' => 'Xiaomi Redmi Note 12',
        ]);
    }

    public function test_login_dari_perangkat_baru_membuat_peringatan_dan_notifikasi(): void
    {
        $this->login();

        $event = SecurityEvent::where('user_id', $this->owner->id)
            ->where('type', SecurityEvent::TYPE_NEW_DEVICE)
            ->first();

        $this->assertNotNull($event, 'Login pertama harus tercatat sebagai perangkat baru.');
        $this->assertSame(SecurityEvent::SEVERITY_WARNING, $event->severity);

        $this->assertTrue(
            Notification::where('user_id', $this->owner->id)->where('type', 'security')->exists(),
            'Peringatan harus muncul juga di pusat notifikasi.'
        );
    }

    public function test_login_kedua_dari_perangkat_sama_tidak_membuat_peringatan_baru(): void
    {
        $this->login();
        $this->login();

        $this->assertSame(
            1,
            SecurityEvent::where('user_id', $this->owner->id)
                ->where('type', SecurityEvent::TYPE_NEW_DEVICE)
                ->count()
        );
    }

    public function test_daftar_perangkat_menandai_perangkat_saat_ini_dan_menyamarkan_ip(): void
    {
        $token = $this->login([
            'device_name' => 'Perangkat Utama',
        ]);

        $response = $this->withHeaders(['Authorization' => 'Bearer '.$token])
            ->getJson('/api/auth/devices')
            ->assertOk();

        $devices = $response->json('data.devices');

        $this->assertCount(1, $devices);
        $this->assertTrue($devices[0]['is_current']);
        $this->assertSame('android', $devices[0]['platform']);

        // IP disamarkan (dua oktet terakhir bintang) bila ada.
        if ($devices[0]['ip_address'] !== null) {
            $this->assertStringContainsString('*', $devices[0]['ip_address']);
        }
    }

    public function test_nama_perangkat_bisa_diganti(): void
    {
        $token = $this->login();
        $device = AuthDevice::where('user_id', $this->owner->id)->firstOrFail();

        $this->withHeaders(['Authorization' => 'Bearer '.$token])
            ->patchJson('/api/auth/devices/'.$device->id, ['name' => '  HP   Ibu  '])
            ->assertOk()
            ->assertJsonPath('data.name', 'HP Ibu');

        $this->assertSame('HP Ibu', $device->fresh()->name);
    }

    public function test_nama_perangkat_terlalu_pendek_ditolak(): void
    {
        $token = $this->login();
        $device = AuthDevice::where('user_id', $this->owner->id)->firstOrFail();

        $this->withHeaders(['Authorization' => 'Bearer '.$token])
            ->patchJson('/api/auth/devices/'.$device->id, ['name' => 'x'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('name');
    }

    public function test_mencabut_perangkat_lain_mematikan_tokennya(): void
    {
        $tokenA = $this->login(['device_id' => 'dev-'.$this->suffix.'-a', 'device_name' => 'HP A']);
        $tokenB = $this->login(['device_id' => 'dev-'.$this->suffix.'-b', 'device_name' => 'HP B']);

        $deviceB = AuthDevice::where('device_key', 'dev-'.$this->suffix.'-b')->firstOrFail();

        $this->withHeaders(['Authorization' => 'Bearer '.$tokenA])
            ->deleteJson('/api/auth/devices/'.$deviceB->id)
            ->assertOk();

        // Token B sudah mati.
        $this->forgetAuth();
        $this->withHeaders(['Authorization' => 'Bearer '.$tokenB])
            ->getJson('/api/auth/profile')
            ->assertStatus(401);
        $this->forgetAuth();

        // Token A tetap hidup.
        $this->withHeaders(['Authorization' => 'Bearer '.$tokenA])
            ->getJson('/api/auth/profile')
            ->assertOk();

        $this->assertNotNull($deviceB->fresh()->revoked_at);
    }

    public function test_tidak_bisa_mencabut_perangkat_saat_ini(): void
    {
        $token = $this->login();
        $device = AuthDevice::where('user_id', $this->owner->id)->firstOrFail();

        $this->withHeaders(['Authorization' => 'Bearer '.$token])
            ->deleteJson('/api/auth/devices/'.$device->id)
            ->assertStatus(422)
            ->assertJsonPath('code', 'current_device');
    }

    public function test_tidak_bisa_mengubah_perangkat_akun_lain(): void
    {
        $other = User::create([
            'name' => 'Orang Lain',
            'email' => 'other-'.$this->suffix.'@int.test',
            'password' => Hash::make('UjiKuat2026'),
            'role' => 'user',
            'clinic_id' => null,
        ]);
        $foreign = AuthDevice::create([
            'user_id' => $other->id,
            'device_key' => 'foreign-'.$this->suffix,
            'name' => 'Perangkat Orang Lain',
            'platform' => 'android',
            'last_seen_at' => now(),
        ]);

        $token = $this->login();

        $this->withHeaders(['Authorization' => 'Bearer '.$token])
            ->patchJson('/api/auth/devices/'.$foreign->id, ['name' => 'Diambil Alih'])
            ->assertStatus(404);

        $this->withHeaders(['Authorization' => 'Bearer '.$token])
            ->deleteJson('/api/auth/devices/'.$foreign->id)
            ->assertStatus(404);

        $this->assertSame('Perangkat Orang Lain', $foreign->fresh()->name);
    }

    public function test_keluarkan_semua_perangkat_lain_menyisakan_sesi_saat_ini(): void
    {
        $tokenA = $this->login(['device_id' => 'dev-'.$this->suffix.'-a']);
        $tokenB = $this->login(['device_id' => 'dev-'.$this->suffix.'-b']);
        $tokenC = $this->login(['device_id' => 'dev-'.$this->suffix.'-c']);

        $this->withHeaders(['Authorization' => 'Bearer '.$tokenA])
            ->deleteJson('/api/auth/sessions')
            ->assertOk();

        $this->withHeaders(['Authorization' => 'Bearer '.$tokenA])
            ->getJson('/api/auth/profile')
            ->assertOk();

        foreach ([$tokenB, $tokenC] as $revoked) {
            $this->forgetAuth();
            $this->withHeaders(['Authorization' => 'Bearer '.$revoked])
                ->getJson('/api/auth/profile')
                ->assertStatus(401);
        }
        $this->forgetAuth();

        $this->assertSame(
            1,
            AuthDevice::where('user_id', $this->owner->id)->whereNull('revoked_at')->count()
        );

        $this->assertTrue(
            SecurityEvent::where('user_id', $this->owner->id)
                ->where('type', SecurityEvent::TYPE_SESSIONS_REVOKED)
                ->exists()
        );
    }

    public function test_aktivitas_keamanan_bisa_dibaca_dan_ditandai(): void
    {
        $token = $this->login();

        $response = $this->withHeaders(['Authorization' => 'Bearer '.$token])
            ->getJson('/api/auth/security-events')
            ->assertOk();

        $this->assertGreaterThanOrEqual(1, count($response->json('data')));
        $this->assertGreaterThanOrEqual(1, $response->json('meta.unread'));

        $this->withHeaders(['Authorization' => 'Bearer '.$token])
            ->postJson('/api/auth/security-events/read')
            ->assertOk();

        $this->withHeaders(['Authorization' => 'Bearer '.$token])
            ->getJson('/api/auth/security-events')
            ->assertOk()
            ->assertJsonPath('meta.unread', 0);
    }

    public function test_beberapa_ip_dalam_sehari_memicu_peringatan(): void
    {
        // Dua perangkat lain terlihat dari IP berbeda dalam 24 jam terakhir.
        foreach (['103.10.1.1', '103.10.2.2'] as $index => $ip) {
            AuthDevice::create([
                'user_id' => $this->owner->id,
                'device_key' => 'ip-'.$index.'-'.$this->suffix,
                'name' => 'Perangkat IP '.$index,
                'platform' => 'android',
                'ip_address' => $ip,
                'last_seen_at' => now()->subHours(2),
            ]);
        }

        // Login ketiga dari IP lain (request test) melengkapi 3 IP berbeda.
        $this->login();

        $this->assertTrue(
            SecurityEvent::where('user_id', $this->owner->id)
                ->where('type', SecurityEvent::TYPE_MULTIPLE_IPS)
                ->exists(),
            'Tiga IP berbeda dalam 24 jam harus memicu peringatan.'
        );
    }

    public function test_logout_menandai_perangkat_tidak_aktif_tanpa_menghapus_riwayat(): void
    {
        $token = $this->login();

        $this->withHeaders(['Authorization' => 'Bearer '.$token])
            ->postJson('/api/auth/logout')
            ->assertOk();

        $device = AuthDevice::where('user_id', $this->owner->id)->firstOrFail();

        $this->assertNotNull($device->revoked_at);
        $this->assertNull($device->token_id);

        // Riwayat perangkat tetap ada (tidak dihapus).
        $this->assertDatabaseCount('auth_devices', 1);
    }
}
