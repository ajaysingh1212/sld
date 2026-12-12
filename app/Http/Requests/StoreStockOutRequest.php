<?php

namespace App\Http\Requests;

use App\Enums\ItemType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreStockOutRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->hasModulePermission('special-stocks-out', 'create');
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('lines_payload'))) {
            $lines = json_decode($this->input('lines_payload'), true);
            if (is_array($lines)) {
                $this->merge(['lines' => $lines]);
            }
        }
    }

    /** @return array{submission_token:string, stock_out_date:string, notes:?string, lines:list<array{item_id:int, item_type:string, quantity:int, stock_unit_ids:list<int>}>} */
    public function stockOutData(): array
    {
        $lines = [];
        foreach ($this->validated('lines') as $line) {
            $lines[] = ['item_id' => (int) $line['item_id'], 'item_type' => $line['item_type'], 'quantity' => (int) $line['quantity'], 'stock_unit_ids' => array_map(intval(...), array_values($line['stock_unit_ids']))];
        }

        return ['submission_token' => $this->validated('submission_token'), 'stock_out_date' => $this->validated('stock_out_date'), 'notes' => $this->validated('notes'), 'lines' => $lines];
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'submission_token' => ['required', 'uuid'],
            'stock_out_date' => ['required', 'date', 'before_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'lines_payload' => ['nullable', 'string', 'json', 'max:500000'],
            'lines' => ['required', 'array', 'min:1', 'max:50'],
            'lines.*.item_id' => ['required', 'integer'],
            'lines.*.item_type' => ['required', Rule::enum(ItemType::class)],
            'lines.*.quantity' => ['required', 'integer', 'min:1', 'max:500'],
            'lines.*.stock_unit_ids' => ['required', 'array', 'min:1', 'max:500'],
            'lines.*.stock_unit_ids.*' => ['required', 'integer', 'distinct'],
        ];
    }
}
