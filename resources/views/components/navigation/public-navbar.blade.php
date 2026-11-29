<header class="glass sticky top-0 z-50 border-b border-white/5 transition-all duration-300">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex items-center justify-between h-16 sm:h-20 gap-3">
            {{-- Logo + Identity --}}
            <a href="{{ url('/') }}" class="flex items-center gap-3 group select-none min-w-0" aria-label="MIN 1 Kota Madiun Beranda">
                <div class="relative w-10 h-10 sm:w-11 sm:h-11 shrink-0 transition-transform duration-300 group-hover:scale-105 flex items-center justify-center rounded-xl bg-white/5 border border-white/10 p-1">
                    <img src="{{ asset('images/logo-minsatama.png') }}" alt="Logo MIN 1 Kota Madiun" class="w-full h-full object-contain" width="36" height="36" loading="eager">
                </div>
                <div class="flex flex-col min-w-0">
                    <span class="text-[10px] sm:text-[11px] uppercase tracking-wider font-bold text-secondary-400 leading-tight truncate">
                        Kementerian Agama RI
                    </span>
                    <span class="text-sm sm:text-base font-extrabold text-white tracking-tight group-hover:text-primary-400 transition-colors truncate">
                        MIN 1 Kota Madiun
                    </span>
                </div>
            </a>

            {{-- Desktop Nav --}}
            <nav class="hidden lg:flex items-center gap-6 text-sm font-semibold text-[#8892A8] shrink-0" aria-label="Navigasi Utama">
                <a href="{{ url('/') }}" class="transition-colors hover:text-white {{ request()->is('/') ? 'text-white' : '' }}">Beranda</a>
                <a href="{{ url('/#program') }}" class="transition-colors hover:text-white">Program Pendidikan</a>
                <a href="{{ url('/#alur-jadwal') }}" class="transition-colors hover:text-white">Alur Pendaftaran</a>
                <a href="{{ url('/#lokasi') }}" class="transition-colors hover:text-white">Lokasi &amp; PTSP</a>
                <a href="{{ url('/#faq') }}" class="transition-colors hover:text-white">FAQ</a>
            </nav>

            {{-- Desktop CTA --}}
            <div class="hidden lg:flex items-center gap-3 shrink-0">
                @auth
                    @if (auth()->user()->isAdmin())
                        <a href="{{ route('admin.dashboard') }}" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-xs font-bold bg-white/5 text-primary-400 hover:bg-white/10 border border-white/10 transition-all">
                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z" />
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                            </svg>
                            <span>Panel Admin</span>
                        </a>
                    @else
                        <a href="{{ route('applicant.dashboard') }}" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl text-xs font-bold bg-primary-600 hover:bg-primary-500 text-white transition-all shadow-lg shadow-primary-600/20">
                            <span class="w-2 h-2 rounded-full bg-accent-400"></span>
                            <span>Portal Pendaftar</span>
                        </a>
                    @endif
                    <form method="POST" action="{{ auth()->user()->isAdmin() ? route('admin.logout') : route('logout') }}" class="inline">
                        @csrf
                        <button type="submit" class="px-3 py-2.5 rounded-xl text-xs font-semibold text-[#8892A8] hover:text-red-400 hover:bg-red-500/10 transition" title="Keluar">
                            Keluar
                        </button>
                    </form>
                @else
                    <a href="{{ route('login') }}" class="inline-flex items-center gap-1.5 px-3 py-2.5 rounded-xl text-xs font-bold text-[#8892A8] hover:text-white hover:bg-white/5 transition">
                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 16l-4-4m0 0l4-4m-4 4h14m-5 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h7a3 3 0 013 3v1" />
                        </svg>
                        <span>Masuk NIK</span>
                    </a>
                    <a href="{{ route('register') }}" class="inline-flex items-center gap-1.5 px-4 py-2.5 rounded-xl text-xs font-bold text-[#0A0E1A] bg-accent-500 hover:bg-accent-400 shadow-lg shadow-accent-500/20 transition-all active:scale-95">
                        <span>Daftar Akun Baru</span>
                    </a>
                @endauth
            </div>

            {{-- Mobile Hamburger --}}
            <div class="flex lg:hidden items-center shrink-0">
                <button
                    type="button"
                    id="mobile-menu-button"
                    class="p-2.5 rounded-xl text-white bg-white/5 hover:bg-white/10 border border-white/10 focus:outline-none focus:ring-2 focus:ring-primary-600 transition cursor-pointer"
                    aria-label="Buka menu navigasi"
                    aria-expanded="false"
                    aria-controls="mobile-menu-panel"
                >
                    <svg id="menu-open-icon" class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M4 6h16M4 12h16M4 18h16" />
                    </svg>
                    <svg id="menu-close-icon" class="w-6 h-6 hidden" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>
        </div>
    </div>

    {{-- Mobile Menu --}}
    <div
        id="mobile-menu-panel"
        class="hidden lg:hidden border-t border-white/5 bg-[#0A0E1A]/95 backdrop-blur-xl px-4 pt-3 pb-6 space-y-1"
    >
        <a href="{{ url('/') }}" class="block px-4 py-3 rounded-xl text-sm font-semibold text-[#8892A8] hover:text-white hover:bg-white/5 transition">Beranda</a>
        <a href="{{ url('/#program') }}" class="block px-4 py-3 rounded-xl text-sm font-semibold text-[#8892A8] hover:text-white hover:bg-white/5 transition">Program Pendidikan</a>
        <a href="{{ url('/#alur-jadwal') }}" class="block px-4 py-3 rounded-xl text-sm font-semibold text-[#8892A8] hover:text-white hover:bg-white/5 transition">Alur Pendaftaran</a>
        <a href="{{ url('/#lokasi') }}" class="block px-4 py-3 rounded-xl text-sm font-semibold text-[#8892A8] hover:text-white hover:bg-white/5 transition">Lokasi &amp; PTSP</a>
        <a href="{{ url('/#faq') }}" class="block px-4 py-3 rounded-xl text-sm font-semibold text-[#8892A8] hover:text-white hover:bg-white/5 transition">FAQ</a>

        <div class="pt-4 border-t border-white/5 flex flex-col gap-2.5">
            @auth
                @if (auth()->user()->isAdmin())
                    <a href="{{ route('admin.dashboard') }}" class="btn btn-primary w-full justify-center">Buka Panel Admin</a>
                @else
                    <a href="{{ route('applicant.dashboard') }}" class="btn btn-primary w-full justify-center">Buka Portal Pendaftar</a>
                @endif
                <form method="POST" action="{{ auth()->user()->isAdmin() ? route('admin.logout') : route('logout') }}">
                    @csrf
                    <button type="submit" class="btn btn-outline w-full justify-center text-red-400 border-red-500/30 hover:bg-red-500/10">Keluar</button>
                </form>
            @else
                <a href="{{ route('login') }}" class="btn btn-outline w-full justify-center">Masuk Akun (NIK)</a>
                <a href="{{ route('register') }}" class="btn btn-accent w-full justify-center">Daftar Akun Calon Siswa</a>
            @endauth
        </div>
    </div>
</header>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const btn = document.getElementById('mobile-menu-button');
    const panel = document.getElementById('mobile-menu-panel');
    const openIcon = document.getElementById('menu-open-icon');
    const closeIcon = document.getElementById('menu-close-icon');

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
