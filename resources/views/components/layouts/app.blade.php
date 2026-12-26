<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="scroll-smooth">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="description" content="{{ $metaDescription ?? 'Sistem Informasi Pendaftaran Peserta Didik Baru ('.\App\Models\SystemSetting::getShortName().') MIN 1 Kota Madiun. Pendaftaran mandiri, transparan, dan terpercaya.' }}">

    <title>{{ isset($title) ? $title . ' — ' : '' }}{{ \App\Models\SystemSetting::getInstitutionName() }}</title>

    <link rel="icon" type="image/png" href="{{ asset('images/logo-minsatama.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('images/logo-minsatama.png') }}">

    @include('partials.theme-head')
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('styles')
</head>
<body class="bg-canvas text-text-primary antialiased min-h-screen flex flex-col font-sans selection:bg-primary-600 selection:text-white">
    {{-- Skip to main content for accessibility --}}
    <a href="#main-content" class="sr-only focus:not-sr-only focus:absolute focus:top-2 focus:left-2 focus:z-50 btn btn-primary">
        Langsung ke konten utama
    </a>

    {{-- Public Navigation Header --}}
    <x-navigation.public-navbar />

    {{-- Global Flash Messages --}}
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 w-full mt-4">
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

    {{-- Main Content --}}
    <main id="main-content" class="flex-1">
        {{ $slot ?? $__env->yieldContent('content') }}
    </main>

    {{-- Professional Academic Footer --}}
    <footer class="bg-elevated text-text-secondary mt-auto border-t border-ink/5">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-14 pb-10">
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-12 gap-10">
                {{-- Col 1: Identity & Accreditation (5 cols) --}}
                <div class="lg:col-span-5 space-y-4">
                    <div class="flex items-center gap-3.5">
                        <div class="w-12 h-12 shrink-0 flex items-center justify-center p-1 bg-ink/5 rounded-xl border border-ink/10">
                            <img src="{{ asset('images/logo-minsatama.png') }}" alt="Logo MIN 1 Kota Madiun" class="w-full h-full object-contain" width="40" height="40">
                        </div>
                        <div>
                            <span class="block text-[11px] uppercase tracking-wider text-secondary-400 font-bold leading-tight">
                                Kementerian Agama RI
                            </span>
                            <span class="block text-lg font-extrabold text-ink tracking-tight leading-tight">
                                MIN 1 Kota Madiun
                            </span>
                        </div>
                    </div>

                    <p class="text-text-secondary text-xs sm:text-sm leading-relaxed max-w-md">
                        Sistem Informasi Pendaftaran Peserta Didik Baru ({{ \App\Models\SystemSetting::getShortName() }}) Madrasah Ibtidaiyah Negeri 1 Kota Madiun. Mewujudkan generasi beriman, berakhlak mulia, cerdas, mandiri, dan berwawasan lingkungan.
                    </p>

                    <div class="flex flex-wrap items-center gap-2 pt-2">
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md text-[11px] font-bold bg-ink/5 text-text-secondary border border-ink/10">
                            <span class="w-2 h-2 rounded-full bg-secondary-400"></span>
                            Terakreditasi A BAN-S/M
                        </span>
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md text-[11px] font-bold bg-ink/5 text-text-secondary border border-ink/10">
                            Madrasah Adiwiyata
                        </span>
                    </div>
                </div>

                {{-- Col 2: Navigation Links (3 cols) --}}
                <div class="lg:col-span-3 space-y-3">
                    <h4 class="text-xs font-bold uppercase tracking-wider text-ink">Navigasi Pendaftaran</h4>
                    <ul class="space-y-2.5 text-xs text-text-secondary">
                        <li>
                            <a href="{{ url('/') }}" class="hover:text-ink transition-colors">Beranda {{ \App\Models\SystemSetting::getShortName() }}</a>
                        </li>
                        <li>
                            <a href="{{ url('/#program') }}" class="hover:text-ink transition-colors">Program Unggulan &amp; Reguler</a>
                        </li>
                        <li>
                            <a href="{{ url('/#alur-jadwal') }}" class="hover:text-ink transition-colors">Alur &amp; Syarat Pendaftaran</a>
                        </li>
                        <li>
                            <a href="{{ route('register') }}" class="hover:text-ink transition-colors">Registrasi Akun Calon Siswa</a>
                        </li>
                        <li>
                            <a href="{{ route('login') }}" class="hover:text-ink transition-colors">Masuk Akun (NIK &amp; Password)</a>
                        </li>
                    </ul>
                </div>

                {{-- Col 3: PTSP Counter Info (4 cols) --}}
                <div class="lg:col-span-4 space-y-3">
                    <h4 class="text-xs font-bold uppercase tracking-wider text-ink">Loket Layanan PTSP</h4>
                    <p class="text-text-secondary text-xs leading-relaxed">
                        Loket Pelayanan Terpadu Satu Pintu (PTSP)<br>
                        Gedung Utama MIN 1 Kota Madiun<br>
                        Kota Madiun, Jawa Timur
                    </p>

                    <div class="p-3.5 rounded-xl bg-ink/5 border border-ink/10 text-xs space-y-1">
                        <div class="flex items-center justify-between text-text-secondary">
                            <span>Senin - Kamis</span>
                            <span class="font-bold text-ink font-mono">07.00 - 15.00 WIB</span>
                        </div>
                        <div class="flex items-center justify-between text-text-secondary">
                            <span>Jumat</span>
                            <span class="font-bold text-ink font-mono">07.00 - 15.00 WIB</span>
                        </div>
                        <div class="pt-1.5 border-t border-ink/10 text-[11px] text-text-muted">
                            Khusus Jumat istirahat Sholat Jumat &bull; Sabtu &amp; Minggu Tutup
                        </div>
                    </div>
                </div>
            </div>

            {{-- Bottom Legal Bar --}}
            <div class="border-t border-ink/5 mt-12 pt-6 flex flex-col sm:flex-row items-center justify-between gap-4 text-xs text-text-muted">
                <p>&copy; {{ date('Y') }} MIN 1 Kota Madiun. Hak Cipta Dilindungi Undang-Undang.</p>
                <div class="flex items-center gap-4 text-[11px] text-text-muted">
                    <span>Sistem Informasi {{ \App\Models\SystemSetting::getShortName() }} Minsatama</span>
                    <span>&bull;</span>
                    <span>Keamanan Data Terenkripsi</span>
                </div>
                <x-ui.theme-switch />
            </div>
        </div>
    </footer>

    @stack('scripts')
</body>
</html>
