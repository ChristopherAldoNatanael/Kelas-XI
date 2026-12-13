<?php

namespace Tests\Feature;

use App\Models\Bank;
use App\Models\User;
use App\Models\UserRefundAccount;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * API rekening refund: validasi lokal, enkripsi, masking, kepemilikan,
 * rekening utama. Tidak ada klaim verifikasi bank.
 */
class RefundAccountApiTest extends TestCase
{
    use DatabaseTransactions;

    private User $owner;

    private string $token;

    private Bank $bank;

    private string $suffix;

    protected function setUp(): void
    {
        parent::setUp();

        $this->suffix = Str::lower(Str::random(6));

        $this->bank = Bank::create([
            'code' => 'api_bank_'.$this->suffix,
            'name' => 'Bank API '.$this->suffix,
            'short_name' => 'API',
            'bank_category' => Bank::CATEGORY_SWASTA,
            'account_number_min_length' => 10,
            'account_number_max_length' => 12,
            'validation_rule_status' => Bank::RULE_FALLBACK,
            'validation_source' => 'Kebijakan uji',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $this->owner = $this->makeUser('Pemilik Rekening');

        $this->token = $this->login($this->owner);
    }

    private function makeUser(string $name): User
    {
        $suffix = Str::lower(Str::random(6));

        return User::create([
            'name' => $name,
            'email' => 'refund-'.$suffix.'@int.test',
            'password' => Hash::make('UjiKuat2026'),
            'role' => 'user',
            'email_verified_at' => now(),
        ]);
    }

    private function login(User $user): string
    {
        $suffix = Str::lower(Str::random(6));

        $token = $this->postJson('/api/auth/login', [
            'email' => $user->email,
            'password' => 'UjiKuat2026',
            'device_id' => 'refund-dev-'.$suffix,
        ])->assertOk()->json('data.token');

        $this->app['auth']->forgetGuards();

        return $token;
    }

    private function api(?string $token = null)
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeaders([
            'Authorization' => 'Bearer '.($token ?? $this->token),
            'Accept' => 'application/json',
        ]);
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'bank_id' => $this->bank->id,
            'account_number' => '0012345678',
            'account_holder_name' => 'Pemilik Rekening',
            'ownership_confirmed' => true,
        ], $overrides);
    }

    public function test_validasi_mengembalikan_hasil_terstruktur_dan_tersamar(): void
    {
        $this->api()->postJson('/api/auth/refund-accounts/validate', [
            'bank_id' => $this->bank->id,
            'account_number' => '0012345678',
            'account_holder_name' => 'Pemilik Rekening',
        ])->assertOk()
            ->assertJsonPath('data.valid', true)
            ->assertJsonPath('data.account_number_masked', '••••••5678')
            ->assertJsonPath('data.bank.rule_status', 'fallback')
            ->assertJsonPath('data.bank.rule_label', 'Kebijakan format internal PetHeal');
    }

    public function test_panjang_salah_dilaporkan_sebagai_error_field(): void
    {
        $this->api()->postJson('/api/auth/refund-accounts/validate', [
            'bank_id' => $this->bank->id,
            'account_number' => '12345',
            'account_holder_name' => 'Pemilik Rekening',
        ])->assertOk()
            ->assertJsonPath('data.valid', false)
            ->assertJsonStructure(['data' => ['errors' => ['account_number']]]);
    }

    public function test_simpan_rekening_terenkripsi_dan_status_jujur(): void
    {
        $response = $this->api()->postJson('/api/auth/refund-accounts', $this->payload())
            ->assertCreated()
            ->assertJsonPath('data.is_primary', true)
            ->assertJsonPath('data.verification_status', UserRefundAccount::STATUS_FORMAT_VALID)
            ->assertJsonPath('data.account_number_masked', '••••••5678');

        $this->assertArrayNotHasKey('account_number', $response->json('data'));

        $raw = DB::table('user_refund_accounts')->where('user_id', $this->owner->id)->value('account_number');
        $this->assertNotSame('0012345678', $raw);
        $this->assertSame('0012345678', Crypt::decryptString($raw));
    }

    public function test_konfirmasi_kepemilikan_dan_nama_wajib(): void
    {
        $this->api()->postJson('/api/auth/refund-accounts', $this->payload([
            'ownership_confirmed' => false,
        ]))->assertStatus(422);

        $this->api()->postJson('/api/auth/refund-accounts', $this->payload([
            'account_holder_name' => '',
        ]))->assertStatus(422);
    }

    public function test_nama_berbeda_dari_profil_menjadi_menunggu_tinjauan(): void
    {
        $this->api()->postJson('/api/auth/refund-accounts', $this->payload([
            'account_holder_name' => 'Nama Berbeda',
        ]))->assertCreated()
            ->assertJsonPath('data.verification_status', UserRefundAccount::STATUS_PENDING_REVIEW);
    }

    public function test_daftar_rekening_selalu_tersamar(): void
    {
        $this->api()->postJson('/api/auth/refund-accounts', $this->payload())->assertCreated();

        $response = $this->api()->getJson('/api/auth/refund-accounts')
            ->assertOk()
            ->assertJsonPath('data.total', 1);

        $account = $response->json('data.accounts.0');
        $this->assertSame('••••••5678', $account['account_number_masked']);
        $this->assertArrayNotHasKey('account_number', $account);
    }

    public function test_rekening_utama_dapat_dipindah_dan_dihapus(): void
    {
        $first = $this->api()->postJson('/api/auth/refund-accounts', $this->payload())
            ->assertCreated()->json('data.id');

        $second = $this->api()->postJson('/api/auth/refund-accounts', $this->payload([
            'account_number' => '0098765432',
        ]))->assertCreated()->json('data.id');

        $this->api()->postJson('/api/auth/refund-accounts/'.$second.'/primary')
            ->assertOk()
            ->assertJsonPath('data.is_primary', true);

        $this->assertFalse(UserRefundAccount::find($first)->is_primary);
        $this->assertTrue(UserRefundAccount::find($second)->is_primary);

        $this->api()->deleteJson('/api/auth/refund-accounts/'.$second)->assertOk();

        // Rekening utama dihapus → rekening tersisa dipromosikan.
        $this->assertTrue(UserRefundAccount::find($first)->is_primary);
    }

    public function test_idor_rekening_pengguna_lain_tidak_bisa_diakses(): void
    {
        $other = $this->makeUser('Pengguna Lain');
        $otherToken = $this->login($other);

        $accountId = $this->api($otherToken)->postJson('/api/auth/refund-accounts', $this->payload())->assertCreated()->json('data.id');

        $this->api()->putJson('/api/auth/refund-accounts/'.$accountId, $this->payload([
            'account_number' => '1111111111',
        ]))->assertForbidden();

        $this->api()->deleteJson('/api/auth/refund-accounts/'.$accountId)->assertForbidden();
        $this->api()->postJson('/api/auth/refund-accounts/'.$accountId.'/primary')->assertForbidden();

        $this->assertSame($other->id, UserRefundAccount::find($accountId)->user_id);
    }

    public function test_profil_menolak_perubahan_rekening_lewat_endpoint_lama(): void
    {
        // Klien versi lama mengirim tiga kolom ini ke PATCH /auth/profile.
        // Harus ditolak dengan pesan yang jelas, bukan dibalas "sukses"
        // sementara rekening tidak tersimpan sama sekali.
        $this->api()->putJson('/api/auth/profile', [
            'refund_bank_name' => 'Bank Lama',
            'refund_account_number' => '0012345678',
            'refund_account_holder' => 'Pemilik Rekening',
        ])->assertStatus(422)
            ->assertJsonPath('code', 'refund_account_endpoint_moved')
            ->assertJsonPath('success', false);

        $this->assertSame(0, UserRefundAccount::where('user_id', $this->owner->id)->count());
    }

    public function test_daftar_bank_bisa_dicari_dan_memuat_kebijakan_jujur(): void
    {
        $this->api()->getJson('/api/banks?search='.urlencode($this->bank->name))
            ->assertOk()
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.policy.official_bank_verification', false)
            ->assertJsonPath('data.banks.0.bank_code', $this->bank->code);
    }
}
