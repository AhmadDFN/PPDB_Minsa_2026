<x-layouts.admin title="Kehadiran Wawancara">
<div class="space-y-4">
    <h1 class="text-2xl font-bold">Kehadiran dan Dokumen Fisik</h1>
    <p class="text-sm text-gray-600">Status operasional batch periode aktif. Nilai dan catatan wawancara tidak ditampilkan.</p>
    @if(session('success')) <p role="status" class="rounded-lg bg-emerald-50 p-3">{{ session('success') }}</p> @endif
    @if($errors->any()) <div role="alert" class="rounded-lg bg-red-50 p-3">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div> @endif
    <form method="GET" action="{{ route('admin.interview-attendance.index') }}" class="rounded-xl border bg-white p-4 flex flex-wrap gap-3 items-end">
        <label class="text-sm">Batch<select name="batch_id" required class="block rounded-lg border p-2"><option value="">Pilih batch</option>@foreach($batches as $item)<option value="{{ $item->id }}" @selected($batch?->id === $item->id)>{{ $item->title }}</option>@endforeach</select></label>
        <label class="text-sm">Nomor resmi (opsional)<input name="number" inputmode="numeric" pattern="[0-9]*" value="{{ $number }}" class="block rounded-lg border p-2"></label>
        <button class="rounded-lg bg-emerald-700 px-4 py-2 text-white">Tampilkan</button>
    </form>
    @if($batch)
        <a class="text-sm underline" href="{{ route('admin.interview-scheduling.index') }}">Pengaturan jadwal / susulan</a>
        @foreach($rows as $row)
            <article class="rounded-xl border bg-white p-4">
                <h2 class="font-semibold">{{ $row['number'] }} — {{ $row['name'] }}</h2>
                @if($row['status'])
                    @php($status = $row['status'])
                    <p class="text-sm">Kehadiran: {{ $status['attendance'] === 'checked_in' ? 'Hadir' : 'Belum check-in' }} · Dokumen fisik: {{ ['pending'=>'Belum diperiksa','matched'=>'Sesuai','mismatch'=>'Tidak sesuai / HOLD'][$status['physical']] }}</p>
                    @if($status['attendance'] !== 'checked_in')
                        <form method="POST" action="{{ route('admin.interview-attendance.check-in', [$status['registration_id'],$status['batch_id']]) }}" class="mt-3">
                            @csrf
                            <input type="hidden" name="data_revision" value="{{ $status['data_revision'] }}">
                            <input type="hidden" name="schedule_revision" value="{{ $status['schedule_revision'] }}">
                            <button class="rounded-lg bg-emerald-700 text-white px-4 py-2">Catat kehadiran</button>
                        </form>
                    @else
                        <form method="POST" action="{{ route('admin.interview-attendance.physical', [$status['registration_id'],$status['batch_id']]) }}" class="mt-3 grid gap-3 md:grid-cols-2">
                            @csrf
                            <input type="hidden" name="data_revision" value="{{ $status['data_revision'] }}">
                            <input type="hidden" name="schedule_revision" value="{{ $status['schedule_revision'] }}">
                            <input type="hidden" name="expected_revision" value="{{ $status['revision'] }}">
                            <label class="text-sm">Hasil pemeriksaan seluruh dokumen asli<select name="physical" required class="block w-full rounded-lg border p-2"><option value="">Pilih hasil</option><option value="matched">Sesuai</option><option value="mismatch">Tidak sesuai / HOLD</option></select></label>
                            <label class="text-sm">Alasan / hasil pemeriksaan<input name="reason" required maxlength="500" class="block w-full rounded-lg border p-2"></label>
                            <button class="rounded-lg border px-4 py-2">Simpan pemeriksaan</button>
                        </form>
                    @endif
                @else
                    <p class="text-sm text-amber-900">Belum memenuhi syarat jadwal terpublikasi / verifikasi terkini. Periksa penjadwalan atau koreksi data.</p>
                @endif
            </article>
        @endforeach
        @if($rows->isEmpty()) <p>Tidak ada pendaftar untuk filter ini.</p> @endif
        <x-admin.list-footer :paginator="$rows" />
    @endif
</div>
</x-layouts.admin>
