@props(['title'])

<details {{ $attributes->merge(['class' => 'group border-t border-gray-300 last:border-b']) }}>
    <summary class="flex min-h-14 cursor-pointer list-none items-center justify-between gap-4 py-2 text-lg font-bold text-gray-900 [&::-webkit-details-marker]:hidden">
        <span>{{ $title }}</span>
        <span class="shrink-0 text-base font-semibold text-secondary-600 underline">
            <span class="group-open:hidden">Buka</span>
            <span class="hidden group-open:inline">Tutup</span>
        </span>
    </summary>
    <div class="space-y-4 pb-6">
        {{ $slot }}
    </div>
</details>
