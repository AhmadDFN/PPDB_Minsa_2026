@props(['action', 'primary' => true])

@php
    $classes = 'flex min-h-14 w-full items-center justify-center rounded-xl px-5 py-3 text-center text-lg font-bold transition-colors '
        .($primary
            ? 'bg-secondary-600 text-white hover:bg-secondary-800'
            : 'border-2 border-gray-500 bg-white text-gray-900 hover:bg-gray-100');
@endphp

@if ($action['method'] === 'POST')
    <form method="POST" action="{{ $action['url'] }}">
        @csrf
        <button type="submit" {{ $attributes->merge(['class' => $classes]) }}>{{ $action['label'] }}</button>
    </form>
@else
    <a href="{{ $action['url'] }}" {{ $attributes->merge(['class' => $classes]) }}>{{ $action['label'] }}</a>
@endif
