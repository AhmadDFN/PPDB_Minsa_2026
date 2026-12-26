<x-layouts.admin title="Rekap Nilai Wawancara">
    <div class="space-y-5">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold">Rekap Nilai Wawancara</h1>
                <p class="text-sm text-gray-600">{{ $period->name }} — Penilaian berversi, tanpa ranking atau keputusan kelulusan.</p>
            </div>
            <a class="rounded-xl bg-emerald-700 px-4 py-3 text-white" href="{{ route('admin.interview-recaps.export', $filters) }}">Ekspor CSV</a>
        </div>
        <form method="GET" action="{{ route('admin.interview-recaps.index') }}" class="flex flex-wrap items-end gap-3 rounded-xl border p-4">
            <label class="text-sm">Cari nomor / nama
                <input class="block rounded-lg border p-2" name="search" value="{{ $filters['search'] ?? '' }}">
            </label>
            <label class="text-sm">Kelengkapan
                <select name="completion_status" class="block rounded-lg border p-2">
                    <option value="all">Semua</option>
                    <option value="completed" @selected(($filters['completion_status'] ?? '') === 'completed')>Final seluruh tahap</option>
                    <option value="incomplete" @selected(($filters['completion_status'] ?? '') === 'incomplete')>Belum lengkap / perlu tinjau</option>
                </select>
            </label>
            <label class="text-sm">Batch
                <select name="batch_id" class="block rounded-lg border p-2">
                    <option value="">Semua</option>
                    @foreach ($batches as $batch)
                        <option value="{{ $batch->id }}" @selected((int) ($filters['batch_id'] ?? 0) === $batch->id)>{{ $batch->title }}</option>
                    @endforeach
                </select>
            </label>
            <label class="text-sm">Program
                <select name="program_id" class="block rounded-lg border p-2">
                    <option value="">Semua</option>
                    @foreach ($programs as $program)
                        <option value="{{ $program->id }}" @selected((int) ($filters['program_id'] ?? 0) === $program->id)>{{ $program->name }}</option>
                    @endforeach
                </select>
            </label>
            <button class="rounded-lg bg-gray-900 px-4 py-2 text-white">Filter</button>
        </form>
        @if(session('success')) <p role="status" class="rounded-lg bg-emerald-50 p-3">{{ session('success') }}</p> @endif
        @if($errors->any()) <div role="alert" class="rounded-lg bg-red-50 p-3">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div> @endif
        <p class="text-sm text-gray-600">Data: {{ $page['total'] }} pendaftar. Nilai legacy dan revisi tidak terkini perlu ditinjau; tidak dihitung sebagai final terkini.</p>
        @forelse ($page['data'] as $row)
            <section class="rounded-xl border bg-white p-4">
                <h2 class="font-semibold">{{ $row['number'] }} — {{ $row['name'] }} ({{ $row['program'] }})</h2>
                <p class="text-sm text-gray-600">Batch umum: {{ $row['common_batch'] ?? 'Belum terjadwal' }} · Psikologi: {{ $row['psychology_batch'] ?? '—' }}</p>
                <div class="mt-3 grid gap-3 lg:grid-cols-3">
                    @foreach ($row['stages'] as $code => $stage)
                        <div class="rounded-lg border p-3 text-sm">
                            <h3 class="font-semibold">{{ ['STAGE_1' => 'BTA', 'STAGE_2' => 'Calistung', 'STAGE_3' => 'Psikologi'][$code] }}</h3>
                            <p>{{ ['not_started' => 'Belum dimulai', 'not_required' => 'Tidak wajib', 'in_progress' => 'Sedang berlangsung', 'draft' => 'Draft', 'final' => 'Final', 'legacy_review' => 'Legacy — perlu rekonsiliasi', 'revision_review' => 'Revisi lama — perlu ditinjau'][$stage['status']] }}</p>
                            @if ($stage['revision'] !== null)
                                <p class="text-gray-600">Revisi {{ $stage['revision'] }} · Skala v{{ $stage['rubric_version'] }}</p>
                            @endif
                            @foreach ($stage['values'] as $key => $value)
                                <p>{{ ucfirst($key) }}: {{ $value }}</p>
                            @endforeach
                            @if ($stage['total'] !== null)
                                <p class="font-semibold">Total: {{ $stage['total'] }}</p>
                            @endif
                            @if ($stage['notes'] !== null)
                                <p class="mt-1 whitespace-pre-wrap break-words">{{ $stage['notes'] }}</p>
                            @endif
                            @if ($stage['legacy'])
                                <p class="font-semibold">Histori legacy (bukan skala baru)</p>
                                @foreach ($stage['legacy']['values'] as $legacy)
                                    <p>{{ $legacy['criterion'] ?? $legacy['criterion_id'] }}: {{ $legacy['score'] }}</p>
                                @endforeach
                                @if ($stage['legacy']['total'] !== null)
                                    <p>Total legacy: {{ $stage['legacy']['total'] }}</p>
                                @endif
                                <p>{{ $stage['legacy']['notes'] }}</p>
                            @endif
                            @if ($stage['status'] === 'final' && auth()->user()->can('override_interview_scores'))
                                <form method="POST" action="{{ route('admin.interview-assessment.reopen', $stage['session_id']) }}" class="mt-3 space-y-2" onsubmit="return confirm('Buka kembali nilai final sebagai draft?')">
                                    @csrf
                                    <input type="hidden" name="expected_revision" value="{{ $stage['revision'] }}">
                                    <label class="block">Alasan koreksi<input name="reason" required maxlength="500" class="block w-full rounded-lg border p-2"></label>
                                    <button class="rounded-lg border px-3 py-2">Reopen nilai</button>
                                </form>
                            @endif
                            @if ($stage['revision'] !== null)
                                <a class="mt-2 inline-block text-emerald-800 underline" href="{{ route('admin.interview-assessment.history', $stage['session_id']) }}">Histori revisi</a>
                            @endif
                        </div>
                    @endforeach
                </div>
            </section>
        @empty
            <p>Tidak ada pendaftar sesuai filter.</p>
        @endforelse
        <x-admin.per-page :total="$page['total']" :value="$page['per_page']" />
        <nav class="flex items-center justify-between text-sm" aria-label="Halaman rekap">
            @if ($page['prev_page_url']) <a class="underline" href="{{ $page['prev_page_url'] }}">Sebelumnya</a> @endif
            <span>Halaman {{ $page['current_page'] }} / {{ $page['last_page'] }}</span>
            @if ($page['next_page_url']) <a class="underline" href="{{ $page['next_page_url'] }}">Berikutnya</a> @endif
        </nav>
    </div>
</x-layouts.admin>
