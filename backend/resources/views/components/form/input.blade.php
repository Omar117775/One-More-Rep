{{-- Text-like input with label, help and its own error. Extra attributes (min, maxlength, inputmode...) go to the <input>.
     Usage: <x-form.input name="name" :label="__('Plan name')" :value="$plan?->name" required maxlength="120" /> --}}
@props(['name', 'label' => null, 'type' => 'text', 'value' => null, 'help' => null, 'id' => null, 'required' => false, 'old' => true])
@php
    $key = trim(str_replace(['[]', '[', ']'], ['', '.', ''], $name), '.');
    $id ??= 'f-'.str_replace(['.', '_'], '-', $key);
    $current = $type === 'password' ? null : ($old ? old($key, $value) : $value);
    $hasError = isset($errors) && $errors->has($key);
    $describedBy = trim(($help ? "{$id}-help " : '').($hasError ? "{$id}-error" : ''));
@endphp
<div class="form-group">
    @if ($label)
        <x-form.label :for="$id" :required="$required">{{ $label }}</x-form.label>
    @endif
    <input {{ $attributes->class(['form-field', 'is-invalid' => $hasError])->merge([
        'id' => $id,
        'type' => $type,
        'name' => $name,
        'value' => $current,
        'aria-invalid' => $hasError ? 'true' : null,
        'aria-describedby' => $describedBy !== '' ? $describedBy : null,
    ]) }} @required($required)>
    <x-form.help :id="$id.'-help'">{{ $help }}</x-form.help>
    <x-form.error :name="$key" :id="$id.'-error'" />
</div>
