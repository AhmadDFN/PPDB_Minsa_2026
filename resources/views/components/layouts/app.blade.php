<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="scroll-smooth">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="description" content="{{ $metaDescription ?? 'Sistem Informasi Pendaftaran Peserta Didik Baru (PPDBM) MIN 1 Kota Madiun Tahun Ajaran 2026/2027. Pendaftaran mandiri, transparan, dan terpercaya.' }}">

    <title>{{ isset($title) ? $title . ' — ' : '' }}{{ config('app.name') }} — MIN 1 Kota Madiun</title>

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
    <footer class="bg-[#060912] text-[#8892A8] mt-auto border-t border-white/5">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-14 pb-10">
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-12 gap-10">
                {{-- Col 1: Identity & Accreditation (5 cols) --}}
                <div class="lg:col-span-5 space-y-4">
                    <div class="flex items-center gap-3.5">
                        <div class="w-12 h-12 shrink-0 flex items-center justify-center p-1 bg-white/5 rounded-xl border border-white/10">
                            <img src="{{ asset('images/logo-minsatama.png') }}" alt="Logo MIN 1 Kota Madiun" class="w-full h-full object-contain" width="40" height="40">
                        </div>
                        <div>
                            <span class="block text-[11px] uppercase tracking-wider text-secondary-400 font-bold leading-tight">
                                Kementerian Agama RI
                            </span>
                            <span class="block text-lg font-extrabold text-white tracking-tight leading-tight">
                                MIN 1 Kota Madiun
                            </span>
                        </div>
                    </div>

                    <p class="text-[#8892A8] text-xs sm:text-sm leading-relaxed max-w-md">
                        Sistem Informasi Pendaftaran Peserta Didik Baru (PPDBM) Madrasah Ibtidaiyah Negeri 1 Kota Madiun. Mewujudkan generasi beriman, berakhlak mulia, cerdas, mandiri, dan berwawasan lingkungan.
                    </p>

                    <div class="flex flex-wrap items-center gap-2 pt-2">
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md text-[11px] font-bold bg-white/5 text-[#8892A8] border border-white/10">
                            <span class="w-2 h-2 rounded-full bg-secondary-400"></span>
                            Terakreditasi A BAN-S/M
                        </span>
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md text-[11px] font-bold bg-white/5 text-[#8892A8] border border-white/10">
                            Madrasah Adiwiyata
                        </span>
                    </div>
                </div>

                {{-- Col 2: Navigation Links (3 cols) --}}
                <div class="lg:col-span-3 space-y-3">
                    <h4 class="text-xs font-bold uppercase tracking-wider text-white">Navigasi Pendaftaran</h4>
                    <ul class="space-y-2.5 text-xs text-[#8892A8]">
                        <li>
                            <a href="{{ url('/') }}" class="hover:text-white transition-colors">Beranda PPDBM</a>
                        </li>
                        <li>
                            <a href="{{ url('/#program') }}" class="hover:text-white transition-colors">Program Unggulan &amp; Reguler</a>
                        </li>
                        <li>
                            <a href="{{ url('/#alur-jadwal') }}" class="hover:text-white transition-colors">Alur &amp; Syarat Pendaftaran</a>
                        </li>
                        <li>
                            <a href="{{ route('register') }}" class="hover:text-white transition-colors">Registrasi Akun Calon Siswa</a>
                        </li>
                        <li>
                            <a href="{{ route('login') }}" class="hover:text-white transition-colors">Masuk Akun (NIK &amp; Password)</a>
                        </li>
                    </ul>
                </div>

                {{-- Col 3: PTSP Counter Info (4 cols) --}}
                <div class="lg:col-span-4 space-y-3">
                    <h4 class="text-xs font-bold uppercase tracking-wider text-white">Loket Layanan PTSP</h4>
                    <p class="text-[#8892A8] text-xs leading-relaxed">
                        Loket Pelayanan Terpadu Satu Pintu (PTSP)<br>
                        Gedung Utama MIN 1 Kota Madiun<br>
                        Kota Madiun, Jawa Timur
                    </p>

                    <div class="p-3.5 rounded-xl bg-white/5 border border-white/10 text-xs space-y-1">
                        <div class="flex items-center justify-between text-[#8892A8]">
                            <span>Senin - Kamis</span>
                            <span class="font-bold text-white font-mono">07.00 - 15.00 WIB</span>
                        </div>
                        <div class="flex items-center justify-between text-[#8892A8]">
                            <span>Jumat</span>
                            <span class="font-bold text-white font-mono">07.00 - 15.00 WIB</span>
                        </div>
                        <div class="pt-1.5 border-t border-white/10 text-[11px] text-[#4A5378]">
                            Khusus Jumat istirahat Sholat Jumat &bull; Sabtu &amp; Minggu Tutup
                        </div>
                    </div>
                </div>
            </div>

            {{-- Bottom Legal Bar --}}
            <div class="border-t border-white/5 mt-12 pt-6 flex flex-col sm:flex-row items-center justify-between gap-4 text-xs text-[#4A5378]">
                <p>&copy; {{ date('Y') }} MIN 1 Kota Madiun. Hak Cipta Dilindungi Undang-Undang.</p>
                <div class="flex items-center gap-4 text-[11px] text-[#4A5378]">
                    <span>Sistem Informasi PPDBM Minsatama</span>
                    <span>&bull;</span>
                    <span>Keamanan Data Terenkripsi</span>
                </div>
            </div>
        </div>
    </footer>

    @stack('scripts')
</body>
</html>
