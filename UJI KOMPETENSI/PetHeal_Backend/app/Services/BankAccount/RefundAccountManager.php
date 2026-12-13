<?php

namespace App\Services\BankAccount;

use App\Models\Bank;
use App\Models\Notification;
use App\Models\SecurityEvent;
use App\Models\User;
use App\Models\UserRefundAccount;
use App\Services\AuditTrailService;
use App\Services\SecurityMonitoringService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Operasi CRUD rekening pengembalian dana dengan kepemilikan yang dijaga.
 *
 * Semua penulisan memakai transaksi. Status awal tidak pernah
 * `admin_confirmed`; konfirmasi hanya lewat panel admin. Nama pemilik berasal
 * dari input pengguna dan diverifikasi hanya sebatas format.
 */
class RefundAccountManager
{
    public function __construct(
        private readonly BankAccountValidator $validator,
        private readonly BankAccountNormalizer $normalizer,
        private readonly SecurityMonitoringService $security,
        private readonly AuditTrailService $audit,
    ) {}

    /** @return Collection<int, UserRefundAccount> */
    public function listFor(User $user)
    {
        return UserRefundAccount::query()
            ->ownedBy($user)
            ->with('bank')
            ->orderByDesc('is_primary')
            ->orderBy('created_at')
            ->get();
    }

    public function primaryFor(User $user): ?UserRefundAccount
    {
        return UserRefundAccount::query()
            ->ownedBy($user)
            ->with('bank')
            ->where('is_primary', true)
            ->first()
            ?? UserRefundAccount::query()->ownedBy($user)->with('bank')->first();
    }

    public function validate(
        User $user,
        ?int $bankId,
        string $accountNumber,
        string $holder,
        bool $ownershipConfirmed,
        bool $requireOwnership = false,
    ): BankAccountValidationResult {
        $bank = $bankId ? Bank::query()->find($bankId) : null;

        return $this->validator->validate(
            bank: $bank,
            rawNumber: $accountNumber,
            rawHolder: $holder,
            ownershipConfirmed: $ownershipConfirmed,
            user: $user,
            requireOwnership: $requireOwnership,
        );
    }

    /**
     * @param  array{bank_id: int, account_number: string, account_holder_name: string, ownership_confirmed: bool, is_primary?: bool}  $data
     */
    public function create(User $user, array $data, Request $request): UserRefundAccount
    {
        $bank = Bank::query()->findOrFail($data['bank_id']);

        $result = $this->validator->validate(
            bank: $bank,
            rawNumber: $data['account_number'],
            rawHolder: $data['account_holder_name'],
            ownershipConfirmed: (bool) $data['ownership_confirmed'],
            user: $user,
            requireOwnership: true,
        );

        $this->ensureValid($result);

        $hash = $this->normalizer->numberHash($bank->id, $result->accountNumber);

        if ($this->duplicateExists($user, $bank->id, $hash)) {
            throw ValidationException::withMessages([
                'account_number' => 'Rekening ini sudah tersimpan di akun Anda.',
            ]);
        }

        $account = DB::transaction(function () use ($user, $bank, $result, $hash, $data, $request) {
            $isFirst = ! UserRefundAccount::query()->ownedBy($user)->exists();
            $makePrimary = $isFirst || (bool) ($data['is_primary'] ?? false);

            if ($makePrimary) {
                UserRefundAccount::query()->ownedBy($user)->update(['is_primary' => false]);
            }

            $account = UserRefundAccount::create([
                'user_id' => $user->id,
                'bank_id' => $bank->id,
                'account_number' => $result->accountNumber,
                'account_number_hash' => $hash,
                'account_holder_name' => $result->accountHolder,
                'verification_status' => $result->nameMatchesProfile
                    ? UserRefundAccount::STATUS_FORMAT_VALID
                    : UserRefundAccount::STATUS_PENDING_REVIEW,
                'is_primary' => $makePrimary,
                'ownership_confirmed_at' => now(),
                'last_validated_at' => now(),
            ]);

            $this->security->record(
                $user,
                SecurityEvent::TYPE_REFUND_ACCOUNT_UPDATED,
                SecurityEvent::SEVERITY_INFO,
                'Rekening pengembalian dana ditambahkan',
                'Rekening '.$bank->name.' berakhir '.substr($result->accountNumber, -4).' ditambahkan.',
                $request,
            );

            return $account;
        });

        return $account->load('bank');
    }

