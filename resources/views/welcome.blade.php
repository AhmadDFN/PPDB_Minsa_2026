<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="scroll-smooth">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="description" content="PPDB MIN 1 Kota Madiun (MINSATAMA) T.A. {{ $activePeriod->academic_year ?? '2026/2027' }}. Madrasah berdiri 1948, akreditasi A. Pendaftaran dan wawancara 100% digital. Program Unggulan (Tahfidz & Sains) dan Reguler.">

    <title>PPDB {{ $activePeriod->academic_year ?? '2026/2027' }} | MIN 1 Kota Madiun (MINSATAMA)</title>

    <link rel="icon" type="image/png" href="{{ asset('images/logo-minsatama.png') }}">
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-[#060E0C] text-[#E8F0EC] antialiased min-h-screen overflow-x-hidden font-sans">

    {{-- Ambient gradient orbs --}}
    <div class="fixed inset-0 pointer-events-none overflow-hidden -z-10" aria-hidden="true">
        <div class="absolute -top-40 -left-32 w-[36rem] h-[36rem] rounded-full bg-emerald-600/8 blur-[140px] float-slow"></div>
        <div class="absolute top-1/3 -right-40 w-[40rem] h-[40rem] rounded-full bg-amber-500/5 blur-[150px]"></div>
        <div class="absolute bottom-0 left-1/4 w-[32rem] h-[32rem] rounded-full bg-teal-600/6 blur-[130px]"></div>
    </div>

    {{-- Scroll progress bar --}}
    <div class="fixed top-0 left-0 h-1 bg-gradient-to-r from-emerald-500 via-teal-500 to-amber-400 z-[100] transition-all duration-150" id="scrollProgress" style="width:0%"></div>

    {{-- ===== NAVBAR ===== --}}
    <header class="glass sticky top-0 z-50 border-b border-white/5">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex items-center justify-between h-16 sm:h-20 gap-3">
                <a href="#beranda" class="flex items-center gap-3 group select-none" aria-label="MIN 1 Kota Madiun">
                    <div class="w-10 h-10 sm:w-12 sm:h-12 rounded-xl bg-white/5 border border-white/10 p-1 flex items-center justify-center shrink-0 group-hover:scale-105 transition-transform">
                        <img src="{{ asset('images/logo-minsatama.png') }}" alt="Logo MIN 1 Kota Madiun" class="w-full h-full object-contain" width="36" height="36" loading="eager">
                    </div>
                    <div class="hidden sm:flex flex-col">
                        <span class="text-[10px] uppercase tracking-wider font-bold text-emerald-400 leading-tight">Kementerian Agama RI</span>
                        <span class="text-sm sm:text-base font-extrabold text-white tracking-tight group-hover:text-emerald-400 transition-colors leading-tight">MIN 1 Kota Madiun</span>
                    </div>
                </a>

                <nav class="hidden lg:flex items-center gap-6 text-sm font-semibold text-[#8892A8]" aria-label="Navigasi Utama">
                    <a href="#beranda" class="hover:text-white transition-colors">Beranda</a>
                    <a href="#profil" class="hover:text-white transition-colors">Profil</a>
                    <a href="#program" class="hover:text-white transition-colors">Program</a>
                    <a href="#digital" class="hover:text-white transition-colors">Digital</a>
                    <a href="#quran" class="hover:text-white transition-colors">Al-Qur'an</a>
                    <a href="#alur-jadwal" class="hover:text-white transition-colors">Alur PPDB</a>
                    <a href="#lokasi" class="hover:text-white transition-colors">Lokasi</a>
                </nav>

                <div class="hidden sm:flex items-center gap-3">
                    @auth
                        @if (auth()->user()->isAdmin())
                            <a href="{{ route('admin.dashboard') }}" class="px-4 py-2.5 rounded-xl text-xs font-bold bg-white/5 text-emerald-400 hover:bg-white/10 border border-white/10 transition-all">Panel Admin</a>
                        @else
                            <a href="{{ route('applicant.dashboard') }}" class="px-4 py-2.5 rounded-xl text-xs font-bold bg-emerald-600 hover:bg-emerald-500 text-white transition-all shadow-lg shadow-emerald-600/20">Portal Pendaftar</a>
                        @endif
                        <form method="POST" action="{{ auth()->user()->isAdmin() ? route('admin.logout') : route('logout') }}" class="inline">
                            @csrf
                            <button type="submit" class="px-3 py-2.5 rounded-xl text-xs font-semibold text-[#8892A8] hover:text-red-400 transition">Keluar</button>
                        </form>
                    @else
                        <a href="{{ route('login') }}" class="px-4 py-2.5 rounded-xl text-xs font-bold text-[#8892A8] hover:text-white hover:bg-white/5 transition">Masuk</a>
                        <a href="{{ route('register') }}" class="px-5 py-2.5 rounded-xl text-xs font-bold text-[#060E0C] bg-amber-400 hover:bg-amber-300 shadow-lg shadow-amber-500/20 transition-all active:scale-95">Daftar PPDB</a>
                    @endauth
                </div>

                <button type="button" id="mobileMenuBtn" onclick="toggleMobileMenu()" aria-label="Buka Menu" aria-expanded="false" class="lg:hidden p-2.5 rounded-xl bg-white/5 border border-white/10 text-white cursor-pointer">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/></svg>
                </button>
            </div>
        </div>
        <div id="mobileMenu" class="hidden lg:hidden border-t border-white/5 bg-[#060E0C]/95 backdrop-blur-xl px-4 pt-3 pb-6 space-y-1">
            <a href="#beranda" onclick="toggleMobileMenu()" class="block px-4 py-3 rounded-xl text-sm font-semibold text-[#8892A8] hover:text-white hover:bg-white/5 transition">Beranda</a>
            <a href="#profil" onclick="toggleMobileMenu()" class="block px-4 py-3 rounded-xl text-sm font-semibold text-[#8892A8] hover:text-white hover:bg-white/5 transition">Profil Madrasah</a>
            <a href="#program" onclick="toggleMobileMenu()" class="block px-4 py-3 rounded-xl text-sm font-semibold text-[#8892A8] hover:text-white hover:bg-white/5 transition">Program Kelas</a>
            <a href="#digital" onclick="toggleMobileMenu()" class="block px-4 py-3 rounded-xl text-sm font-semibold text-[#8892A8] hover:text-white hover:bg-white/5 transition">Ekosistem Digital</a>
            <a href="#quran" onclick="toggleMobileMenu()" class="block px-4 py-3 rounded-xl text-sm font-semibold text-[#8892A8] hover:text-white hover:bg-white/5 transition">Al-Qur'an Center</a>
            <a href="#alur-jadwal" onclick="toggleMobileMenu()" class="block px-4 py-3 rounded-xl text-sm font-semibold text-[#8892A8] hover:text-white hover:bg-white/5 transition">Alur &amp; Jadwal PPDB</a>
            <a href="#lokasi" onclick="toggleMobileMenu()" class="block px-4 py-3 rounded-xl text-sm font-semibold text-[#8892A8] hover:text-white hover:bg-white/5 transition">Lokasi &amp; PTSP</a>
            <div class="pt-3 border-t border-white/5 flex flex-col gap-2">
                @auth
                    <a href="{{ route('applicant.dashboard') }}" class="btn btn-primary w-full text-center justify-center">Portal Pendaftar</a>
                @else
                    <a href="{{ route('login') }}" class="btn btn-outline w-full text-center justify-center">Masuk NIK</a>
                    <a href="{{ route('register') }}" class="btn btn-accent w-full text-center justify-center">Daftar PPDB</a>
                @endauth
            </div>
        </div>
    </header>

    {{-- ===== HERO ===== --}}
    <section id="beranda" class="relative pt-20 pb-16 sm:pt-28 sm:pb-24 lg:pt-36 lg:pb-32 min-h-[90vh] flex items-center">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 w-full">
            <div class="text-center max-w-4xl mx-auto">
                <div class="reveal inline-flex items-center gap-2 px-4 py-2 rounded-full bg-emerald-600/10 border border-emerald-600/20 text-xs font-bold tracking-wide text-emerald-400 mb-6">
                    <span class="w-2 h-2 rounded-full bg-emerald-400 pulse-glow"></span>
                    PPDB {{ $activePeriod->academic_year ?? '2026/2027' }} dibuka &bull; 100% Digital &bull; PTSP 07.00-15.00 WIB
                </div>

                <div class="reveal mb-6">
                    <img src="{{ asset('images/logo-minsatama.png') }}" alt="Logo MIN 1 Kota Madiun" class="w-20 h-20 sm:w-24 sm:h-24 mx-auto rounded-2xl bg-white/5 border border-white/10 p-2 object-contain" width="80" height="80" loading="eager">
                </div>

                <h1 class="reveal reveal-delay-1 text-4xl sm:text-6xl lg:text-7xl font-extrabold tracking-tight leading-[1.05] text-white">
                    Cetak Generasi<br>
                    <span class="text-gradient">Qur'ani, Cerdas,</span><br>
                    &amp; Berakhlak Digital.
                </h1>

                <p class="reveal reveal-delay-2 mt-6 text-base sm:text-lg text-[#8892A8] max-w-2xl mx-auto leading-relaxed">
                    Madrasah Ibtidaiyah Negeri berdiri sejak <strong class="text-white">1948</strong>, akreditasi <strong class="text-amber-400">A</strong>. Pendaftaran, verifikasi, dan wawancara PPDB kini sepenuhnya digital. Pilih Program Unggulan (Tahfidz &amp; Sains) atau Reguler.
                </p>

                @if ($activePeriod?->end_date)
                <div class="reveal reveal-delay-3 mt-8 max-w-lg mx-auto">
                    <div class="flex items-center justify-between text-xs text-[#4A5378] mb-3 px-1">
                        <span class="uppercase tracking-wider font-semibold text-amber-400">Batas Pendaftaran</span>
                        <span class="font-mono text-[#8892A8]">{{ $activePeriod->end_date->translatedFormat('d M Y') }}</span>
                    </div>
                    <div class="grid grid-cols-4 gap-2 sm:gap-3">
                        <div class="rounded-2xl p-3 sm:p-4 text-center bg-white/5 border border-emerald-600/20"><div id="cd-days" class="font-mono text-2xl sm:text-3xl font-bold text-emerald-400 count-up">00</div><div class="text-[10px] uppercase tracking-wider text-[#4A5378] mt-0.5">Hari</div></div>
                        <div class="rounded-2xl p-3 sm:p-4 text-center bg-white/5 border border-amber-500/20"><div id="cd-hours" class="font-mono text-2xl sm:text-3xl font-bold text-amber-400 count-up">00</div><div class="text-[10px] uppercase tracking-wider text-[#4A5378] mt-0.5">Jam</div></div>
                        <div class="rounded-2xl p-3 sm:p-4 text-center bg-white/5 border border-emerald-600/20"><div id="cd-minutes" class="font-mono text-2xl sm:text-3xl font-bold text-emerald-400 count-up">00</div><div class="text-[10px] uppercase tracking-wider text-[#4A5378] mt-0.5">Menit</div></div>
                        <div class="rounded-2xl p-3 sm:p-4 text-center bg-white/5 border border-amber-500/20"><div id="cd-seconds" class="font-mono text-2xl sm:text-3xl font-bold text-amber-400 count-up">00</div><div class="text-[10px] uppercase tracking-wider text-[#4A5378] mt-0.5">Detik</div></div>
                    </div>
                </div>
                @endif

                <div class="reveal reveal-delay-4 mt-8 flex flex-col sm:flex-row items-center justify-center gap-4">
                    @auth
                        <a href="{{ route('applicant.dashboard') }}" class="btn btn-primary btn-lg w-full sm:w-auto">Buka Dasbor Pendaftar</a>
                    @else
                        <a href="{{ route('register') }}" class="btn btn-accent btn-lg w-full sm:w-auto">Akses Aplikasi PPDB</a>
                    @endauth
                    <button type="button" onclick="openDocModal()" class="btn btn-outline btn-lg w-full sm:w-auto">Checklist Dokumen</button>
                </div>
            </div>
        </div>
    </section>

    {{-- ===== STATS COUNTERS ===== --}}
    <section class="py-12 border-y border-white/5 bg-white/[0.02]">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-6">
                <div class="reveal text-center">
                    <div class="text-4xl sm:text-5xl font-extrabold text-emerald-400 count-up" data-count="1948">1948</div>
                    <div class="text-xs sm:text-sm text-[#8892A8] mt-1 font-semibold">Tahun Berdiri</div>
                    <p class="text-[11px] text-[#4A5378] mt-0.5">Cikal bakal MI Tarbiyyatul Islamiyyah</p>
                </div>
                <div class="reveal reveal-delay-1 text-center">
                    <div class="text-4xl sm:text-5xl font-extrabold text-amber-400 count-up" data-count="34">0</div>
                    <div class="text-xs sm:text-sm text-[#8892A8] mt-1 font-semibold">Ruang Kelas</div>
                    <p class="text-[11px] text-[#4A5378] mt-0.5">Ber-AC, LCD proyektor, Smart Classroom</p>
                </div>
                <div class="reveal reveal-delay-2 text-center">
                    <div class="text-4xl sm:text-5xl font-extrabold text-emerald-400 count-up" data-count="6021">0</div>
                    <div class="text-xs sm:text-sm text-[#8892A8] mt-1 font-semibold">m<sup>2</sup> Luas Tanah</div>
                    <p class="text-[11px] text-[#4A5378] mt-0.5">Kampus utama Demangan, Kota Madiun</p>
                </div>
                <div class="reveal reveal-delay-3 text-center">
                    <div class="text-4xl sm:text-5xl font-extrabold text-amber-400">A</div>
                    <div class="text-xs sm:text-sm text-[#8892A8] mt-1 font-semibold">Akreditasi</div>
                    <p class="text-[11px] text-[#4A5378] mt-0.5">BAN-S/M Kementerian Agama RI</p>
                </div>
            </div>
        </div>
    </section>

    {{-- ===== PROFIL & SEJARAH ===== --}}
    <section id="profil" class="py-20 sm:py-28">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="grid lg:grid-cols-2 gap-12 items-center">
                <div class="reveal space-y-6">
                    <span class="badge badge-emerald text-xs">PROFIL MADRASAH</span>
                    <h2 class="text-3xl sm:text-4xl font-extrabold text-white tracking-tight">78 Tahun Mencetak Generasi <span class="text-gradient">Qur'ani</span></h2>
                    <p class="text-[#8892A8] text-sm sm:text-base leading-relaxed">
                        MIN 1 Kota Madiun bermula sebagai <strong class="text-white">MI Tarbiyyatul Islamiyyah</strong> yang didirikan pada <strong class="text-white">1 Januari 1948</strong>, bertepatan dengan masa Pemberontakan PKI Madiun. Berkat dukungan masyarakat dan Yayasan Tarbiyyatul Islamiyyah, madrasah terus berkembang.
                    </p>
                    <p class="text-[#8892A8] text-sm sm:text-base leading-relaxed">
                        Pada <strong class="text-white">10 September 1970</strong>, berdasarkan Surat Keputusan Menteri Agama RI No. 202/Kep/1970, madrasah ini berubah status menjadi <strong class="text-white">Madrasah Ibtidaiyah Negeri</strong>. Kemudian melalui KMA No. 679 tahun 2016, nama MIN Klagenserut resmi berubah menjadi <strong class="text-white">MIN 1 Kota Madiun</strong>.
                    </p>
                    <p class="text-[#8892A8] text-sm sm:text-base leading-relaxed">
                        Kini, MIN 1 Kota Madiun (MINSATAMA) menjadi madrasah unggulan berakreditasi <strong class="text-amber-400">A</strong> di bawah <strong class="text-white">Kementerian Agama RI</strong>, dengan dua kampus di Kelurahan Demangan, Kecamatan Taman, Kota Madiun.
                    </p>
                    <div class="flex flex-wrap gap-3 pt-2">
                        <span class="badge badge-secondary">NPSN: 60720864</span>
                        <span class="badge badge-accent">Akreditasi A</span>
                        <span class="badge badge-gray">Madrasah Adiwiyata</span>
                        <span class="badge badge-primary">Kemenag RI</span>
                    </div>
                </div>
                <div class="reveal reveal-delay-1 space-y-4">
                    <div class="interactive-card rounded-2xl p-6 bg-white/5 border border-white/10">
                        <div class="flex items-center gap-4 mb-3">
                            <div class="w-12 h-12 rounded-xl bg-emerald-600/15 border border-emerald-600/30 flex items-center justify-center shrink-0">
                                <svg class="w-6 h-6 text-emerald-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 21v-4m0 0V5a2 2 0 012-2h6.5l1 1H21l-3 6 3 6h-8.5l-1-1H5a2 2 0 00-2 2zm9-13.5V9"/></svg>
                            </div>
                            <div>
                                <h4 class="font-bold text-white text-base">Kampus Utama</h4>
                                <p class="text-xs text-[#8892A8] mt-0.5">Jl. Sitinggil No. 3, Demangan, Kec. Taman, Kota Madiun 63136</p>
                            </div>
                        </div>
                        <p class="text-xs text-[#4A5378]">Pusat layanan PTSP, helpdesk PPDB, mushalla (14x14m, kapasitas 200 siswa), perpustakaan, lab komputer, ruang multimedia.</p>
                    </div>
                    <div class="interactive-card rounded-2xl p-6 bg-white/5 border border-white/10">
                        <div class="flex items-center gap-4 mb-3">
                            <div class="w-12 h-12 rounded-xl bg-teal-600/15 border border-teal-600/30 flex items-center justify-center shrink-0">
                                <svg class="w-6 h-6 text-teal-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/></svg>
                            </div>
                            <div>
                                <h4 class="font-bold text-white text-base">Kampus 2</h4>
                                <p class="text-xs text-[#8892A8] mt-0.5">Jl. Kapten Tendean, Demangan, Kec. Taman, Kota Madiun</p>
                            </div>
                        </div>
                        <p class="text-xs text-[#4A5378]">Gedung pembelajaran terpadu dengan ruang kelas modern untuk aktivitas akademik dan pengembangan bakat siswa.</p>
                    </div>
                    <div class="interactive-card rounded-2xl p-6 bg-white/5 border border-white/10">
                        <div class="flex items-center gap-4">
                            <div class="w-12 h-12 rounded-xl bg-amber-500/15 border border-amber-500/30 flex items-center justify-center shrink-0">
                                <svg class="w-6 h-6 text-amber-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                            </div>
                            <div>
                                <h4 class="font-bold text-white text-base font-mono">07.00 - 15.00 WIB</h4>
                                <p class="text-xs text-[#8892A8] mt-0.5">Layanan PTSP Senin - Jumat (hari kerja)</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    {{-- ===== PROGRAM KELAS ===== --}}
    <section id="program" class="py-20 sm:py-28 border-t border-white/5 bg-white/[0.02]">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="reveal text-center max-w-3xl mx-auto mb-14">
                <span class="badge badge-primary mb-4">PROGRAM KELAS</span>
                <h2 class="text-3xl sm:text-4xl font-extrabold text-white tracking-tight">Dua Jalur Pendidikan: <span class="text-gradient">Unggulan &amp; Reguler</span></h2>
                <p class="mt-4 text-[#8892A8] text-sm sm:text-base">Keduanya menggunakan pendaftaran 100% digital tanpa map fisik. Pilih sesuai potensi dan minat putra-putri Anda.</p>
            </div>

            <div class="grid lg:grid-cols-2 gap-6 lg:gap-8">
                {{-- Unggulan --}}
                <div class="reveal interactive-card rounded-3xl p-7 sm:p-9 bg-gradient-to-br from-emerald-600/5 to-transparent border border-emerald-600/20 relative overflow-hidden">
                    <div class="absolute -right-12 -top-12 w-44 h-44 bg-emerald-600/8 rounded-full blur-3xl pointer-events-none" aria-hidden="true"></div>
                    <div class="relative">
                        <div class="flex flex-wrap items-center gap-2 mb-5">
                            <span class="badge badge-secondary">UNGULAN</span>
                            <span class="badge badge-gray">100% Paperless</span>
                        </div>
                        <h3 class="text-2xl font-extrabold text-white mb-2">Tahfidz &amp; Sains Digital</h3>
                        <p class="text-sm text-[#8892A8] mb-5 leading-relaxed">Kurikulum Plus berbasis Self Activities Learning (SAL), Smart Classroom ber-AC, Homeroom Teacher &amp; Guru Pendamping, Outing Class tematik, Musical Class (pianika).</p>
                        <div class="grid sm:grid-cols-2 gap-2 text-xs text-[#E8F0EC] mb-5">
                            <div class="flex items-center gap-2"><span class="w-1.5 h-1.5 rounded-full bg-emerald-400 shrink-0"></span>Tartil &amp; Turjuman (8 JP/mgg)</div>
                            <div class="flex items-center gap-2"><span class="w-1.5 h-1.5 rounded-full bg-emerald-400 shrink-0"></span>Tahfidz Qur'an (3 JP/mgg)</div>
                            <div class="flex items-center gap-2"><span class="w-1.5 h-1.5 rounded-full bg-amber-400 shrink-0"></span>B. Inggris Komunikatif (4 JP)</div>
                            <div class="flex items-center gap-2"><span class="w-1.5 h-1.5 rounded-full bg-amber-400 shrink-0"></span>Olimpiade IPA &amp; Mat (4 JP)</div>
                            <div class="flex items-center gap-2 sm:col-span-2"><span class="w-1.5 h-1.5 rounded-full bg-teal-400 shrink-0"></span>Musical Class, E-Learning, Smart Classroom</div>
                        </div>
                        <div class="text-xs text-[#8892A8] space-y-2 mb-6">
                            <div class="flex items-start gap-2"><span class="text-emerald-400 mt-0.5">&#10003;</span><span>Akun &amp; biodata digital tanpa map fisik</span></div>
                            <div class="flex items-start gap-2"><span class="text-emerald-400 mt-0.5">&#10003;</span><span>Upload dokumen: Akta, KK, Surat TK/RA, Pas Foto, Piagam</span></div>
                            <div class="flex items-start gap-2"><span class="text-emerald-400 mt-0.5">&#10003;</span><span>Wawancara psikologi khusus + Tes Pemetaan Akademik &amp; BTQ</span></div>
                        </div>
                        <button type="button" onclick="openPortalModal('Program Unggulan')" class="btn btn-secondary w-full">Daftar Jalur Unggulan</button>
                    </div>
                </div>

                {{-- Reguler --}}
                <div class="reveal reveal-delay-1 interactive-card rounded-3xl p-7 sm:p-9 bg-gradient-to-br from-teal-600/5 to-transparent border border-teal-600/20 relative overflow-hidden">
                    <div class="absolute -right-12 -top-12 w-44 h-44 bg-teal-600/8 rounded-full blur-3xl pointer-events-none" aria-hidden="true"></div>
                    <div class="relative">
                        <div class="flex flex-wrap items-center gap-2 mb-5">
                            <span class="badge badge-primary">REGULER</span>
                            <span class="badge badge-gray">100% Paperless</span>
                        </div>
                        <h3 class="text-2xl font-extrabold text-white mb-2">Kurikulum Merdeka &amp; Kemenag</h3>
                        <p class="text-sm text-[#8892A8] mb-5 leading-relaxed">Pendidikan dasar berstandar nasional, integrasi kurikulum Kemendikdasmen + pendidikan agama Islam Kemenag, pembiasaan ibadah harian, tahfidz Juz 30, ekstrakurikuler.</p>
                        <div class="grid sm:grid-cols-2 gap-2 text-xs text-[#E8F0EC] mb-5">
                            <div class="flex items-center gap-2"><span class="w-1.5 h-1.5 rounded-full bg-teal-400 shrink-0"></span>Shalat Dhuha &amp; Dhuhur Jamaah</div>
                            <div class="flex items-center gap-2"><span class="w-1.5 h-1.5 rounded-full bg-teal-400 shrink-0"></span>Tahfidz Juz 30 &amp; BTA</div>
                            <div class="flex items-center gap-2"><span class="w-1.5 h-1.5 rounded-full bg-emerald-400 shrink-0"></span>Lab Komputer &amp; E-Learning</div>
                            <div class="flex items-center gap-2"><span class="w-1.5 h-1.5 rounded-full bg-amber-400 shrink-0"></span>Ekskul: Pramuka, Olahraga, Seni</div>
                        </div>
                        <div class="text-xs text-[#8892A8] space-y-2 mb-6">
                            <div class="flex items-start gap-2"><span class="text-teal-400 mt-0.5">&#10003;</span><span>Usia prioritas 7 thn (min. 6 thn per 1 Juli {{ date('Y') }})</span></div>
                            <div class="flex items-start gap-2"><span class="text-teal-400 mt-0.5">&#10003;</span><span>Formulir &amp; upload dokumen via aplikasi digital</span></div>
                            <div class="flex items-start gap-2"><span class="text-teal-400 mt-0.5">&#10003;</span><span>Observasi kesiapan belajar + wawancara orang tua</span></div>
                        </div>
                        <button type="button" onclick="openPortalModal('Program Reguler')" class="btn btn-primary w-full">Daftar Jalur Reguler</button>
                    </div>
                </div>
            </div>
        </div>
    </section>

    {{-- ===== EKOSISTEM DIGITAL ===== --}}
    <section id="digital" class="py-20 sm:py-28">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="reveal text-center max-w-3xl mx-auto mb-14">
                <span class="badge badge-accent mb-4">EKOSISTEM DIGITAL</span>
                <h2 class="text-3xl sm:text-4xl font-extrabold text-white tracking-tight">Transformasi Digital <span class="text-gradient">Madrasah Literat</span></h2>
                <p class="mt-4 text-[#8892A8] text-sm sm:text-base">MIN 1 Kota Madiun telah lama merintis transformasi digital pendidikan. PPDB hanyalah satu dari banyak sistem digital yang sudah berjalan.</p>
            </div>

            <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-5">
                <div class="reveal interactive-card rounded-2xl p-6 bg-white/5 border border-emerald-600/20">
                    <div class="w-12 h-12 rounded-xl bg-emerald-600/15 border border-emerald-600/30 flex items-center justify-center mb-4">
                        <svg class="w-6 h-6 text-emerald-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9.75 17L9 20l-1 1h8l-1-1-.75-3M3 13h18M5 17h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg>
                    </div>
                    <h4 class="font-bold text-white text-sm mb-1">Jari Cerdik</h4>
                    <p class="text-xs text-[#8892A8] leading-relaxed">Inovasi konten pendidikan digital oleh guru &amp; siswa. Terdaftar di <strong class="text-white">WSIS Prizes 2022</strong> (ITU).</p>
                </div>
                <div class="reveal reveal-delay-1 interactive-card rounded-2xl p-6 bg-white/5 border border-teal-600/20">
                    <div class="w-12 h-12 rounded-xl bg-teal-600/15 border border-teal-600/30 flex items-center justify-center mb-4">
                        <svg class="w-6 h-6 text-teal-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.015 5.422 7.5 5 5 5v13c2.5 0 5.015.422 7 1.253m0-13C13.985 5.422 16.5 5 19 5v13c-2.5 0-5.015.422-7 1.253"/></svg>
                    </div>
                    <h4 class="font-bold text-white text-sm mb-1">E-Learning Moodle</h4>
                    <p class="text-xs text-[#8892A8] leading-relaxed">Platform pembelajaran daring terintegrasi untuk seluruh mata pelajaran dan modul digital.</p>
                </div>
                <div class="reveal reveal-delay-2 interactive-card rounded-2xl p-6 bg-white/5 border border-amber-500/20">
                    <div class="w-12 h-12 rounded-xl bg-amber-500/15 border border-amber-500/30 flex items-center justify-center mb-4">
                        <svg class="w-6 h-6 text-amber-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 8h14M5 8a2 2 0 110-4h14a2 2 0 110 4M5 8v10a2 2 0 002 2h10a2 2 0 002-2V8m-9 4h4"/></svg>
                    </div>
                    <h4 class="font-bold text-white text-sm mb-1">Perpustakaan Digital</h4>
                    <p class="text-xs text-[#8892A8] leading-relaxed">Akses koleksi buku dan referensi secara online. Madrasah literat yang diakui dalam jurnal akademik.</p>
                </div>
                <div class="reveal reveal-delay-3 interactive-card rounded-2xl p-6 bg-white/5 border border-emerald-600/20">
                    <div class="w-12 h-12 rounded-xl bg-emerald-600/15 border border-emerald-600/30 flex items-center justify-center mb-4">
                        <svg class="w-6 h-6 text-emerald-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                    </div>
                    <h4 class="font-bold text-white text-sm mb-1">Raport Digital</h4>
                    <p class="text-xs text-[#8892A8] leading-relaxed">Sistem rapor digital madrasah terintegrasi, penilaian dan pemantauan kemajuan siswa online.</p>
                </div>
            </div>
        </div>
    </section>

    {{-- ===== AL-QUR'AN CENTER ===== --}}
    <section id="quran" class="py-20 sm:py-28 border-t border-white/5 bg-white/[0.02]">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="reveal text-center max-w-3xl mx-auto mb-14">
                <span class="badge badge-secondary mb-4">AL-QUR'AN CENTER</span>
                <h2 class="text-3xl sm:text-4xl font-extrabold text-white tracking-tight">Pembinaan <span class="text-gradient">Tartil &amp; Tahfidz</span></h2>
                <p class="mt-4 text-[#8892A8] text-sm sm:text-base">Program Al-Qur'an MIN 1 Kota Madiun menggunakan metode Ummi Foundation, dengan munaqosyah dan imtihan berkala.</p>
            </div>

            <div class="grid sm:grid-cols-3 gap-5">
                <div class="reveal interactive-card rounded-2xl p-6 bg-white/5 border border-emerald-600/15 text-center">
                    <div class="text-3xl font-extrabold text-emerald-400 mb-2 font-mono">Juz 1, 28, 29, 30</div>
                    <h4 class="font-bold text-white text-sm mb-1">Munaqosyah</h4>
                    <p class="text-xs text-[#8892A8] leading-relaxed">Ujian Tartil &amp; Tahfidz dengan kategori Ghorib, Tajwid, Fashihah. Diikuti 134 siswa per gelombang.</p>
                </div>
                <div class="reveal reveal-delay-1 interactive-card rounded-2xl p-6 bg-white/5 border border-amber-500/15 text-center">
                    <div class="text-3xl font-extrabold text-amber-400 mb-2">Ummi</div>
                    <h4 class="font-bold text-white text-sm mb-1">Imtihan</h4>
                    <p class="text-xs text-[#8892A8] leading-relaxed">Tanya jawab Tartil, Fashihah, Ghorib, Tajwid &amp; hafalan, dipandu Ummi Foundation Surabaya.</p>
                </div>
                <div class="reveal reveal-delay-2 interactive-card rounded-2xl p-6 bg-white/5 border border-teal-600/15 text-center">
                    <div class="text-3xl font-extrabold text-teal-400 mb-2">Khotmul</div>
                    <h4 class="font-bold text-white text-sm mb-1">Khotmul Qur'an</h4>
                    <p class="text-xs text-[#8892A8] leading-relaxed">Khataman bersama dari Al-Fatihah sampai An-Naas, ditutup dengan doa Khotmul Qur'an.</p>
                </div>
            </div>
        </div>
    </section>

    {{-- ===== ALUR PPDB + WAWANCARA ===== --}}
    <section id="alur-jadwal" class="py-20 sm:py-28">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="reveal text-center max-w-3xl mx-auto mb-14">
                <span class="badge badge-primary mb-4">ALUR PPDB &amp; WAWANCARA</span>
                <h2 class="text-3xl sm:text-4xl font-extrabold text-white tracking-tight">Pendaftaran &amp; Wawancara <span class="text-gradient">100% Digital</span></h2>
                <p class="mt-4 text-[#8892A8] text-sm sm:text-base">Seluruh alur, dari registrasi akun hingga jadwal wawancara, dikelola oleh sistem aplikasi. Tidak ada map fisik.</p>
            </div>

            <div class="reveal flex justify-center mb-10">
                <div class="inline-flex p-1.5 rounded-2xl bg-white/5 border border-white/10 gap-2">
                    <button type="button" id="tabBtnUnggulan" onclick="switchAlurTab('unggulan')" class="px-5 sm:px-7 py-3 rounded-xl font-bold text-xs sm:text-sm bg-emerald-600 text-white transition-all cursor-pointer">Alur Unggulan</button>
                    <button type="button" id="tabBtnReguler" onclick="switchAlurTab('reguler')" class="px-5 sm:px-7 py-3 rounded-xl font-bold text-xs sm:text-sm text-[#8892A8] hover:text-white transition-all cursor-pointer">Alur Reguler</button>
                </div>
            </div>

            {{-- Unggulan --}}
            <div id="alurPanelUnggulan" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4">
                <div class="reveal interactive-card rounded-2xl p-5 border border-emerald-600/30 bg-emerald-600/[0.04]">
                    <div class="flex items-center justify-between mb-4"><span class="w-10 h-10 rounded-xl bg-gradient-to-br from-emerald-500 to-emerald-700 text-white font-extrabold flex items-center justify-center text-sm">01</span><span class="text-[11px] font-mono text-emerald-300">ONLINE</span></div>
                    <h4 class="font-bold text-white text-sm mb-1.5">Akun &amp; Biodata</h4>
                    <p class="text-xs text-[#8892A8] leading-relaxed">Registrasi NIK, pilih Program Unggulan, isi formulir siswa.</p>
                </div>
                <div class="reveal reveal-delay-1 interactive-card rounded-2xl p-5 border border-white/10">
                    <div class="flex items-center justify-between mb-4"><span class="w-10 h-10 rounded-xl bg-white/10 text-emerald-400 font-extrabold flex items-center justify-center text-sm">02</span><span class="text-[11px] font-mono text-amber-300">UPLOAD</span></div>
                    <h4 class="font-bold text-white text-sm mb-1.5">Dokumen Digital</h4>
                    <p class="text-xs text-[#8892A8] leading-relaxed">Scan Akta, KK, Surat TK/RA, Pas Foto, Piagam (maks. 5 MB/file).</p>
                </div>
                <div class="reveal reveal-delay-2 interactive-card rounded-2xl p-5 border border-white/10">
                    <div class="flex items-center justify-between mb-4"><span class="w-10 h-10 rounded-xl bg-white/10 text-emerald-400 font-extrabold flex items-center justify-center text-sm">03</span><span class="text-[11px] font-mono text-emerald-300">VERIFIKASI</span></div>
                    <h4 class="font-bold text-white text-sm mb-1.5">Validasi PTSP</h4>
                    <p class="text-xs text-[#8892A8] leading-relaxed">Verifikator memeriksa berkas (07.00-15.00 WIB). Kartu Peserta terbit.</p>
                </div>
                <div class="reveal reveal-delay-3 interactive-card rounded-2xl p-5 border border-white/10">
                    <div class="flex items-center justify-between mb-4"><span class="w-10 h-10 rounded-xl bg-white/10 text-emerald-400 font-extrabold flex items-center justify-center text-sm">04</span><span class="text-[11px] font-mono text-amber-300">WAWANCARA</span></div>
                    <h4 class="font-bold text-white text-sm mb-1.5">Pemetaan &amp; Tes</h4>
                    <p class="text-xs text-[#8892A8] leading-relaxed">Tes akademik, BTQ/Tahfidz, wawancara psikologi &amp; orang tua.</p>
                </div>
                <div class="reveal reveal-delay-4 interactive-card rounded-2xl p-5 border border-white/10 sm:col-span-2 lg:col-span-1">
                    <div class="flex items-center justify-between mb-4"><span class="w-10 h-10 rounded-xl bg-white/10 text-emerald-400 font-extrabold flex items-center justify-center text-sm">05</span><span class="text-[11px] font-mono text-emerald-300">HASIL</span></div>
                    <h4 class="font-bold text-white text-sm mb-1.5">Pengumuman</h4>
                    <p class="text-xs text-[#8892A8] leading-relaxed">Hasil real-time di dasbor, unduh bukti PDF ber-QR verifikasi.</p>
                </div>
            </div>

            {{-- Reguler --}}
            <div id="alurPanelReguler" class="hidden grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4">
                <div class="interactive-card rounded-2xl p-5 border border-teal-600/30 bg-teal-600/[0.04]">
                    <div class="flex items-center justify-between mb-4"><span class="w-10 h-10 rounded-xl bg-gradient-to-br from-teal-500 to-teal-700 text-white font-extrabold flex items-center justify-center text-sm">01</span><span class="text-[11px] font-mono text-teal-300">ONLINE</span></div>
                    <h4 class="font-bold text-white text-sm mb-1.5">Akun &amp; Biodata</h4>
                    <p class="text-xs text-[#8892A8] leading-relaxed">Registrasi NIK, pilih Program Reguler, lengkapi data siswa &amp; wali.</p>
                </div>
                <div class="interactive-card rounded-2xl p-5 border border-white/10">
                    <div class="flex items-center justify-between mb-4"><span class="w-10 h-10 rounded-xl bg-white/10 text-teal-400 font-extrabold flex items-center justify-center text-sm">02</span><span class="text-[11px] font-mono text-emerald-300">UPLOAD</span></div>
                    <h4 class="font-bold text-white text-sm mb-1.5">Dokumen Digital</h4>
                    <p class="text-xs text-[#8892A8] leading-relaxed">Upload scan Akta, KK, Surat TK/RA, Pas Foto langsung ke sistem.</p>
                </div>
                <div class="interactive-card rounded-2xl p-5 border border-white/10">
                    <div class="flex items-center justify-between mb-4"><span class="w-10 h-10 rounded-xl bg-white/10 text-teal-400 font-extrabold flex items-center justify-center text-sm">03</span><span class="text-[11px] font-mono text-teal-300">VERIFIKASI</span></div>
                    <h4 class="font-bold text-white text-sm mb-1.5">Validasi Usia</h4>
                    <p class="text-xs text-[#8892A8] leading-relaxed">Panitia memvalidasi usia &amp; dokumen (07.00-15.00 WIB).</p>
                </div>
                <div class="interactive-card rounded-2xl p-5 border border-white/10">
                    <div class="flex items-center justify-between mb-4"><span class="w-10 h-10 rounded-xl bg-white/10 text-teal-400 font-extrabold flex items-center justify-center text-sm">04</span><span class="text-[11px] font-mono text-amber-300">OBSERVASI</span></div>
                    <h4 class="font-bold text-white text-sm mb-1.5">Observasi &amp; Wawancara</h4>
                    <p class="text-xs text-[#8892A8] leading-relaxed">Observasi kesiapan belajar anak + wawancara orang tua/wali.</p>
                </div>
                <div class="interactive-card rounded-2xl p-5 border border-white/10 sm:col-span-2 lg:col-span-1">
                    <div class="flex items-center justify-between mb-4"><span class="w-10 h-10 rounded-xl bg-white/10 text-teal-400 font-extrabold flex items-center justify-center text-sm">05</span><span class="text-[11px] font-mono text-teal-300">HASIL</span></div>
                    <h4 class="font-bold text-white text-sm mb-1.5">Pengumuman</h4>
                    <p class="text-xs text-[#8892A8] leading-relaxed">Pantau pengumuman via aplikasi, unduh bukti pendaftaran ber-QR.</p>
                </div>
            </div>

            {{-- Tabel jadwal --}}
            <div class="reveal mt-12 rounded-3xl p-6 sm:p-10 bg-white/5 border border-white/10">
                <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 mb-6">
                    <h3 class="text-lg font-extrabold text-white">Jadwal Seleksi T.A. {{ $activePeriod->academic_year ?? '2026/2027' }}</h3>
                    <div class="inline-flex items-center gap-2 text-xs font-semibold text-emerald-400 bg-emerald-600/10 px-4 py-2 rounded-xl border border-emerald-600/20">
                        <span class="w-2 h-2 rounded-full bg-emerald-400"></span>
                        Verifikasi &amp; PTSP: 07.00-15.00 WIB
                    </div>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse min-w-[640px]">
                        <thead><tr class="border-b border-white/10 text-xs uppercase tracking-wider text-[#4A5378]">
                            <th class="py-3 px-4">Tahapan</th><th class="py-3 px-4">Unggulan</th><th class="py-3 px-4">Reguler</th><th class="py-3 px-4 text-right">Metode</th>
                        </tr></thead>
                        <tbody class="divide-y divide-white/5 text-sm">
                            <tr class="hover:bg-white/[0.02] transition-colors"><td class="py-3 px-4 font-semibold text-white">Akun &amp; Upload</td><td class="py-3 px-4 text-emerald-400">Periode Aktif</td><td class="py-3 px-4 text-teal-400">Periode Aktif</td><td class="py-3 px-4 text-right"><span class="badge badge-primary">Online</span></td></tr>
                            <tr class="hover:bg-white/[0.02] transition-colors"><td class="py-3 px-4 font-semibold text-white">Verifikasi Dokumen</td><td class="py-3 px-4 text-[#8892A8]">Sesuai Jadwal</td><td class="py-3 px-4 text-[#8892A8]">Sesuai Jadwal</td><td class="py-3 px-4 text-right"><span class="badge badge-info">07-15 WIB</span></td></tr>
                            <tr class="hover:bg-white/[0.02] transition-colors"><td class="py-3 px-4 font-semibold text-white">Wawancara/Observasi</td><td class="py-3 px-4 text-[#8892A8]">Kartu Peserta</td><td class="py-3 px-4 text-[#8892A8]">Kartu Peserta</td><td class="py-3 px-4 text-right"><span class="badge badge-gray">Hadir</span></td></tr>
                            <tr class="hover:bg-white/[0.02] transition-colors"><td class="py-3 px-4 font-semibold text-white">Wawancara Psikologi</td><td class="py-3 px-4 text-amber-400">Khusus Unggulan</td><td class="py-3 px-4 text-[#4A5378]">Tidak Wajib</td><td class="py-3 px-4 text-right"><span class="badge badge-accent">Unggulan</span></td></tr>
                            <tr class="hover:bg-white/[0.02] transition-colors"><td class="py-3 px-4 font-semibold text-white">Pengumuman &amp; Bukti PDF</td><td class="py-3 px-4 text-emerald-400">Batas Periode</td><td class="py-3 px-4 text-teal-400">Batas Periode</td><td class="py-3 px-4 text-right"><span class="badge badge-primary">App + PTSP</span></td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </section>

    {{-- ===== LOKASI & PTSP ===== --}}
    <section id="lokasi" class="py-20 sm:py-28 border-t border-white/5 bg-white/[0.02]">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="reveal text-center max-w-3xl mx-auto mb-12">
                <span class="badge badge-accent mb-4">LOKET PTSP</span>
                <h2 class="text-3xl sm:text-4xl font-extrabold text-white tracking-tight">Lokasi &amp; <span class="text-gradient">Layanan PTSP</span></h2>
            </div>
            <div class="grid md:grid-cols-3 gap-6">
                <div class="reveal interactive-card rounded-3xl p-6 border border-emerald-600/20 space-y-3">
                    <span class="badge badge-secondary">KAMPUS UTAMA</span>
                    <h3 class="text-lg font-extrabold text-white">Jl. Sitinggil No. 3</h3>
                    <p class="text-sm text-[#8892A8] leading-relaxed">Kel. Demangan, Kec. Taman, Kota Madiun, Jawa Timur 63136.</p>
                    <p class="text-xs text-[#4A5378]">Pusat PTSP, helpdesk PPDB, mushalla, perpustakaan, lab komputer.</p>
                </div>
                <div class="reveal reveal-delay-1 interactive-card rounded-3xl p-6 border border-teal-600/20 space-y-3">
                    <span class="badge badge-primary">KAMPUS 2</span>
                    <h3 class="text-lg font-extrabold text-white">Jl. Kapten Tendean</h3>
                    <p class="text-sm text-[#8892A8] leading-relaxed">Kel. Demangan, Kec. Taman, Kota Madiun, Jawa Timur.</p>
                    <p class="text-xs text-[#4A5378]">Gedung pembelajaran terpadu, pengembangan bakat siswa.</p>
                </div>
                <div class="reveal reveal-delay-2 interactive-card rounded-3xl p-6 border border-amber-500/20 space-y-3">
                    <span class="badge badge-accent">KONTAK</span>
                    <h3 class="text-lg font-extrabold text-white font-mono">07.00 - 15.00 WIB</h3>
                    <ul class="space-y-1.5 text-sm text-[#8892A8]">
                        <li><strong class="text-white">Telp:</strong> (0351) 462046</li>
                        <li><strong class="text-white">WA:</strong> 0856-4567-4020</li>
                        <li><strong class="text-white">Email:</strong> min1kotamadiun@gmail.com</li>
                        <li><strong class="text-white">Web:</strong> min1kotamadiun.sch.id</li>
                    </ul>
                    <p class="text-xs text-[#4A5378]">Senin - Jumat. Pendaftaran online 24 jam.</p>
                </div>
            </div>

            {{-- FAQ --}}
            <div id="faq" class="mt-16">
                <div class="reveal text-center mb-8">
                    <h3 class="text-2xl sm:text-3xl font-extrabold text-white tracking-tight">FAQ</h3>
                </div>
                <div class="max-w-3xl mx-auto space-y-3">
                    <div class="reveal rounded-2xl overflow-hidden border border-white/10 bg-white/5">
                        <button type="button" onclick="toggleFaq(1)" class="w-full px-5 py-4 text-left flex items-center justify-between gap-4 cursor-pointer">
                            <span class="font-bold text-white text-sm">Apakah perlu map fisik?</span>
                            <span id="faq-icon-1" class="text-emerald-400 font-bold text-lg transition-transform rotate-180" aria-hidden="true">&#9662;</span>
                        </button>
                        <div id="faq-body-1" class="px-5 pb-4 text-sm text-[#8892A8] border-t border-white/5 pt-3"><strong class="text-white">Tidak.</strong> 100% paperless. Upload scan/foto langsung di aplikasi.</div>
                    </div>
                    <div class="reveal reveal-delay-1 rounded-2xl overflow-hidden border border-white/10 bg-white/5">
                        <button type="button" onclick="toggleFaq(2)" class="w-full px-5 py-4 text-left flex items-center justify-between gap-4 cursor-pointer">
                            <span class="font-bold text-white text-sm">Dokumen yang wajib disiapkan?</span>
                            <span id="faq-icon-2" class="text-emerald-400 font-bold text-lg transition-transform" aria-hidden="true">&#9662;</span>
                        </button>
                        <div id="faq-body-2" class="hidden px-5 pb-4 text-sm text-[#8892A8] border-t border-white/5 pt-3">Akta Kelahiran, KK, Surat Keterangan Aktif TK/RA/BA, Pas Foto. Piagam prestasi opsional untuk Unggulan. Format PDF/JPG/PNG maks. 5 MB.</div>
                    </div>
                    <div class="reveal reveal-delay-2 rounded-2xl overflow-hidden border border-white/10 bg-white/5">
                        <button type="button" onclick="toggleFaq(3)" class="w-full px-5 py-4 text-left flex items-center justify-between gap-4 cursor-pointer">
                            <span class="font-bold text-white text-sm">Bedanya Unggulan dan Reguler?</span>
                            <span id="faq-icon-3" class="text-emerald-400 font-bold text-lg transition-transform" aria-hidden="true">&#9662;</span>
                        </button>
                        <div id="faq-body-3" class="hidden px-5 pb-4 text-sm text-[#8892A8] border-t border-white/5 pt-3"><strong class="text-emerald-400">Unggulan:</strong> Kurikulum Plus (Tahfidz, Sains, B. Inggris, Musik, Smart Classroom) + wawancara psikologi. <strong class="text-teal-400">Reguler:</strong> Kurikulum nasional + Kemenag, pembiasaan ibadah, tahfidz Juz 30, tanpa tes psikologi.</div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    {{-- ===== FOOTER ===== --}}
    <footer class="border-t border-white/5 bg-[#040806] pt-14 pb-10">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="grid md:grid-cols-2 lg:grid-cols-4 gap-10 pb-10 border-b border-white/5">
                <div class="space-y-4 lg:col-span-2">
                    <div class="flex items-center gap-3.5">
                        <div class="w-11 h-11 rounded-xl bg-white/5 border border-white/10 p-1 shrink-0">
                            <img src="{{ asset('images/logo-minsatama.png') }}" alt="Logo MIN 1 Kota Madiun" class="w-full h-full object-contain" width="36" height="36">
                        </div>
                        <div>
                            <div class="font-extrabold text-white text-lg">MIN 1 Kota Madiun</div>
                            <p class="text-xs text-emerald-400 font-mono">NPSN: 60720864 &bull; Akreditasi A &bull; Kemenag RI</p>
                        </div>
                    </div>
                    <p class="text-sm text-[#8892A8] max-w-md leading-relaxed">Madrasah Ibtidaiyah Negeri berdiri 1948. Mencetak generasi Qur'ani, cerdas, dan berwawasan digital melalui Program Unggulan &amp; Reguler.</p>
                </div>
                <div>
                    <h5 class="font-bold text-white text-xs uppercase tracking-wider mb-4">Navigasi</h5>
                    <ul class="space-y-2 text-sm text-[#8892A8]">
                        <li><a href="#beranda" class="hover:text-white transition-colors">Beranda</a></li>
                        <li><a href="#profil" class="hover:text-white transition-colors">Profil</a></li>
                        <li><a href="#program" class="hover:text-white transition-colors">Program Kelas</a></li>
                        <li><a href="#digital" class="hover:text-white transition-colors">Ekosistem Digital</a></li>
                        <li><a href="#quran" class="hover:text-white transition-colors">Al-Qur'an Center</a></li>
                        <li><a href="#alur-jadwal" class="hover:text-white transition-colors">Alur PPDB</a></li>
                    </ul>
                </div>
                <div>
                    <h5 class="font-bold text-white text-xs uppercase tracking-wider mb-4">Kontak PTSP</h5>
                    <ul class="space-y-2 text-xs text-[#8892A8]">
                        <li><strong class="text-white">Kampus:</strong> Jl. Sitinggil No. 3, Demangan, Madiun</li>
                        <li><strong class="text-white">Telp/WA:</strong> (0351) 462046 / 0856-4567-4020</li>
                        <li><strong class="text-white">Email:</strong> min1kotamadiun@gmail.com</li>
                        <li class="text-emerald-400 font-semibold font-mono">PTSP: 07.00 - 15.00 WIB</li>
                    </ul>
                </div>
            </div>
            <div class="pt-7 flex flex-col sm:flex-row items-center justify-between gap-4 text-xs text-[#4A5378]">
                <p>&copy; {{ date('Y') }} MIN 1 Kota Madiun (MINSATAMA). Kementerian Agama RI.</p>
                <p class="font-mono">PPDB DIGITAL &bull; {{ $activePeriod->academic_year ?? '2026/2027' }}</p>
            </div>
        </div>
    </footer>

    {{-- ===== MODAL: GERBANG PORTAL ===== --}}
    <div id="portalModal" class="fixed inset-0 z-50 hidden items-center justify-center p-4 bg-black/80 backdrop-blur-md">
        <div class="glass w-full max-w-lg rounded-3xl border border-emerald-600/30 shadow-2xl overflow-hidden">
            <div class="px-6 py-5 border-b border-white/10 flex items-center justify-between bg-emerald-600/10">
                <div class="flex items-center gap-3">
                    <div class="w-9 h-9 rounded-xl bg-white/5 border border-white/10 p-1 shrink-0">
                        <img src="{{ asset('images/logo-minsatama.png') }}" alt="Logo" class="w-full h-full object-contain" width="28" height="28">
                    </div>
                    <div>
                        <h3 class="font-bold text-white text-base sm:text-lg">Gerbang Aplikasi PPDB</h3>
                        <p class="text-xs text-[#8892A8]">100% Digital &bull; TA {{ $activePeriod->academic_year ?? '2026/2027' }}</p>
                    </div>
                </div>
                <button type="button" onclick="closePortalModal()" aria-label="Tutup" class="w-8 h-8 rounded-lg bg-white/5 hover:bg-white/10 text-[#8892A8] flex items-center justify-center font-bold cursor-pointer">&#10005;</button>
            </div>
            <div class="p-6 space-y-5">
                <div class="rounded-2xl p-4 bg-emerald-600/10 border border-emerald-600/30">
                    <div class="flex items-center justify-between gap-2 mb-2">
                        <span class="text-xs font-bold uppercase tracking-wider text-emerald-400">Pilihan Program</span>
                        <span id="modalSelectedProgramBadge" class="px-3 py-0.5 rounded-full text-xs font-bold bg-emerald-600 text-white font-mono">Unggulan / Reguler</span>
                    </div>
                    <p class="text-xs text-[#8892A8] leading-relaxed">Pengisian formulir, upload dokumen, pemantauan status, dan unduh Kartu Peserta semua dilakukan di Sistem Aplikasi PPDB.</p>
                </div>
                <div class="space-y-2 text-xs text-[#8892A8]">
                    <p class="font-bold uppercase tracking-wider text-white">Persiapan:</p>
                    <div class="p-3 rounded-xl bg-white/5 border border-white/10"><strong class="text-emerald-400">1.</strong> NIK Calon Siswa (16 digit) + nomor WhatsApp aktif untuk OTP.</div>
                    <div class="p-3 rounded-xl bg-white/5 border border-white/10"><strong class="text-amber-400">2.</strong> Scan Akta, KK, Surat TK/RA, Pas Foto (maks. 5 MB).</div>
                    <div class="p-3 rounded-xl bg-white/5 border border-white/10"><strong class="text-teal-400">3.</strong> Verifikasi PTSP <strong class="text-white">07.00-15.00 WIB</strong> setiap hari kerja.</div>
                </div>
                <div class="pt-2 flex flex-col sm:flex-row justify-end gap-3">
                    <a href="{{ route('login') }}" class="btn btn-outline w-full sm:w-auto text-center">Sudah Punya Akun?</a>
                    <a href="{{ route('register') }}" class="btn btn-accent w-full sm:w-auto text-center">Daftar Akun Baru</a>
                </div>
            </div>
        </div>
    </div>

    {{-- ===== MODAL: CHECKLIST DOKUMEN ===== --}}
    <div id="docModal" class="fixed inset-0 z-50 hidden items-center justify-center p-4 bg-black/80 backdrop-blur-md">
        <div class="glass w-full max-w-lg rounded-3xl border border-amber-500/30 shadow-2xl overflow-hidden">
            <div class="px-6 py-5 border-b border-white/10 flex items-center justify-between bg-amber-500/10">
                <h3 class="font-bold text-white text-base sm:text-lg">Checklist Dokumen Digital</h3>
                <button type="button" onclick="closeDocModal()" aria-label="Tutup" class="w-8 h-8 rounded-lg bg-white/5 hover:bg-white/10 text-[#8892A8] flex items-center justify-center font-bold cursor-pointer">&#10005;</button>
            </div>
            <div class="p-6 space-y-4">
                <div class="rounded-2xl bg-white/5 border border-white/10 p-4 space-y-3 text-xs">
                    <div class="flex items-center justify-between border-b border-white/10 pb-2.5">
                        <span class="font-bold text-white uppercase tracking-wider">Dokumen Wajib</span>
                        <span class="px-2 py-0.5 rounded bg-amber-500/15 text-amber-400 font-mono">PDF/JPG/PNG</span>
                    </div>
                    <div class="flex items-center justify-between text-[#E8F0EC]"><span>&#10003; Akta Kelahiran</span><span class="text-emerald-400">Wajib</span></div>
                    <div class="flex items-center justify-between text-[#E8F0EC]"><span>&#10003; Kartu Keluarga (KK)</span><span class="text-emerald-400">Wajib</span></div>
                    <div class="flex items-center justify-between text-[#E8F0EC]"><span>&#10003; Surat Ket. Aktif TK/RA/BA</span><span class="text-emerald-400">Wajib</span></div>
                    <div class="flex items-center justify-between text-[#E8F0EC]"><span>&#10003; Pas Foto 3x4</span><span class="text-emerald-400">Wajib</span></div>
                    <div class="flex items-center justify-between text-amber-300 pt-2 border-t border-white/10"><span>&#9733; Piagam/Tahfidz</span><span class="text-amber-400">Opsional Unggulan</span></div>
                </div>
                <div class="flex justify-end gap-3">
                    <button type="button" onclick="closeDocModal()" class="btn btn-ghost">Tutup</button>
                    <button type="button" onclick="closeDocModal(); openPortalModal('PPDB')" class="btn btn-accent">Buka Aplikasi</button>
                </div>
            </div>
        </div>
    </div>

    {{-- ===== JS ===== --}}
    <script>
        // Mobile nav
        function toggleMobileMenu() {
            const m = document.getElementById('mobileMenu');
            if (m) { m.classList.toggle('hidden'); document.getElementById('mobileMenuBtn')?.setAttribute('aria-expanded', String(!m.classList.contains('hidden'))); }
        }

        // Countdown
        function updateCountdown() {
            const t = @json($activePeriod?->end_date?->format('Y-m-d\\TH:i:sP'));
            if (!t) return;
            const d = Math.max(0, new Date(t).getTime() - Date.now());
            const dy = Math.floor(d / 86400000);
            const h = Math.floor((d % 86400000) / 3600000);
            const m = Math.floor((d % 3600000) / 60000);
            const s = Math.floor((d % 60000) / 1000);
            const set = (id, v) => { const e = document.getElementById(id); if (e) e.textContent = String(v).padStart(2, '0'); };
            set('cd-days', dy); set('cd-hours', h); set('cd-minutes', m); set('cd-seconds', s);
        }
        updateCountdown(); setInterval(updateCountdown, 1000);

        // Tab switcher
        function switchAlurTab(j) {
            const bU = document.getElementById('tabBtnUnggulan'), bR = document.getElementById('tabBtnReguler');
            const pU = document.getElementById('alurPanelUnggulan'), pR = document.getElementById('alurPanelReguler');
            if (!bU || !bR || !pU || !pR) return;
            if (j === 'unggulan') {
                bU.className = 'px-5 sm:px-7 py-3 rounded-xl font-bold text-xs sm:text-sm bg-emerald-600 text-white transition-all cursor-pointer';
                bR.className = 'px-5 sm:px-7 py-3 rounded-xl font-bold text-xs sm:text-sm text-[#8892A8] hover:text-white transition-all cursor-pointer';
                pU.classList.remove('hidden'); pU.classList.add('grid'); pR.classList.add('hidden'); pR.classList.remove('grid');
            } else {
                bR.className = 'px-5 sm:px-7 py-3 rounded-xl font-bold text-xs sm:text-sm bg-teal-600 text-white transition-all cursor-pointer';
                bU.className = 'px-5 sm:px-7 py-3 rounded-xl font-bold text-xs sm:text-sm text-[#8892A8] hover:text-white transition-all cursor-pointer';
                pR.classList.remove('hidden'); pR.classList.add('grid'); pU.classList.add('hidden'); pU.classList.remove('grid');
            }
        }

        // FAQ
        function toggleFaq(i) {
            const b = document.getElementById(`faq-body-${i}`), ic = document.getElementById(`faq-icon-${i}`);
            if (!b || !ic) return;
            b.classList.contains('hidden') ? (b.classList.remove('hidden'), ic.classList.add('rotate-180')) : (b.classList.add('hidden'), ic.classList.remove('rotate-180'));
        }

        // Modals
        const pm = document.getElementById('portalModal'), dm = document.getElementById('docModal');
        function openPortalModal(l) { const b = document.getElementById('modalSelectedProgramBadge'); if (b && l) b.textContent = l; if (pm) { pm.classList.remove('hidden'); pm.classList.add('flex'); } }
        function closePortalModal() { if (pm) { pm.classList.add('hidden'); pm.classList.remove('flex'); } }
        function openDocModal() { if (dm) { dm.classList.remove('hidden'); dm.classList.add('flex'); } }
        function closeDocModal() { if (dm) { dm.classList.add('hidden'); dm.classList.remove('flex'); } }
        window.addEventListener('click', e => { if (e.target === pm) closePortalModal(); if (e.target === dm) closeDocModal(); });
        document.addEventListener('keydown', e => { if (e.key === 'Escape') { closePortalModal(); closeDocModal(); } });

        // Scroll reveal + counter + progress bar
        (function() {
            const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            const reveals = document.querySelectorAll('.reveal');
            const counters = document.querySelectorAll('.count-up[data-count]');

            if (reduced) {
                reveals.forEach(el => el.classList.add('revealed'));
                counters.forEach(el => { const t = el.getAttribute('data-count'); if (t) el.textContent = Number(t).toLocaleString('id-ID'); });
                return;
            }

            // Scroll progress
            const prog = document.getElementById('scrollProgress');
            window.addEventListener('scroll', () => {
                const h = document.documentElement.scrollHeight - window.innerHeight;
                if (prog && h > 0) prog.style.width = (window.scrollY / h * 100) + '%';
            }, { passive: true });

            // Reveal observer
            const ro = new IntersectionObserver(entries => {
                entries.forEach(e => { if (e.isIntersecting) { e.target.classList.add('revealed'); ro.unobserve(e.target); } });
            }, { threshold: 0.1, rootMargin: '0px 0px -40px 0px' });
            reveals.forEach(el => ro.observe(el));

            // Counter observer
            const animateCount = (el) => {
                const target = parseInt(el.getAttribute('data-count'));
                const dur = 2000;
                const start = performance.now();
                const step = (now) => {
                    const p = Math.min((now - start) / dur, 1);
                    const eased = 1 - Math.pow(1 - p, 3);
                    el.textContent = Math.floor(eased * target).toLocaleString('id-ID');
                    if (p < 1) requestAnimationFrame(step);
                    else el.textContent = target.toLocaleString('id-ID');
                };
                requestAnimationFrame(step);
            };
            const co = new IntersectionObserver(entries => {
                entries.forEach(e => { if (e.isIntersecting) { animateCount(e.target); co.unobserve(e.target); } });
            }, { threshold: 0.5 });
            counters.forEach(el => co.observe(el));
        })();
    </script>
</body>
</html>
