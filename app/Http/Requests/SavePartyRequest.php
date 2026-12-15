<?php

namespace App\Http\Requests;

use App\BiharLocations;
use App\Models\Party;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class SavePartyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->hasModulePermission('parties', $this->isMethod('POST') ? 'create' : 'edit');
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'contacts' => $this->input('contacts', []),
            'email' => strtolower(trim((string) $this->input('email', ''))),
            'gstin' => strtoupper(trim((string) $this->input('gstin', ''))),
            'pan' => strtoupper(trim((string) $this->input('pan', ''))),
            'ifsc' => strtoupper(trim((string) $this->input('ifsc', ''))),
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $party = $this->route('record') ? Party::query()->visibleTo($this->user())->where('business_record_id', $this->route('record'))->firstOrFail() : null;
        $login = $this->input('type') === 'party';

        return [
            'type' => ['required', Rule::in(['buyer', 'party'])],
            'name' => ['required', 'string', 'max:180'],
            'reference' => ['exclude'],
            'party_group_id' => ['nullable', 'integer', Rule::exists('business_records', 'id')->where('module', 'party-groups')->whereNull('deleted_at')],
            'user_group_id' => ['nullable', 'integer', Rule::exists('user_groups', 'id')],
            'contact_person' => ['nullable', 'string', 'max:180'],
            'contacts' => ['present', 'array', 'list'],
            'contacts.*' => ['required', 'array:role,name,phone'],
            'contacts.*.role' => ['required', 'string', 'max:180'],
            'contacts.*.name' => ['required', 'string', 'max:180'],
            'contacts.*.phone' => ['required', 'string', 'regex:/^[+0-9()\s-]{7,20}$/'],
            'phone' => ['nullable', 'string', 'regex:/^[+0-9()\s-]{7,20}$/'],
            'alternate_phone' => ['nullable', 'string', 'regex:/^[+0-9()\s-]{7,20}$/'],
            'contact_email' => ['nullable', 'email', 'max:255'],
            'business_type' => ['nullable', Rule::in(['individual', 'proprietorship', 'partnership', 'company', 'other'])],
            'address_line_1' => ['nullable', 'string', 'max:255'],
            'address_line_2' => ['nullable', 'string', 'max:255'],
            'state' => ['required', Rule::in(['Bihar'])],
            'district' => ['nullable', Rule::in(BiharLocations::districts())],
            'city' => ['nullable', Rule::in(BiharLocations::cities($this->string('district')->toString()))],
            'pincode' => ['nullable', 'regex:/^8[0-9]{5}$/'],
            'shipping_address' => ['nullable', 'string', 'max:2000'],
            'gst_registration' => ['required', Rule::in(['unregistered', 'regular', 'composition'])],
            'gstin' => ['nullable', 'required_unless:gst_registration,unregistered', 'regex:/^10[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/'],
            'pan' => ['nullable', 'regex:/^[A-Z]{5}[0-9]{4}[A-Z]$/'],
            'bank_name' => ['nullable', 'string', 'max:150'],
            'account_holder' => ['nullable', 'string', 'max:180'],
            'account_number' => ['nullable', 'string', 'regex:/^[0-9]{6,30}$/'],
            'ifsc' => ['nullable', 'regex:/^[A-Z]{4}0[A-Z0-9]{6}$/'],
            'bank_branch' => ['nullable', 'string', 'max:150'],
            'opening_balance' => ['nullable', 'numeric', 'min:0', 'max:100000000', 'decimal:0,2'],
            'opening_balance_type' => ['required', Rule::in(['receivable', 'payable'])],
            'opening_balance_date' => [Rule::requiredIf((float) $this->input('opening_balance') > 0), 'nullable', 'date'],
            'credit_limit' => ['nullable', 'numeric', 'min:0', 'max:100000000', 'decimal:0,2'],
            'credit_days' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'role_id' => $login ? ['required', 'integer', Rule::exists('roles', 'id')->where(fn ($query) => $query->whereNull('system_key')->orWhereNotIn('system_key', ['super-admin', 'admin']))] : ['exclude'],
            'email' => $login ? ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($party?->user_id)] : ['exclude'],
            'password' => $login ? [$party?->user_id && $party->type === 'party' ? 'nullable' : 'required', 'string', Password::min(8), 'confirmed'] : ['exclude'],
        ];
    }
}
