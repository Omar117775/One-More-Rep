{{-- Single checkbox. `unchecked` (e.g. "0") adds a hidden input so an unticked box is still submitted.
     After a failed submit the old input wins over `checked`. --}}
@props(['name', 'label', 'checked' => false, 'value' => '1', 'unchecked' => null, 'help' => null, 'id' => null])
@php
    $key = trim(str_replace(['[]', '[', ']'], ['', '.', ''], $name), '.');
    $id ??= 'f-'.str_replace(['.', '_'], '-', $key);
    $isChecked = session()->hasOldInput() ? (string) old($key) === (string) $value : (bool) $checked;
    $hasError = isset($errors) && $errors->has($key);
    $describedBy = trim(($help ? "{$id}-help " : '').($hasError ? "{$id}-error" : ''));
@endphp
<div class="form-group">
    <div class="form-check">
        @if ($unchecked !== null)
            <input type="hidden" name="{{ $name }}" value="{{ $unchecked }}">
        @endif
        <input {{ $attributes->class(['is-invalid' => $hasError])->merge([
            'id' => $id,
            'type' => 'checkbox',
            'name' => $name,
            'value' => $value,
            'aria-invalid' => $hasError ? 'true' : null,
            'aria-describedby' => $describedBy !== '' ? $describedBy : null,
        ]) }} @checked($isChecked)>
        <label for="{{ $id }}">{{ $label }}</label>
    </div>
    <x-form.help :id="$id.'-help'">{{ $help }}</x-form.help>
    <x-form.error :name="$key" :id="$id.'-error'" />
</div>