    /**
     * @param  array{bank_id: int, account_number: string, account_holder_name: string, ownership_confirmed: bool, is_primary?: bool}  $data
     */
    public function update(User $user, UserRefundAccount $account, array $data, Request $request): UserRefundAccount
    {
        $this->ensureOwnership($user, $account);

        $bank = Bank::query()->findOrFail($data['bank_id']);

        $result = $this->validator->validate(
            bank: $bank,
            rawNumber: $data['account_number'],
            rawHolder: $data['account_holder_name'],
            ownershipConfirmed: (bool) $data['ownership_confirmed'],
            user: $user,
            requireOwnership: true,
        );

        $this->ensureValid($result);

        $hash = $this->normalizer->numberHash($bank->id, $result->accountNumber);

        if ($this->duplicateExists($user, $bank->id, $hash, $account->id)) {
            throw ValidationException::withMessages([
                'account_number' => 'Rekening ini sudah tersimpan di akun Anda.',
            ]);
        }

        DB::transaction(function () use ($user, $account, $bank, $result, $hash, $data, $request) {
            $makePrimary = (bool) ($data['is_primary'] ?? $account->is_primary);

            if ($makePrimary) {
                UserRefundAccount::query()
                    ->ownedBy($user)
                    ->whereKeyNot($account->id)
                    ->update(['is_primary' => false]);
            }

            $account->fill([
                'bank_id' => $bank->id,
                'account_number' => $result->accountNumber,
                'account_number_hash' => $hash,
                'account_holder_name' => $result->accountHolder,
                // Setiap perubahan mereset peninjauan admin: konfirmasi lama
                // tidak boleh menempel pada data rekening yang berbeda.
                'verification_status' => $result->nameMatchesProfile
                    ? UserRefundAccount::STATUS_FORMAT_VALID
                    : UserRefundAccount::STATUS_PENDING_REVIEW,
                'is_primary' => $makePrimary,
                'ownership_confirmed_at' => now(),
                'last_validated_at' => now(),
                'reviewed_at' => null,
                'reviewed_by' => null,
                'review_note' => null,
            ])->save();

            $this->security->record(
                $user,
                SecurityEvent::TYPE_REFUND_ACCOUNT_UPDATED,
                SecurityEvent::SEVERITY_INFO,
                'Rekening pengembalian dana diperbarui',
                'Rekening '.$bank->name.' berakhir '.substr($result->accountNumber, -4).' diperbarui.',
                $request,
            );
        });

        $this->audit->record(
            action: 'refund_account.update',
            model: $account,
            actor: $user,
            result: 'allowed',
            reason: 'Rekening '.$bank->name.' diperbarui pemilik',
        );

        return $account->fresh('bank');
    }

    public function delete(User $user, UserRefundAccount $account, Request $request): void
    {
        $this->ensureOwnership($user, $account);

        $label = optional($account->bank)->name ?? 'Bank';
        // `revealAccountNumber()` aman untuk ciphertext rusak; kolom lain hanya
        // dipakai untuk empat digit terakhir di jejak audit.
        $suffix = substr($account->revealAccountNumber(), -4);

        DB::transaction(function () use ($user, $account, $request, $label, $suffix) {
            $wasPrimary = $account->is_primary;

            $account->delete();

            if ($wasPrimary) {
                $next = UserRefundAccount::query()
                    ->ownedBy($user)
                    ->orderBy('created_at')
                    ->first();

                $next?->forceFill(['is_primary' => true])->save();
            }

            $this->security->record(
                $user,
                SecurityEvent::TYPE_REFUND_ACCOUNT_UPDATED,
                SecurityEvent::SEVERITY_WARNING,
                'Rekening pengembalian dana dihapus',
                'Rekening '.$label.' berakhir '.$suffix.' dihapus dari akun.',
                $request,
            );
        });

        // Penghapusan data finansial oleh pemilik tetap harus bisa ditelusuri
        // admin, tidak hanya terlihat sebagai kejadian keamanan.
        $this->audit->record(
            action: 'refund_account.delete',
            model: $account,
            actor: $user,
            result: 'allowed',
            reason: 'Rekening '.$label.' berakhir '.$suffix.' dihapus pemilik',
        );
    }

