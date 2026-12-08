@props(['name', 'label', 'value' => null, 'type' => 'text', 'required' => false])
<label class="form-field">
    <span>{{ $label }} @if($required)<b>*</b>@endif</span>
    <input name="{{ $name }}" type="{{ $type }}" value="{{ $type === 'password' ? '' : old($name, $value) }}" @required($required) {{ $attributes }} @error($name) aria-invalid="true" aria-describedby="error-{{ $name }}" @enderror />
    @error($name)<small id="error-{{ $name }}" class="field-error">{{ $message }}</small>@enderror
</label>
