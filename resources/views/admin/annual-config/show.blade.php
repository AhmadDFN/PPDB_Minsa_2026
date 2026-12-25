<x-layouts.admin title="Editor Konfigurasi {{ $config->academic_year }}">
    <x-slot:header><div><p class="text-xs font-bold uppercase tracking-wider text-primary-600">Konfigurasi Tahunan</p><h1 class="text-2xl font-bold text-gray-900">{{ $config->academic_year }} — Draft v{{ $config->version }}</h1><p class="mt-1 text-sm text-gray-500">Seal hanya membekukan riwayat internal, bukan publikasi. Perubahan pada versi lama akan ditolak.</p></div></x-slot:header>

    <div class="space-y-4">
        <div class="rounded-xl border border-gray-200 bg-white p-5">
            <form method="POST" action="{{ route('admin.annual-config.details', $config) }}" class="grid gap-4 md:grid-cols-4 items-end">
                @csrf
                <input type="hidden" name="id" value="{{ $config->id }}">
                <input type="hidden" name="version" value="{{ $config->version }}">
                <label class="block text-sm font-semibold">Nama institusi
                    <input name="institution_name" value="{{ old('institution_name', $config->institution_name) }}" maxlength="160" required class="mt-1 w-full rounded-lg border-gray-300">
                </label>
                <label class="block text-sm font-semibold">Singkatan
                    <input name="institution_abbreviation" value="{{ old('institution_abbreviation', $config->institution_abbreviation) }}" maxlength="40" required class="mt-1 w-full rounded-lg border-gray-300">
                </label>
                <label class="block text-sm font-semibold">Tanggal acuan usia
                    <input type="date" name="age_reference_date" value="{{ old('age_reference_date', $config->age_reference_date->toDateString()) }}" required class="mt-1 w-full rounded-lg border-gray-300">
                </label>
                <button class="rounded-lg bg-primary-600 px-4 py-2 text-sm font-semibold text-white min-h-11">Simpan detail</button>
                @error('institution_name')<p class="text-xs text-red-600 md:col-span-4">{{ $message }}</p>@enderror
                @error('institution_abbreviation')<p class="text-xs text-red-600 md:col-span-4">{{ $message }}</p>@enderror
                @error('age_reference_date')<p class="text-xs text-red-600 md:col-span-4">{{ $message }}</p>@enderror
            </form>
        </div>

        <div class="rounded-xl border border-gray-200 bg-white p-5">
            <div class="flex flex-wrap items-center gap-2">
                <span class="text-xs font-bold uppercase text-gray-400 mr-1">Grup pilihan:</span>
                @foreach($groups as $group)
                    <a href="{{ route('admin.annual-config.show', ['annualConfig' => $config, 'group' => $group]) }}"
                       class="rounded-full px-3 py-1.5 text-xs font-semibold min-h-11 inline-flex items-center {{ $group === $selectedGroup ? 'bg-primary-600 text-white' : 'bg-gray-100 text-gray-700 hover:bg-gray-200' }}">{{ $group }}</a>
                @endforeach
            </div>
            @if($labelReadonly)<p class="mt-3 text-xs text-amber-700 bg-amber-50 rounded-lg px-3 py-2">Grup ini berisi nilai numerik/rentang dengan makna tetap — label tidak dapat diubah. Urutan dan status aktif masih dapat disesuaikan.</p>@endif
            <div class="mt-4 space-y-2">
                @forelse($options as $option)
                    <form method="POST" action="{{ route('admin.annual-config.option', $config) }}" class="flex flex-wrap items-center gap-3 rounded-lg border border-gray-100 bg-gray-50/60 px-3 py-2">
                        @csrf
                        <input type="hidden" name="id" value="{{ $config->id }}">
                        <input type="hidden" name="version" value="{{ $config->version }}">
                        <input type="hidden" name="group_key" value="{{ $selectedGroup }}">
                        <input type="hidden" name="code" value="{{ $option['code'] }}">
                        <span class="text-xs text-gray-400 w-28 shrink-0 font-mono">{{ $option['code'] }}</span>
                        @if($labelReadonly)
                            <span class="text-sm text-gray-700 w-56 shrink-0 truncate" title="{{ $option['label'] }}">{{ $option['label'] }}</span>
                        @else
                            <label class="sr-only" for="label-{{ $option['code'] }}">Label {{ $option['code'] }}</label>
                            <input id="label-{{ $option['code'] }}" name="label" value="{{ old('label', $option['label']) }}" maxlength="160" required class="w-56 rounded-lg border-gray-300">
                        @endif
                        <label class="text-xs text-gray-500">Urutan
                            <input name="sort_order" type="number" min="1" max="65535" value="{{ old('sort_order', $option['sort_order']) }}" required class="w-20 rounded-lg border-gray-300">
                        </label>
                        <label class="flex items-center gap-1.5 text-xs text-gray-600"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $option['is_active'])) class="rounded border-gray-300"> Aktif</label>
                        <button class="ml-auto rounded-lg bg-gray-800 px-3 py-2 text-xs font-semibold text-white min-h-11">Simpan</button>
                    </form>
                @empty
                    <p class="px-3 py-6 text-center text-gray-500">Tidak ada pilihan pada grup ini.</p>
                @endforelse
            </div>
        </div>

        <div class="grid gap-4 md:grid-cols-2">
            <form method="POST" action="{{ route('admin.annual-config.seal', $config) }}" class="rounded-xl border border-gray-200 bg-white p-5 space-y-2">
                @csrf
                <input type="hidden" name="id" value="{{ $config->id }}">
                <input type="hidden" name="version" value="{{ $config->version }}">
                <h2 class="font-semibold text-gray-900">Bekukan versi {{ $config->version }}</h2>
                <p class="text-xs text-gray-500">Membuat snapshot internal untuk ditinjau. Snapshot tidak dapat diubah atau dihapus, dan bukan publikasi.</p>
                <button class="rounded-lg bg-amber-600 px-4 py-2 text-sm font-semibold text-white min-h-11">Bekukan sebagai riwayat</button>
            </form>

            <div class="rounded-xl border border-gray-200 bg-white p-5">
                <h2 class="font-semibold text-gray-900">Riwayat dibekukan</h2>
                @if($revisions->isEmpty())
                    <p class="mt-2 text-sm text-gray-500">Belum ada revisi dibekukan. Draft saat ini v{{ $config->version }} belum pernah dibekukan.</p>
                @else
                    <ul class="mt-2 space-y-1 text-sm text-gray-600">
                        @foreach($revisions as $revision)
                            <li>v{{ $revision->version }} — dibekukan {{ $revision->created_at->translatedFormat('d M Y H:i') }}{{ $revision->version === $config->version ? ' • sama dengan draft saat ini' : '' }}</li>
                        @endforeach
                    </ul>
                    @if(! $revisions->contains('version', $config->version))
                        <p class="mt-2 text-xs text-amber-700">Draft saat ini v{{ $config->version }} belum dibekukan.</p>
                    @endif
                @endif
            </div>
        </div>
    </div>
</x-layouts.admin>
