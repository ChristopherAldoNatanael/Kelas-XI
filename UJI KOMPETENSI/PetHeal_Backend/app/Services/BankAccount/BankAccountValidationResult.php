<?php

namespace App\Services\BankAccount;

use App\Models\Bank;

/**
 * Hasil validasi lokal satu rekening.
 *
 * `valid` hanya berarti format & data yang diisi konsisten. Tidak pernah
 * berarti rekening aktif atau nama pemilik terverifikasi bank.
 */
final class BankAccountValidationResult
{
    /**
     * @param  array<string, string>  $errors
     */
    public function __construct(
        public readonly bool $valid,
        public readonly array $errors = [],
        public readonly ?Bank $bank = null,
        public readonly string $accountNumber = '',
        public readonly string $accountHolder = '',
        public readonly bool $nameMatchesProfile = true,
        public readonly string $nameWarning = '',
    ) {}

    public function toArray(): array
    {
        return [
            'valid' => $this->valid,
            'errors' => $this->errors,
            'bank' => $this->bank ? [
                'code' => $this->bank->code,
                'name' => $this->bank->name,
                'short_name' => $this->bank->short_name,
                'category' => $this->bank->bank_category,
                'min_length' => $this->bank->account_number_min_length,
                'max_length' => $this->bank->account_number_max_length,
                'length_label' => $this->bank->lengthLabel(),
                'rule_status' => $this->bank->validation_rule_status,
                'rule_label' => $this->bank->validationRuleLabel(),
            ] : null,
            'account_number_masked' => $this->accountNumber !== ''
                ? BankAccountNormalizer::mask($this->accountNumber)
                : null,
            'account_holder_name' => $this->accountHolder,
            'name_matches_profile' => $this->nameMatchesProfile,
            'name_warning' => $this->nameWarning,
            'note' => 'Validasi format tidak memastikan rekening aktif atau kepemilikan rekening.',
        ];
    }
}
