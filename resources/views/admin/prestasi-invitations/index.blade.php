<x-layouts.admin title="Undangan">
    <x-slot:header>
        <div>
            <p class="text-xs font-bold uppercase tracking-wider text-primary-600">Jalur Undangan</p>
            <h1 class="text-2xl font-bold text-gray-900">Undangan</h1>
        </div>
    </x-slot:header>

    @php
        $canStore = Route::has('admin.prestasi-invitations.store');
        $canReveal = Route::has('admin.prestasi-invitations.reveal');
        $canRevoke = Route::has('admin.prestasi-invitations.revoke');
        $canPdf = Route::has('admin.prestasi-invitations.pdf');
        $issuerSources = [
            'tk_ra_paud_asal' => 'TK/RA/PAUD Asal',
            'min_1_kota_madiun' => 'MIN 1 Kota Madiun',
        ];
        $formatDateTime = function ($value): string {
            if ($value instanceof \DateTimeInterface) {
                return $value->translatedFormat('d M Y H:i');
            }
            if (is_string($value) && trim($value) !== '') {
                $timestamp = strtotime($value);

                return $timestamp ? date('d M Y H:i', $timestamp) : $value;
            }

            return '—';
        };
    @endphp

    @if ($errors->any())
        <div class="mb-4"><x-ui.alert type="danger" dismissible>
            <ul class="list-disc pl-4 space-y-1">
                @foreach ($errors->all() as $message)
                    <li>{{ $message }}</li>
                @endforeach
            </ul>
        </x-ui.alert></div>
    @endif

    @if (isset($issuedCodes) && count($issuedCodes))
        <div class="mb-6 rounded-xl border border-amber-300 bg-amber-50 p-4">
            <h2 class="font-semibold">Undangan untuk {{ $issuedBatch->issuer_name }} berhasil dibuat</h2>
            <p class="text-sm">Kode ini rahasia. Unduh PDF pada daftar di bawah, lalu berikan satu undangan untuk satu anak.</p>
            @foreach ($issuedCodes as $code)
                <p class="font-mono">{{ $code }}</p>
            @endforeach
        </div>
    @endif

    <div class="space-y-6">
        <section class="rounded-xl border border-gray-200 bg-white p-5 sm:p-6">
            <h2 class="text-base font-bold text-gray-900">Buat undangan baru</h2>
            <p class="mt-1 text-xs text-gray-500">Satu kode untuk satu anak. Kode tidak dikirim otomatis; bagikan PDF undangan kepada sekolah.</p>
            @forelse ($periods as $periodOption)
                <p class="mt-3 rounded-lg border border-gray-300 bg-gray-50 p-3 text-sm text-gray-700">
                    <strong>{{ $quotas[$periodOption->id] }} dari {{ \App\Services\Authentication\PrestasiInvitationService::MAX_PER_PERIOD }} undangan terpakai</strong> untuk {{ $periodOption->name }}.
                    Jadwal: {{ $formatDateTime($periodOption->prestasi_start_date) }} sampai {{ $formatDateTime($periodOption->prestasi_end_date) }}.
                    Undangan yang dicabut atau kedaluwarsa sebelum dipakai tidak dihitung.
                </p>
            @empty
                <p class="mt-3 rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm">Undangan belum dapat dibuat. Atur jadwal Jalur Undangan di menu Periode, lalu aktifkan periodenya.</p>
            @endforelse

            @if ($canStore)
                <form method="POST" action="{{ route('admin.prestasi-invitations.store') }}" class="mt-4 grid gap-4 sm:grid-cols-2">
                    @csrf
                    <label class="text-sm font-semibold text-gray-700">Periode
                        <select name="admission_period_id" required class="mt-1 w-full rounded-lg border-gray-300">
                            <option value="">Pilih periode</option>
                            @foreach ($periods as $periodOption)
                                <option value="{{ $periodOption->id }}" @selected((string) old('admission_period_id') === (string) $periodOption->id)>
                                    {{ $periodOption->name }} — {{ $periodOption->academic_year }}
                                </option>
                            @endforeach
                        </select>
                    </label>
                    <label class="text-sm font-semibold text-gray-700">Sumber undangan
                        <select name="issuer_source" required class="mt-1 w-full rounded-lg border-gray-300">
                            @foreach ($issuerSources as $sourceCode => $sourceLabel)
                                <option value="{{ $sourceCode }}" @selected(old('issuer_source') === $sourceCode)>{{ $sourceLabel }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="text-sm font-semibold text-gray-700">Nama sekolah pemberi undangan
                        <input name="issuer_name" value="{{ old('issuer_name') }}" maxlength="160" required class="mt-1 w-full rounded-lg border-gray-300">
                    </label>
                    <label class="text-sm font-semibold text-gray-700">Jumlah kode
                        <input type="number" name="count" value="{{ old('count', 1) }}" min="1" max="100" required class="mt-1 w-full rounded-lg border-gray-300">
                        <span class="mt-1 block text-xs font-normal text-gray-500">Satu kode untuk satu anak. Semua sekolah berbagi kuota 100.</span>
                    </label>
                    <label class="text-sm font-semibold text-gray-700">Berlaku sampai
                        <input type="datetime-local" name="expires_at" value="{{ old('expires_at') }}" required class="mt-1 w-full rounded-lg border-gray-300">
                        <span class="mt-1 block text-xs font-normal text-gray-500">Tidak boleh melewati akhir jadwal Jalur Undangan.</span>
                    </label>
                    <div class="sm:col-span-2">
                        <button type="submit" class="rounded-lg bg-primary-600 px-4 py-2 text-sm font-semibold text-white">Buat undangan</button>
                    </div>
                </form>
            @else
                <p class="mt-4 rounded-lg border border-gray-300 bg-gray-50 p-3 text-xs text-gray-600">
                    Pembuatan undangan belum tersedia. Menunggu integrasi backend.
                </p>
            @endif
        </section>

        <section class="rounded-xl border border-gray-200 bg-white overflow-x-auto">
            <table class="table-cards min-w-full text-sm">
                <thead class="bg-gray-50 text-left text-xs uppercase text-gray-500">
                    <tr>
                        <th class="px-5 py-3">Kelompok</th>
                        <th class="px-5 py-3">Pemberi</th>
                        <th class="px-5 py-3">Berlaku sampai</th>
                        <th class="px-5 py-3">Kode</th>
                        <th class="px-5 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($batches as $batch)
                        <tr>
                            <td data-label="Kelompok" class="px-5 py-4">
                                <div class="font-semibold text-gray-900">#{{ $batch->id }}</div>
                            </td>
                            <td data-label="Pemberi" class="px-5 py-4 text-gray-600">
                                <div>{{ $batch->issuer_name }}</div>
                                <div class="text-xs text-gray-500">{{ $issuerSources[$batch->issuer_source] ?? $batch->issuer_source }}</div>
                            </td>
                            <td data-label="Berlaku sampai" class="px-5 py-4 text-gray-600">
                                {{ $formatDateTime(data_get($batch, 'expires_at')) }}
                            </td>
                            <td data-label="Kode" class="px-5 py-4">
                                @forelse ($batch->invitations as $token)
                                    <div class="flex flex-wrap items-center gap-2 py-1">
                                        <span class="font-mono text-xs text-gray-600">#{{ $token->id }}</span>
                                        <span class="rounded-full bg-gray-100 px-2 py-0.5 text-[11px] font-semibold text-gray-700">{{ $token->statusLabel() }}</span>
                                        @if ($canReveal && $token->isUsable())
                                            <form method="POST" action="{{ route('admin.prestasi-invitations.reveal', $token->id) }}" class="inline">
                                                @csrf
                                                <button type="submit" class="text-xs font-semibold text-primary-700 hover:underline">Tampilkan</button>
                                            </form>
                                        @endif
                                        @if ($canRevoke && in_array($token->status, ['issued', 'reserved'], true))
                                            <form method="POST" action="{{ route('admin.prestasi-invitations.revoke', $token->id) }}" class="inline" onsubmit="return confirm('Cabut kode undangan ini? Tindakan tidak dapat dibatalkan.');">
                                                @csrf
                                                <button type="submit" class="text-xs font-semibold text-red-600 hover:underline">Cabut</button>
                                            </form>
                                        @endif
                                    </div>
                                @empty
                                    <span class="text-xs text-gray-500">Tidak ada kode.</span>
                                @endforelse
                            </td>
                            <td data-actions class="px-5 py-4 text-right">
                                @if ($canPdf)
                                    <form method="POST" action="{{ route('admin.prestasi-invitations.pdf', $batch->id) }}" class="inline">
                                        @csrf
                                        <button type="submit" class="text-xs font-semibold text-primary-700 hover:underline">Unduh PDF</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-5 py-10 text-center text-gray-500">Belum ada undangan.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </section>
    </div>
</x-layouts.admin>
