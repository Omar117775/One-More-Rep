@props(['variant' => 'gold', 'size' => null, 'href' => null, 'type' => 'submit'])
@php
    $classes = [
        'gold' => 'btn-gold',
        'primary' => 'btn-primary',
        'secondary' => 'btn-secondary',
        'outline' => 'btn-outline',
        'ghost' => 'btn-ghost',
        'danger' => 'btn-danger',
    ][$variant] ?? 'btn-gold';
    $sizeClass = ['compact' => 'btn-compact', 'small' => 'btn-small', 'xs' => 'btn-xs', 'lg' => 'btn-lg'][$size] ?? null;
@endphp
@if ($href)
    <a href="{{ $href }}" {{ $attributes->class([$classes, $sizeClass]) }}>{{ $slot }}</a>
@else
    <button type="{{ $type }}" {{ $attributes->class([$classes, $sizeClass]) }}>{{ $slot }}</button>
@endif
