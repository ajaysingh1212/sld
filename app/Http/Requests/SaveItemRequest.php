<?php

namespace App\Http\Requests;

use App\Enums\ItemType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SaveItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->hasModulePermission('items', $this->isMethod('POST') ? 'create' : 'edit');
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('opening_units_payload'))) {
            $decoded = json_decode($this->input('opening_units_payload'), true);
            if (is_array($decoded)) {
                $this->merge(['opening_units' => $decoded]);
            }
        }
        $units = $this->input('opening_units');
        if (is_array($units)) {
            foreach ($units as &$unit) {
                if (! is_array($unit)) {
                    continue;
                }
                foreach (['serial_number', 'rto_serial_number'] as $field) {
                    if (isset($unit[$field]) && is_string($unit[$field])) {
                        $unit[$field] = strtoupper(trim($unit[$field]));
                    }
                }
            }
            unset($unit);
            $this->merge(['opening_units' => $units]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:180'], 'reference' => ['exclude'],
            'brand' => ['nullable', 'string', 'max:100'], 'model_number' => ['nullable', 'string', 'max:100'],
            'hsn' => ['nullable', 'regex:/^[0-9]{4,8}$/'], 'notes' => ['nullable', 'string', 'max:5000'],
            'user_group_id' => ['nullable', 'integer', Rule::exists('user_groups', 'id')],
            'opening_quantity' => ['nullable', 'integer', 'min:0', 'max:500'],
            'opening_date' => ['nullable', 'required_if:opening_quantity,1', 'date', 'before_or_equal:today'],
            'opening_units' => ['nullable', 'array', 'max:500'],
            'opening_units_payload' => ['nullable', 'string', 'json', 'max:200000'],
            'opening_units.*' => ['array:item_type,serial_number,rto_serial_number'],
            'opening_units.*.item_type' => ['required', Rule::enum(ItemType::class)],
            'opening_units.*.serial_number' => ['required', 'string', 'max:100', 'regex:/^[A-Z0-9][A-Z0-9._\/-]*$/', 'distinct:strict', Rule::unique('stock_units', 'serial_number')],
            'opening_units.*.rto_serial_number' => ['nullable', 'required_if:opening_units.*.item_type,fuel', 'prohibited_unless:opening_units.*.item_type,fuel', 'string', 'max:100', 'regex:/^[A-Z0-9][A-Z0-9._\/-]*$/', 'distinct:strict', Rule::unique('stock_units', 'rto_serial_number')],
        ];
        foreach (['purchase_gst', 'purchase_cash', 'sales_gst', 'sales_cash'] as $field) {
            $rules[$field] = ['nullable', 'numeric', 'min:0', 'max:100000000', 'decimal:0,2'];
        }

        return $rules;
    }

    /** @return list<\Closure> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $quantity = (int) $this->input('opening_quantity', 0);
            if (count($this->input('opening_units', [])) !== $quantity) {
                $validator->errors()->add('opening_quantity', 'Provide exactly one serial row for every opening unit.');
            }
            if ($quantity > 0 && ! $this->filled('opening_date')) {
                $validator->errors()->add('opening_date', 'Select the opening stock date.');
            }
            if (! $this->isMethod('POST') && $quantity > 0) {
                $validator->errors()->add('opening_quantity', 'Opening stock can only be entered when creating an item. Use a purchase or return for later stock movements.');
            }
        }];
    }
}