    public function setPrimary(User $user, UserRefundAccount $account): UserRefundAccount
    {
        $this->ensureOwnership($user, $account);

        DB::transaction(function () use ($user, $account) {
            UserRefundAccount::query()->ownedBy($user)->update(['is_primary' => false]);
            $account->forceFill(['is_primary' => true])->save();
        });

        return $account->fresh('bank');
    }

    /** Admin mengonfirmasi setelah memeriksa manual (mis. bukti buku rekening). */
    public function adminReview(UserRefundAccount $account, User $admin, string $status, ?string $note = null): UserRefundAccount
    {
        if (! in_array($status, [
            UserRefundAccount::STATUS_ADMIN_CONFIRMED,
            UserRefundAccount::STATUS_REJECTED,
            UserRefundAccount::STATUS_DISABLED,
        ], true)) {
            throw ValidationException::withMessages(['status' => 'Status peninjauan tidak dikenal.']);
        }

        $account->forceFill([
            'verification_status' => $status,
            'reviewed_at' => now(),
            'reviewed_by' => $admin->id,
            'review_note' => $note ? mb_substr($note, 0, 255) : null,
        ])->save();

        $this->audit->record(
            action: 'refund_account.review',
            model: $account,
            actor: $admin,
            result: 'allowed',
            reason: $note,
            metadata: [
                'status' => $status,
                'account_suffix' => substr((string) $account->account_number, -4),
            ],
        );

        $this->notifyOwner($account->fresh(['bank', 'user']), $status, $note);

        return $account->fresh(['bank', 'user']);
    }

    /**
     * Beri tahu pemilik bahwa hasil peninjauan sudah keluar.
     *
     * Tanpa ini status `admin_confirmed`/`rejected` hanya terlihat bila pemilik
     * membuka layar rekening sendiri, padahal status itu menentukan apakah refund
     * bisa diproses. Kegagalan notifikasi tidak boleh membatalkan peninjauan.
     */
    private function notifyOwner(UserRefundAccount $account, string $status, ?string $note): void
    {
        $bank = optional($account->bank)->name ?? 'bank';
        $suffix = substr($account->revealAccountNumber(), -4);
        $tail = $suffix !== '' ? ' berakhiran '.$suffix : '';

        [$title, $body] = match ($status) {
            UserRefundAccount::STATUS_ADMIN_CONFIRMED => [
                'Rekening pengembalian dana sudah diperiksa',
                'Admin klinik sudah memeriksa rekening '.$bank.$tail.'. Ini berarti datanya sudah dicek manual, bukan verifikasi dari bank.',
            ],
            UserRefundAccount::STATUS_REJECTED => [
                'Rekening pengembalian dana ditolak',
                'Rekening '.$bank.$tail.' ditolak saat peninjauan. Perbarui rekening di menu Profil agar pengembalian dana bisa diproses.',
            ],
            default => [
                'Rekening pengembalian dana dinonaktifkan',
                'Rekening '.$bank.$tail.' dinonaktifkan. Simpan rekening lain di menu Profil bila dana perlu dikembalikan.',
            ],
        };

        if ($note !== null && trim($note) !== '') {
            $body .= ' Catatan admin: '.trim($note);
        }

        try {
            Notification::create([
                'user_id' => $account->user_id,
                'title' => mb_substr($title, 0, 120),
                'body' => mb_substr($body, 0, 500),
                'type' => 'refund_account',
                'data' => [
                    'refund_account_id' => $account->id,
                    'status' => $status,
                ],
            ]);
        } catch (\Throwable $e) {
            Log::warning('Notifikasi hasil peninjauan rekening gagal dibuat: '.$e->getMessage());
        }
    }

    private function ensureOwnership(User $user, UserRefundAccount $account): void
    {
        // Policy sudah menjaga di HTTP; pemeriksaan ini melindungi pemanggil
        // service lain (job, command) dari IDOR.
        abort_unless($account->isOwnedBy($user), 404);
    }

    private function ensureValid(BankAccountValidationResult $result): void
    {
        if (! $result->valid) {
            throw ValidationException::withMessages($result->errors);
        }
    }

    private function duplicateExists(User $user, int $bankId, string $hash, ?int $exceptId = null): bool
    {
        return UserRefundAccount::query()
            ->ownedBy($user)
            ->where('bank_id', $bankId)
            ->where('account_number_hash', $hash)
            ->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))
            ->exists();
    }
}
