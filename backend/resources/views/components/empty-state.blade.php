@props(['title' => null])
<div {{ $attributes->class(['empty-state']) }}>
    @if ($title)<div class="empty-state-title">{{ $title }}</div>@endif
    <div class="empty-state-body">{{ $slot }}</div>
    @isset($action)<div class="empty-state-action">{{ $action }}</div>@endisset
</div>
