<?php

namespace App\Http\Requests;

use App\Enums\ItemType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveInvoiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        if ($this->routeIs('sales-documents.convert')) {
            return $this->user()->hasModulePermission('sales-invoice', 'create') && $this->user()->hasModulePermission($this->route('module'), 'edit');
        }
        if ($this->routeIs('purchase-documents.convert')) {
            return $this->user()->hasModulePermission('purchase', 'create') && $this->user()->hasModulePermission($this->route('module'), 'edit');
        }

        return $this->user()->hasModulePermission($this->route('module'), $this->isMethod('put') ? 'edit' : 'create');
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

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'revision' => ['nullable', 'integer', 'min:1'], 'attachments' => ['nullable', 'array', 'max:5'], 'attachments.*' => ['file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:10240'],
            'submission_token' => ['required', 'uuid'], 'party_id' => ['required', 'integer'],
            'due_date' => ['nullable', 'date', 'after_or_equal:invoice_date'], 'payment_terms' => ['nullable', 'string', 'max:150'],
            'invoice_date' => ['required', 'date', 'before_or_equal:today'], 'payment_type' => ['required', Rule::in(['credit', 'cash'])],
            'supplier_bill_number' => ['nullable', 'string', 'max:100'], 'reference' => ['nullable', 'string', 'max:100'],
            'cost_center_id' => ['nullable', 'integer'], 'sub_cost_center_id' => ['nullable', 'integer'], 'docket' => ['nullable', 'string', 'max:100'], 'e_bill' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:5000'], 'overall_discount' => ['nullable', 'numeric', 'min:0', 'max:1000000000', 'decimal:0,2'],
            'lines_payload' => ['nullable', 'string', 'json', 'max:500000'], 'lines' => ['required', 'array', 'min:1', 'max:50'],
            'lines.*.id' => ['nullable', 'integer', 'distinct'], 'lines.*.item_id' => ['required', 'integer'], 'lines.*.item_type' => ['required', Rule::enum(ItemType::class)],
            'lines.*.quantity' => ['required', 'integer', 'min:1', 'max:500'],
            'lines.*.description' => ['nullable', 'string', 'max:500'], 'lines.*.unit' => ['nullable', 'string', 'max:30'],
            'lines.*.gst_price' => ['required', 'numeric', 'min:0', 'max:10000000', 'decimal:0,2'], 'lines.*.cash_price' => ['required', 'numeric', 'min:0', 'max:10000000', 'decimal:0,2'],
            'lines.*.tax_rate' => ['required', 'numeric', 'min:0', 'max:100', 'decimal:0,2'],
            'lines.*.discount_mode' => ['required', Rule::in(['percent', 'amount'])], 'lines.*.discount_value' => ['required', 'numeric', 'min:0', 'max:1000000000', 'decimal:0,2'],
            'lines.*.serials' => ['nullable', 'array', 'max:500'], 'lines.*.serials.*.serial_number' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9][A-Za-z0-9._\/-]*$/'],
            'lines.*.serials.*.rto_serial_number' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9][A-Za-z0-9._\/-]*$/'],
            'lines.*.stock_unit_ids' => ['nullable', 'array', 'max:500'], 'lines.*.stock_unit_ids.*' => ['required', 'integer', 'distinct'],
            'bank_account_id' => ['nullable', 'required_if:payment_type,cash', 'integer'],
        ];
    }
}
