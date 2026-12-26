<x-layouts.admin title="Konfigurasi Tahunan">
    <x-slot:header><div><p class="text-xs font-bold uppercase tracking-wider text-primary-600">Konfigurasi {{ \App\Models\SystemSetting::getShortName() }}</p><h1 class="text-2xl font-bold text-gray-900">Konfigurasi Tahunan (Draft)</h1><p class="mt-1 text-sm text-gray-500">Pengaturan draft internal per tahun ajaran. Pembekuan (seal) hanya menyimpan riwayat internal — belum ada publikasi.</p></div></x-slot:header>

    <div class="space-y-4">
        <div class="rounded-xl border border-gray-200 bg-white overflow-x-auto">
            <table class="table-cards min-w-full text-sm">
                <thead class="bg-gray-50 text-left text-xs uppercase text-gray-500"><tr><th class="px-5 py-3">Tahun Ajaran</th><th class="px-5 py-3">Institusi</th><th class="px-5 py-3">Versi Draf</th><th class="px-5 py-3">Riwayat</th><th class="px-5 py-3"></th></tr></thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($configs as $config)
                        <tr>
                            <td data-label="Tahun Ajaran" class="px-5 py-4 font-semibold text-gray-900">{{ $config->academic_year }}</td>
                            <td data-label="Institusi" class="px-5 py-4 text-gray-600">{{ $config->institution_name }} <span class="text-xs text-gray-400">({{ $config->institution_abbreviation }})</span></td>
                            <td data-label="Versi Draf" class="px-5 py-4"><span class="rounded-full px-2 py-1 text-xs bg-amber-50 text-amber-700">v{{ $config->version }} • draft</span></td>
                            <td data-label="Riwayat" class="px-5 py-4 text-gray-600">{{ $revisions->where('academic_year_configuration_id', $config->id)->count() }} revisi dibekukan</td>
                            <td data-actions class="px-5 py-4 text-right"><a class="text-primary-700 font-semibold" href="{{ route('admin.annual-config.show', $config) }}">Buka editor</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-5 py-10 text-center text-gray-500">Belum ada konfigurasi tahunan.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="grid gap-4 md:grid-cols-2">
            <form method="POST" action="{{ route('admin.annual-config.store') }}" class="rounded-xl border border-gray-200 bg-white p-5 space-y-3">
                @csrf
                <h2 class="font-semibold text-gray-900">Buat draft baru</h2>
                <label class="block text-sm font-semibold">Tahun ajaran
                    <input name="academic_year" value="{{ old('academic_year') }}" placeholder="2027/2028" required class="mt-1 w-full rounded-lg border-gray-300">
                </label>
                <label class="block text-sm font-semibold">Nama institusi
                    <input name="institution_name" value="{{ old('institution_name') }}" maxlength="160" required class="mt-1 w-full rounded-lg border-gray-300">
                </label>
                <label class="block text-sm font-semibold">Singkatan
                    <input name="institution_abbreviation" value="{{ old('institution_abbreviation') }}" maxlength="40" required class="mt-1 w-full rounded-lg border-gray-300">
                </label>
                @error('academic_year')<p class="text-xs text-red-600">{{ $message }}</p>@enderror
                @error('institution_name')<p class="text-xs text-red-600">{{ $message }}</p>@enderror
                @error('institution_abbreviation')<p class="text-xs text-red-600">{{ $message }}</p>@enderror
                <button class="rounded-lg bg-primary-600 px-4 py-2 text-sm font-semibold text-white min-h-11">Buat draft</button>
                <p class="text-xs text-gray-500">Tanggal acuan usia otomatis 1 Juli tahun pertama dan dapat diubah di editor.</p>
            </form>

            <form method="POST" action="{{ route('admin.annual-config.clone') }}" class="rounded-xl border border-gray-200 bg-white p-5 space-y-3">
                @csrf
                <h2 class="font-semibold text-gray-900">Klon dari riwayat dibekukan</h2>
                <label class="block text-sm font-semibold">Revisi sumber
                    <select name="revision_id" required class="mt-1 w-full rounded-lg border-gray-300">
                        <option value="" disabled {{ old('revision_id') === null ? 'selected' : '' }}>Pilih revisi…</option>
                        @foreach($revisions as $revision)
                            <option value="{{ $revision->id }}" @selected(old('revision_id') == $revision->id)>{{ ($years->get($revision->academic_year_configuration_id) ?? '?') }} — v{{ $revision->version }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="block text-sm font-semibold">Tahun ajaran tujuan
                    <input name="academic_year" value="{{ old('academic_year') }}" placeholder="2028/2029" required class="mt-1 w-full rounded-lg border-gray-300">
                </label>
                @error('revision_id')<p class="text-xs text-red-600">{{ $message }}</p>@enderror
                @error('academic_year')<p class="text-xs text-red-600">{{ $message }}</p>@enderror
                <button class="rounded-lg bg-primary-600 px-4 py-2 text-sm font-semibold text-white min-h-11">Klon draft</button>
                <p class="text-xs text-gray-500">Hanya metadata konfigurasi yang diklon: tanpa pendaftar, nilai, dokumen, atau tanggal. Tanggal wajib ditinjau ulang.</p>
            </form>
        </div>
    </div>
</x-layouts.admin>
