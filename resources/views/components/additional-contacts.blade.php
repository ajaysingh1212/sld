<div class="party-contacts">
                    <div class="section-heading"><div><h2>Additional contacts</h2><p class="muted">Add a role, name and number for each contact.</p></div><button type="button" class="button secondary" @click="addContact()" aria-label="Add contact"><x-sld-icon name="plus" /> Add contact</button></div>
                    @error('contacts')<p class="field-error" role="alert">{{ $message }}</p>@enderror
                    <template x-for="(contact, index) in contacts" :key="contact.key">
                        <div class="party-contact-row">
                            @foreach(['role' => 'Role', 'name' => 'Name', 'phone' => 'Number'] as $field => $label)
                                <label class="form-field"><span>{{ $label }} <b>*</b></span><input :name="'contacts[' + index + '][{{ $field }}]'" x-model="contact.{{ $field }}" type="{{ $field === 'phone' ? 'tel' : 'text' }}" maxlength="{{ $field === 'phone' ? 20 : 180 }}" @if($field === 'phone') pattern="[+0-9\(\)\s\-]{7,20}" @endif required :aria-invalid="contact.errors.{{ $field }} ? 'true' : null" @input="contact.errors.{{ $field }} = ''" /><small class="field-error" x-show="contact.errors.{{ $field }}" x-text="contact.errors.{{ $field }}"></small></label>
                            @endforeach
                            <button type="button" class="action-icon" @click="removeContact(contact.key)" :aria-label="'Remove contact ' + (index + 1)" title="Remove contact"><x-sld-icon name="trash" /></button>
                        </div>
                    </template>
                </div>
