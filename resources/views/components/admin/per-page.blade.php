@props(['total', 'value'])

@if ($total > \App\Support\ListPageSize::OPTIONS[0])
    <form method="GET" action="{{ url()->current() }}" {{ $attributes->class('flex flex-wrap items-center gap-2 text-sm text-gray-600') }}>
        @foreach (request()->except(['page', 'per_page']) as $name => $current)
            @if (is_scalar($current) && $current !== '')
                <input type="hidden" name="{{ $name }}" value="{{ $current }}">
            @endif
        @endforeach
        <label class="inline-flex items-center gap-2">
            Tampilkan
            <select name="per_page" onchange="this.form.submit()" class="min-h-11 rounded-lg border-gray-300 text-sm">
                @foreach (\App\Support\ListPageSize::OPTIONS as $option)
                    <option value="{{ $option }}" @selected($option === $value)>{{ $option }}</option>
                @endforeach
            </select>
            <span class="whitespace-nowrap">per halaman</span>
        </label>
        <noscript><button class="rounded-lg border border-gray-300 px-3 py-2 text-sm font-semibold text-gray-700">Terapkan</button></noscript>
    </form>
@endif
