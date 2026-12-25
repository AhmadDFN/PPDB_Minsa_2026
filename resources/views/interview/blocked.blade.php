@extends('layouts.interviewer', ['title' => 'Belum Bisa Dilanjutkan'])

@section('content')
<div class="space-y-4">
    <section role="alert" class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-amber-900">
        <h1 class="text-lg font-bold">Belum bisa dilanjutkan</h1>
        <p class="mt-2 text-sm">{{ $message }}</p>
    </section>
    <a href="{{ route('interview.index') }}" class="inline-block rounded-lg bg-emerald-700 px-4 py-3 font-semibold text-white">Kembali ke daftar penugasan</a>
</div>
@endsection
