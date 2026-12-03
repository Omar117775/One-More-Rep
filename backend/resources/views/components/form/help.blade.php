{{-- Help text under a form control. Rendered only when there is text; the id is referenced by aria-describedby. --}}
@props(['id' => null])
@if (trim((string) $slot) !== '')
    <p {{ $attributes->class('form-hint')->merge(['id' => $id]) }}>{{ $slot }}</p>
@endif
