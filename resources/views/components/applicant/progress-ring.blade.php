@props(['progress'])

@php
    // Tiap bagian menjadi satu busur; jari-jari 112 di dalam kotak 264 x 264.
    $gap = 9;
    $slice = 360 / max(1, $progress['total']);
    $point = fn (float $degree): string => round(132 + 112 * cos(deg2rad($degree - 90)), 1).' '.round(132 + 112 * sin(deg2rad($degree - 90)), 1);
    $order = 0;
@endphp

<div class="gauge" role="img" aria-label="{{ $progress['done'] }} dari {{ $progress['total'] }} {{ $progress['unit'] }} selesai">
    <svg viewBox="0 0 264 264" aria-hidden="true">
        @foreach ($progress['segments'] as $segment)
            <path
                class="seg {{ ['done' => 'ok in', 'current' => 'nx', 'todo' => ''][$segment] }}"
                @if ($segment === 'done') style="animation-delay: {{ round($order++ * 0.18, 2) }}s" @endif
                stroke-linecap="round"
                d="M{{ $point($loop->index * $slice + $gap / 2) }}A112 112 0 0 1 {{ $point($loop->iteration * $slice - $gap / 2) }}"
            />
        @endforeach
    </svg>
    <p class="num" aria-hidden="true"><b>{{ $progress['done'] }}</b><span>dari {{ $progress['total'] }} {{ $progress['unit'] }}<br>selesai</span></p>
</div>
