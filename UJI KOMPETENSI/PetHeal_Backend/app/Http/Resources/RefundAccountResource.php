<?php

namespace App\Http\Resources;

use App\Models\UserRefundAccount;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin UserRefundAccount */
class RefundAccountResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'bank' => $this->whenLoaded('bank', fn () => $this->bank ? [
                'bank_code' => $this->bank->code,
                'bank_name' => $this->bank->name,
                'short_name' => $this->bank->short_name,
                'bank_category_label' => $this->bank->categoryLabel(),
            ] : null),
            // Nomor penuh tidak pernah dikirim ke aplikasi.
            'account_number_masked' => $this->maskedNumber(),
            'account_holder_name' => $this->account_holder_name,
            'verification_status' => $this->verification_status,
            'verification_status_label' => $this->statusLabel(),
            'is_primary' => (bool) $this->is_primary,
            'ownership_confirmed' => $this->ownership_confirmed_at !== null,
            'ownership_confirmed_at' => $this->ownership_confirmed_at?->toIso8601String(),
            'reviewed_at' => $this->reviewed_at?->toIso8601String(),
            'review_note' => $this->review_note,
            'last_validated_at' => $this->last_validated_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
