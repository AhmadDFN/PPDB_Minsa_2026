@extends('layouts.interviewer', ['title' => 'Penilaian Wawancara'])

@section('content')
<div class="space-y-5 pb-12">
    <a href="{{ route('interview.index') }}" class="inline-block rounded-lg border px-4 py-3 text-sm">Kembali</a>
    @if(session('success')) <p role="status" class="rounded-lg bg-emerald-50 p-3 text-emerald-900">{{ session('success') }}</p> @endif
    @if($errors->any()) <div role="alert" class="rounded-lg bg-red-50 p-3 text-red-900">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div> @endif
    <section class="flex gap-4 rounded-xl border bg-white p-4">
        <img src="{{ route('interview.session.photo', $session) }}" alt="Pas foto calon siswa" class="h-28 w-20 rounded-lg object-cover">
        <div class="min-w-0">
            <h1 class="text-lg font-bold break-words">{{ $session->registration->applicant?->full_name }}</h1>
            <p class="text-sm">Nomor resmi: {{ $session->registration->registration_number }}</p>
            <p class="text-sm">{{ $session->stage->title }} · {{ $sessionBatch->title }}</p>
            <p class="text-sm text-emerald-800">Check-in dan pemeriksaan fisik terpenuhi.</p>
        </div>
    </section>
    @if($assessment)
        @php($saved = $assessment['assessment'])
        <section class="rounded-xl border bg-white p-4 space-y-4">
            <h2 class="font-bold">Penilaian {{ $session->stage->title }}</h2>
            <p class="text-sm text-gray-600">Revisi nilai {{ $assessment['revision'] }} · Skala v{{ $assessment['rubric']['version'] }}. Tidak ada penyimpanan otomatis.</p>
            @if($saved && ($saved['data_revision'] !== $assessment['data_revision'] || $saved['schedule_revision'] !== $assessment['schedule_revision']))
                <p role="alert" class="rounded-lg bg-amber-50 p-3 text-sm">Draft berasal dari revisi data atau jadwal sebelumnya. Periksa ulang seluruh nilai sebelum menyimpan.</p>
            @endif
            <form id="versioned-assessment-form" method="POST" action="{{ route('interview.assessment.draft', $session) }}" class="space-y-4">
                @csrf
                <input type="hidden" name="data_revision" value="{{ $assessment['data_revision'] }}">
                <input type="hidden" name="schedule_revision" value="{{ $assessment['schedule_revision'] }}">
                <input type="hidden" name="expected_revision" value="{{ $assessment['revision'] }}">
                <input type="hidden" name="expected_rubric_version" value="{{ $assessment['rubric']['version'] }}">
                @foreach($assessment['rubric']['bounds'] as $key => $rule)
                    <label for="value-{{ $key }}" class="block text-sm font-semibold">{{ ucfirst($key) }}
                        @if(($rule['type'] ?? null) === 'text')
                            <input id="value-{{ $key }}" name="values[{{ $key }}]" type="text" maxlength="100" value="{{ $saved['values'][$key] ?? '' }}" class="block w-full rounded-lg border p-3">
                        @else
                            <span class="font-normal text-gray-600">({{ $rule['min'] }}–{{ $rule['max'] }})</span>
                            <input id="value-{{ $key }}" name="values[{{ $key }}]" type="number" step="1" min="{{ $rule['min'] }}" max="{{ $rule['max'] }}" value="{{ $saved['values'][$key] ?? '' }}" class="block w-full rounded-lg border p-3">
                        @endif
                    </label>
                @endforeach
                <label class="block text-sm font-semibold">Catatan
                    <textarea name="notes" maxlength="1000" rows="4" class="block w-full rounded-lg border p-3">{{ $saved['notes'] ?? '' }}</textarea>
                </label>
                @if($saved && $saved['total'] !== null)<p class="text-sm">Total tersimpan: {{ $saved['total'] }}</p>@endif
                <div class="flex flex-wrap gap-3">
                    <button type="submit" class="rounded-lg border px-4 py-3 font-semibold">Simpan draft</button>
                    <button type="submit" formaction="{{ route('interview.assessment.final', $session) }}" onclick="return confirm('Finalisasi nilai? Perubahan berikutnya memerlukan reopen oleh Superadmin.')" class="rounded-lg bg-emerald-700 px-4 py-3 font-semibold text-white">Final dan kunci</button>
                </div>
            </form>
        </section>
    @else
        <p role="alert" class="rounded-lg bg-amber-50 p-4 text-amber-900">Skala penilaian belum tersedia. Hubungi Superadmin.</p>
    @endif
    @if(!$assessment || $assessment['revision'] === 0)
        <form method="POST" action="{{ route('interview.session.cancel', $session) }}" onsubmit="return confirm('Batalkan sesi kosong?')">
            @csrf
            <button class="rounded-lg border px-4 py-3 text-red-700">Batalkan sesi kosong</button>
        </form>
    @endif
</div>
@endsection
