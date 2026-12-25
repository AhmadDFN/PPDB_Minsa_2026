<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="scroll-smooth">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="description" content="{{ $metaDescription ?? 'Portal Pendaftaran Peserta Didik Baru (PPDBM) Mandiri MIN 1 Kota Madiun Tahun Ajaran 2026/2027.' }}">

    <title>{{ isset($title) ? $title . ' — ' : '' }}Portal Pendaftar — MIN 1 Kota Madiun</title>

    <link rel="icon" type="image/png" href="{{ asset('images/logo-minsatama.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('images/logo-minsatama.png') }}">

    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('styles')
</head>
<body class="bg-[#0A0E1A] text-[#F0F4F8] antialiased min-h-screen flex flex-col font-sans selection:bg-primary-600 selection:text-white">
    {{-- Skip to main content for accessibility --}}
    <a href="#main-content" class="sr-only focus:not-sr-only focus:absolute focus:top-2 focus:left-2 focus:z-50 btn btn-primary">
        Langsung ke konten utama
    </a>

    {{-- Dedicated Applicant Portal Header --}}
    <x-navigation.applicant-navbar />

    {{-- Global Flash Messages --}}
    <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 w-full mt-6">
        @if (session('success'))
            <x-ui.alert type="success" dismissible>
                {{ session('success') }}
            </x-ui.alert>
        @endif

        @if (session('error'))
            <x-ui.alert type="danger" dismissible>
                {{ session('error') }}
            </x-ui.alert>
        @endif

        @if (session('warning'))
            <x-ui.alert type="warning" dismissible>
                {{ session('warning') }}
            </x-ui.alert>
        @endif

        @if (session('info'))
            <x-ui.alert type="info" dismissible>
                {{ session('info') }}
            </x-ui.alert>
        @endif
    </div>

    @if ($draftState = request()->attributes->get('sectionDraftState'))
        <div id="section-draft-toolbar" class="max-w-4xl mx-auto w-full px-4 py-3 text-sm"
            data-state="{{ json_encode($draftState, JSON_THROW_ON_ERROR) }}">
            <div class="rounded-xl border border-white/10 bg-white/5 p-3 flex flex-wrap items-center gap-3">
                <p id="section-draft-status" role="status" aria-live="polite" class="flex-1 min-w-48">
                    {{ $draftState['pending'] ? 'Ada draf tersimpan di server. Tinjau sebelum menyimpan.' : 'Simpan manual tetap tersedia.' }}
                </p>
                @if ($draftState['pending'])
                    <a id="section-draft-restore" class="btn btn-secondary min-h-11"
                        href="{{ request()->url().'?restore_draft=1' }}">Pulihkan draf</a>
                    <button id="section-draft-discard" type="button" class="btn btn-outline min-h-11" hidden>Buang draf</button>
                @endif
                <button id="section-draft-retry" type="button" class="btn btn-outline min-h-11" hidden>Coba lagi</button>
                <a id="section-draft-reload" class="btn btn-outline min-h-11" href="{{ request()->url() }}" hidden>Muat ulang</a>
            </div>
            <noscript><p>Aktifkan JavaScript untuk pemulihan dan pengelolaan draf otomatis. Simpan manual tersedia jika tidak ada draf tertunda.</p></noscript>
        </div>
    @endif

    {{-- Main Portal Content --}}
    <main id="main-content" class="flex-1 py-4 sm:py-6">
        {{ $slot ?? $__env->yieldContent('content') }}
    </main>

    {{-- Dedicated Applicant Footer --}}
    <footer class="bg-[#060912] border-t border-white/5 text-[#8892A8] mt-auto text-xs">
        <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-6">
            <div class="flex flex-col sm:flex-row items-center justify-between gap-4">
                <div class="flex items-center gap-3">
                    <div class="w-7 h-7 rounded-lg bg-primary-600/20 text-primary-400 border border-primary-600/30 flex items-center justify-center font-bold text-xs">
                        M1
                    </div>
                    <div>
                        <span class="font-bold text-[#F0F4F8]">PPDBM MIN 1 Kota Madiun</span>
                        <span class="text-[#4A5378] text-[11px] block sm:inline sm:ml-2">Portal Calon Siswa Baru T.A. {{ $activePeriod->academic_year ?? '2026/2027' }}</span>
                    </div>
                </div>

                <div class="text-center sm:text-right text-[11px] text-[#8892A8] space-y-1">
                    <p>
                        Pelayanan Loket PTSP: <span class="font-semibold text-[#F0F4F8]">Senin - Jumat, 07.00 - 15.00 WIB</span>
                    </p>
                    <p class="text-[#4A5378]">
                        Keamanan Kriptografis NIK &bull; &copy; {{ date('Y') }} MIN 1 Kota Madiun
                    </p>
                </div>
            </div>
        </div>
    </footer>

    @stack('scripts')
</body>
</html>
