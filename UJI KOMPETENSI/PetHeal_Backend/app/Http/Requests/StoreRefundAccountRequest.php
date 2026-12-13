<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreRefundAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'bank_id' => [
                'required',
                'integer',
                Rule::exists('banks', 'id')->where('is_active', true),
            ],
            'account_number' => ['required', 'string', 'max:40'],
            'account_holder_name' => ['required', 'string', 'max:150'],
            'ownership_confirmed' => ['accepted'],
            'is_primary' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'bank_id.required' => 'Bank tujuan wajib dipilih.',
            'bank_id.exists' => 'Bank yang dipilih tidak tersedia.',
            'account_number.required' => 'Nomor rekening wajib diisi.',
            'account_number.max' => 'Nomor rekening terlalu panjang.',
            'account_holder_name.required' => 'Nama pemilik rekening wajib diisi.',
            'account_holder_name.max' => 'Nama pemilik rekening terlalu panjang.',
            'ownership_confirmed.accepted' => 'Anda harus mengonfirmasi bahwa rekening ini milik Anda.',
        ];
    }

    public function attributes(): array
    {
        return [
            'bank_id' => 'bank',
            'account_number' => 'nomor rekening',
            'account_holder_name' => 'nama pemilik rekening',
        ];
    }
}
