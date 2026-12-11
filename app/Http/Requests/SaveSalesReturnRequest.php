<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SaveSalesReturnRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->hasModulePermission('sales-return', 'create');
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('lines_payload')) {
            $payload = $this->input('lines_payload');
            $this->merge(['lines' => is_string($payload) ? json_decode($payload, true) : null]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'submission_token' => ['required', 'uuid'], 'party_id' => ['required', 'integer'],
            'invoice_id' => ['required', 'integer'], 'revision' => ['required', 'integer', 'min:1'],
            'return_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:1000-01-01', 'before_or_equal:9998-12-31'],
            'reference' => ['nullable', 'string', 'max:150'], 'notes' => ['nullable', 'string', 'max:5000'],
            'lines' => ['required', 'array', 'min:1', 'max:50'], 'lines.*.line_id' => ['required', 'integer', 'distinct'],
            'lines.*.quantity' => ['required', 'integer', 'min:1', 'max:500'],
            'lines.*.stock_unit_ids' => ['required', 'array', 'min:1', 'max:500'],
            'lines.*.stock_unit_ids.*' => ['required', 'integer', 'distinct'],
        ];
    }
}
