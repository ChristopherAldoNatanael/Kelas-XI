<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Rekening pengembalian dana milik pengguna (banyak rekening per pengguna).
 *
 * Nomor rekening disimpan terenkripsi (cast `encrypted` di model). Hash
 * `sha256(bank_id:nomer)` hanya dipakai untuk mencegah duplikat, bukan untuk
 * pencarian nomor. Data dari kolom lama `users.refund_*` dimigrasikan agar
 * pengguna yang sudah mengisi rekening tidak kehilangan datanya; kolom lama
 * TIDAK dihapus (cadangan rollback) tetapi tidak lagi dipakai aplikasi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_refund_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // Nullable demi data lama yang banknya tidak lagi ada di katalog.
            $table->foreignId('bank_id')->nullable()->constrained('banks')->nullOnDelete();
            $table->text('account_number');
            $table->string('account_number_hash', 64);
            $table->string('account_holder_name', 150);
            // format_valid_unverified | pending_review | admin_confirmed |
            // rejected | disabled | legacy_verified
            $table->string('verification_status', 24)->default('format_valid_unverified');
            $table->boolean('is_primary')->default(false);
            $table->timestamp('ownership_confirmed_at')->nullable();
            $table->timestamp('last_validated_at')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('review_note', 255)->nullable();
            $table->timestamps();

            $table->index(['user_id', 'is_primary']);
            $table->index('bank_id');
            $table->index('verification_status');
            $table->unique(['user_id', 'bank_id', 'account_number_hash'], 'refund_accounts_unique_number');
        });

        $this->migrateLegacyAccounts();
    }

    public function down(): void
    {
        Schema::dropIfExists('user_refund_accounts');
    }

    private function migrateLegacyAccounts(): void
    {
        $bankIds = DB::table('banks')->pluck('id', 'code');
        $bankIdsByName = DB::table('banks')->pluck('id', 'name');

        DB::table('users')
            ->whereNotNull('refund_account_number')
            ->where('refund_account_number', '!=', '')
            ->orderBy('id')
            ->chunkById(200, function ($users) use ($bankIds, $bankIdsByName) {
                foreach ($users as $user) {
                    $number = preg_replace('/\D+/', '', (string) $user->refund_account_number) ?? '';

                    if ($number === '') {
                        continue;
                    }

                    $bankId = $bankIds[$user->refund_bank_code] ?? null;

                    if (! $bankId && $user->refund_bank_name) {
                        $bankId = $bankIdsByName[$user->refund_bank_name] ?? null;
                    }

                    $holder = trim((string) ($user->refund_account_holder ?: $user->name));

                    if ($holder === '') {
                        continue;
                    }

                    // Status lama "verified" berasal dari verifikasi penyedia
                    // eksternal sungguhan, tetapi tidak boleh disebut
                    // terverifikasi bank pada sistem lokal. Statusnya diberi
                    // label jujur `legacy_verified`.
                    $status = match ($user->refund_account_status) {
                        'verified' => 'legacy_verified',
                        'failed' => 'pending_review',
                        default => 'format_valid_unverified',
                    };

                    DB::table('user_refund_accounts')->insertOrIgnore([
                        'user_id' => $user->id,
                        'bank_id' => $bankId,
                        'account_number' => Crypt::encryptString($number),
                        'account_number_hash' => hash('sha256', ($bankId ?? '0').':'.$number),
                        'account_holder_name' => mb_substr($holder, 0, 150),
                        'verification_status' => $status,
                        'is_primary' => true,
                        'ownership_confirmed_at' => $user->refund_account_verified_at
                            ?: ($user->updated_at ?: now()),
                        'last_validated_at' => $user->refund_account_verified_at,
                        'created_at' => $user->created_at ?: now(),
                        'updated_at' => $user->updated_at ?: now(),
                    ]);
                }
            });
    }
};
