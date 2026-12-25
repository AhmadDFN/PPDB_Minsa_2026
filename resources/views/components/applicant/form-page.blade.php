{{-- Kerangka ketujuh halaman formulir wali: judul, bilah langkah, petunjuk, draf, dan pesan galat. --}}
@props(['step', 'heading', 'lead' => null, 'errorList' => true])

@php
    $guide = app(\App\Services\Applicant\FormStepService::class)->build(auth()->user()->applicant, $step);
    $draftState = request()->attributes->get('sectionDraftState');
@endphp

<div class="ap-form" data-step-name="{{ $guide['current']['label'] }}" data-next-name="{{ $guide['next']['label'] ?? '' }}">
    <a href="{{ route('applicant.dashboard') }}" class="back"><x-applicant.icon name="back" :stroke="2.5" />Beranda</a>
    <h1>{{ $heading }}</h1>
    @if ($lead)
        <p class="lead">{{ $lead }}</p>
    @endif

    <div class="ap-guide">
        <x-applicant.form-steps :guide="$guide" />

        @if ($guide['submitted'])
            <p class="tip"><x-applicant.icon name="send" /><span>Pendaftaran sudah dikirim. Perubahan hanya bisa disimpan bila panitia membuka akses koreksi.</span></p>
        @else
            <ul class="tips">
                <li>
                    <x-applicant.icon name="form" />
                    <span><b>Siapkan sekarang</b> {{ $guide['prepare'] }}.</span>
                </li>
                <li>
                    <x-applicant.icon name="arrow" />
                    <span>
                        @if ($step === 7 && $guide['behind'] !== [])
                            <b>Lengkapi dulu</b>
                            @foreach ($guide['behind'] as $missing)<a href="{{ $missing['url'] }}">{{ $missing['label'] }}</a>@if (! $loop->last), @endif @endforeach
                        @elseif ($step === 7)
                            <b>Sesudah ini</b> Kirim ke panitia, lalu tunggu hasil pemeriksaan.
                        @else
                            <b>Sesudah ini</b> {{ $guide['next']['label'] }}@if ($guide['next']['status'] === 'done'), sudah lengkap.@if ($guide['pending']) Yang belum: <a href="{{ $guide['pending']['url'] }}">{{ $guide['pending']['label'] }}</a>.@endif @else.@endif
                        @endif
                    </span>
                </li>
            </ul>
        @endif

        @if ($draftState)
            <div id="section-draft-toolbar" class="draft" data-state="{{ json_encode($draftState, JSON_THROW_ON_ERROR) }}">
                <p id="section-draft-status" role="status" aria-live="polite">{{ $draftState['pending'] ? 'Ada isian yang belum sempat disimpan. Pulihkan atau buang dulu.' : 'Isian belum berubah.' }}</p>
                @if ($draftState['pending'])
                    <a id="section-draft-restore" class="btn btn-accent" href="{{ request()->url().'?restore_draft=1' }}">Pulihkan isian</a>
                    <button id="section-draft-discard" type="button" class="btn btn-outline" hidden>Buang</button>
                @endif
                <button id="section-draft-retry" type="button" class="btn btn-outline" hidden>Coba lagi</button>
                <a id="section-draft-reload" class="btn btn-outline" href="{{ request()->url() }}" hidden>Muat ulang</a>
                <noscript><p>Aktifkan JavaScript supaya isian tersimpan otomatis. Tombol Simpan tetap bisa dipakai.</p></noscript>
            </div>
        @endif
    </div>

    @if ($errorList && $errors->any())
        <div id="form-error-summary" class="ap-errors" tabindex="-1" aria-labelledby="form-error-title">
            <h2 id="form-error-title">{{ count($errors->all()) }} isian perlu diperbaiki</h2>
            <p>Tekan salah satu untuk langsung ke isiannya.</p>
            <ul>
                @foreach ($errors->getMessages() as $field => $messages)
                    @foreach ($messages as $message)
                        <li><a href="#{{ $field }}">{{ $message }}</a></li>
                    @endforeach
                @endforeach
            </ul>
        </div>
    @endif

    {{ $slot }}

    {{-- Muncul saat formulir disimpan sampai halaman berikutnya siap. --}}
    <div class="ap-busy" id="form-busy" hidden>
        <div class="box" role="status" aria-live="assertive">
            <span class="ring" aria-hidden="true"></span>
            <b id="form-busy-title">Menyimpan…</b>
            <span id="form-busy-note">Jangan tutup halaman ini.</span>
        </div>
    </div>
</div>
