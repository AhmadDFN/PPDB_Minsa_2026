@extends('layouts.interviewer', ['title' => 'Check-in Wawancara'])
@section('content')
<div class="space-y-4">
    <a href="{{ route('interview.index') }}" class="underline">Kembali</a>
    @if(session('success')) <p role="status">{{ session('success') }}</p> @endif
    <section class="rounded-xl border bg-white p-4">
        <h1 class="font-bold">Check-in nomor {{ $number }}</h1>
        <p>{{ $batch->title }}</p>
        <p>Kehadiran: {{ $status['attendance'] === 'checked_in' ? 'Hadir' : 'Belum check-in' }}</p>
        <p>Dokumen fisik: {{ ['pending'=>'Belum diperiksa','matched'=>'Sesuai','mismatch'=>'Tidak sesuai / HOLD'][$status['physical']] }}</p>
        @if($status['attendance'] !== 'checked_in')
            <form method="POST" action="{{ route('interview.attendance.check-in', [$status['registration_id'], $status['batch_id']]) }}" class="mt-3">
                @csrf
                <input type="hidden" name="data_revision" value="{{ $status['data_revision'] }}">
                <input type="hidden" name="schedule_revision" value="{{ $status['schedule_revision'] }}">
                <button class="rounded-lg bg-emerald-700 px-4 py-3 text-white">Catat kehadiran</button>
            </form>
        @endif
        <p class="mt-3 text-sm text-gray-600">Pemeriksaan fisik dilakukan oleh Admin/PTSP. Check-in tidak melewati urutan tahap atau membuka penilaian secara otomatis.</p>
    </section>
</div>
@endsection
