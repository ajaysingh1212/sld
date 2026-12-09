<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SaveInvoicePaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->hasModulePermission($this->route('module'), 'create');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['submission_token' => ['required', 'uuid'], 'party_id' => ['required', 'integer'], 'invoice_id' => ['required', 'integer'], 'bank_account_id' => ['required', 'integer'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:1000000000', 'decimal:0,2'], 'payment_date' => ['required', 'date', 'before_or_equal:today'], 'reference' => ['nullable', 'string', 'max:100'], 'notes' => ['nullable', 'string', 'max:5000']];
    }
}
