<?php

namespace Tests\Feature;

use App\Models\Bank;
use App\Models\Clinic;
use App\Models\Notification;
use App\Models\User;
use App\Models\UserRefundAccount;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Peninjauan rekening refund oleh super_admin.
 *
 * Yang dijaga:
 *  1. Hasil peninjauan tersimpan beserta jejak audit.
 *  2. Pemilik mendapat notifikasi in-app, karena status inilah yang menentukan
 *     apakah refund bisa diproses — tanpa notifikasi hasilnya hanya terlihat
 *     kalau pemilik membuka layarnya sendiri.
 *  3. Halaman peninjauan tidak pernah menampilkan nomor penuh.
 *  4. Hanya super_admin yang boleh meninjau.
 */
class AdminRefundAccountReviewTest extends TestCase
{
    use DatabaseTransactions;

    private const ACCOUNT_NUMBER = '5556667778';

    private User $superAdmin;

    private User $owner;

    private User $clinicAdmin;

    private UserRefundAccount $account;

    private string $bankName;

    protected function setUp(): void
    {
        parent::setUp();

        $suffix = Str::lower(Str::random(6));
        $this->bankName = 'Bank Review '.$suffix;

        $clinic = Clinic::create([
            'name' => 'Review Clinic '.$suffix,
            'slug' => 'review-clinic-'.$suffix,
            'address' => 'Jl. Review No. 4',
            'is_active' => true,
        ]);

        $this->superAdmin = User::create([
            'name' => 'reviewsuper'.$suffix,
            'email' => 'reviewsuper'.$suffix.'@review.test',
            'password' => Hash::make('UjiKuat2026'),
            'role' => 'super_admin',
            'clinic_id' => null,
            'two_factor_confirmed_at' => now(),
        ]);

        $this->clinicAdmin = User::create([
            'name' => 'reviewclinic'.$suffix,
            'email' => 'reviewclinic'.$suffix.'@review.test',
            'password' => Hash::make('UjiKuat2026'),
            'role' => 'clinic_admin',
            'clinic_id' => $clinic->id,
        ]);

        $this->owner = User::create([
            'name' => 'Pemilik Review '.$suffix,
            'email' => 'reviewowner'.$suffix.'@review.test',
            'password' => Hash::make('UjiKuat2026'),
            'role' => 'user',
        ]);

        $bank = Bank::create([
            'code' => 'review_bank_'.$suffix,
            'name' => $this->bankName,
            'short_name' => 'RVW',
            'bank_category' => Bank::CATEGORY_SWASTA,
            'account_number_min_length' => 10,
            'account_number_max_length' => 12,
            'validation_rule_status' => Bank::RULE_FALLBACK,
            'validation_source' => 'Kebijakan uji',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $this->account = UserRefundAccount::create([
            'user_id' => $this->owner->id,
            'bank_id' => $bank->id,
            'account_number' => self::ACCOUNT_NUMBER,
            'account_number_hash' => hash('sha256', $bank->id.':'.self::ACCOUNT_NUMBER),
            'account_holder_name' => $this->owner->name,
            'verification_status' => UserRefundAccount::STATUS_PENDING_REVIEW,
            'is_primary' => true,
            'ownership_confirmed_at' => now(),
            'last_validated_at' => now(),
        ]);
    }

    public function test_daftar_peninjauan_tidak_menampilkan_nomor_penuh(): void
    {
        $response = $this->actingAs($this->superAdmin)->get(route('admin.refund-accounts.index'));

        $response->assertOk();
        $response->assertSee('7778');
        $response->assertDontSee(self::ACCOUNT_NUMBER);
    }

    public function test_konfirmasi_admin_menyimpan_status_audit_dan_notifikasi(): void
    {
        $response = $this->actingAs($this->superAdmin)->post(
            route('admin.refund-accounts.review', $this->account->id),
            ['status' => UserRefundAccount::STATUS_ADMIN_CONFIRMED, 'review_note' => 'Buku rekening sudah dicek.']
        );

        $response->assertRedirect();

        $this->assertSame(
            UserRefundAccount::STATUS_ADMIN_CONFIRMED,
            $this->account->fresh()->verification_status
        );

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'refund_account.review',
            'model_id' => $this->account->id,
            'user_id' => $this->superAdmin->id,
        ]);

        $notification = Notification::query()
            ->where('user_id', $this->owner->id)
            ->where('type', 'refund_account')
            ->latest('id')
            ->first();

        $this->assertNotNull($notification, 'Pemilik harus diberi tahu hasil peninjauan.');
        $this->assertStringContainsString('diperiksa', $notification->title);
        $this->assertStringContainsString($this->bankName, $notification->body);
        $this->assertSame(UserRefundAccount::STATUS_ADMIN_CONFIRMED, $notification->data['status']);
        // Nomor rekening utuh tidak boleh ikut di teks notifikasi.
        $this->assertStringNotContainsString(self::ACCOUNT_NUMBER, (string) $notification->body);
    }

    public function test_penolakan_meminta_pemilik_memperbarui_rekening(): void
    {
        $this->actingAs($this->superAdmin)->post(
            route('admin.refund-accounts.review', $this->account->id),
            ['status' => UserRefundAccount::STATUS_REJECTED, 'review_note' => 'Nama tidak cocok.']
        )->assertRedirect();

        $notification = Notification::query()
            ->where('user_id', $this->owner->id)
            ->where('type', 'refund_account')
            ->latest('id')
            ->first();

        $this->assertNotNull($notification);
        $this->assertStringContainsString('ditolak', $notification->body);
        $this->assertStringContainsString('Nama tidak cocok.', $notification->body);
    }

    public function test_admin_klinik_tidak_boleh_meninjau_rekening(): void
    {
        $this->actingAs($this->clinicAdmin)
            ->post(route('admin.refund-accounts.review', $this->account->id), [
                'status' => UserRefundAccount::STATUS_ADMIN_CONFIRMED,
            ])
            ->assertForbidden();

        $this->assertSame(
            UserRefundAccount::STATUS_PENDING_REVIEW,
            $this->account->fresh()->verification_status
        );
    }
}
