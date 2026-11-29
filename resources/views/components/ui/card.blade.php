@props([
    'title' => null,
    'subtitle' => null,
    'footer' => null,
])

<div {{ $attributes->merge(['class' => 'card overflow-hidden']) }}>
    @if ($title || isset($header))
        <div class="card-header flex items-center justify-between">
            @if (isset($header))
                {{ $header }}
            @else
                <div>
                    <h3 class="text-base font-semibold text-[#F0F4F8]">{{ $title }}</h3>
                    @if ($subtitle)
                        <p class="text-xs text-[#8892A8] mt-0.5">{{ $subtitle }}</p>
                    @endif
                </div>
            @endif
        </div>
    @endif

    <div class="card-body">
        {{ $slot }}
    </div>

    @if ($footer || isset($footerSlot))
        <div class="card-footer">
            {{ $footer ?? $footerSlot }}
        </div>
    @endif
</div>

