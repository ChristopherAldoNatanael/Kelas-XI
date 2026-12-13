<?php

namespace App\Http\Resources;

use App\Models\Bank;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Bank */
class BankResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'bank_code' => $this->code,
            'bank_name' => $this->name,
            'short_name' => $this->short_name,
            'bank_category' => $this->bank_category,
            'bank_category_label' => $this->categoryLabel(),
            'account_number_min_length' => $this->account_number_min_length,
            'account_number_max_length' => $this->account_number_max_length,
            'length_label' => $this->lengthLabel(),
            'validation_rule_status' => $this->validation_rule_status,
            'validation_rule_label' => $this->validationRuleLabel(),
            'validation_source' => $this->validation_source,
            'is_active' => $this->is_active,
        ];
    }
}
