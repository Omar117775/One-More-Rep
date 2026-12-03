{{-- Select with label, help and its own error. Pass :options (value => label) or option tags in the slot.
     `placeholder` adds a first empty option. Selection compares as strings, so ints and enums' values both work. --}}
@props(['name', 'label' => null, 'options' => [], 'selected' => null, 'placeholder' => null, 'help' => null, 'id' => null, 'required' => false, 'old' => true])
@php
    $key = trim(str_replace(['[]', '[', ']'], ['', '.', ''], $name), '.');
    $id ??= 'f-'.str_replace(['.', '_'], '-', $key);
    $current = $old ? old($key, $selected) : $selected;
    $current = $current instanceof \BackedEnum ? $current->value : $current;
    $hasError = isset($errors) && $errors->has($key);
    $describedBy = trim(($help ? "{$id}-help " : '').($hasError ? "{$id}-error" : ''));
@endphp
<div class="form-group">
    @if ($label)
        <x-form.label :for="$id" :required="$required">{{ $label }}</x-form.label>
    @endif
    <select {{ $attributes->class(['form-field', 'is-invalid' => $hasError])->merge([
        'id' => $id,
        'name' => $name,
        'aria-invalid' => $hasError ? 'true' : null,
        'aria-describedby' => $describedBy !== '' ? $describedBy : null,
    ]) }} @required($required)>
        @if ($placeholder !== null)
            <option value="">{{ $placeholder }}</option>
        @endif
        @if (trim((string) $slot) !== '')
            {{ $slot }}
        @else
            @foreach ($options as $optionValue => $optionLabel)
                <option value="{{ $optionValue }}" @selected($current !== null && (string) $current === (string) $optionValue)>{{ $optionLabel }}</option>
            @endforeach
        @endif
    </select>
    <x-form.help :id="$id.'-help'">{{ $help }}</x-form.help>
    <x-form.error :name="$key" :id="$id.'-error'" />
</div>
