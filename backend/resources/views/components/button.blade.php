@props(['variant' => 'gold', 'size' => null, 'href' => null, 'type' => 'submit'])
@php
    $classes = [
        'gold' => 'btn-gold',
        'outline' => 'btn-outline',
        'danger' => 'btn-danger',
    ][$variant] ?? 'btn-gold';
    $sizeClass = ['compact' => 'btn-compact', 'small' => 'btn-small', 'xs' => 'btn-xs'][$size] ?? null;
@endphp
@if ($href)
    <a href="{{ $href }}" {{ $attributes->class([$classes, $sizeClass]) }}>{{ $slot }}</a>
@else
    <button type="{{ $type }}" {{ $attributes->class([$classes, $sizeClass]) }}>{{ $slot }}</button>
@endif
