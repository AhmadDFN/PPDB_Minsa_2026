<x-layouts.admin title="Operasi Penjadwalan Wawancara">
    <x-slot:header>
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <div class="flex items-center gap-2">
                    <h1 class="text-2xl font-bold text-gray-900">Operasi Penjadwalan Wawancara</h1>
                    @if ($period)
                        <span class="inline-flex items-center rounded-full border border-primary-200 bg-primary-50 px-2.5 py-0.5 text-xs font-semibold text-primary-800">
                            TP {{ $period->academic_year }}
                        </span>
                    @endif
                </div>
                <p class="mt-1 text-sm text-gray-500">Penempatan, publikasi, penukaran slot, dan keputusan permintaan jadwal ulang.</p>
            </div>
            @if($canManageSettings)
            <a href="{{ route('admin.interview-batches.index') }}" class="inline-flex shrink-0 items-center justify-center rounded-lg border border-gray-300 bg-white px-4 py-2.5 text-sm font-semibold text-gray-700 shadow-xs hover:bg-gray-50">
                Gelombang &amp; kuota &rarr;
            </a>
            @endif
        </div>
    </x-slot:header>

    @php
        $read = fn ($row, string $key, $default = null) => is_array($row) ? ($row[$key] ?? $default) : ($row->{$key} ?? $default);
        $text = function ($value) {
            if ($value === null || $value === '') {
                return '-';
            }
            if (is_array($value)) {
                return (string) ($value['title'] ?? $value['name'] ?? $value['label'] ?? '-');
            }
            if (is_object($value)) {
                return (string) ($value->title ?? $value->name ?? $value->label ?? '-');
            }

            return (string) $value;
        };
        $rows = $registrations ?? [];
        $batchList = $batches ?? [];
        $requestList = $requests ?? [];
        $canAssign = Route::has('admin.interview-scheduling.assign');
        $canSwap = Route::has('admin.interview-scheduling.swap');
        $canPublish = Route::has('admin.interview-scheduling.publish');
        $canFill = Route::has('admin.interview-scheduling.fill');
        $canPublishBatch = Route::has('admin.interview-scheduling.publish-batch');
        $canDecide = Route::has('admin.interview-scheduling.decide');
        $canSettings = Route::has('admin.interview-scheduling.settings');
    @endphp

    <div class="space-y-6">
        @unless ($canAssign)
            <div class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900" role="alert">
                <span class="font-bold">Backend belum terpasang.</span>
                Formulir operasi penjadwalan ditampilkan nonaktif dan akan aktif setelah rute backend tersedia.
            </div>
        @endunless

        @if ($errors->any())
            <div class="space-y-1 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800" role="alert">
                <div class="font-bold">Mohon periksa kesalahan input berikut:</div>
                <ul class="ml-6 list-inside list-disc space-y-0.5 text-xs">
                    @foreach ($errors->all() as $err)
                        <li>{{ $err }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if (($canManageSettings ?? false) && $period)
            <section class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-xs">
                <div class="border-b border-gray-100 bg-gray-50/50 px-5 py-4">
                    <h2 class="text-sm font-bold text-gray-900">Mode Publikasi Jadwal Periode</h2>
                    <p class="mt-0.5 text-xs text-gray-500">Hanya superadmin. Kosongkan waktu bila mode manual atau langsung.</p>
                </div>
                <form method="POST" action="{{ $canSettings ? route('admin.interview-scheduling.settings', $period) : '#' }}" class="grid gap-4 p-5 sm:grid-cols-3">
                    @csrf
                    <div>
                        <label for="publication-mode" class="mb-1 block text-xs font-semibold text-gray-700">Mode</label>
                        <select id="publication-mode" name="mode" class="form-input w-full" @disabled(! $canSettings)>
                            @foreach (['immediate' => 'Langsung', 'manual' => 'Manual', 'scheduled' => 'Terjadwal'] as $value => $label)
                                <option value="{{ $value }}" @selected(old('mode', $period->schedule_publication_mode ?? 'immediate') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="publish-at" class="mb-1 block text-xs font-semibold text-gray-700">Waktu publikasi (mode terjadwal)</label>
                        <input id="publish-at" type="datetime-local" name="publish_at" class="form-input w-full"
                            value="{{ old('publish_at', ($period->schedule_publish_at ?? null) ? \Carbon\Carbon::parse($period->schedule_publish_at)->format('Y-m-d\TH:i') : '') }}"
                            @disabled(! $canSettings)>
                    </div>
                    <div class="flex items-end">
                        <button type="submit" class="btn btn-primary w-full" @disabled(! $canSettings)>Simpan pengaturan</button>
                    </div>
                </form>
            </section>
        @endif

        <section class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-xs">
            <div class="flex items-center justify-between border-b border-gray-100 bg-gray-50/50 px-5 py-4">
                <h2 class="text-sm font-bold text-gray-900">Penempatan Slot Pendaftar</h2>
                <span class="text-xs font-medium text-gray-500">Urutan dan kuota diatur otomatis oleh sistem</span>
            </div>
            <form method="GET" action="{{ route('admin.interview-scheduling.index') }}" class="grid grid-cols-2 gap-4 border-b border-gray-100 p-5 lg:grid-cols-4">
                @if (request()->filled('period_id'))<input type="hidden" name="period_id" value="{{ request()->integer('period_id') }}">@endif
                <label class="col-span-2 text-sm font-medium text-gray-700 lg:col-span-1">Cari
                    <input name="search" type="search" value="{{ $search ?? '' }}" placeholder="Nomor pendaftaran atau nama" class="mt-1 w-full rounded-lg border-gray-300 text-sm">
                </label>
                <label class="text-sm font-medium text-gray-700">Penempatan
                    <select name="placement" class="mt-1 w-full rounded-lg border-gray-300 text-sm">
                        <option value="">Semua</option>
                        <option value="missing" @selected(request('placement') === 'missing')>Belum dapat sesi lengkap</option>
                    </select>
                </label>
                <label class="text-sm font-medium text-gray-700">Sesi
                    <select name="batch_id" class="mt-1 w-full rounded-lg border-gray-300 text-sm">
                        <option value="">Semua sesi</option>
                        @foreach ($batchList as $batchOption)
                            <option value="{{ $read($batchOption, 'id') }}" @selected(request()->integer('batch_id') === $read($batchOption, 'id'))>{{ $text($read($batchOption, 'title')) }}</option>
                        @endforeach
                    </select>
                </label>
                <div class="flex items-end gap-2">
                    <button class="min-h-11 rounded-lg bg-primary-600 px-4 py-2 text-sm font-semibold text-white hover:bg-primary-700">Filter</button>
                    <a href="{{ route('admin.interview-scheduling.index', array_filter(['period_id' => request()->integer('period_id')])) }}" class="inline-flex min-h-11 items-center rounded-lg border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700">Reset</a>
                </div>
            </form>
            @if (count($rows) === 0)
                <p class="p-5 text-sm text-gray-500">{{ request()->hasAny(['search', 'placement', 'batch_id']) ? 'Tidak ada pendaftar yang sesuai filter.' : 'Belum ada pendaftar terverifikasi pada periode ini.' }}</p>
            @else
                <div class="overflow-x-auto">
                    <table class="table-cards min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                            <tr>
                                <th class="px-4 py-3">No. Pendaftaran</th>
                                <th class="px-4 py-3">Program</th>
                                <th class="px-4 py-3">Slot Saat Ini</th>
                                <th class="px-4 py-3">Status</th>
                                <th class="px-4 py-3 text-center">Rev</th>
                                <th class="px-4 py-3">Penempatan</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach ($rows as $row)
                                @php
                                    $registrationId = $read($row, 'id');
                                @endphp
                                <tr class="hover:bg-gray-50/60">
                                    <td data-label="No. Pendaftaran" class="px-4 py-3 font-mono text-xs font-semibold text-gray-900">{{ $read($row, 'registration_number') ?? '-' }} (ID {{ $registrationId }})</td>
                                    <td data-label="Program" class="px-4 py-3 text-gray-700">{{ $text($read($row, 'program_name') ?? $read($row, 'program')) }}</td>
                                    <td data-label="Slot Saat Ini" class="px-4 py-3 text-gray-700">{{ $text($read($row, 'current_slot')) }}</td>
                                    <td data-label="Status" class="px-4 py-3 text-gray-700">{{ $text($read($row, 'status')) }}</td>
                                    <td data-label="Rev" class="px-4 py-3 text-center font-mono text-xs text-gray-700">{{ $read($row, 'schedule_revision', 0) }}</td>
                                    <td data-actions class="px-4 py-3">
                                        <form method="POST" action="{{ $canAssign ? route('admin.interview-scheduling.assign', $registrationId) : '#' }}" class="flex flex-wrap items-end gap-2">
                                            @csrf
                                            <div>
                                                <label for="assign-kind-{{ $registrationId }}" class="sr-only">Jenis jadwal</label>
                                                <select id="assign-kind-{{ $registrationId }}" name="kind" class="form-input text-xs" required @disabled(! $canAssign)>
                                                    <option value="common">Umum</option>
                                                    <option value="psychology">Psikologi</option>
                                                </select>
                                            </div>
                                            <div>
                                                <label for="assign-batch-{{ $registrationId }}" class="sr-only">Gelombang</label>
                                                <select id="assign-batch-{{ $registrationId }}" name="batch_id" class="form-input text-xs" required @disabled(! $canAssign)>
                                                    @foreach ($batchList as $batch)
                                                        <option value="{{ $read($batch, 'id') }}">
                                                            [{{ ($read($batch, 'kind') ?? $read($batch, 'schedule_kind') ?? 'common') === 'psychology' ? 'Psikologi' : 'Umum' }}]
                                                            {{ $read($batch, 'title') }} &mdash; sisa {{ $read($batch, 'available', '-') }}
                                                        </option>
                                                    @endforeach
                                                </select>
                                            </div>
                                            <input type="hidden" name="expected_schedule_revision" value="{{ $read($row, 'schedule_revision', 0) }}">
                                            <div>
                                                <label for="assign-reason-{{ $registrationId }}" class="sr-only">Alasan penempatan</label>
                                                <input id="assign-reason-{{ $registrationId }}" type="text" name="reason" maxlength="500" required placeholder="Alasan" class="form-input text-xs" @disabled(! $canAssign)>
                                            </div>
                                            <button type="submit" class="btn btn-primary text-xs" @disabled(! $canAssign)>Tempatkan</button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if (is_object($registrations) && method_exists($registrations, 'links'))
                    <x-admin.list-footer :paginator="$registrations" class="border-t border-gray-100 p-4" />
                @endif
            @endif
        </section>

        <section class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-xs">
            <div class="border-b border-gray-100 bg-gray-50/50 px-5 py-4">
                <h2 class="text-sm font-bold text-gray-900">Tukar Slot Dua Pendaftar</h2>
                <p class="mt-0.5 text-xs text-gray-500">Penukaran divalidasi ulang terhadap okupansi akhir; tidak ada penempatan melebihi kuota total.</p>
            </div>
            <form method="POST" action="{{ $canSwap ? route('admin.interview-scheduling.swap') : '#' }}" class="grid gap-3 p-5 sm:grid-cols-6">
                @csrf
                <div>
                    <label for="swap-kind" class="mb-1 block text-xs font-semibold text-gray-700">Jenis</label>
                    <select id="swap-kind" name="kind" class="form-input w-full" required @disabled(! $canSwap)>
                        <option value="common">Umum</option>
                        <option value="psychology">Psikologi</option>
                    </select>
                </div>
                <div>
                    <label for="swap-registration" class="mb-1 block text-xs font-semibold text-gray-700">ID pendaftaran A</label>
                    <input id="swap-registration" type="number" name="registration_id" min="1" required class="form-input w-full" @disabled(! $canSwap)>
                </div>
                <div>
                    <label for="swap-other" class="mb-1 block text-xs font-semibold text-gray-700">ID pendaftaran B</label>
                    <input id="swap-other" type="number" name="other_registration_id" min="1" required class="form-input w-full" @disabled(! $canSwap)>
                </div>
                <div>
                    <label for="swap-rev-a" class="mb-1 block text-xs font-semibold text-gray-700">Rev A</label>
                    <input id="swap-rev-a" type="number" name="expected_schedule_revision" min="0" required class="form-input w-full" @disabled(! $canSwap)>
                </div>
                <div>
                    <label for="swap-rev-b" class="mb-1 block text-xs font-semibold text-gray-700">Rev B</label>
                    <input id="swap-rev-b" type="number" name="other_expected_schedule_revision" min="0" required class="form-input w-full" @disabled(! $canSwap)>
                </div>
                <div>
                    <label for="swap-reason" class="mb-1 block text-xs font-semibold text-gray-700">Alasan</label>
                    <input id="swap-reason" type="text" name="reason" maxlength="500" required class="form-input w-full" @disabled(! $canSwap)>
                </div>
                <div class="sm:col-span-6">
                    <button type="submit" class="btn btn-primary text-xs" @disabled(! $canSwap)>Tukar slot</button>
                </div>
            </form>
        </section>

        <section class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-xs">
            <div class="border-b border-gray-100 bg-gray-50/50 px-5 py-4">
                <h2 class="text-sm font-bold text-gray-900">Gelombang, Okupansi, dan Publikasi Massal</h2>
            </div>
            @if (count($batchList) === 0)
                <p class="p-5 text-sm text-gray-500">Belum ada gelombang wawancara.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="table-cards min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                            <tr>
                                <th class="px-4 py-3">Gelombang</th>
                                <th class="px-4 py-3">Jenis</th>
                                <th class="px-4 py-3">Jadwal</th>
                                <th class="px-4 py-3 text-center">Kuota</th>
                                <th class="px-4 py-3 text-center">Terisi</th>
                                <th class="px-4 py-3 text-center">Cadangan</th>
                                <th class="px-4 py-3 text-center">Sisa</th>
                                <th class="px-4 py-3">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach ($batchList as $batch)
                                @php
                                    $batchId = $read($batch, 'id');
                                @endphp
                                <tr class="hover:bg-gray-50/60">
                                    <td data-label="Gelombang" class="px-4 py-3 font-semibold text-gray-900">{{ $read($batch, 'title') }}</td>
                                    <td data-label="Jenis" class="px-4 py-3 text-gray-700">{{ ($read($batch, 'kind') ?? $read($batch, 'schedule_kind') ?? 'common') === 'psychology' ? 'Psikologi' : 'Umum' }}</td>
                                    <td data-label="Jadwal" class="px-4 py-3 text-xs text-gray-700">
                                        {{ $text($read($batch, 'date')) }}
                                        {{ $read($batch, 'start_time') ? substr((string) $read($batch, 'start_time'), 0, 5) : '' }}&ndash;{{ $read($batch, 'end_time') ? substr((string) $read($batch, 'end_time'), 0, 5) : '' }}
                                    </td>
                                    <td data-label="Kuota" class="px-4 py-3 text-center tabular-nums text-gray-700">{{ $read($batch, 'quota', '-') }}</td>
                                    <td data-label="Terisi" class="px-4 py-3 text-center tabular-nums text-gray-700">{{ $read($batch, 'assigned', '-') }}</td>
                                    <td data-label="Cadangan" class="px-4 py-3 text-center tabular-nums text-gray-700">{{ $read($batch, 'reserved', 0) }}</td>
                                    <td data-label="Sisa" class="px-4 py-3 text-center tabular-nums text-gray-700">{{ $read($batch, 'available', '-') }}</td>
                                    <td data-actions class="px-4 py-3">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <form method="POST" action="{{ $canFill ? route('admin.interview-scheduling.fill', $batchId) : '#' }}">
                                                @csrf
                                                <input name="reason" aria-label="Alasan pengisian" required maxlength="1000" placeholder="Alasan pengisian" class="form-input text-xs">
                                                <button type="submit" class="btn btn-outline text-xs" @disabled(! $canFill)>Isi otomatis</button>
                                            </form>
                                            <form method="POST" action="{{ $canPublishBatch ? route('admin.interview-scheduling.publish-batch', $batchId) : '#' }}" class="flex items-center gap-1">
                                                @csrf
                                                <label for="publish-reason-{{ $batchId }}" class="sr-only">Alasan publikasi</label>
                                                <input id="publish-reason-{{ $batchId }}" type="text" name="reason" maxlength="500" required placeholder="Alasan" class="form-input w-32 text-xs" @disabled(! $canPublishBatch)>
                                                <button type="submit" class="btn btn-primary text-xs" @disabled(! $canPublishBatch)>Publikasi</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        <section class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-xs">
            <div class="border-b border-gray-100 bg-gray-50/50 px-5 py-4">
                <h2 class="text-sm font-bold text-gray-900">Publikasi / Tarik Jadwal Per Pendaftar</h2>
            </div>
            <form method="POST" action="#" class="grid gap-3 p-5 sm:grid-cols-6"
                onsubmit="this.action = this.dataset.base.replace('__ID__', this.registration_id.value);"
                data-base="{{ $canPublish ? route('admin.interview-scheduling.publish', ['registration' => '__ID__']) : '#' }}">
                @csrf
                <div>
                    <label for="publish-registration" class="mb-1 block text-xs font-semibold text-gray-700">ID pendaftaran</label>
                    <input id="publish-registration" type="number" name="registration_id" min="1" required class="form-input w-full" @disabled(! $canPublish)>
                </div>
                <div>
                    <label for="publish-kind" class="mb-1 block text-xs font-semibold text-gray-700">Jenis</label>
                    <select id="publish-kind" name="kind" class="form-input w-full" required @disabled(! $canPublish)>
                        <option value="common">Umum</option>
                        <option value="psychology">Psikologi</option>
                    </select>
                </div>
                <div>
                    <label for="publish-state" class="mb-1 block text-xs font-semibold text-gray-700">Tindakan</label>
                    <select id="publish-state" name="published" class="form-input w-full" required @disabled(! $canPublish)>
                        <option value="1">Publikasikan</option>
                        <option value="0">Tarik publikasi</option>
                    </select>
                </div>
                <div>
                    <label for="publish-rev" class="mb-1 block text-xs font-semibold text-gray-700">Rev jadwal</label>
                    <input id="publish-rev" type="number" name="expected_schedule_revision" min="0" required class="form-input w-full" @disabled(! $canPublish)>
                </div>
                <div>
                    <label for="publish-reason" class="mb-1 block text-xs font-semibold text-gray-700">Alasan</label>
                    <input id="publish-reason" type="text" name="reason" maxlength="500" required class="form-input w-full" @disabled(! $canPublish)>
                </div>
                <div class="flex items-end">
                    <button type="submit" class="btn btn-primary w-full text-xs" @disabled(! $canPublish)>Terapkan</button>
                </div>
            </form>
        </section>

        <section class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-xs">
            <div class="border-b border-gray-100 bg-gray-50/50 px-5 py-4">
                <h2 class="text-sm font-bold text-gray-900">Permintaan Jadwal Ulang</h2>
            </div>
            @if (count($requestList) === 0)
                <p class="p-5 text-sm text-gray-500">Tidak ada permintaan jadwal ulang.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="table-cards min-w-full divide-y divide-gray-200 text-sm">
                        <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                            <tr>
                                <th class="px-4 py-3">No. Pendaftaran</th>
                                <th class="px-4 py-3">Jenis</th>
                                <th class="px-4 py-3">Status</th>
                                <th class="px-4 py-3">Slot Lama</th>
                                <th class="px-4 py-3">Slot Diminta</th>
                                <th class="px-4 py-3">Alasan</th>
                                <th class="px-4 py-3">Keputusan</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach ($requestList as $permintaan)
                                @php
                                    $requestId = $read($permintaan, 'id');
                                @endphp
                                <tr class="hover:bg-gray-50/60">
                                    <td data-label="No. Pendaftaran" class="px-4 py-3 font-mono text-xs font-semibold text-gray-900">{{ $read($permintaan, 'registration_number') ?? '-' }}</td>
                                    <td data-label="Jenis" class="px-4 py-3 text-gray-700">{{ $read($permintaan, 'kind') === 'psychology' ? 'Psikologi' : 'Umum' }}</td>
                                    <td data-label="Status" class="px-4 py-3 text-gray-700">{{ $text($read($permintaan, 'status')) }}</td>
                                    <td data-label="Slot Lama" class="px-4 py-3 text-gray-700">{{ $text($read($permintaan, 'old_title')) }}</td>
                                    <td data-label="Slot Diminta" class="px-4 py-3 text-gray-700">{{ $text($read($permintaan, 'target_title') ?? $read($permintaan, 'target')) }}</td>
                                    <td data-label="Alasan" class="max-w-xs truncate px-4 py-3 text-gray-600">{{ $read($permintaan, 'reason') ?? '-' }}</td>
                                    <td data-actions class="px-4 py-3">
                                        <form method="POST" action="{{ $canDecide ? route('admin.interview-scheduling.decide', $requestId) : '#' }}" class="flex flex-wrap items-end gap-2">
                                            @csrf
                                            <div>
                                                <label for="decide-{{ $requestId }}" class="sr-only">Keputusan</label>
                                                <select id="decide-{{ $requestId }}" name="decision" class="form-input text-xs" required @disabled(! $canDecide)>
                                                    <option value="approve">Setujui</option>
                                                    <option value="reject">Tolak</option>
                                                </select>
                                            </div>
                                            <div>
                                                <label for="decide-reason-{{ $requestId }}" class="sr-only">Alasan keputusan</label>
                                                <input id="decide-reason-{{ $requestId }}" type="text" name="reason" maxlength="500" required placeholder="Alasan" class="form-input text-xs" @disabled(! $canDecide)>
                                            </div>
                                            <button type="submit" class="btn btn-primary text-xs" @disabled(! $canDecide)>Simpan</button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    </div>
</x-layouts.admin>
