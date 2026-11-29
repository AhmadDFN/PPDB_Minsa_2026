@props([
    'currentStep' => 1,
])

@php
    $steps = [
        1 => ['label' => 'Biodata Siswa', 'route' => 'applicant.biodata.edit'],
        2 => ['label' => 'Alamat Domisili', 'route' => 'applicant.address.edit'],
        3 => ['label' => 'Orang Tua / Wali', 'route' => 'applicant.parents.edit'],
        4 => ['label' => 'Pendidikan Asal', 'route' => 'applicant.education.edit'],
        5 => ['label' => 'Pilihan Program', 'route' => 'applicant.program.edit'],
        6 => ['label' => 'Unggah Dokumen', 'route' => 'applicant.documents.index'],
        7 => ['label' => 'Tinjau & Kirim', 'route' => 'applicant.registration.review'],
    ];
@endphp

<div class="mb-8">
    <!-- Desktop Step Indicator -->
    <nav aria-label="Progress" class="hidden sm:block max-w-full overflow-x-auto">
        <ol class="flex min-w-[850px] items-center justify-between border border-white/10 rounded-2xl bg-[#131829]/90 p-2 shadow-lg backdrop-blur-md">
            @foreach ($steps as $stepNum => $step)
                @php
                    $isCurrent = $currentStep === $stepNum;
                    $isPast = $currentStep > $stepNum;
                @endphp
                <li class="relative flex-1 {{ !$loop->last ? 'pr-2' : '' }}">
                    <a
                        href="{{ route($step['route']) }}"
                        class="group flex items-center gap-2.5 p-2 rounded-xl transition-all duration-150 {{ $isCurrent ? 'bg-primary-500/15 text-primary-300 font-bold border border-primary-500/30 shadow-xs' : ($isPast ? 'text-[#F0F4F8] hover:bg-white/5 hover:text-[#F0F4F8]' : 'text-[#4A5378] hover:text-[#F0F4F8]') }}"
                    >
                        <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg text-xs font-bold transition-all {{ $isCurrent ? 'bg-primary-500 text-[#F0F4F8] shadow-md shadow-primary-500/30 ring-2 ring-primary-400/40' : ($isPast ? 'bg-primary-950 text-primary-400 border border-primary-500/30' : 'bg-white/5 text-[#4A5378] border border-white/10') }}">
                            @if ($isPast)
                                <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7" />
                                </svg>
                            @else
                                {{ $stepNum }}
                            @endif
                        </span>
                        <span class="text-xs font-semibold truncate">{{ $step['label'] }}</span>
                    </a>
                </li>
            @endforeach
        </ol>
    </nav>

    <!-- Mobile Step Indicator -->
    <div class="sm:hidden bg-[#131829] border border-white/10 rounded-2xl p-4 shadow-lg">
        <div class="flex items-center justify-between mb-2.5">
            <span class="text-[11px] font-bold text-primary-400 uppercase tracking-wider flex items-center gap-1.5">
                <span class="w-1.5 h-1.5 rounded-full bg-primary-400 animate-pulse"></span>
                Langkah {{ $currentStep }} dari {{ count($steps) }}
            </span>
            <span class="text-xs font-bold text-[#F0F4F8]">
                {{ $steps[$currentStep]['label'] ?? '' }}
            </span>
        </div>
        <div class="w-full bg-white/5 rounded-full h-2 overflow-hidden">
            <div class="bg-gradient-to-r from-primary-500 to-primary-400 h-2 rounded-full transition-all duration-300" style="width: {{ ($currentStep / count($steps)) * 100 }}%"></div>
        </div>
    </div>
</div>
