@props(['action', 'method' => 'GET'])
<form action="{{ $action }}" method="{{ $method }}" {{ $attributes->class(['filter-bar']) }}>
    {{ $slot }}
</form>
