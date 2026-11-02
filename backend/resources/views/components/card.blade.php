@props(['title' => null])
<div {{ $attributes->class(['table-card']) }}>
    @if ($title !== null || isset($actions))
        <div class="table-header">
            <div class="table-title">{{ $title }}</div>
            @isset($actions){{ $actions }}@endisset
        </div>
    @endif
    {{ $slot }}
</div>
