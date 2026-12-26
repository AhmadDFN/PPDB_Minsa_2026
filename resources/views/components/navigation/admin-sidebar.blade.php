{{-- Mobile Sidebar Backdrop --}}
<div id="admin-sidebar-backdrop" class="fixed inset-0 bg-gray-900/40 z-30 hidden lg:hidden transition-opacity"></div>

{{-- Sidebar Container --}}
<aside
    id="admin-sidebar"
    class="fixed inset-y-0 left-0 z-40 w-64 bg-white border-r border-gray-200 transform -translate-x-full lg:translate-x-0 lg:sticky lg:inset-auto lg:top-16 lg:z-10 lg:h-[calc(100dvh-4rem)] lg:shrink-0 lg:self-start transition-transform duration-200 ease-in-out flex flex-col shadow-sm"
>
    {{-- Sidebar Header --}}
    <div class="h-16 px-6 flex items-center justify-between border-b border-gray-100 bg-white">
        <div class="flex items-center gap-3">
            <img src="{{ asset('images/logo-minsatama.png') }}" alt="" class="w-9 h-9 object-contain shrink-0" width="36" height="36">
            <div class="flex flex-col">
                <span class="text-xs font-bold tracking-tight text-gray-900 uppercase">Panel Admin {{ \App\Models\SystemSetting::getShortName() }}</span>
                <span class="text-[11px] text-gray-500 font-medium">Operasional Pendaftaran</span>
            </div>
        </div>

        {{-- Mobile Close Button --}}
        <button
            type="button"
            id="admin-sidebar-close"
            class="inline-flex items-center justify-center min-h-11 min-w-11 p-1.5 rounded-md text-gray-400 hover:text-gray-600 hover:bg-gray-100 lg:hidden focus:outline-none"
            aria-label="Tutup sidebar"
        >
            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
            </svg>
        </button>
    </div>

    {{-- Navigation Menu --}}
    <nav data-sidebar-nav class="flex-1 px-4 py-6 space-y-1 overflow-y-auto">
        <div class="px-3 pb-2 text-[11px] font-bold text-gray-400 uppercase tracking-wider">
            Menu Utama
        </div>

        {{-- Dashboard --}}
        <x-navigation.admin-link :href="route('admin.dashboard')" :active="request()->routeIs('admin.dashboard') || request()->is('admin')" icon="dashboard">Dashboard</x-navigation.admin-link>

        {{-- Data Pendaftar --}}
        @can('view_applicants')
            <x-navigation.admin-link :href="route('admin.applicants.index')" :active="request()->routeIs('admin.applicants*')" icon="users">Data Pendaftar</x-navigation.admin-link>
        @endcan

        @can('export_reports')
            <x-navigation.admin-link :href="route('admin.reports.index')" :active="request()->routeIs('admin.reports.*')" icon="chart">Laporan &amp; Ekspor</x-navigation.admin-link>
        @endcan

        @if(\App\Models\RegistrationReopenWindow::authorizedOperator(auth()->user()))
            <x-navigation.admin-link :href="route('admin.registrations.index')" :active="request()->routeIs('admin.registrations*')" icon="refresh">Buka Ulang Pendaftaran</x-navigation.admin-link>
        @endif

        @can('verify_documents')
        <x-navigation.admin-link :href="route('admin.document-verification.index')" :active="request()->routeIs('admin.document-verification.*')" icon="badge-check">Verifikasi Berkas</x-navigation.admin-link>
        @endcan

        @canany(['manage_admission_periods', 'manage_programs', 'manage_document_requirements'])
        <div class="pt-5 px-3 pb-2 text-[11px] font-bold text-gray-400 uppercase tracking-wider">
            Konfigurasi {{ \App\Models\SystemSetting::getShortName() }}
        </div>
        @endcanany

        @if(auth()->user()?->getRoleNames()->all() === ['superadmin'])
        <x-navigation.admin-link :href="route('admin.annual-config.index')" :active="request()->routeIs('admin.annual-config.*')" icon="sliders">Konfigurasi Tahunan</x-navigation.admin-link>
        @if (Route::has('admin.prestasi-invitations.index'))
        <x-navigation.admin-link :href="route('admin.prestasi-invitations.index')" :active="request()->routeIs('admin.prestasi-invitations.*')" icon="mail">Undangan</x-navigation.admin-link>
        @endif
        @endif

        @can('manage_admission_periods')
        <x-navigation.admin-link :href="route('admin.admission-periods.index')" :active="request()->routeIs('admin.admission-periods.*')" icon="clock">Periode Pendaftaran</x-navigation.admin-link>
        @endcan

        @can('manage_programs')
        <x-navigation.admin-link :href="route('admin.programs.index')" :active="request()->routeIs('admin.programs.*')" icon="grid">Program Pendaftaran</x-navigation.admin-link>
        @endcan

        @can('manage_document_requirements')
        <x-navigation.admin-link :href="route('admin.document-requirements.index')" :active="request()->routeIs('admin.document-requirements.*')" icon="document">Persyaratan Dokumen</x-navigation.admin-link>
        @endcan

        @if(auth()->user()?->can('interview.manage_master') || auth()->user()?->canManageInterviewScores())
        <div class="pt-5 px-3 pb-2 text-[11px] font-bold text-gray-400 uppercase tracking-wider">
            Modul Wawancara
        </div>
        @endif

        @if(auth()->user()?->canManageInterviewScores())
        @if(auth()->user()?->canManageInterviewScores() && auth()->user()->can('interview.manage_master'))
