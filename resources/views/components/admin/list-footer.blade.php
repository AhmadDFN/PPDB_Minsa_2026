@props(['paginator'])

<div {{ $attributes->class('flex flex-col gap-3') }}>
    <x-admin.per-page :total="$paginator->total()" :value="$paginator->perPage()" />
    @if ($paginator->hasPages())
        <div>{{ $paginator->onEachSide(1)->links() }}</div>
    @endif
</div>
