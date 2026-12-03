@php
    $user = auth()->user();
    $applicant = $user?->applicant;
    $maskedNik = $user ? $user->getMaskedNik() : '-';
    $isFormActive = request()->routeIs('applicant.biodata.*')
        || request()->routeIs('applicant.address.*')
        || request()->routeIs('applicant.parents.*')
        || request()->routeIs('applicant.education.*')
        || request()->routeIs('applicant.program.*');
@endphp

<header class="glass sticky top-0 z-50 border-b border-white/5">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex items-center justify-between h-16 sm:h-20 gap-3">
            {{-- Identity --}}
            <div class="flex items-center gap-3 sm:gap-4 min-w-0">
                <a href="{{ route('applicant.dashboard') }}" class="flex items-center gap-3 group select-none min-w-0" aria-label="Dasbor Pendaftar">
                    <div class="relative w-10 h-10 rounded-xl bg-gradient-to-br from-primary-600 to-primary-800 text-white flex items-center justify-center font-extrabold text-base border border-primary-500/30 shrink-0 transition-transform group-hover:scale-105" aria-hidden="true">
                        <span class="tracking-tight">M1</span>
                    </div>
                    <div class="flex flex-col min-w-0">
                        <div class="flex items-center gap-2">
                            <span class="text-sm sm:text-base font-extrabold text-white tracking-tight group-hover:text-primary-400 transition-colors truncate">
                                {{ \App\Models\SystemSetting::getInstitutionName() }}
                            </span>
                            <span class="hidden sm:inline-flex items-center px-2 py-0.5 rounded-md text-[10px] font-bold tracking-wider uppercase bg-primary-600/20 text-primary-400 border border-primary-600/30">
                                Portal
                            </span>
                        </div>
                        <span class="text-[11px] text-[#8892A8] font-medium truncate">
                            PPDBM T.A. 2026/2027 &bull; Calon Siswa Baru
                        </span>
                    </div>
                </a>
            </div>

            {{-- Desktop Nav --}}
            <nav class="hidden md:flex items-center gap-1 text-xs font-semibold" aria-label="Navigasi Portal Pendaftar">
                <a href="{{ route('applicant.dashboard') }}"
                   class="px-3.5 py-2 rounded-xl transition-all flex items-center gap-1.5 {{ request()->routeIs('applicant.dashboard') ? 'bg-primary-600/15 text-primary-400 font-bold border border-primary-600/30' : 'text-[#8892A8] hover:text-white hover:bg-white/5' }}">
                    <svg class="w-4 h-4 {{ request()->routeIs('applicant.dashboard') ? 'text-primary-400' : 'text-[#4A5378]' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6" />
                    </svg>
                    <span>Dasbor</span>
                </a>
                <a href="{{ route('applicant.biodata.edit') }}"
                   class="px-3.5 py-2 rounded-xl transition-all flex items-center gap-1.5 {{ $isFormActive ? 'bg-primary-600/15 text-primary-400 font-bold border border-primary-600/30' : 'text-[#8892A8] hover:text-white hover:bg-white/5' }}">
                    <svg class="w-4 h-4 {{ $isFormActive ? 'text-primary-400' : 'text-[#4A5378]' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                    </svg>
                    <span>Formulir</span>
                </a>
                <a href="{{ route('applicant.documents.index') }}"
                   class="px-3.5 py-2 rounded-xl transition-all flex items-center gap-1.5 {{ request()->routeIs('applicant.documents.*') ? 'bg-primary-600/15 text-primary-400 font-bold border border-primary-600/30' : 'text-[#8892A8] hover:text-white hover:bg-white/5' }}">
                    <svg class="w-4 h-4 {{ request()->routeIs('applicant.documents.*') ? 'text-primary-400' : 'text-[#4A5378]' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12" />
                    </svg>
                    <span>Dokumen</span>
                </a>
                <a href="{{ route('applicant.registration.review') }}"
                   class="px-3.5 py-2 rounded-xl transition-all flex items-center gap-1.5 {{ request()->routeIs('applicant.registration.review') ? 'bg-primary-600/15 text-primary-400 font-bold border border-primary-600/30' : 'text-[#8892A8] hover:text-white hover:bg-white/5' }}">
                    <svg class="w-4 h-4 {{ request()->routeIs('applicant.registration.review') ? 'text-primary-400' : 'text-[#4A5378]' }}" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4" />
                    </svg>
                    <span>Tinjau</span>
                </a>
            </nav>

            {{-- Right Actions --}}
            <div class="hidden lg:flex items-center gap-3 shrink-0">
                <div class="flex items-center gap-2 px-3 py-1.5 rounded-xl bg-white/5 border border-white/10 text-xs">
                    <span class="w-2 h-2 rounded-full bg-primary-400"></span>
                    <span class="text-[#4A5378] font-mono text-[11px]">NIK:</span>
                    <span class="font-mono font-bold text-[#8892A8] text-xs">{{ $maskedNik }}</span>
                </div>
                <a href="{{ route('applicant.password.change') }}"
                   class="text-xs text-[#8892A8] hover:text-white hover:bg-white/5 transition-colors px-2.5 py-1.5 rounded-xl border border-white/10 flex items-center gap-1.5"
                   title="Ganti Kata Sandi">
                    <svg class="w-3.5 h-3.5 text-primary-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z" />
                    </svg>
                    <span>Sandi</span>
                </a>
                <a href="{{ url('/') }}" class="text-xs text-[#4A5378] hover:text-[#8892A8] transition-colors px-2 py-1" title="Web Utama">
                    Web
                </a>
                <form method="POST" action="{{ route('logout') }}" class="inline">
                    @csrf
                    <button type="submit"
                        class="inline-flex items-center justify-center min-h-11 gap-1.5 px-3 py-1.5 rounded-xl text-xs font-semibold text-red-400 hover:text-red-300 bg-red-500/10 hover:bg-red-500/20 border border-red-500/20 transition cursor-pointer"
                        title="Keluar">
                        <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h7a3 3 0 013 3v1" />
                        </svg>
                        <span>Keluar</span>
                    </button>
                </form>
            </div>

            {{-- Mobile --}}
            <div class="flex md:hidden items-center">
                <button type="button" id="applicant-mobile-menu-button"
                    class="inline-flex items-center justify-center min-h-11 min-w-11 p-2 rounded-xl text-white bg-white/5 border border-white/10 focus:outline-none focus:ring-2 focus:ring-primary-600 transition cursor-pointer"
                    aria-label="Buka menu navigasi pendaftar" aria-expanded="false">
                    <svg id="applicant-menu-open-icon" class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                    </svg>
                    <svg id="applicant-menu-close-icon" class="w-5 h-5 hidden" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>
        </div>
    </div>

    {{-- Mobile Panel --}}
    <div id="applicant-mobile-menu-panel" class="hidden md:hidden border-t border-white/5 bg-[#0A0E1A]/95 backdrop-blur-xl px-4 pt-3 pb-5 space-y-2">
        <div class="p-3 rounded-xl bg-white/5 border border-white/10 mb-3 flex items-center justify-between">
            <div>
                <span class="text-[10px] uppercase tracking-wider text-[#4A5378] font-bold block">Calon Siswa</span>
                <span class="text-xs font-bold text-white truncate max-w-[180px] block">{{ $applicant->full_name ?? $user->name }}</span>
            </div>
            <div class="text-right">
                <span class="text-[10px] text-[#4A5378] block font-mono">NIK:</span>
                <span class="text-xs font-mono font-bold text-primary-400">{{ $maskedNik }}</span>
            </div>
        </div>
        <a href="{{ route('applicant.dashboard') }}" class="block min-h-11 px-3.5 py-2.5 rounded-xl text-sm font-semibold transition {{ request()->routeIs('applicant.dashboard') ? 'bg-primary-600/20 text-primary-400 font-bold' : 'text-[#8892A8] hover:bg-white/5' }}">Dasbor</a>
        <a href="{{ route('applicant.biodata.edit') }}" class="block min-h-11 px-3.5 py-2.5 rounded-xl text-sm font-semibold transition {{ $isFormActive ? 'bg-primary-600/20 text-primary-400 font-bold' : 'text-[#8892A8] hover:bg-white/5' }}">Formulir Pendaftaran</a>
        <a href="{{ route('applicant.documents.index') }}" class="block min-h-11 px-3.5 py-2.5 rounded-xl text-sm font-semibold transition {{ request()->routeIs('applicant.documents.*') ? 'bg-primary-600/20 text-primary-400 font-bold' : 'text-[#8892A8] hover:bg-white/5' }}">Dokumen Persyaratan</a>
        <a href="{{ route('applicant.registration.review') }}" class="block min-h-11 px-3.5 py-2.5 rounded-xl text-sm font-semibold transition {{ request()->routeIs('applicant.registration.review') ? 'bg-primary-600/20 text-primary-400 font-bold' : 'text-[#8892A8] hover:bg-white/5' }}">Tinjau Pendaftaran</a>
        <a href="{{ route('applicant.password.change') }}" class="block min-h-11 px-3.5 py-2.5 rounded-xl text-sm font-semibold transition {{ request()->routeIs('applicant.password.change*') ? 'bg-primary-600/20 text-primary-400 font-bold' : 'text-[#8892A8] hover:bg-white/5' }}">Ganti Kata Sandi</a>
        <div class="pt-3 border-t border-white/5 flex flex-col gap-2">
            <a href="{{ url('/') }}" class="text-xs text-center text-[#4A5378] hover:text-white py-1">Web Utama Madrasah</a>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="w-full min-h-11 py-2.5 rounded-xl text-xs font-bold text-red-400 bg-red-500/10 hover:bg-red-500/20 border border-red-500/20 transition">Keluar dari Akun</button>
            </form>
        </div>
    </div>
</header>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const btn = document.getElementById('applicant-mobile-menu-button');
    const panel = document.getElementById('applicant-mobile-menu-panel');
    const openIcon = document.getElementById('applicant-menu-open-icon');
    const closeIcon = document.getElementById('applicant-menu-close-icon');
    if (btn && panel) {
        btn.addEventListener('click', function () {
            const isOpen = !panel.classList.contains('hidden');
            if (isOpen) {
                panel.classList.add('hidden');
                openIcon.classList.remove('hidden');
                closeIcon.classList.add('hidden');
                btn.setAttribute('aria-expanded', 'false');
            } else {
                panel.classList.remove('hidden');
                openIcon.classList.add('hidden');
                closeIcon.classList.remove('hidden');
                btn.setAttribute('aria-expanded', 'true');
            }
        });
    }
});
</script>
