@props(['title', 'subtitle' => null])
<div {{ $attributes->class(['page-header']) }}>
    <div>
        <h2 class="page-header-title">{{ $title }}</h2>
        @if ($subtitle)<p class="page-header-subtitle">{{ $subtitle }}</p>@endif
    </div>
    @isset($actions)<div class="row-actions">{{ $actions }}</div>@endisset
</div>
