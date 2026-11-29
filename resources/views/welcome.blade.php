<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="scroll-smooth">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="description" content="Portal Resmi PPDB MIN 1 Kota Madiun (MINSATAMA) Tahun Ajaran {{ $activePeriod->academic_year ?? '2026/2027' }}. Sistem pendaftaran mandiri digital paperless Kelas Unggulan & Reguler.">

    <title>PPDB {{ $activePeriod->academic_year ?? '2026/2027' }} | MIN 1 Kota Madiun (MINSATAMA)</title>

    <link rel="icon" type="image/png" href="{{ asset('images/logo-minsatama.png') }}">
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-[#0A0E1A] text-[#F0F4F8] antialiased min-h-screen overflow-x-hidden font-sans mesh-bg noise-overlay">

    {{-- Ambient gradient orbs (decorative, respects reduced-motion) --}}
    <div class="fixed inset-0 pointer-events-none overflow-hidden -z-10" aria-hidden="true">
        <div class="absolute -top-40 -left-32 w-[32rem] h-[32rem] rounded-full bg-primary-600/8 blur-[120px]"></div>
        <div class="absolute top-1/3 -right-40 w-[36rem] h-[36rem] rounded-full bg-accent-500/5 blur-[140px]"></div>
        <div class="absolute bottom-0 left-1/4 w-[28rem] h-[28rem] rounded-full bg-secondary-600/5 blur-[120px]"></div>
    </div>

    {{-- ===== NAVBAR ===== --}}
    <header class="glass sticky top-0 z-50 border-b border-white/5">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex items-center justify-between h-16 sm:h-20 gap-3">
                <a href="#beranda" class="flex items-center gap-3 group select-none">
                    <div class="w-10 h-10 sm:w-11 sm:h-11 rounded-xl bg-white/5 border border-white/10 p-1 flex items-center justify-center shrink-0 group-hover:scale-105 transition-transform">
                        <img src="{{ asset('images/logo-minsatama.png') }}" alt="Logo MIN 1 Kota Madiun" class="w-full h-full object-contain" width="36" height="36" loading="eager">
                    </div>
                    <div>
                        <span class="text-[10px] sm:text-[11px] uppercase tracking-wider font-bold text-secondary-400 block leading-tight">Kementerian Agama RI</span>
                        <span class="text-sm sm:text-base font-extrabold text-white tracking-tight group-hover:text-primary-400 transition-colors block leading-tight">MIN 1 Kota Madiun</span>
                    </div>
                </a>
                <nav class="hidden lg:flex items-center gap-7 text-sm font-semibold text-[#8892A8]" aria-label="Navigasi Utama">
                    <a href="#beranda" class="hover:text-white transition-colors">Beranda</a>
                    <a href="#program" class="hover:text-white transition-colors">Program Kelas</a>
                    <a href="#alur-jadwal" class="hover:text-white transition-colors">Alur &amp; Jadwal</a>
                    <a href="#lokasi" class="hover:text-white transition-colors">Lokasi &amp; PTSP</a>
                    <a href="#faq" class="hover:text-white transition-colors">FAQ</a>
                </nav>
                <div class="hidden sm:flex items-center gap-3">
                    @auth
                        @if (auth()->user()->isAdmin())
                            <a href="{{ route('admin.dashboard') }}" class="px-4 py-2.5 rounded-xl text-xs font-bold bg-white/5 text-primary-400 hover:bg-white/10 border border-white/10 transition-all">Panel Admin</a>
                        @else
                            <a href="{{ route('applicant.dashboard') }}" class="px-4 py-2.5 rounded-xl text-xs font-bold bg-primary-600 hover:bg-primary-500 text-white transition-all shadow-lg shadow-primary-600/20">Portal Pendaftar</a>
                        @endif
                        <form method="POST" action="{{ auth()->user()->isAdmin() ? route('admin.logout') : route('logout') }}" class="inline">
                            @csrf
                            <button type="submit" class="px-3 py-2.5 rounded-xl text-xs font-semibold text-[#8892A8] hover:text-red-400 transition">Keluar</button>
                        </form>
                    @else
                        <a href="{{ route('login') }}" class="px-4 py-2.5 rounded-xl text-xs font-bold text-[#8892A8] hover:text-white hover:bg-white/5 transition">Masuk NIK</a>
                        <a href="{{ route('register') }}" class="px-5 py-2.5 rounded-xl text-xs font-bold text-[#0A0E1A] bg-accent-500 hover:bg-accent-400 shadow-lg shadow-accent-500/20 transition-all active:scale-95">Daftar PPDB</a>
                    @endauth
                </div>
                <button type="button" id="mobileMenuBtn" onclick="toggleMobileMenu()" aria-label="Buka Menu" aria-expanded="false" class="lg:hidden p-2.5 rounded-xl bg-white/5 border border-white/10 text-white cursor-pointer">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/></svg>
                </button>
            </div>
        </div>
        <div id="mobileMenu" class="hidden lg:hidden border-t border-white/5 bg-[#0A0E1A]/95 backdrop-blur-xl px-4 pt-3 pb-6 space-y-1">
            <a href="#beranda" onclick="toggleMobileMenu()" class="block px-4 py-3 rounded-xl text-sm font-semibold text-[#8892A8] hover:text-white hover:bg-white/5 transition">Beranda</a>
            <a href="#program" onclick="toggleMobileMenu()" class="block px-4 py-3 rounded-xl text-sm font-semibold text-[#8892A8] hover:text-white hover:bg-white/5 transition">Program Kelas</a>
            <a href="#alur-jadwal" onclick="toggleMobileMenu()" class="block px-4 py-3 rounded-xl text-sm font-semibold text-[#8892A8] hover:text-white hover:bg-white/5 transition">Alur &amp; Jadwal</a>
            <a href="#lokasi" onclick="toggleMobileMenu()" class="block px-4 py-3 rounded-xl text-sm font-semibold text-[#8892A8] hover:text-white hover:bg-white/5 transition">Lokasi &amp; PTSP</a>
            <a href="#faq" onclick="toggleMobileMenu()" class="block px-4 py-3 rounded-xl text-sm font-semibold text-[#8892A8] hover:text-white hover:bg-white/5 transition">FAQ</a>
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
    <section id="beranda" class="relative pt-24 pb-20 sm:pt-32 sm:pb-28 lg:pt-40 lg:pb-36">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="text-center max-w-4xl mx-auto">
                <div class="reveal inline-flex items-center gap-2 px-4 py-2 rounded-full bg-white/5 border border-white/10 text-xs font-bold tracking-wide text-primary-400 mb-8">
                    <span class="w-2 h-2 rounded-full bg-primary-400 pulse-glow"></span>
                    PPDB {{ $activePeriod->academic_year ?? '2026/2027' }} &bull; 100% Paperless &bull; PTSP 07.00 - 15.00 WIB
                </div>
                <h1 class="reveal reveal-delay-1 text-4xl sm:text-5xl lg:text-7xl font-extrabold tracking-tight leading-[1.05] text-white">
                    Mencetak Generasi<br>
                    <span class="text-gradient">Qur'ani, Cerdas</span><br>
                    &amp; Digital.
                </h1>
                <p class="reveal reveal-delay-2 mt-8 text-base sm:text-lg text-[#8892A8] max-w-2xl mx-auto leading-relaxed">
                    Portal Informasi Resmi Penerimaan Peserta Didik Baru (PPDB) <strong class="text-white font-semibold">MIN 1 Kota Madiun (MINSATAMA)</strong>. Seluruh pendaftaran dan unggah dokumen kini berjalan <strong class="text-primary-400 font-semibold">100% digital tanpa map fisik</strong> untuk Program Unggulan maupun Reguler.
                </p>

                @if ($activePeriod?->end_date)
                <div class="reveal reveal-delay-3 mt-10 max-w-lg mx-auto">
                    <div class="flex items-center justify-between text-xs text-[#4A5378] mb-3 px-1">
                        <span class="uppercase tracking-wider font-semibold text-accent-400">Target Pelayanan PPDB</span>
                        <span class="font-mono text-[#8892A8]">{{ $activePeriod->end_date->translatedFormat('d M Y') }}</span>
                    </div>
                    <div class="grid grid-cols-4 gap-2 sm:gap-3">
                        <div class="rounded-2xl p-3 sm:p-4 text-center bg-white/5 border border-primary-600/20">
                            <div id="cd-days" class="font-mono text-2xl sm:text-3xl font-bold text-primary-400 count-up">00</div>
                            <div class="text-[10px] uppercase tracking-wider text-[#4A5378] mt-0.5">Hari</div>
                        </div>
                        <div class="rounded-2xl p-3 sm:p-4 text-center bg-white/5 border border-accent-500/20">
                            <div id="cd-hours" class="font-mono text-2xl sm:text-3xl font-bold text-accent-400 count-up">00</div>
                            <div class="text-[10px] uppercase tracking-wider text-[#4A5378] mt-0.5">Jam</div>
                        </div>
                        <div class="rounded-2xl p-3 sm:p-4 text-center bg-white/5 border border-primary-600/20">
                            <div id="cd-minutes" class="font-mono text-2xl sm:text-3xl font-bold text-primary-400 count-up">00</div>
                            <div class="text-[10px] uppercase tracking-wider text-[#4A5378] mt-0.5">Menit</div>
                        </div>
                        <div class="rounded-2xl p-3 sm:p-4 text-center bg-white/5 border border-accent-500/20">
                            <div id="cd-seconds" class="font-mono text-2xl sm:text-3xl font-bold text-accent-400 count-up">00</div>
                            <div class="text-[10px] uppercase tracking-wider text-[#4A5378] mt-0.5">Detik</div>
                        </div>
                    </div>
                </div>
                @endif

                <div class="reveal reveal-delay-4 mt-10 flex flex-col sm:flex-row items-center justify-center gap-4">
                    @auth
                        <a href="{{ route('applicant.dashboard') }}" class="btn btn-primary btn-lg w-full sm:w-auto">
                            <span>Buka Dasbor Pendaftar</span>
                            <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M14 5l7 7m0 0l-7 7m7-7H3"/></svg>
                        </a>
                    @else
                        <a href="{{ route('register') }}" class="btn btn-accent btn-lg w-full sm:w-auto">
                            <span>Akses Aplikasi PPDB</span>
                            <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M14 5l7 7m0 0l-7 7m7-7H3"/></svg>
                        </a>
                    @endauth
                    <button type="button" onclick="openDocModal()" class="btn btn-outline btn-lg w-full sm:w-auto">Checklist Dokumen</button>
                </div>
            </div>

            {{-- Stats --}}
            <div class="reveal reveal-delay-5 mt-20 grid grid-cols-2 lg:grid-cols-4 gap-4">
                <div class="interactive-card rounded-2xl p-5 bg-white/5 border border-white/10 text-center">
                    <div class="text-2xl sm:text-3xl font-extrabold text-primary-400">100%</div>
                    <div class="text-xs sm:text-sm font-semibold text-white mt-1">Pendaftaran Digital</div>
                    <p class="text-[11px] text-[#4A5378] mt-1">Tanpa map fisik, unggah scan langsung di aplikasi.</p>
                </div>
                <div class="interactive-card rounded-2xl p-5 bg-white/5 border border-white/10 text-center">
                    <div class="text-2xl sm:text-3xl font-extrabold text-accent-400">2 Jalur</div>
                    <div class="text-xs sm:text-sm font-semibold text-white mt-1">Unggulan &amp; Reguler</div>
                    <p class="text-[11px] text-[#4A5378] mt-1">Pilihan program sesuai potensi &amp; minat anak.</p>
                </div>
                <div class="interactive-card rounded-2xl p-5 bg-white/5 border border-white/10 text-center">
                    <div class="text-2xl sm:text-3xl font-extrabold text-secondary-400">Akreditasi A</div>
                    <div class="text-xs sm:text-sm font-semibold text-white mt-1">Madrasah Unggulan</div>
                    <p class="text-[11px] text-[#4A5378] mt-1">Kurikulum nasional, Kemenag RI, Tahfidz &amp; sains.</p>
                </div>
                <div class="interactive-card rounded-2xl p-5 bg-white/5 border border-white/10 text-center">
                    <div class="text-2xl sm:text-3xl font-extrabold text-primary-400 font-mono">07-15</div>
                    <div class="text-xs sm:text-sm font-semibold text-white mt-1">Layanan PTSP</div>
                    <p class="text-[11px] text-[#4A5378] mt-1">Verifikasi &amp; konsultasi setiap hari kerja (WIB).</p>
                </div>
            </div>
        </div>
    </section>

    {{-- ===== PROGRAM KELAS ===== --}}
    <section id="program" class="py-20 sm:py-28 border-t border-white/5">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="reveal text-center max-w-3xl mx-auto mb-14">
                <h2 class="text-3xl sm:text-4xl font-extrabold text-white tracking-tight">2 Jalur Penerimaan: <span class="text-gradient">Unggulan &amp; Reguler</span></h2>
                <p class="mt-4 text-[#8892A8] text-sm sm:text-base">MIN 1 Kota Madiun membuka dua pilihan program kelas dengan ekosistem pembelajaran modern. Keduanya menggunakan pendaftaran berbasis aplikasi tanpa pengumpulan map fisik.</p>
            </div>
            <div class="grid lg:grid-cols-2 gap-6 lg:gap-8">
                {{-- Unggulan --}}
                <div class="reveal interactive-card rounded-3xl p-7 sm:p-9 bg-white/5 border-t-2 border-t-primary-600 relative overflow-hidden">
                    <div class="absolute -right-12 -top-12 w-40 h-40 bg-primary-600/10 rounded-full blur-2xl pointer-events-none" aria-hidden="true"></div>
                    <div class="relative">
                        <div class="flex flex-wrap items-center gap-2 mb-5">
                            <span class="badge badge-primary">PROGRAM UNGGULAN</span>
                            <span class="badge badge-gray">100% Paperless</span>
                        </div>
                        <h3 class="text-2xl sm:text-3xl font-extrabold text-white mb-3">Kelas Unggulan <span class="text-primary-400">(Tahfidz &amp; Sains)</span></h3>
                        <p class="text-sm text-[#8892A8] mb-6 leading-relaxed">Memadukan Kurikulum Nasional &amp; Kementerian Agama RI dengan Kurikulum PLUS berbasis Self Activities Learning (SAL), Ruang Kelas Ber-AC &amp; Smart Classroom, Homeroom Teacher &amp; Guru Pendamping, serta Outing Class tematik.</p>
                        <div class="rounded-2xl p-4 sm:p-5 bg-[#0A0E1A]/80 border border-primary-600/20 mb-6">
                            <p class="text-xs font-bold uppercase tracking-wider text-primary-400 mb-3">Muatan Intensif Kurikulum Plus:</p>
                            <div class="grid sm:grid-cols-2 gap-2.5 text-xs text-[#F0F4F8]">
                                <div class="flex items-center gap-2"><span class="w-2 h-2 rounded-full bg-primary-400 shrink-0"></span><span>Tartil &amp; Turjuman Al-Qur'an (8 JP/pekan)</span></div>
                                <div class="flex items-center gap-2"><span class="w-2 h-2 rounded-full bg-primary-400 shrink-0"></span><span>Tahfidzul Qur'an Intensif (3 JP/pekan)</span></div>
                                <div class="flex items-center gap-2"><span class="w-2 h-2 rounded-full bg-accent-400 shrink-0"></span><span>Bahasa Inggris Komunikatif (4 JP/pekan)</span></div>
                                <div class="flex items-center gap-2"><span class="w-2 h-2 rounded-full bg-accent-400 shrink-0"></span><span>Olimpiade IPA &amp; Matematika (4 JP/pekan)</span></div>
                                <div class="flex items-center gap-2 sm:col-span-2"><span class="w-2 h-2 rounded-full bg-secondary-400 shrink-0"></span><span>Musical Class, E-Learning Saintifik &amp; Smart Classroom</span></div>
                            </div>
                        </div>
                        <div class="space-y-2.5 text-xs text-[#8892A8] mb-8">
                            <p class="font-bold text-white uppercase tracking-wider">Ketentuan &amp; Tahapan Seleksi:</p>
                            <div class="flex items-start gap-2.5"><span class="text-primary-400 font-bold mt-0.5">&#10003;</span><span>Membuat akun &amp; melengkapi biodata pada Aplikasi PPDB tanpa pengumpulan map fisik.</span></div>
                            <div class="flex items-start gap-2.5"><span class="text-primary-400 font-bold mt-0.5">&#10003;</span><span>Mengunggah file scan/foto dokumen (Akta Kelahiran, KK, Surat Ket. Aktif TK/RA, Pas Foto, Piagam Prestasi jika ada).</span></div>
                            <div class="flex items-start gap-2.5"><span class="text-primary-400 font-bold mt-0.5">&#10003;</span><span>Mengikuti Tes Pemetaan Akademik, BTQ/Tahfidz, Wawancara Orang Tua/Wali, serta Wawancara Psikologi khusus kelas unggulan.</span></div>
                        </div>
                        <button type="button" onclick="openPortalModal('Program Kelas Unggulan')" class="btn btn-primary w-full">Info &amp; Daftar Jalur Unggulan</button>
                    </div>
                </div>
                {{-- Reguler --}}
                <div class="reveal reveal-delay-1 interactive-card rounded-3xl p-7 sm:p-9 bg-white/5 border-t-2 border-t-secondary-600 relative overflow-hidden">
                    <div class="absolute -right-12 -top-12 w-40 h-40 bg-secondary-600/10 rounded-full blur-2xl pointer-events-none" aria-hidden="true"></div>
                    <div class="relative">
                        <div class="flex flex-wrap items-center gap-2 mb-5">
                            <span class="badge badge-secondary">PROGRAM REGULER</span>
                            <span class="badge badge-gray">100% Paperless</span>
                        </div>
                        <h3 class="text-2xl sm:text-3xl font-extrabold text-white mb-3">Kelas Reguler <span class="text-secondary-400">(Kurikulum Merdeka)</span></h3>
                        <p class="text-sm text-[#8892A8] mb-6 leading-relaxed">Program pendidikan dasar berstandar nasional yang mengintegrasikan kurikulum umum Kemendikdasmen dengan muatan pendidikan agama Islam Kementerian Agama RI, pembiasaan ibadah harian, tahfidz Juz 30, serta ekstrakurikuler bakat minat.</p>
                        <div class="rounded-2xl p-4 sm:p-5 bg-[#0A0E1A]/80 border border-secondary-600/20 mb-6">
                            <p class="text-xs font-bold uppercase tracking-wider text-secondary-400 mb-3">Keunggulan Kelas Reguler:</p>
                            <div class="grid sm:grid-cols-2 gap-2.5 text-xs text-[#F0F4F8]">
                                <div class="flex items-center gap-2"><span class="w-2 h-2 rounded-full bg-secondary-400 shrink-0"></span><span>Pembiasaan Shalat Dhuha &amp; Dhuhur Berjamaah</span></div>
                                <div class="flex items-center gap-2"><span class="w-2 h-2 rounded-full bg-secondary-400 shrink-0"></span><span>Tahfidz Juz 30 &amp; Baca Tulis Al-Qur'an</span></div>
                                <div class="flex items-center gap-2"><span class="w-2 h-2 rounded-full bg-primary-400 shrink-0"></span><span>Akses Lab Komputer &amp; E-Learning Madrasah</span></div>
                                <div class="flex items-center gap-2"><span class="w-2 h-2 rounded-full bg-accent-400 shrink-0"></span><span>Ekstrakurikuler Pramuka, Olahraga &amp; Seni</span></div>
                            </div>
                        </div>
                        <div class="space-y-2.5 text-xs text-[#8892A8] mb-8">
                            <p class="font-bold text-white uppercase tracking-wider">Ketentuan &amp; Tahapan Seleksi:</p>
                            <div class="flex items-start gap-2.5"><span class="text-secondary-400 font-bold mt-0.5">&#10003;</span><span>Memenuhi persyaratan usia masuk MI (prioritas usia 7 tahun atau minimal 6 tahun pada tanggal 1 Juli {{ date('Y') }}).</span></div>
                            <div class="flex items-start gap-2.5"><span class="text-secondary-400 font-bold mt-0.5">&#10003;</span><span>Mengisi formulir dan mengunggah scan/foto dokumen langsung di Aplikasi PPDB tanpa map fisik.</span></div>
                            <div class="flex items-start gap-2.5"><span class="text-secondary-400 font-bold mt-0.5">&#10003;</span><span>Mengikuti Observasi Kesiapan Belajar Siswa &amp; Wawancara Orang Tua/Wali sesuai sesi di aplikasi.</span></div>
                        </div>
                        <button type="button" onclick="openPortalModal('Program Kelas Reguler')" class="btn btn-secondary w-full">Info &amp; Daftar Jalur Reguler</button>
                    </div>
                </div>
            </div>
        </div>
    </section>

    {{-- ===== ALUR & JADWAL ===== --}}
    <section id="alur-jadwal" class="py-20 sm:py-28 border-t border-white/5">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="reveal text-center max-w-3xl mx-auto mb-10">
                <h2 class="text-3xl sm:text-4xl font-extrabold text-white tracking-tight">Alur Pendaftaran <span class="text-gradient">Unggulan &amp; Reguler</span></h2>
                <p class="mt-4 text-[#8892A8] text-sm sm:text-base">Seluruh pemberkasan dilakukan secara digital. Pilih tab di bawah untuk melihat tahapan masing-masing jalur.</p>
            </div>
            <div class="reveal flex justify-center mb-10">
                <div class="inline-flex p-1.5 rounded-2xl bg-white/5 border border-white/10 gap-2">
                    <button type="button" id="tabBtnUnggulan" onclick="switchAlurTab('unggulan')" class="px-5 sm:px-7 py-3 rounded-xl font-bold text-xs sm:text-sm bg-primary-600 text-white transition-all cursor-pointer">Alur Unggulan</button>
                    <button type="button" id="tabBtnReguler" onclick="switchAlurTab('reguler')" class="px-5 sm:px-7 py-3 rounded-xl font-bold text-xs sm:text-sm text-[#8892A8] hover:text-white transition-all cursor-pointer">Alur Reguler</button>
                </div>
            </div>

            {{-- Panel Unggulan --}}
            <div id="alurPanelUnggulan" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4">
                <div class="reveal interactive-card rounded-2xl p-5 border border-primary-600/30 bg-primary-600/[0.04]">
                    <div class="flex items-center justify-between mb-4"><span class="w-10 h-10 rounded-xl bg-gradient-to-br from-primary-500 to-primary-700 text-white font-extrabold flex items-center justify-center text-sm">01</span><span class="text-[11px] font-mono text-primary-300">ONLINE</span></div>
                    <h4 class="font-bold text-white text-base mb-1.5">Buat Akun</h4>
                    <p class="text-xs text-[#8892A8] leading-relaxed">Registrasi akun orang tua, pilih Program Unggulan, isi formulir biodata siswa.</p>
                </div>
                <div class="reveal reveal-delay-1 interactive-card rounded-2xl p-5 border border-white/10">
                    <div class="flex items-center justify-between mb-4"><span class="w-10 h-10 rounded-xl bg-white/10 text-primary-400 font-extrabold flex items-center justify-center text-sm">02</span><span class="text-[11px] font-mono text-accent-300">UPLOAD</span></div>
                    <h4 class="font-bold text-white text-base mb-1.5">Unggah Dokumen</h4>
                    <p class="text-xs text-[#8892A8] leading-relaxed">Upload scan/foto Akta, KK, Surat Ket. TK/RA, Pas Foto, Piagam Prestasi (tanpa map fisik).</p>
                </div>
                <div class="reveal reveal-delay-2 interactive-card rounded-2xl p-5 border border-white/10">
                    <div class="flex items-center justify-between mb-4"><span class="w-10 h-10 rounded-xl bg-white/10 text-primary-400 font-extrabold flex items-center justify-center text-sm">03</span><span class="text-[11px] font-mono text-primary-300">VERIFIKASI</span></div>
                    <h4 class="font-bold text-white text-base mb-1.5">Validasi Online</h4>
                    <p class="text-xs text-[#8892A8] leading-relaxed">Tim verifikator PTSP memeriksa berkas (07.00 - 15.00 WIB). Kartu Peserta Digital terbit.</p>
                </div>
                <div class="reveal reveal-delay-3 interactive-card rounded-2xl p-5 border border-white/10">
                    <div class="flex items-center justify-between mb-4"><span class="w-10 h-10 rounded-xl bg-white/10 text-primary-400 font-extrabold flex items-center justify-center text-sm">04</span><span class="text-[11px] font-mono text-accent-300">SELEKSI</span></div>
                    <h4 class="font-bold text-white text-base mb-1.5">Pemetaan &amp; Tes</h4>
                    <p class="text-xs text-[#8892A8] leading-relaxed">Pemetaan akademik, BTQ/Tahfidz, Wawancara Psikologi &amp; orang tua sesuai jadwal.</p>
                </div>
                <div class="reveal reveal-delay-4 interactive-card rounded-2xl p-5 border border-white/10 sm:col-span-2 lg:col-span-1">
                    <div class="flex items-center justify-between mb-4"><span class="w-10 h-10 rounded-xl bg-white/10 text-primary-400 font-extrabold flex items-center justify-center text-sm">05</span><span class="text-[11px] font-mono text-primary-300">HASIL</span></div>
                    <h4 class="font-bold text-white text-base mb-1.5">Pengumuman</h4>
                    <p class="text-xs text-[#8892A8] leading-relaxed">Hasil real-time di dashboard, unduh bukti PDF dan konfirmasi pendaftaran.</p>
                </div>
            </div>

            {{-- Panel Reguler --}}
            <div id="alurPanelReguler" class="hidden grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4">
                <div class="interactive-card rounded-2xl p-5 border border-secondary-600/30 bg-secondary-600/[0.04]">
                    <div class="flex items-center justify-between mb-4"><span class="w-10 h-10 rounded-xl bg-gradient-to-br from-secondary-500 to-secondary-700 text-white font-extrabold flex items-center justify-center text-sm">01</span><span class="text-[11px] font-mono text-secondary-300">ONLINE</span></div>
                    <h4 class="font-bold text-white text-base mb-1.5">Buat Akun</h4>
                    <p class="text-xs text-[#8892A8] leading-relaxed">Registrasi akun, pilih Program Reguler, lengkapi formulir data siswa &amp; wali.</p>
                </div>
                <div class="interactive-card rounded-2xl p-5 border border-white/10">
                    <div class="flex items-center justify-between mb-4"><span class="w-10 h-10 rounded-xl bg-white/10 text-secondary-400 font-extrabold flex items-center justify-center text-sm">02</span><span class="text-[11px] font-mono text-primary-300">UPLOAD</span></div>
                    <h4 class="font-bold text-white text-base mb-1.5">Unggah Dokumen</h4>
                    <p class="text-xs text-[#8892A8] leading-relaxed">Upload scan Akta Kelahiran, KK, Surat Ket. TK/RA, Pas Foto langsung ke sistem.</p>
                </div>
                <div class="interactive-card rounded-2xl p-5 border border-white/10">
                    <div class="flex items-center justify-between mb-4"><span class="w-10 h-10 rounded-xl bg-white/10 text-secondary-400 font-extrabold flex items-center justify-center text-sm">03</span><span class="text-[11px] font-mono text-secondary-300">VERIFIKASI</span></div>
                    <h4 class="font-bold text-white text-base mb-1.5">Validasi Usia</h4>
                    <p class="text-xs text-[#8892A8] leading-relaxed">Panitia memvalidasi persyaratan usia &amp; dokumen (07.00 - 15.00 WIB).</p>
                </div>
                <div class="interactive-card rounded-2xl p-5 border border-white/10">
                    <div class="flex items-center justify-between mb-4"><span class="w-10 h-10 rounded-xl bg-white/10 text-secondary-400 font-extrabold flex items-center justify-center text-sm">04</span><span class="text-[11px] font-mono text-accent-300">OBSERVASI</span></div>
                    <h4 class="font-bold text-white text-base mb-1.5">Observasi</h4>
                    <p class="text-xs text-[#8892A8] leading-relaxed">Observasi kesiapan belajar anak &amp; wawancara singkat orang tua/wali.</p>
                </div>
                <div class="interactive-card rounded-2xl p-5 border border-white/10 sm:col-span-2 lg:col-span-1">
                    <div class="flex items-center justify-between mb-4"><span class="w-10 h-10 rounded-xl bg-white/10 text-secondary-400 font-extrabold flex items-center justify-center text-sm">05</span><span class="text-[11px] font-mono text-secondary-300">HASIL</span></div>
                    <h4 class="font-bold text-white text-base mb-1.5">Pengumuman</h4>
                    <p class="text-xs text-[#8892A8] leading-relaxed">Pantau pengumuman via Aplikasi PPDB, unduh bukti pendaftaran ber-barcode.</p>
                </div>
            </div>

            {{-- Jadwal Tabel --}}
            <div class="reveal mt-12 rounded-3xl p-6 sm:p-10 bg-white/5 border border-white/10">
                <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 mb-8">
                    <div>
                        <span class="text-xs font-bold uppercase tracking-wider text-accent-400">Jadwal Resmi</span>
                        <h3 class="text-xl sm:text-2xl font-extrabold text-white mt-1">Jadwal Seleksi PPDB T.A. {{ $activePeriod->academic_year ?? '2026/2027' }}</h3>
                    </div>
                    <div class="inline-flex items-center gap-2 text-xs font-semibold text-primary-400 bg-primary-600/10 px-4 py-2.5 rounded-xl border border-primary-600/20">
                        <span class="w-2 h-2 rounded-full bg-primary-400"></span>
                        <span>Verifikasi &amp; Helpdesk: 07.00 - 15.00 WIB</span>
                    </div>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse min-w-[640px]">
                        <thead>
                            <tr class="border-b border-white/10 text-xs uppercase tracking-wider text-[#4A5378]">
                                <th class="py-4 px-4">Tahapan</th>
                                <th class="py-4 px-4">Unggulan</th>
                                <th class="py-4 px-4">Reguler</th>
                                <th class="py-4 px-4 text-right">Metode</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-white/5 text-sm">
                            <tr class="hover:bg-white/[0.02] transition-colors"><td class="py-4 px-4 font-semibold text-white">Akun &amp; Unggah Dokumen</td><td class="py-4 px-4 text-primary-400">Periode Aktif</td><td class="py-4 px-4 text-secondary-400">Periode Aktif</td><td class="py-4 px-4 text-right"><span class="badge badge-primary">100% Online</span></td></tr>
                            <tr class="hover:bg-white/[0.02] transition-colors"><td class="py-4 px-4 font-semibold text-white">Verifikasi Dokumen</td><td class="py-4 px-4 text-[#8892A8]">Sesuai Jadwal</td><td class="py-4 px-4 text-[#8892A8]">Sesuai Jadwal</td><td class="py-4 px-4 text-right"><span class="badge badge-info">Digital 07-15 WIB</span></td></tr>
                            <tr class="hover:bg-white/[0.02] transition-colors"><td class="py-4 px-4 font-semibold text-white">Pemetaan &amp; Wawancara</td><td class="py-4 px-4 text-[#8892A8]">Sesuai Kartu Peserta</td><td class="py-4 px-4 text-[#8892A8]">Sesuai Kartu Peserta</td><td class="py-4 px-4 text-right"><span class="badge badge-gray">Hadir di Madrasah</span></td></tr>
                            <tr class="hover:bg-white/[0.02] transition-colors"><td class="py-4 px-4 font-semibold text-white">Wawancara Psikologi</td><td class="py-4 px-4 text-accent-400">Khusus Unggulan</td><td class="py-4 px-4 text-[#4A5378]">Tidak Diwajibkan</td><td class="py-4 px-4 text-right"><span class="badge badge-accent">Khusus Unggulan</span></td></tr>
                            <tr class="hover:bg-white/[0.02] transition-colors"><td class="py-4 px-4 font-semibold text-white">Pengumuman &amp; Bukti</td><td class="py-4 px-4 text-primary-400">Batas Periode</td><td class="py-4 px-4 text-secondary-400">Batas Periode</td><td class="py-4 px-4 text-right"><span class="badge badge-primary">PTSP &amp; Aplikasi</span></td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </section>

    {{-- ===== LOKASI & PTSP ===== --}}
    <section id="lokasi" class="py-20 sm:py-28 border-t border-white/5">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="reveal text-center max-w-3xl mx-auto mb-12">
                <h2 class="text-3xl sm:text-4xl font-extrabold text-white tracking-tight">Lokasi Kampus &amp; <span class="text-gradient">Helpdesk PTSP</span></h2>
                <p class="mt-4 text-[#8892A8] text-sm sm:text-base">Pelayanan konsultasi, verifikasi digital, dan informasi madrasah setiap hari kerja pukul 07.00 - 15.00 WIB.</p>
            </div>
            <div class="grid md:grid-cols-3 gap-6">
                <div class="reveal interactive-card rounded-3xl p-6 sm:p-7 border border-primary-600/20 space-y-3">
                    <span class="badge badge-primary">KAMPUS UTAMA</span>
                    <h3 class="text-xl font-extrabold text-white">Gedung Induk MIN 1 Kota Madiun</h3>
                    <p class="text-sm text-[#8892A8] leading-relaxed">Jl. Sitinggil No. 3, Kelurahan Demangan, Kecamatan Taman, Kota Madiun, Jawa Timur 63136.</p>
                    <p class="text-xs text-[#4A5378]">Pusat layanan PTSP, Helpdesk PPDB, serta lokasi pelaksanaan tes pemetaan &amp; wawancara.</p>
                </div>
                <div class="reveal reveal-delay-1 interactive-card rounded-3xl p-6 sm:p-7 border border-secondary-600/20 space-y-3">
                    <span class="badge badge-secondary">KAMPUS 2</span>
                    <h3 class="text-xl font-extrabold text-white">Gedung Kampus 2 Demangan</h3>
                    <p class="text-sm text-[#8892A8] leading-relaxed">Jl. Kapten Tendean, Kelurahan Demangan, Kecamatan Taman, Kota Madiun, Jawa Timur.</p>
                    <p class="text-xs text-[#4A5378]">Area gedung pembelajaran terpadu yang mendukung aktivitas akademik dan pengembangan bakat siswa.</p>
                </div>
                <div class="reveal reveal-delay-2 interactive-card rounded-3xl p-6 sm:p-7 border border-accent-500/20 space-y-3">
                    <span class="badge badge-accent">JAM OPERASIONAL</span>
                    <h3 class="text-xl font-extrabold text-white font-mono">07.00 - 15.00 WIB</h3>
                    <ul class="space-y-2 text-sm text-[#8892A8]">
                        <li><strong class="text-white">Telepon:</strong> (0351) 462046</li>
                        <li><strong class="text-white">WhatsApp:</strong> 0856-4567-4020</li>
                        <li><strong class="text-white">Email:</strong> min1kotamadiun@gmail.com</li>
                    </ul>
                    <p class="text-xs text-[#4A5378]">Senin - Jumat (hari kerja). Pendaftaran online dapat diakses 24 jam.</p>
                </div>
            </div>
        </div>
    </section>

    {{-- ===== FAQ ===== --}}
    <section id="faq" class="py-20 sm:py-28 border-t border-white/5">
        <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="reveal text-center mb-12">
                <h2 class="text-3xl sm:text-4xl font-extrabold text-white tracking-tight">Pertanyaan yang Sering <span class="text-gradient">Diajukan</span></h2>
            </div>
            <div class="space-y-3">
                <div class="reveal rounded-2xl overflow-hidden border border-white/10 bg-white/5">
                    <button type="button" onclick="toggleFaq(1)" class="w-full px-6 py-5 text-left flex items-center justify-between gap-4 cursor-pointer">
                        <span class="font-bold text-white text-sm sm:text-base">Apakah orang tua masih perlu mengumpulkan map fisik ke sekolah?</span>
                        <span id="faq-icon-1" class="text-primary-400 font-bold text-lg transition-transform duration-300 rotate-180" aria-hidden="true">&#9662;</span>
                    </button>
                    <div id="faq-body-1" class="px-6 pb-5 text-sm text-[#8892A8] leading-relaxed border-t border-white/5 pt-3"><strong class="text-white">Tidak perlu.</strong> PPDB MIN 1 Kota Madiun menggunakan sistem aplikasi digital yang 100% paperless. Orang tua tidak perlu lagi membeli map fisik; cukup mengunggah hasil scan/foto dokumen langsung di dalam aplikasi dan menyerahkan bukti cetak saat verifikasi fisik ke loket PTSP.</div>
                </div>
                <div class="reveal reveal-delay-1 rounded-2xl overflow-hidden border border-white/10 bg-white/5">
                    <button type="button" onclick="toggleFaq(2)" class="w-full px-6 py-5 text-left flex items-center justify-between gap-4 cursor-pointer">
                        <span class="font-bold text-white text-sm sm:text-base">Apa saja dokumen digital yang wajib disiapkan?</span>
                        <span id="faq-icon-2" class="text-primary-400 font-bold text-lg transition-transform duration-300" aria-hidden="true">&#9662;</span>
                    </button>
                    <div id="faq-body-2" class="hidden px-6 pb-5 text-sm text-[#8892A8] leading-relaxed border-t border-white/5 pt-3">Dokumen yang perlu dipindai/difoto dengan jelas (format PDF atau JPG/PNG, maks. 5 MB per file): (1) Akta Kelahiran, (2) Kartu Keluarga (KK), (3) Surat Keterangan Aktif Siswa dari TK/RA/BA, (4) Pas foto berwarna, serta (5) Piagam/Sertifikat kejuaraan atau tahfidz (opsional bagi pendaftar jalur unggulan).</div>
                </div>
                <div class="reveal reveal-delay-2 rounded-2xl overflow-hidden border border-white/10 bg-white/5">
                    <button type="button" onclick="toggleFaq(3)" class="w-full px-6 py-5 text-left flex items-center justify-between gap-4 cursor-pointer">
                        <span class="font-bold text-white text-sm sm:text-base">Apa perbedaan Program Unggulan dan Program Reguler?</span>
                        <span id="faq-icon-3" class="text-primary-400 font-bold text-lg transition-transform duration-300" aria-hidden="true">&#9662;</span>
                    </button>
                    <div id="faq-body-3" class="hidden px-6 pb-5 text-sm text-[#8892A8] leading-relaxed border-t border-white/5 pt-3"><strong class="text-primary-400">Program Unggulan</strong> menerapkan Kurikulum Plus (Tartil, Tahfidz, Bahasa Inggris, Olimpiade, Musical Class, Smart Classroom) dan mewajibkan Wawancara Psikologi. <strong class="text-secondary-400">Program Reguler</strong> menjalankan kurikulum nasional &amp; Kemenag dengan pembiasaan ibadah harian, tahfidz Juz 30, dan ekstrakurikuler tanpa tes psikologi khusus.</div>
                </div>
                <div class="reveal reveal-delay-3 rounded-2xl overflow-hidden border border-white/10 bg-white/5">
                    <button type="button" onclick="toggleFaq(4)" class="w-full px-6 py-5 text-left flex items-center justify-between gap-4 cursor-pointer">
                        <span class="font-bold text-white text-sm sm:text-base">Kapan jam operasional Helpdesk PTSP jika mengalami kendala?</span>
                        <span id="faq-icon-4" class="text-primary-400 font-bold text-lg transition-transform duration-300" aria-hidden="true">&#9662;</span>
                    </button>
                    <div id="faq-body-4" class="hidden px-6 pb-5 text-sm text-[#8892A8] leading-relaxed border-t border-white/5 pt-3">Layanan konsultasi dan Helpdesk PTSP di Jl. Sitinggil No. 3, Demangan, Kota Madiun maupun via WhatsApp 0856-4567-4020 beroperasi setiap hari kerja pukul <strong class="text-white">07.00 - 15.00 WIB</strong>.</div>
                </div>
            </div>
        </div>
    </section>

    {{-- ===== FOOTER ===== --}}
    <footer class="border-t border-white/5 bg-[#060912] pt-14 pb-10">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="grid md:grid-cols-2 lg:grid-cols-4 gap-10 pb-10 border-b border-white/5">
                <div class="space-y-4 lg:col-span-2">
                    <div class="flex items-center gap-3.5">
                        <div class="w-11 h-11 rounded-xl bg-white/5 border border-white/10 p-1 flex items-center justify-center shrink-0">
                            <img src="{{ asset('images/logo-minsatama.png') }}" alt="Logo MIN 1 Kota Madiun" class="w-full h-full object-contain" width="36" height="36">
                        </div>
                        <div>
                            <div class="font-extrabold text-white text-lg">MIN 1 Kota Madiun (MINSATAMA)</div>
                            <p class="text-xs text-secondary-400 font-mono">NPSN: 60720864 &bull; Kemenag Kota Madiun</p>
                        </div>
                    </div>
                    <p class="text-sm text-[#8892A8] max-w-md leading-relaxed">Madrasah Ibtidaiyah Negeri unggulan berakreditasi A yang memadukan kurikulum nasional, nilai-nilai Qur'ani, program kelas unggulan &amp; reguler, serta ekosistem pembelajaran digital modern.</p>
                </div>
                <div>
                    <h5 class="font-bold text-white text-xs uppercase tracking-wider mb-4">Navigasi</h5>
                    <ul class="space-y-2.5 text-sm text-[#8892A8]">
                        <li><a href="#beranda" class="hover:text-white transition-colors">Beranda</a></li>
                        <li><a href="#program" class="hover:text-white transition-colors">Program Unggulan &amp; Reguler</a></li>
                        <li><a href="#alur-jadwal" class="hover:text-white transition-colors">Alur &amp; Jadwal</a></li>
                        <li><button type="button" onclick="openDocModal()" class="hover:text-white transition-colors cursor-pointer">Checklist Dokumen</button></li>
                        <li><button type="button" onclick="openPortalModal('Jalur Unggulan / Reguler')" class="hover:text-white transition-colors cursor-pointer">Gerbang Aplikasi PPDB</button></li>
                    </ul>
                </div>
                <div>
                    <h5 class="font-bold text-white text-xs uppercase tracking-wider mb-4">PTSP &amp; Alamat</h5>
                    <ul class="space-y-2.5 text-xs sm:text-sm text-[#8892A8]">
                        <li><strong class="text-white">Kampus Utama:</strong> Jl. Sitinggil No. 3, Demangan, Taman, Madiun 63136</li>
                        <li><strong class="text-white">Kampus 2:</strong> Jl. Kapten Tendean, Demangan, Madiun</li>
                        <li><strong class="text-white">Telepon / WA:</strong> (0351) 462046 / 0856-4567-4020</li>
                        <li class="text-primary-400 font-semibold font-mono">Layanan PTSP: 07.00 - 15.00 WIB</li>
                    </ul>
                </div>
            </div>
            <div class="pt-7 flex flex-col sm:flex-row items-center justify-between gap-4 text-xs text-[#4A5378]">
                <p>&copy; {{ date('Y') }} Panitia PPDB MIN 1 Kota Madiun (MINSATAMA).</p>
                <p class="font-mono text-[#4A5378]">PORTAL PPDB DIGITAL &bull; KEMENAG KOTA MADIUN</p>
            </div>
        </div>
    </footer>

    {{-- ===== MODAL: GERBANG PORTAL ===== --}}
    <div id="portalModal" class="fixed inset-0 z-50 hidden items-center justify-center p-4 bg-black/80 backdrop-blur-md">
        <div class="glass w-full max-w-lg rounded-3xl border border-primary-600/30 shadow-2xl overflow-hidden">
            <div class="px-6 py-5 border-b border-white/10 flex items-center justify-between bg-primary-600/10">
                <div class="flex items-center gap-3">
                    <div class="w-9 h-9 rounded-xl bg-white/5 border border-white/10 p-1 flex items-center justify-center shrink-0">
                        <img src="{{ asset('images/logo-minsatama.png') }}" alt="Logo" class="w-full h-full object-contain" width="28" height="28">
                    </div>
                    <div>
                        <h3 class="font-bold text-white text-base sm:text-lg">Gerbang Aplikasi PPDB</h3>
                        <p class="text-xs text-[#8892A8]">Sistem 100% Digital &bull; TA {{ $activePeriod->academic_year ?? '2026/2027' }}</p>
                    </div>
                </div>
                <button type="button" onclick="closePortalModal()" aria-label="Tutup" class="w-8 h-8 rounded-lg bg-white/5 hover:bg-white/10 text-[#8892A8] flex items-center justify-center font-bold cursor-pointer">&#10005;</button>
            </div>
            <div class="p-6 space-y-5">
                <div class="rounded-2xl p-4 bg-primary-600/10 border border-primary-600/30 space-y-2">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-xs font-bold uppercase tracking-wider text-primary-400">Pilihan Program</span>
                        <span id="modalSelectedProgramBadge" class="px-3 py-0.5 rounded-full text-xs font-bold bg-primary-600 text-white font-mono">Unggulan / Reguler</span>
                    </div>
                    <p class="text-xs text-[#8892A8] leading-relaxed">Seluruh pengisian formulir, unggah dokumen, pemantauan status, hingga unduh Kartu Peserta dilakukan langsung di Sistem Aplikasi PPDB tanpa map fisik.</p>
                </div>
                <div class="space-y-2.5 text-xs text-[#8892A8]">
                    <p class="font-bold uppercase tracking-wider text-white">Persiapan Sebelum Masuk:</p>
                    <div class="p-3.5 rounded-xl bg-white/5 border border-white/10"><strong class="text-primary-400">1. Akun:</strong> Siapkan NIK Calon Siswa (16 digit) dan nomor WhatsApp aktif orang tua/wali untuk verifikasi OTP.</div>
                    <div class="p-3.5 rounded-xl bg-white/5 border border-white/10"><strong class="text-accent-400">2. Dokumen:</strong> Scan/foto Akta Kelahiran, KK, Surat Keterangan Aktif TK/RA, dan Pas Foto.</div>
                    <div class="p-3.5 rounded-xl bg-white/5 border border-white/10"><strong class="text-secondary-400">3. PTSP:</strong> Tim panitia memvalidasi data setiap hari kerja pukul <strong class="text-white">07.00 - 15.00 WIB</strong>.</div>
                </div>
                <div class="pt-2 flex flex-col sm:flex-row items-center justify-end gap-3">
                    <a href="{{ route('login') }}" class="w-full sm:w-auto px-5 py-3 rounded-xl text-xs font-semibold text-[#8892A8] hover:text-white hover:bg-white/5 border border-white/10 text-center transition">Sudah Punya Akun? Masuk NIK</a>
                    <a href="{{ route('register') }}" class="w-full sm:w-auto px-6 py-3 rounded-xl text-xs font-bold text-[#0A0E1A] bg-accent-500 hover:bg-accent-400 text-center transition">Daftar Akun Calon Siswa</a>
                </div>
            </div>
        </div>
    </div>

    {{-- ===== MODAL: CHECKLIST DOKUMEN ===== --}}
    <div id="docModal" class="fixed inset-0 z-50 hidden items-center justify-center p-4 bg-black/80 backdrop-blur-md">
        <div class="glass w-full max-w-lg rounded-3xl border border-accent-500/30 shadow-2xl overflow-hidden">
            <div class="px-6 py-5 border-b border-white/10 flex items-center justify-between bg-accent-500/10">
                <div class="flex items-center gap-3">
                    <div class="w-9 h-9 rounded-xl bg-white/5 border border-white/10 p-1 flex items-center justify-center shrink-0">
                        <img src="{{ asset('images/logo-minsatama.png') }}" alt="Logo" class="w-full h-full object-contain" width="28" height="28">
                    </div>
                    <div>
                        <h3 class="font-bold text-white text-base sm:text-lg">Checklist Dokumen Digital</h3>
                        <p class="text-xs text-[#8892A8]">Tanpa Map Fisik &bull; Unggah Langsung di Aplikasi</p>
                    </div>
                </div>
                <button type="button" onclick="closeDocModal()" aria-label="Tutup" class="w-8 h-8 rounded-lg bg-white/5 hover:bg-white/10 text-[#8892A8] flex items-center justify-center font-bold cursor-pointer">&#10005;</button>
            </div>
            <div class="p-6 space-y-4">
                <div class="rounded-2xl bg-white/5 border border-white/10 p-4 space-y-3 text-xs">
                    <div class="flex items-center justify-between border-b border-white/10 pb-2.5">
                        <span class="font-bold text-white uppercase tracking-wider">Dokumen Wajib</span>
                        <span class="px-2.5 py-0.5 rounded bg-accent-500/15 text-accent-400 font-mono">PDF / JPG / PNG</span>
                    </div>
                    <div class="flex items-center justify-between text-[#F0F4F8]"><span>&#10003; Scan Akta Kelahiran</span><span class="text-primary-400 font-semibold">Wajib</span></div>
                    <div class="flex items-center justify-between text-[#F0F4F8]"><span>&#10003; Scan Kartu Keluarga (KK)</span><span class="text-primary-400 font-semibold">Wajib</span></div>
                    <div class="flex items-center justify-between text-[#F0F4F8]"><span>&#10003; Surat Ket. Aktif TK/RA/BA</span><span class="text-primary-400 font-semibold">Wajib</span></div>
                    <div class="flex items-center justify-between text-[#F0F4F8]"><span>&#10003; Pas Foto Berwarna (3x4)</span><span class="text-primary-400 font-semibold">Wajib</span></div>
                    <div class="flex items-center justify-between text-accent-300 pt-2 border-t border-white/10"><span>&#9733; Piagam Kejuaraan / Tahfidz</span><span class="text-accent-400 font-semibold">Opsional Unggulan</span></div>
                </div>
                <div class="rounded-2xl bg-primary-600/10 border border-primary-600/25 p-4 text-xs text-[#8892A8] leading-relaxed">
                    <strong class="text-primary-400 block mb-1">Info PTSP:</strong>
                    Kehadiran ke Kampus Utama (Jl. Sitinggil No. 3) dilakukan saat jadwal observasi dan penyerahan bukti pendaftaran sesuai jam kerja loket PTSP (<strong class="text-white">07.00 - 15.00 WIB</strong>).
                </div>
                <div class="flex items-center justify-end gap-3 pt-1">
                    <button type="button" onclick="closeDocModal()" class="px-5 py-2.5 rounded-xl text-xs font-semibold text-[#8892A8] hover:bg-white/5 cursor-pointer">Tutup</button>
                    <button type="button" onclick="closeDocModal(); openPortalModal('Jalur Unggulan / Reguler')" class="px-5 py-2.5 rounded-xl text-xs font-bold text-[#0A0E1A] bg-accent-500 hover:bg-accent-400 cursor-pointer">Buka Gerbang Aplikasi</button>
                </div>
            </div>
        </div>
    </div>

    {{-- ===== TOAST ===== --}}
    <div id="toastNotification" class="fixed bottom-5 right-5 z-50 hidden items-center gap-3 px-5 py-3.5 rounded-2xl glass border border-primary-600/40 text-sm text-white">
        <span class="w-2.5 h-2.5 rounded-full bg-primary-400 pulse-glow"></span>
        <span id="toastMessage">Mengarahkan ke Sistem Aplikasi PPDB...</span>
    </div>

    {{-- ===== JAVASCRIPT ===== --}}
    <script>
        // Mobile nav
        function toggleMobileMenu() {
            const menu = document.getElementById('mobileMenu');
            if (menu) {
                menu.classList.toggle('hidden');
                document.getElementById('mobileMenuBtn')?.setAttribute('aria-expanded', String(!menu.classList.contains('hidden')));
            }
        }

        // Countdown
        function updateCountdown() {
            const target = @json($activePeriod?->end_date?->format('Y-m-d\\TH:i:sP'));
            if (!target) return;
            const targetDate = new Date(target).getTime();
            const now = new Date().getTime();
            const distance = Math.max(0, targetDate - now);
            const days = Math.floor(distance / (1000 * 60 * 60 * 24));
            const hours = Math.floor((distance % (1000 * 60 * 60 * 24)) / (1000 * 60 * 60));
            const minutes = Math.floor((distance % (1000 * 60 * 60)) / (1000 * 60));
            const seconds = Math.floor((distance % (1000 * 60)) / 1000);
            const elDays = document.getElementById('cd-days');
            const elHours = document.getElementById('cd-hours');
            const elMinutes = document.getElementById('cd-minutes');
            const elSeconds = document.getElementById('cd-seconds');
            if (elDays) elDays.textContent = String(days).padStart(2, '0');
            if (elHours) elHours.textContent = String(hours).padStart(2, '0');
            if (elMinutes) elMinutes.textContent = String(minutes).padStart(2, '0');
            if (elSeconds) elSeconds.textContent = String(seconds).padStart(2, '0');
        }
        updateCountdown();
        setInterval(updateCountdown, 1000);

        // Tab switcher
        function switchAlurTab(jalur) {
            const btnU = document.getElementById('tabBtnUnggulan');
            const btnR = document.getElementById('tabBtnReguler');
            const pU = document.getElementById('alurPanelUnggulan');
            const pR = document.getElementById('alurPanelReguler');
            if (!btnU || !btnR || !pU || !pR) return;
            if (jalur === 'unggulan') {
                btnU.className = 'px-5 sm:px-7 py-3 rounded-xl font-bold text-xs sm:text-sm bg-primary-600 text-white transition-all cursor-pointer';
                btnR.className = 'px-5 sm:px-7 py-3 rounded-xl font-bold text-xs sm:text-sm text-[#8892A8] hover:text-white transition-all cursor-pointer';
                pU.classList.remove('hidden'); pU.classList.add('grid');
                pR.classList.add('hidden'); pR.classList.remove('grid');
            } else {
                btnR.className = 'px-5 sm:px-7 py-3 rounded-xl font-bold text-xs sm:text-sm bg-secondary-600 text-white transition-all cursor-pointer';
                btnU.className = 'px-5 sm:px-7 py-3 rounded-xl font-bold text-xs sm:text-sm text-[#8892A8] hover:text-white transition-all cursor-pointer';
                pR.classList.remove('hidden'); pR.classList.add('grid');
                pU.classList.add('hidden'); pU.classList.remove('grid');
            }
        }

        // FAQ
        function toggleFaq(index) {
            const body = document.getElementById(`faq-body-${index}`);
            const icon = document.getElementById(`faq-icon-${index}`);
            if (!body || !icon) return;
            const isHidden = body.classList.contains('hidden');
            if (isHidden) { body.classList.remove('hidden'); icon.classList.add('rotate-180'); }
            else { body.classList.add('hidden'); icon.classList.remove('rotate-180'); }
        }

        // Modals
        const portalModal = document.getElementById('portalModal');
        function openPortalModal(label) {
            const badge = document.getElementById('modalSelectedProgramBadge');
            if (badge && label) badge.textContent = label;
            if (portalModal) { portalModal.classList.remove('hidden'); portalModal.classList.add('flex'); }
        }
        function closePortalModal() { if (portalModal) { portalModal.classList.add('hidden'); portalModal.classList.remove('flex'); } }

        const docModal = document.getElementById('docModal');
        function openDocModal() { if (docModal) { docModal.classList.remove('hidden'); docModal.classList.add('flex'); } }
        function closeDocModal() { if (docModal) { docModal.classList.add('hidden'); docModal.classList.remove('flex'); } }

        window.addEventListener('click', (e) => {
            if (e.target === portalModal) closePortalModal();
            if (e.target === docModal) closeDocModal();
        });

        // Escape to close modals
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') { closePortalModal(); closeDocModal(); }
        });

        // Scroll reveal via IntersectionObserver
        (function() {
            const prefersReduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            const reveals = document.querySelectorAll('.reveal');
            if (prefersReduced) {
                reveals.forEach(el => el.classList.add('revealed'));
                return;
            }
            const observer = new IntersectionObserver((entries) => {
                entries.forEach(entry => {
                    if (entry.isIntersecting) {
                        entry.target.classList.add('revealed');
                        observer.unobserve(entry.target);
                    }
                });
            }, { threshold: 0.1, rootMargin: '0px 0px -50px 0px' });
            reveals.forEach(el => observer.observe(el));
        })();
    </script>
</body>
</html>
