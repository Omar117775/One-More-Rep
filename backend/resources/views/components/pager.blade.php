@props(['paginator'])
<div {{ $attributes->class(['p-row']) }}>
    {{ $paginator->links('pagination.dashboard') }}
</div>
