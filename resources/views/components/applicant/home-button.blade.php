{{-- Tautan atau formulir kecil dengan tampilan tombol yang sama. --}}
@props(['action', 'icon' => null])

@if ($action['method'] === 'POST')
    <form method="POST" action="{{ $action['url'] }}">
        @csrf
        <button type="submit" {{ $attributes }}>@if ($icon)<x-applicant.icon :name="$icon" />@endif{{ $action['label'] }}</button>
    </form>
@else
    <a href="{{ $action['url'] }}" {{ $attributes }}>@if ($icon)<x-applicant.icon :name="$icon" />@endif{{ $action['label'] }}@unless ($icon)<x-applicant.icon name="arrow" :stroke="3" />@endunless</a>
@endif
