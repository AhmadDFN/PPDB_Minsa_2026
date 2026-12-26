<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="scroll-smooth">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="description" content="{{ $metaDescription ?? 'Portal Pendaftaran Peserta Didik Baru ('.\App\Models\SystemSetting::getShortName().') Mandiri MIN 1 Kota Madiun.' }}">

    <title>{{ isset($title) ? $title . ' — ' : '' }}Portal Pendaftar — {{ \App\Models\SystemSetting::getInstitutionName() }}</title>

    <link rel="icon" type="image/png" href="{{ asset('images/logo-minsatama.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('images/logo-minsatama.png') }}">

    @include('partials.theme-head')
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    {{-- Pindah halaman terasa menyambung di browser yang mendukung; yang lain memuat seperti biasa. --}}
    <style>@media (prefers-reduced-motion: no-preference) { @view-transition { navigation: auto; } }</style>
    @stack('styles')
</head>
<body class="applicant-portal bg-canvas text-text-primary antialiased min-h-screen flex flex-col font-sans selection:bg-primary-600 selection:text-white">
    {{-- Skip to main content for accessibility --}}
    <a href="#main-content" class="sr-only focus:not-sr-only focus:absolute focus:top-2 focus:left-2 focus:z-50 btn btn-primary">
        Langsung ke konten utama
    </a>

    {{-- Dedicated Applicant Portal Header --}}
    <x-navigation.applicant-navbar />

    {{-- Global Flash Messages --}}
    <div class="ap-flash">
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

    {{-- Main Portal Content --}}
    <main id="main-content" class="flex-1 py-4 sm:py-6">
        {{ $slot ?? $__env->yieldContent('content') }}
    </main>

    {{-- Dedicated Applicant Footer --}}
    <footer class="ap-foot">
        <div class="in">
            <img src="{{ asset('images/logo-minsatama.png') }}" alt="" width="52" height="52">
            <div class="t">
                <b>Butuh bantuan? Datang ke loket PTSP</b>
                Senin sampai Jumat, pukul 07.00 sampai 15.00 WIB.
            </div>
            <div class="cp">&copy; {{ date('Y') }} MIN 1 Kota Madiun</div>
        </div>
    </footer>

    @stack('scripts')
</body>
</html>
