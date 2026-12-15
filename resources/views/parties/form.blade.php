<x-layouts::app :title="$title">
    @php
        $errorStep = 1;
        foreach ([1 => ['type', 'name', 'reference', 'party_group_id', 'user_group_id', 'contact_person', 'contacts', 'contacts.*', 'phone', 'alternate_phone', 'contact_email', 'business_type', 'role_id'], 2 => ['address_line_1', 'address_line_2', 'state', 'district', 'city', 'pincode', 'shipping_address', 'gst_registration', 'gstin', 'pan'], 3 => ['bank_name', 'account_holder', 'account_number', 'ifsc', 'bank_branch', 'opening_balance', 'opening_balance_type', 'opening_balance_date', 'credit_limit', 'credit_days', 'notes'], 4 => ['email', 'password', 'password_confirmation']] as $number => $fields) {
            if ($errors->hasAny($fields)) {
                $errorStep = $number;
                break;
            }
        }
    @endphp
    <div class="page-heading"><div><div class="eyebrow">RELATIONSHIPS / PARTIES</div><h1>{{ $title }}<span class="heading-dot">.</span></h1><p class="muted">Every detail, one connected relationship.</p></div><a class="button secondary" href="{{ route('workspace.index', 'parties') }}">Back to parties</a></div>
    <form method="POST" class="party-wizard" action="{{ $party->exists ? route('parties.update', $party->business_record_id) : route('parties.store') }}"
        x-data="partyWizard({{ Js::from(['initialStep' => $errorStep, 'type' => old('type', $party->type), 'role' => (string) old('role_id', $party->user?->role_id ?? ''), 'contacts' => old('contacts', $party->contacts ?? []), 'contactErrors' => $errors->getMessages(), 'district' => old('district', $party->district ?? ''), 'city' => old('city', $party->city ?? ''), 'cities' => $cities, 'endpoint' => route('parties.locations')]) }})"
        novalidate @submit="submit($event)">
        @csrf @if($party->exists) @method('PUT') @endif
        <aside class="card party-steps">
            <div class="eyebrow">A STRONGER CONNECTION</div><h2>Let's get acquainted.</h2><p class="muted">Start with the essentials. Add the details you have today.</p>
            <nav aria-label="Party form steps">
                @foreach(['Party details', 'Address & tax', 'Accounting', 'Login access'] as $index => $label)
                    <button type="button" class="party-step" :class="{ active: step === {{ $index + 1 }}, complete: step > {{ $index + 1 }} }" :aria-current="step === {{ $index + 1 }} ? 'step' : null" @click="goTo({{ $index + 1 }})" @if($index === 3) x-show="type === 'party'" @endif><span>{{ str_pad($index + 1, 2, '0', STR_PAD_LEFT) }}</span><strong>{{ $label }}</strong></button>
                @endforeach
            </nav>
            <div class="party-step-note"><x-sld-icon name="shield" /><span>Only fields marked * are required. Login access follows the selected role.</span></div>
        </aside>
        <div class="party-form-content">
            <section class="card form-card party-step-panel" data-step="1" x-show="step === 1">
                <div class="section-heading"><span class="section-number">01</span><div><h2>The person behind the business</h2><p class="muted">Choose a buyer or a party with workspace access.</p></div></div>
                <div class="party-type-options">
                    <label :class="{ selected: type === 'buyer' }"><input type="radio" name="type" value="buyer" x-model="type" /><span class="stat-icon cyan"><x-sld-icon name="users" /></span><span><strong>Buyer</strong><small>A customer without a role or login</small></span></label>
                    <label :class="{ selected: type === 'party' }"><input type="radio" name="type" value="party" x-model="type" /><span class="stat-icon violet"><x-sld-icon name="shield" /></span><span><strong>Party</strong><small>A business partner with role-based login</small></span></label>
                </div>
                <div class="form-grid">
                    <x-party-field name="name" label="Party / buyer name" :value="$party->name" required maxlength="180" placeholder="e.g. Patna Auto Solutions" />
                    <label class="form-field"><span>Party code · automatic</span><input value="{{ $party->reference }}" readonly placeholder="Generated on save · ET-ABCDE12345" /><small>ET- followed by 5 capital letters and 5 digits.</small></label>
                    <label class="form-field"><span>Party group</span><select name="party_group_id"><option value="">Ungrouped</option>@foreach($partyGroups as $group)<option value="{{ $group->id }}" @selected(old('party_group_id', $party->party_group_id) == $group->id)>{{ $group->name }}</option>@endforeach</select><small>@if(auth()->user()->hasModulePermission('party-groups', 'create'))<a href="{{ route('workspace.create', 'party-groups') }}" target="_blank" rel="noopener">Create a group</a> in Party groups, then refresh this form.@else Groups are created in the Party groups menu.@endif</small></label>
                    <label class="form-field" x-show="type === 'party'"><span>Role <b>*</b></span><select name="role_id" x-model="role" :disabled="type !== 'party'" :required="type === 'party'"><option value="">Select a role</option>@foreach($roles as $role)<option value="{{ $role->id }}">{{ $role->name }}</option>@endforeach</select><small>Login details appear in the last step after selecting a role.</small>@error('role_id')<small class="field-error">{{ $message }}</small>@enderror</label>
                    <x-party-field name="contact_person" label="Contact person" :value="$party->contact_person" maxlength="180" />
                    <x-party-field name="phone" label="Mobile number" :value="$party->phone" type="tel" maxlength="20" autocomplete="tel" />
                    <x-party-field name="alternate_phone" label="Alternate number" :value="$party->alternate_phone" type="tel" maxlength="20" />
                    <x-party-field name="contact_email" label="Contact email" :value="$party->contact_email" type="email" maxlength="255" />
                    <label class="form-field"><span>Business type</span><select name="business_type"><option value="">Select business type</option>@foreach(['individual' => 'Individual', 'proprietorship' => 'Proprietorship', 'partnership' => 'Partnership', 'company' => 'Company', 'other' => 'Other'] as $value => $label)<option value="{{ $value }}" @selected(old('business_type', $party->business_type) === $value)>{{ $label }}</option>@endforeach</select></label>
                    <label class="form-field"><span>Data visibility</span><select name="user_group_id"><option value="">Private · creator and administrators</option>@foreach($sharingGroups as $group)<option value="{{ $group->id }}" @selected(old('user_group_id', $party->record?->user_group_id) == $group->id)>{{ $group->name }}</option>@endforeach</select><small>Sharing controls who can access this record.</small></label>
                </div>
                <x-additional-contacts />
            </section>
            <section class="card form-card party-step-panel" data-step="2" x-show="step === 2">
                <div class="section-heading"><span class="section-number">02</span><div><h2>A place for every connection</h2><p class="muted">Bihar addresses, shipping information and tax details.</p></div></div>
                <div class="form-grid">
                    <x-party-field name="address_line_1" label="Address line 1" :value="$party->address_line_1" maxlength="255" autocomplete="address-line1" />
                    <x-party-field name="address_line_2" label="Address line 2 / landmark" :value="$party->address_line_2" maxlength="255" autocomplete="address-line2" />
                    <label class="form-field"><span>State <b>*</b></span><select name="state" required><option value="Bihar">Bihar</option></select></label>
                    <label class="form-field"><span>District</span><select name="district" x-model="district" @change="loadCities()"><option value="">Select district</option>@foreach($districts as $district)<option value="{{ $district }}">{{ $district }}</option>@endforeach</select></label>
                    <div class="form-field"><label for="party-city"><span>City / town / village</span></label><input type="search" x-model="citySearch" :disabled="!district || loading" placeholder="Find a city or village..." aria-label="Search city options" /><select id="party-city" name="city" x-model="city" :disabled="!district || loading"><option value="" x-text="loading ? 'Loading locations...' : 'Select city / town / village'"></option><template x-for="place in filteredCities" :key="place"><option :value="place" x-text="place"></option></template></select><small x-show="locationError" class="field-error" role="alert">Locations could not load. <button type="button" @click="loadCities()">Retry</button></small></div>
                    <x-party-field name="pincode" label="PIN code" :value="$party->pincode" maxlength="6" pattern="8[0-9]{5}" inputmode="numeric" autocomplete="postal-code" />
                    <label class="form-field"><span>Shipping address</span><textarea name="shipping_address" rows="3" maxlength="2000" placeholder="Fill only if different from the address above">{{ old('shipping_address', $party->shipping_address) }}</textarea></label>
                    <label class="form-field"><span>GST registration <b>*</b></span><select name="gst_registration" x-model="gstRegistration" required>@foreach(['unregistered' => 'Unregistered', 'regular' => 'Regular', 'composition' => 'Composition'] as $value => $label)<option value="{{ $value }}" @selected(old('gst_registration', $party->gst_registration) === $value)>{{ $label }}</option>@endforeach</select></label>
                    <x-party-field name="gstin" label="GSTIN" :value="$party->gstin" maxlength="15" x-bind:required="gstRegistration !== 'unregistered'" placeholder="10ABCDE1234F1Z5" />
                    <x-party-field name="pan" label="PAN number" :value="$party->pan" maxlength="10" placeholder="ABCDE1234F" />
                </div>
            </section>
            <section class="card form-card party-step-panel" data-step="3" x-show="step === 3">
                <div class="section-heading"><span class="section-number">03</span><div><h2>Start on the right balance</h2><p class="muted">Optional bank information and opening account position.</p></div></div>
                <div class="party-balance-box"><div class="form-grid">
                    <x-party-field name="opening_balance" label="Opening balance (₹)" :value="$party->opening_balance_paise / 100" type="number" min="0" max="100000000" step="0.01" x-model="openingBalance" />
                    <label class="form-field"><span>Balance direction <b>*</b></span><select name="opening_balance_type" required><option value="receivable" @selected(old('opening_balance_type', $party->opening_balance_type) === 'receivable')>Receivable · party owes us (Dr)</option><option value="payable" @selected(old('opening_balance_type', $party->opening_balance_type) === 'payable')>Payable · we owe party (Cr)</option></select></label>
                    <x-party-field name="opening_balance_date" label="Opening balance as of" :value="$party->opening_balance_date?->format('Y-m-d')" type="date" x-bind:required="Number(openingBalance) > 0" />
                </div><small class="muted">Enter the balance brought forward. A date is required when the balance is above zero.</small></div>
                <div class="form-grid">
                    <x-party-field name="credit_limit" label="Credit limit (₹)" :value="$party->credit_limit_paise / 100" type="number" min="0" max="100000000" step="0.01" />
                    <x-party-field name="credit_days" label="Credit period (days)" :value="$party->credit_days ?? 0" type="number" min="0" max="3650" />
                    <x-party-field name="bank_name" label="Bank name" :value="$party->bank_name" maxlength="150" />
                    <x-party-field name="account_holder" label="Account holder" :value="$party->account_holder" maxlength="180" />
                    <x-party-field name="account_number" label="Account number" :value="$party->account_number" maxlength="30" inputmode="numeric" autocomplete="off" />
                    <x-party-field name="ifsc" label="IFSC code" :value="$party->ifsc" maxlength="11" />
                    <x-party-field name="bank_branch" label="Branch" :value="$party->bank_branch" maxlength="150" />
                    <label class="form-field"><span>Notes</span><textarea name="notes" rows="3" maxlength="5000">{{ old('notes', $party->notes) }}</textarea></label>
                </div>
            </section>
            <section class="card form-card party-step-panel" data-step="4" x-show="step === 4 && type === 'party'">
                <div class="section-heading"><span class="section-number">04</span><div><h2>Their own workspace access</h2><p class="muted">The party can sign in using this email and password.</p></div></div>
                <div class="access-intro"><span class="access-intro-icon"><x-sld-icon name="shield" /></span><div><strong>Access follows their role</strong><p>Only the menus and actions granted to the selected role will be available.</p></div></div>
                <fieldset :disabled="type !== 'party' || !role" x-show="role" class="form-grid">
                    <x-party-field name="email" label="Login email / ID" :value="$party->user?->email" type="email" x-bind:required="type === 'party' && !!role" maxlength="255" autocomplete="off" />
                    <x-party-field name="password" :label="$party->user_id ? 'New password (leave blank to keep current)' : 'Password'" type="password" minlength="8" x-bind:required="type === 'party' && {{ $party->user_id ? 'false' : 'true' }}" autocomplete="new-password" />
                    <x-party-field name="password_confirmation" label="Confirm password" type="password" minlength="8" autocomplete="new-password" />
                </fieldset>
                <p class="muted" x-show="!role">Select a role in Party details to set up login access.</p>
            </section>
            <div class="party-wizard-footer"><span class="muted" x-text="'Step ' + step + ' of ' + totalSteps"></span><div><button class="button secondary" type="button" x-show="step > 1" @click="step--">Previous</button><button class="button primary" type="button" x-show="step < totalSteps" @click="next()">Continue <span aria-hidden="true">→</span></button><button class="button primary" type="submit" x-show="step === totalSteps">{{ $party->exists ? 'Save changes' : 'Create' }} <span x-text="type === 'buyer' ? 'buyer' : 'party'"></span></button></div></div>
        </div>
    </form>
</x-layouts::app>
