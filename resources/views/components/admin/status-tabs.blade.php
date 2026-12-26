@props(['tabs', 'counts', 'current', 'param', 'label'])

<nav class="flex gap-2 overflow-x-auto pb-1" aria-label="{{ $label }}">
    @foreach ($tabs as $key => $text)
        @php $isCurrent = (string) $current === (string) $key; @endphp
        <a
            href="{{ url()->current().'?'.http_build_query(array_filter([...request()->except('page', $param), $param => $key], fn ($value) => $value !== null && $value !== '')) }}"
            @if ($isCurrent) aria-current="true" @endif
            @class([
                'inline-flex min-h-11 shrink-0 items-center gap-2 rounded-lg border px-4 text-sm font-semibold transition-colors',
                'border-primary-600 bg-primary-600 text-white' => $isCurrent,
                'border-gray-300 bg-white text-gray-700 hover:bg-gray-100' => ! $isCurrent,
            ])
        >{{ $text }} <span class="tabular-nums">{{ number_format($counts[$key] ?? 0, 0, ',', '.') }}</span></a>
    @endforeach
</nav>
