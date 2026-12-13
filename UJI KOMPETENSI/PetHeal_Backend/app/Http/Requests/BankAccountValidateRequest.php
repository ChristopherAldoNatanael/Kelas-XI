<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class BankAccountValidateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'bank_id' => ['nullable', 'integer', 'exists:banks,id'],
            'bank_code' => ['nullable', 'string', 'max:30'],
            'account_number' => ['required', 'string', 'max:40'],
            'account_holder_name' => ['required', 'string', 'max:150'],
            'ownership_confirmed' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'bank_id.exists' => 'Bank yang dipilih tidak dikenal.',
            'account_number.required' => 'Nomor rekening wajib diisi.',
            'account_number.max' => 'Nomor rekening terlalu panjang.',
            'account_holder_name.required' => 'Nama pemilik rekening wajib diisi.',
            'account_holder_name.max' => 'Nama pemilik rekening terlalu panjang.',
        ];
    }

    public function attributes(): array
    {
        return [
            'account_number' => 'nomor rekening',
            'account_holder_name' => 'nama pemilik rekening',
            'bank_id' => 'bank',
        ];
    }
}
