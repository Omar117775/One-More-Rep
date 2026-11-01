@php
    $pairs = is_array($metadata ?? null) ? $metadata : [];
    $format = function ($value) {
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }
        if ($value === null) {
            return 'null';
        }

        return is_scalar($value) ? (string) $value : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    };
@endphp
@forelse ($pairs as $key => $value)
    <div style="font-size: 12px;"><span style="color: var(--neutral-gray);">{{ $key }}:</span> {{ $format($value) }}</div>
@empty
    <span style="color: var(--neutral-gray); font-size: 12px;">-</span>
@endforelse
