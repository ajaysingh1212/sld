<?php

namespace App\Http\Requests;

use App\BiharLocations;
use App\Models\Activation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveActivationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->isMethod('PUT') ? $this->user()->isAdministrator() : $this->user()->canRequestActivation();
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['vehicle_registration' => strtoupper(preg_replace('/\\s+/', '', (string) $this->input('vehicle_registration', '')) ?? ''),
            'customer_phone' => preg_replace('/[\\s()-]+/', '', (string) $this->input('customer_phone', ''))]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $editing = $this->isMethod('PUT');
        $activation = $editing ? Activation::query()->visibleTo($this->user())->whereKey($this->route('activation'))->firstOrFail() : null;
        $identity = $editing ? ['exclude'] : ($this->user()->isAdministrator() ? ['required', 'integer'] : ['prohibited']);
        $rules = [
            'submission_token' => [$editing ? 'nullable' : 'required', 'uuid'],
            'revision' => [$editing ? 'required' : 'nullable', 'integer', 'min:1'],
            'role_id' => $identity, 'party_id' => $identity,
            'stock_unit_id' => $editing ? ['exclude'] : ['required', 'integer'],
            'activation_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:1000-01-01', 'before_or_equal:9998-12-31'],
            'customer_name' => ['required', 'string', 'max:180'],
            'customer_phone' => ['required', 'string', 'regex:/^(\\+91)?[0-9]{10}$/'],
            'vehicle_registration' => ['required', 'string', 'regex:/^[A-Z0-9][A-Z0-9-]{4,19}$/'],
            'state' => ['required', Rule::in(['Bihar'])], 'district' => ['required', Rule::in(BiharLocations::districts())],
            'city' => ['required', Rule::in(BiharLocations::cities($this->string('district')->toString()))],
            'pincode' => ['nullable', 'regex:/^8[0-9]{5}$/'],
            'full_address' => ['required', 'string', 'max:2000'], 'notes' => ['nullable', 'string', 'max:3000'],
            'documents' => ['nullable', 'array:'.implode(',', array_keys(Activation::DOCUMENTS))],
        ];
        foreach (Activation::DOCUMENTS as $key => $label) {
            $rules['documents.'.$key] = [Rule::requiredIf($key === 'rc' && empty($activation?->documents['rc'])), 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:10240'];
        }

        return $rules;
    }
}
