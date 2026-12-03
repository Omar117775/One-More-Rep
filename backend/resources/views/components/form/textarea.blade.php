{{-- Multi-line text with label, help and its own error. --}}
@props(['name', 'label' => null, 'value' => null, 'help' => null, 'id' => null, 'required' => false, 'rows' => 4, 'old' => true])
@php
    $key = trim(str_replace(['[]', '[', ']'], ['', '.', ''], $name), '.');
    $id ??= 'f-'.str_replace(['.', '_'], '-', $key);
    $current = $old ? old($key, $value) : $value;
    $hasError = isset($errors) && $errors->has($key);
    $describedBy = trim(($help ? "{$id}-help " : '').($hasError ? "{$id}-error" : ''));
@endphp
<div class="form-group">
    @if ($label)
        <x-form.label :for="$id" :required="$required">{{ $label }}</x-form.label>
    @endif
    <textarea {{ $attributes->class(['form-field', 'is-invalid' => $hasError])->merge([
        'id' => $id,
        'name' => $name,
        'rows' => $rows,
        'aria-invalid' => $hasError ? 'true' : null,
        'aria-describedby' => $describedBy !== '' ? $describedBy : null,
    ]) }} @required($required)>{{ $current }}</textarea>
    <x-form.help :id="$id.'-help'">{{ $help }}</x-form.help>
    <x-form.error :name="$key" :id="$id.'-error'" />
</div>
