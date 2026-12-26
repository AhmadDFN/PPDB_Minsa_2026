<x-layouts.admin title="Penugasan Pewawancara">
<div class="space-y-5">
    <h1 class="text-2xl font-bold">Penugasan Pewawancara</h1>
    <a class="underline" href="{{ route('admin.interview-assessment.rubrics') }}">Konfigurasi skala Calistung</a>
    <p class="text-sm text-gray-600">Satu akun dapat ditugaskan ke beberapa tahap dan batch. Pencabutan akses tidak menghapus histori.</p>
    @if(session('success')) <p role="status" class="rounded-lg bg-emerald-50 p-3">{{ session('success') }}</p> @endif
    @if($errors->any()) <div role="alert" class="rounded-lg bg-red-50 p-3">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div> @endif
    <section class="rounded-xl border bg-white p-4">
        <h2 class="font-bold mb-3">Tambah penugasan</h2>
        <form method="POST" action="{{ route('admin.interview-assignments.store') }}" class="grid gap-3 md:grid-cols-2">
            @csrf
            <label class="text-sm">Pewawancara aktif
                <select name="user_id" required class="block w-full rounded-lg border p-2"><option value="">Pilih akun</option>@foreach($interviewers as $user)<option value="{{ $user->id }}">{{ $user->name }}</option>@endforeach</select>
            </label>
            <label class="text-sm">Tahap
                <select name="interview_stage_id" required class="block w-full rounded-lg border p-2"><option value="">Pilih tahap</option>@foreach($stages as $stage)<option value="{{ $stage->id }}">{{ $stage->title }}</option>@endforeach</select>
            </label>
            <label class="text-sm">Batch
                <select name="interview_batch_id" required class="block w-full rounded-lg border p-2"><option value="">Pilih batch</option>@foreach($batches as $batch)<option value="{{ $batch->id }}">{{ $batch->title }} ({{ $batch->schedule_kind }})</option>@endforeach</select>
            </label>
            <label class="text-sm">Izin import Psikologi (Excel belum tersedia)
                <select name="can_import" class="block w-full rounded-lg border p-2"><option value="0">Tidak</option><option value="1">Ya</option></select>
            </label>
            <input type="hidden" name="is_active" value="1">
            <label class="text-sm md:col-span-2">Alasan<textarea name="reason" required maxlength="500" class="block w-full rounded-lg border p-2">{{ old('reason') }}</textarea></label>
            <button class="rounded-lg bg-emerald-700 px-4 py-3 text-white">Simpan penugasan</button>
        </form>
    </section>
    <section class="space-y-3">
        <h2 class="font-bold">Daftar penugasan</h2>
        @forelse($items as $item)
            <div class="rounded-xl border bg-white p-4">
                <p class="font-semibold">{{ $item->user?->name }} — {{ $item->stage?->title }} — {{ $item->batch?->title }}</p>
                <p class="text-sm">{{ $item->is_active ? 'Aktif' : 'Nonaktif' }} · Import {{ $item->can_import ? 'diizinkan' : 'tidak diizinkan' }}</p>
                <form method="POST" action="{{ route('admin.interview-assignments.update', $item) }}" class="mt-3 grid gap-3 md:grid-cols-3">
                    @csrf @method('PUT')
                    <label class="text-sm">Status<select name="is_active" class="block w-full rounded-lg border p-2"><option value="1" @selected($item->is_active)>Aktif</option><option value="0" @selected(!$item->is_active)>Nonaktif</option></select></label>
                    <label class="text-sm">Import<select name="can_import" class="block w-full rounded-lg border p-2"><option value="0" @selected(!$item->can_import)>Tidak</option><option value="1" @selected($item->can_import)>Ya</option></select></label>
                    <label class="text-sm">Alasan<input name="reason" required maxlength="500" class="block w-full rounded-lg border p-2"></label>
                    <button class="rounded-lg border px-4 py-2">Perbarui penugasan</button>
                </form>
            </div>
        @empty <p>Belum ada penugasan.</p> @endforelse
        {{ $items->links() }}
    </section>
</div>
</x-layouts.admin>