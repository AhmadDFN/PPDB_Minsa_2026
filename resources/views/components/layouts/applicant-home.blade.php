{{-- Beranda wali murid: kanvas terang, tulisan besar, satu menu. Halaman isian masih memakai layouts.applicant. --}}
@props(['title' => 'Beranda'])

@php
    $user = auth()->user();
    $menuLink = 'flex min-h-12 items-center rounded-lg px-4 text-base font-semibold text-gray-900 hover:bg-secondary-50';
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ $title }} — PPDBM MIN 1 Kota Madiun</title>

    <link rel="icon" type="image/png" href="{{ asset('images/logo-minsatama.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('images/logo-minsatama.png') }}">

    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="applicant-home flex min-h-screen flex-col bg-white font-sans text-base text-gray-900 antialiased">
    <a href="#main-content" class="sr-only focus:not-sr-only focus:absolute focus:left-2 focus:top-2 focus:z-50 focus:rounded-lg focus:bg-white focus:px-4 focus:py-3 focus:font-bold focus:text-secondary-800">
        Langsung ke isi halaman
    </a>

    <header class="bg-secondary-800 text-white">
        <details class="group mx-auto max-w-xl">
            <summary class="flex cursor-pointer list-none items-center justify-between gap-4 px-4 py-3 [&::-webkit-details-marker]:hidden">
                <span class="min-w-0">
                    <span class="block text-base font-bold">{{ \App\Models\SystemSetting::getInstitutionName() }}</span>
                    <span class="block truncate text-base">Pendaftaran {{ $user?->applicant?->full_name ?? $user?->name }}</span>
                </span>
                <span class="inline-flex min-h-12 shrink-0 items-center rounded-lg border-2 border-white px-4 text-base font-bold">
                    <span class="group-open:hidden">Menu</span>
                    <span class="hidden group-open:inline">Tutup</span>
                </span>
            </summary>

            <nav class="mx-4 mb-4 rounded-xl bg-white p-2" aria-label="Menu pendaftaran">
                <a href="{{ route('applicant.dashboard') }}" class="{{ $menuLink }}" aria-current="page">Beranda</a>
                <a href="{{ route('applicant.biodata.edit') }}" class="{{ $menuLink }}">Isi data</a>
                <a href="{{ route('applicant.documents.index') }}" class="{{ $menuLink }}">Foto berkas</a>
                <a href="{{ route('applicant.registration.review') }}" class="{{ $menuLink }}">Periksa dan kirim</a>
                <a href="{{ route('applicant.password.change') }}" class="{{ $menuLink }}">Ganti kata sandi</a>
                <a href="{{ url('/') }}" class="{{ $menuLink }}">Halaman depan</a>
                <form method="POST" action="{{ route('logout') }}" class="mt-2 border-t border-gray-200 pt-2">
                    @csrf
                    <button type="submit" class="flex min-h-12 w-full items-center rounded-lg px-4 text-left text-base font-semibold text-red-700 hover:bg-red-50">Keluar</button>
                </form>
            </nav>
        </details>
    </header>

    <main id="main-content" class="mx-auto w-full max-w-xl flex-1 space-y-8 px-4 py-6">
        @foreach (['success' => 'success', 'error' => 'danger', 'warning' => 'warning', 'info' => 'info'] as $key => $type)
            @if (session($key))
                <x-ui.alert :type="$type"><span class="text-base">{{ session($key) }}</span></x-ui.alert>
            @endif
        @endforeach

        {{ $slot }}
    </main>
</body>
</html>
