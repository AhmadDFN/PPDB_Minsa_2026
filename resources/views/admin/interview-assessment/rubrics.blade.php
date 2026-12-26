<x-layouts.admin title="Skala Calistung">
<div class="space-y-4">
    <h1 class="text-2xl font-bold">Konfigurasi Skala Calistung</h1>
    <p class="text-sm text-gray-600">Tetapkan skala sebelum data penilaian pertama tersimpan. Tidak ada skala default yang diasumsikan.</p>
    @if(session('success')) <p role="status" class="rounded-lg bg-emerald-50 p-3">{{ session('success') }}</p> @endif
    @if($errors->any()) <div role="alert" class="rounded-lg bg-red-50 p-3">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div> @endif
    @forelse($stages as $stage)
        @php($rubric = $rubrics->get($stage->id))
        <section class="rounded-xl border bg-white p-4">
            <h2 class="font-semibold">{{ $stage->title }}</h2>
            <p class="text-sm text-gray-600">Versi {{ $rubric?->version ?? 0 }}</p>
            @if(in_array($stage->id, $locked, true))
                <p class="text-sm text-amber-900">Skala terkunci karena data penilaian sudah tersedia.</p>
                @foreach($rubric?->bounds ?? [] as $key => $range)<p>{{ ucfirst($key) }}: {{ $range['min'] }}–{{ $range['max'] }}</p>@endforeach
            @else
                <form method="POST" action="{{ route('admin.interview-assessment.rubric', $stage) }}" class="mt-3 space-y-3">
                    @csrf @method('PUT')
                    <input type="hidden" name="expected_version" value="{{ $rubric?->version ?? 0 }}">
                    @foreach(['membaca','menulis','berhitung'] as $key)
                        <fieldset class="grid grid-cols-2 gap-3 border p-3 rounded-lg">
                            <legend class="font-semibold">{{ ucfirst($key) }}</legend>
                            <label>Minimum<input type="number" required name="bounds[{{ $key }}][min]" min="0" max="9999" step="1" value="{{ $rubric?->bounds[$key]['min'] ?? '' }}" class="block w-full rounded-lg border p-2"></label>
                            <label>Maksimum<input type="number" required name="bounds[{{ $key }}][max]" min="1" max="10000" step="1" value="{{ $rubric?->bounds[$key]['max'] ?? '' }}" class="block w-full rounded-lg border p-2"></label>
                        </fieldset>
                    @endforeach
                    <label class="block">Alasan<textarea required maxlength="500" name="reason" class="block w-full rounded-lg border p-2"></textarea></label>
                    <button class="rounded-lg bg-emerald-700 px-4 py-3 text-white">Simpan skala</button>
                </form>
            @endif
        </section>
    @empty <p>Belum ada tahap Calistung aktif.</p> @endforelse
</div>
</x-layouts.admin>