<x-navigation.admin-link :href="route('admin.interview-assignments.index')" :active="request()->routeIs('admin.interview-assignments.*')" icon="user-check">Penugasan Pewawancara</x-navigation.admin-link>
@endif
<x-navigation.admin-link :href="route('admin.interview-recaps.index')" :active="request()->routeIs('admin.interview-recaps.*')" icon="bars">Rekap Nilai Wawancara</x-navigation.admin-link>
        @endif

        @can('verify_documents')
                <x-navigation.admin-link :href="route('admin.interview-attendance.index')" :active="request()->routeIs('admin.interview-attendance.*')" icon="qr">Kehadiran &amp; Dokumen Fisik</x-navigation.admin-link>
<x-navigation.admin-link :href="route('admin.interview-scheduling.index')" :active="request()->routeIs('admin.interview-scheduling.*')" icon="swap">Operasi Penjadwalan</x-navigation.admin-link>
        <x-navigation.admin-link :href="route('admin.schedule-notifications.index')" :active="request()->routeIs('admin.schedule-notifications.*')" icon="bell">Notifikasi Jadwal</x-navigation.admin-link>
        @endcan

        @can('interview.manage_master')
        <x-navigation.admin-link :href="route('admin.interview-batches.index')" :active="request()->routeIs('admin.interview-batches.*')" icon="calendar">Jadwal Wawancara</x-navigation.admin-link>
        <x-navigation.admin-link :href="route('admin.interview-stages.index')" :active="request()->routeIs('admin.interview-stages.*')" icon="clipboard">Tahap &amp; Poin Wawancara</x-navigation.admin-link>
        @endcan

        @canany(['manage_admin_users', 'manage_system_settings', 'manage_communication_settings', 'view_activity_logs'])
        <div class="pt-5 px-3 pb-2 text-[11px] font-bold text-gray-400 uppercase tracking-wider">
            Laporan & Sistem
        </div>
        @endcanany

        @can('manage_admin_users')
            <x-navigation.admin-link :href="route('admin.admin-users.index')" :active="request()->routeIs('admin.admin-users.*')" icon="user-circle">Akun Administrator</x-navigation.admin-link>
            <x-navigation.admin-link :href="route('admin.roles.index')" :active="request()->routeIs('admin.roles.*')" icon="key">Peran &amp; Izin</x-navigation.admin-link>
        @endcan

        @can('manage_system_settings')
            {{-- Pengaturan Sistem (Superadmin) --}}
            <x-navigation.admin-link :href="route('admin.settings.index')" :active="request()->routeIs('admin.settings.*')" icon="cog">Pengaturan Sistem</x-navigation.admin-link>
        @endcan

        @can('manage_communication_settings')
            <x-navigation.admin-link :href="route('admin.communication.index')" :active="request()->routeIs('admin.communication.*')" icon="chat">Pusat Komunikasi</x-navigation.admin-link>
        @endcan

        @can('view_activity_logs')
            <x-navigation.admin-link :href="route('admin.audit-logs.index')" :active="request()->routeIs('admin.audit-logs.*')" icon="list">Audit Aktivitas</x-navigation.admin-link>
        @endcan
    </nav>

    {{-- Sidebar Footer: Admin User Info & Logout --}}
    <div class="p-4 border-t border-gray-100 bg-gray-50/70">
        <div class="flex items-center justify-between gap-3">
            <div class="flex items-center gap-3 min-w-0">
                <div class="w-9 h-9 rounded-full bg-secondary-600 text-white flex items-center justify-center font-bold text-xs uppercase shrink-0">
                    {{ substr(auth()->user()?->name ?? 'AD', 0, 2) }}
                </div>
                <div class="flex flex-col min-w-0">
                    <span class="text-xs font-semibold text-gray-900 truncate">{{ auth()->user()?->name ?? 'Administrator '.\App\Models\SystemSetting::getShortName() }}</span>
                    <span class="text-[11px] text-gray-500 truncate">{{ auth()->user()?->hasRole('superadmin') ? 'Superadmin' : 'Admin '.\App\Models\SystemSetting::getShortName() }}</span>
                </div>
            </div>
            <form method="POST" action="{{ route('admin.logout') }}" class="shrink-0">
                @csrf
                <button type="submit" class="inline-flex items-center justify-center min-h-11 min-w-11 p-1.5 text-gray-400 hover:text-red-600 rounded-lg hover:bg-gray-100 transition" title="Keluar">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h7a3 3 0 013 3v1" />
                    </svg>
                </button>
            </form>
        </div>
    </div>
</aside>

