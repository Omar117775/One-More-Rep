{{-- Group of checkboxes posted as name[] inside a fieldset/legend. `empty` sends name[]="" so clearing every box
     is still submitted (the controllers filter the empty value). --}}
@props(['name', 'legend', 'options' => [], 'selected' => [], 'help' => null, 'id' => null, 'empty' => false])
@php
    $key = trim(str_replace(['[]', '[', ']'], ['', '.', ''], $name), '.');
    $id ??= 'f-'.str_replace(['.', '_'], '-', $key);
    $current = array_map('strval', array_filter((array) (session()->hasOldInput() ? old($key, []) : $selected), fn ($v) => $v !== null && $v !== ''));
    $errorKey = isset($errors) && $errors->has($key.'.*') && ! $errors->has($key) ? $key.'.*' : $key;
    $hasError = isset($errors) && $errors->has($errorKey);
@endphp
<fieldset {{ $attributes->class(['form-group', 'form-fieldset', 'is-invalid' => $hasError])->merge(['aria-describedby' => $help ? "{$id}-help" : null]) }}>
    <legend class="form-label">{{ $legend }}</legend>
    @if ($empty)
        <input type="hidden" name="{{ $key }}[]" value="">
    @endif
    <div class="form-check-grid">
        @foreach ($options as $optionValue => $optionLabel)
            <div class="form-check">
                <input id="{{ $id }}-{{ $loop->index }}" type="checkbox" name="{{ $key }}[]" value="{{ $optionValue }}" @checked(in_array((string) $optionValue, $current, true))>
                <label for="{{ $id }}-{{ $loop->index }}">{{ $optionLabel }}</label>
            </div>
        @endforeach
    </div>
    <x-form.help :id="$id.'-help'">{{ $help }}</x-form.help>
    <x-form.error :name="$errorKey" :id="$id.'-error'" />
</fieldset>
