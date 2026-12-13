<?php

namespace Tests\Feature;

use App\Models\Bank;
use App\Models\User;
use App\Services\BankAccount\BankAccountNormalizer;
use App\Services\BankAccount\BankAccountValidator;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Mesin validasi lokal: format, panjang per bank, fallback, nama, kepemilikan.
 * Tidak ada panggilan API eksternal di seluruh tes ini.
 */
class BankAccountValidationTest extends TestCase
{
    use DatabaseTransactions;

    private BankAccountValidator $validator;

    private Bank $bca;

    private Bank $inactive;

    protected function setUp(): void
    {
        parent::setUp();

        $this->validator = $this->app->make(BankAccountValidator::class);

        $this->bca = Bank::create([
            'code' => 'test_bca',
            'name' => 'Bank Uji BCA',
            'short_name' => 'BCA Uji',
            'bank_category' => Bank::CATEGORY_SWASTA,
            'account_number_min_length' => 10,
            'account_number_max_length' => 10,
            'validation_rule_status' => Bank::RULE_VERIFIED,
            'validation_source' => 'Aturan uji',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $this->inactive = Bank::create([
            'code' => 'test_off',
            'name' => 'Bank Nonaktif',
            'short_name' => 'Off',
            'bank_category' => Bank::CATEGORY_SWASTA,
            'account_number_min_length' => 6,
            'account_number_max_length' => 20,
            'validation_rule_status' => Bank::RULE_FALLBACK,
            'is_active' => false,
            'sort_order' => 2,
        ]);
    }

    public function test_nomor_valid_sesuai_aturan_bank(): void
    {
        $result = $this->validator->validate($this->bca, '1234567890', 'Budi Santoso', true);

        $this->assertTrue($result->valid);
        $this->assertSame('1234567890', $result->accountNumber);
        $this->assertSame('Budi Santoso', $result->accountHolder);
    }

    public function test_nomor_terlalu_pendek_ditolak_sesuai_aturan_bank(): void
    {
        $result = $this->validator->validate($this->bca, '12345', 'Budi Santoso', true);

        $this->assertFalse($result->valid);
        $this->assertArrayHasKey('account_number', $result->errors);
        $this->assertStringContainsString('10 digit', $result->errors['account_number']);
    }

    public function test_nol_di_depan_tidak_hilang(): void
    {
        $bank = Bank::create([
            'code' => 'test_zero',
            'name' => 'Bank Nol',
            'bank_category' => Bank::CATEGORY_BUMN,
            'account_number_min_length' => 6,
            'account_number_max_length' => 20,
            'validation_rule_status' => Bank::RULE_FALLBACK,
            'is_active' => true,
        ]);

        $result = $this->validator->validate($bank, '000123456', 'Siti Aminah', true);

        $this->assertTrue($result->valid);
        $this->assertSame('000123456', $result->accountNumber);
    }

    public function test_huruf_dan_simbol_tidak_diterima(): void
    {
        $result = $this->validator->validate($this->bca, '12345ABC90', 'Budi Santoso', true);
        $this->assertFalse($result->valid);
        $this->assertArrayHasKey('account_number', $result->errors);

        $result = $this->validator->validate($this->bca, '1234/567890', 'Budi Santoso', true);
        $this->assertFalse($result->valid);
    }

    public function test_pemisah_umum_dinormalisasi(): void
    {
        $normalizer = new BankAccountNormalizer;

        $this->assertSame(['number' => '1234567890', 'invalid' => false], $normalizer->normalizeNumber(' 123-456.7890 '));
    }

    public function test_bank_tidak_dikenal_dan_nonaktif_ditolak(): void
    {
        $unknown = $this->validator->validate(null, '1234567890', 'Budi', true);
        $this->assertFalse($unknown->valid);
        $this->assertArrayHasKey('bank_id', $unknown->errors);

        $off = $this->validator->validate($this->inactive, '1234567890', 'Budi', true);
        $this->assertFalse($off->valid);
        $this->assertStringContainsString('tidak tersedia', $off->errors['bank_id']);
    }

    public function test_fallback_disebut_sebagai_kebijakan_internal(): void
    {
        $bank = Bank::create([
            'code' => 'test_fallback',
            'name' => 'Bank Fallback',
            'bank_category' => Bank::CATEGORY_BPD,
            'account_number_min_length' => 6,
            'account_number_max_length' => 20,
            'validation_rule_status' => Bank::RULE_FALLBACK,
            'is_active' => true,
        ]);

        $this->assertSame('Kebijakan format internal PetHeal', $bank->validationRuleLabel());

        $result = $this->validator->validate($bank, '12345', 'Budi Santoso', true);
        $this->assertStringContainsString('kebijakan format internal', $result->errors['account_number']);
    }

    public function test_nama_pemilik_wajib_dan_konfirmasi_kepemilikan_diperiksa(): void
    {
        $noName = $this->validator->validate($this->bca, '1234567890', '   ', true);
        $this->assertFalse($noName->valid);
        $this->assertArrayHasKey('account_holder_name', $noName->errors);

        $noOwnership = $this->validator->validate($this->bca, '1234567890', 'Budi', false, null, true);
        $this->assertFalse($noOwnership->valid);
        $this->assertArrayHasKey('ownership_confirmed', $noOwnership->errors);
    }

    public function test_nama_beda_dari_profil_hanya_peringatan(): void
    {
        $user = new User(['name' => 'Budi Santoso']);

        $result = $this->validator->validate($this->bca, '1234567890', 'Siti Rahayu', true, $user);

        $this->assertTrue($result->valid);
        $this->assertFalse($result->nameMatchesProfile);
        $this->assertStringContainsString('berbeda dari nama profil', $result->nameWarning);
    }

    public function test_panjang_tidak_memakai_satu_aturan_universal(): void
    {
        $wide = Bank::create([
            'code' => 'test_wide',
            'name' => 'Bank Lebar',
            'bank_category' => Bank::CATEGORY_SYARIAH,
            'account_number_min_length' => 15,
            'account_number_max_length' => 18,
            'validation_rule_status' => Bank::RULE_UNVERIFIED,
            'is_active' => true,
        ]);

        $this->assertTrue($this->validator->validate($wide, '123456789012345', 'Budi', true)->valid);
        $this->assertFalse($this->validator->validate($this->bca, '123456789012345', 'Budi', true)->valid);
    }
}
