<?php

namespace App\Http\Requests;

use App\Enums\ItemType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveReplacementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->hasModulePermission('replacement', 'create');
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('reason'))) {
            $this->merge(['reason' => trim($this->input('reason'))]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'submission_token' => ['required', 'uuid'], 'item_type' => ['required', Rule::enum(ItemType::class)],
            'old_stock_unit_id' => ['required', 'integer'], 'new_stock_unit_id' => ['required', 'integer', 'different:old_stock_unit_id'],
            'source_fingerprint' => ['required', 'string', 'size:64'],
            'replacement_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:1000-01-01', 'before_or_equal:9998-12-31'],
            'reason' => ['required', 'string', 'max:3000'],
            'image' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'dimensions:min_width=1,min_height=1,max_width=12000,max_height=12000', 'max:5120'],
        ];
    }
}
