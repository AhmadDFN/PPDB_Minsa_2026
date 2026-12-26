@props(['guide'])

@php
    $words = ['done' => 'selesai', 'current' => 'sedang dibuka', 'missing' => 'belum lengkap', 'todo' => 'belum diisi'];
@endphp

<nav class="ap-steps" aria-label="Langkah pendaftaran">
    {{-- Laptop dan tablet: tujuh langkah selalu muat, tanpa digeser. --}}
    <ol class="line">
        @foreach ($guide['steps'] as $step)
            <li class="{{ $step['status'] }}">
                <a href="{{ $step['url'] }}" @if ($step['status'] === 'current') aria-current="step" @endif>
                    <span class="dot">
                        @if ($step['status'] === 'done')<x-applicant.icon name="check" :stroke="3" />@else{{ $step['number'] }}@endif
                    </span>
                    <span class="name">{{ $step['label'] }}</span>
                    <span class="sr-only">, {{ $words[$step['status']] }}</span>
                    @if ($step['status'] === 'missing')<span class="sub" aria-hidden="true">Belum lengkap</span>@endif
                </a>
            </li>
        @endforeach
    </ol>

    {{-- HP: satu baris ringkas yang bisa dibuka. --}}
    <details class="fold">
        <summary>
            <span class="row">
                <span class="dot">{{ $guide['current']['number'] }}</span>
                <span class="now">
                    <span>Langkah {{ $guide['current']['number'] }} dari {{ count($guide['steps']) }}</span>
                    <b>{{ $guide['current']['label'] }}</b>
                </span>
                <span class="all">Semua langkah<x-applicant.icon name="down" :stroke="2.5" /></span>
            </span>
            <span class="segs" aria-hidden="true">
                @foreach ($guide['steps'] as $step)<i class="{{ $step['status'] }}"></i>@endforeach
            </span>
        </summary>
        <ol>
            @foreach ($guide['steps'] as $step)
                <li class="{{ $step['status'] }}">
                    <a href="{{ $step['url'] }}" @if ($step['status'] === 'current') aria-current="step" @endif>
                        <span class="dot">
                            @if ($step['status'] === 'done')<x-applicant.icon name="check" :stroke="3" />@else{{ $step['number'] }}@endif
                        </span>
                        <span class="name">{{ $step['label'] }}</span>
                        <span class="state">{{ ucfirst($words[$step['status']]) }}</span>
                    </a>
                </li>
            @endforeach
        </ol>
    </details>
</nav>
