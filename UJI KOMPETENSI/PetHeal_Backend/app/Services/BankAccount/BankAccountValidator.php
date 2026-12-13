<?php

namespace App\Services\BankAccount;

use App\Models\Bank;
use App\Models\User;

/**
 * Validator rekening lokal — satu-satunya sumber kebenaran.
 *
 * Yang diperiksa: bank dikenal & aktif, format angka, panjang sesuai aturan
 * bank (fallback yang dapat dikonfigurasi bila aturan resmi tidak diketahui),
 * nama pemilik, dan konfirmasi kepemilikan. Tidak ada panggilan ke bank.
 */
class BankAccountValidator
{
    public function __construct(private readonly BankAccountNormalizer $normalizer) {}

    public function validate(
        ?Bank $bank,
        string $rawNumber,
        ?string $rawHolder,
        bool $ownershipConfirmed,
        ?User $user = null,
        bool $requireOwnership = false,
    ): BankAccountValidationResult {
        $errors = [];

        if (! $bank) {
            $errors['bank_id'] = 'Bank yang dipilih tidak dikenal.';
        } elseif (! $bank->is_active) {
            $errors['bank_id'] = 'Bank yang dipilih sedang tidak tersedia.';
        }

        $normalized = $this->normalizer->normalizeNumber($rawNumber);

        if ($normalized['invalid']) {
            $errors['account_number'] = 'Nomor rekening hanya boleh berisi angka.';
        } elseif ($normalized['number'] === '') {
            $errors['account_number'] = 'Nomor rekening wajib diisi.';
        } elseif ($bank) {
            $length = strlen($normalized['number']);

            if (! $bank->acceptsLength($length)) {
                $errors['account_number'] = sprintf(
                    'Nomor rekening %s harus %s. Aturan ini %s, bukan konfirmasi rekening aktif.',
                    $bank->short_name ?: $bank->name,
                    $bank->lengthLabel(),
                    $bank->usesFallbackRule() ? 'merupakan kebijakan format internal PetHeal' : 'berdasarkan aturan panjang yang tercatat',
                );
            }
        }

        $holder = $this->normalizer->normalizeName((string) $rawHolder);

        if (! $this->normalizer->nameIsFilled($holder)) {
            $errors['account_holder_name'] = 'Nama pemilik rekening wajib diisi sesuai buku rekening.';
        } elseif (mb_strlen($holder) > 150) {
            $errors['account_holder_name'] = 'Nama pemilik rekening terlalu panjang.';
        }

        if ($requireOwnership && ! $ownershipConfirmed) {
            $errors['ownership_confirmed'] = 'Anda harus mengonfirmasi bahwa rekening ini milik Anda.';
        }

        $nameWarning = '';
        $nameMatches = true;

        if ($user && $holder !== '' && ! $this->normalizer->namesMatch($holder, (string) $user->name)) {
            $nameMatches = false;
            $nameWarning = 'Nama pemilik rekening berbeda dari nama profil Anda. '
                .'Anda tetap bisa menyimpan, tetapi admin dapat meminta konfirmasi tambahan saat proses refund.';
        }

        return new BankAccountValidationResult(
            valid: $errors === [],
            errors: $errors,
            bank: $bank,
            accountNumber: $normalized['number'],
            accountHolder: $holder,
            nameMatchesProfile: $nameMatches,
            nameWarning: $nameWarning,
        );
    }
}
