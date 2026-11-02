@props(['type' => 'error'])
@php
    $role = in_array($type, ['error', 'warning'], true) ? 'alert' : 'status';
@endphp
<div role="{{ $role }}" {{ $attributes->class(['alert', 'alert-'.$type]) }}>{{ $slot }}</div>
