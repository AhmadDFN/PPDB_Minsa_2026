@php
    $user = auth()->user();
    $institution = \Illuminate\Support\Str::replaceStart(\App\Models\SystemSetting::getShortName().' ', '', \App\Models\SystemSetting::getInstitutionName());
    $menu = [
        ['Beranda', 'home', route('applicant.dashboard'), request()->routeIs('applicant.dashboard'), ''],
        ['Formulir', 'form', route('applicant.biodata.edit'), request()->routeIs('applicant.biodata.*', 'applicant.address.*', 'applicant.parents.*', 'applicant.education.*', 'applicant.program.*'), ''],
        ['Berkas', 'camera', route('applicant.documents.index'), request()->routeIs('applicant.documents.*'), ''],
        ['Ringkasan', 'summary', route('applicant.registration.review'), request()->routeIs('applicant.registration.review'), 'dk'],
    ];
@endphp

{{-- Laptop: menu di atas. HP dan tablet: menu yang sama pindah ke bawah layar, Ringkasan masuk ke Akun. --}}
<header class="ap-bar">
    <div class="in">
        <a class="brand" href="{{ route('applicant.dashboard') }}">
            <img src="{{ asset('images/logo-minsatama.png') }}" alt="" width="52" height="52">
            <span>
                <b>{{ $institution }}</b>
                <span>Pendaftaran siswa baru</span>
            </span>
        </a>

        <nav aria-label="Menu pendaftaran">
            @foreach ($menu as [$label, $icon, $url, $isActive, $class])
                <a href="{{ $url }}" @class([$class => $class !== '']) @if ($isActive) aria-current="page" @endif><x-applicant.icon :name="$icon" />{{ $label }}</a>
            @endforeach
            <button type="button" id="applicant-account-button" aria-expanded="false" aria-controls="applicant-account-panel"><x-applicant.icon name="person" />Akun</button>
        </nav>
    </div>

    <div class="pan" id="applicant-account-panel" hidden>
        <div class="who">
            <b>{{ $user?->applicant?->full_name ?? $user?->name }}</b>
            NIK {{ \App\Support\NikManager::readableMask($user?->getMaskedNik() ?? '-') }}
        </div>
        <a class="ph" href="{{ route('applicant.registration.review') }}"><x-applicant.icon name="summary" />Ringkasan isian</a>
        <a href="{{ route('applicant.password.change') }}"><x-applicant.icon name="key" />Ganti kata sandi</a>
        <a href="{{ url('/') }}"><x-applicant.icon name="globe" />Situs madrasah</a>
        <label class="tema">Tampilan <x-ui.theme-switch /></label>
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit" class="out"><x-applicant.icon name="logout" />Keluar dari akun</button>
        </form>
    </div>
</header>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const button = document.getElementById('applicant-account-button');
    const panel = document.getElementById('applicant-account-panel');
    if (!button || !panel) return;

    const show = function (isOpen) {
        panel.hidden = !isOpen;
        button.setAttribute('aria-expanded', String(isOpen));
    };

    button.addEventListener('click', function () { show(panel.hidden); });
    document.addEventListener('click', function (event) {
        if (!panel.contains(event.target) && !button.contains(event.target)) show(false);
    });
    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && !panel.hidden) {
            show(false);
            button.focus();
        }
    });
});
</script>
