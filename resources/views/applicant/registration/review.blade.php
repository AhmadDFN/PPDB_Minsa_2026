<x-layouts.applicant title="Tinjau Pendaftaran — PPDBM MIN 1 Kota Madiun">
    <x-applicant.form-page :step="7" heading="Periksa dan kirim" lead="Baca ulang semuanya. Pendaftaran baru sampai ke panitia setelah tombol kirim ditekan.">
        @if ($registration?->isSubmitted() && !($canResubmit ?? false))
            <x-ui.card class="border-secondary-500/30 bg-secondary-500/10 p-6">
                <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                    <div>
                        <span class="inline-flex rounded-full bg-secondary-500/15 px-2.5 py-1 text-xs font-bold text-secondary-300">Pendaftaran Terkirim</span>
                        <h2 class="mt-3 text-lg font-bold text-text-primary">Pendaftaran Anda telah dikirim</h2>
                        <p class="mt-1 text-sm text-text-secondary">Ini adalah tanda bukti pendaftaran, bukan keputusan penerimaan.</p>
                    </div>
                    <div class="rounded-xl border border-secondary-500/30 bg-elevated px-4 py-3 sm:text-right">
                        <p class="text-xs font-semibold text-text-secondary">Nomor Registrasi</p>
                        <p class="mt-1 break-all font-mono text-lg font-extrabold text-primary-300">{{ $registration->registration_number ?: 'Menunggu Pengesahan Berkas' }}</p>
                    </div>
                </div>
                <dl class="mt-5 grid gap-4 border-t border-secondary-500/30 pt-4 text-sm sm:grid-cols-3">
                    <div>
                        <dt class="text-xs text-text-secondary">Nama calon siswa</dt>
                        <dd class="mt-1 font-semibold text-text-primary">{{ $applicant->full_name }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-text-secondary">Jalur</dt>
                        <dd class="mt-1 font-semibold text-text-primary">{{ $registration?->pathwayLabel() ?? 'Umum' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-text-secondary">Program</dt>
                        <dd class="mt-1 font-semibold text-text-primary">{{ $program?->name ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-text-secondary">Periode akademik</dt>
                        <dd class="mt-1 font-semibold text-text-primary">{{ $period?->academic_year ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-text-secondary">Tanggal dan waktu pengiriman</dt>
                        <dd class="mt-1 font-semibold text-text-primary">{{ $registration->submitted_at?->translatedFormat('d F Y, H:i') ?? '—' }} WIB</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-text-secondary">Status</dt>
                        <dd class="mt-1 font-semibold text-text-primary">{{ $registration->status->label() }}</dd>
                    </div>
                </dl>
                <p class="mt-5 rounded-xl border border-primary-500/30 bg-primary-500/10 p-4 text-sm leading-relaxed text-primary-300">
                    Buat dan unduh bukti pendaftaran PDF melalui beranda, lalu cetak dan serahkan ke loket PTSP MIN 1 Kota Madiun.
                </p>
            </x-ui.card>
        @else
            <x-ui.card class="border-primary-500/30 bg-primary-500/10 p-5 sm:p-6">
                @if ($canResubmit ?? false)
                    <p class="mb-3 text-sm font-semibold text-text-primary">Pendaftaran perlu dikirim ulang setelah koreksi.</p>
                    @if ($registration?->registration_number)
                        <p class="mb-3 text-sm text-text-primary">Nomor resmi tetap: {{ $registration->registration_number }}. Menunggu pengesahan ulang.</p>
                    @endif
                @endif
                @php
                    $fixUrls = [
                        'biodata' => route('applicant.biodata.edit'),
                        'address' => route('applicant.address.edit'),
                        ...array_fill_keys(['father', 'mother', 'guardian', 'contacts'], route('applicant.parents.edit')),
                        'education' => route('applicant.education.edit'),
                        'program' => route('applicant.program.edit'),
                        'documents' => route('applicant.documents.index'),
                    ];
                @endphp
                <h2 class="text-base font-bold text-text-primary">Ringkasan Kesiapan</h2>
                <p class="mt-1 text-sm text-text-secondary">Bagian yang belum lengkap harus diperbaiki sebelum formulir dapat dikirim.</p>
                <ul class="mt-4 grid gap-2 sm:grid-cols-2">
                    @foreach ($readiness['sections'] as $key => $section)
                        <li class="flex items-start gap-2 rounded-lg border {{ $section['is_complete'] ? 'border-secondary-500/30 bg-elevated' : 'border-accent-500/30 bg-accent-500/10' }} p-3 text-sm">
                            <span class="font-bold {{ $section['is_complete'] ? 'text-secondary-400' : 'text-accent-400' }}">
                                {{ $section['is_complete'] ? '✓' : '!' }}
                            </span>
                            <span>
                                <span class="font-semibold text-text-primary">{{ $section['label'] }}</span>
                                @if (! $section['is_complete'])
                                    <span class="mt-0.5 block text-xs text-text-secondary">{{ implode(', ', $section['missing']) }}</span>
                                    @if ($fixUrl = $fixUrls[$key] ?? null)
                                        <a href="{{ $fixUrl }}" class="inline-flex min-h-11 items-center font-bold text-accent-300 underline underline-offset-4">Lengkapi</a>
                                    @endif
                                @endif
                            </span>
                        </li>
                    @endforeach
                </ul>
            </x-ui.card>
        @endif

        <section class="grid gap-5 md:grid-cols-2">
            <x-ui.card class="p-5">
                <div class="flex items-start justify-between gap-3">
                    <h2 class="text-base font-bold text-text-primary">Identitas Calon Siswa</h2>
                    @if ($canEdit)
                        <a href="{{ route('applicant.biodata.edit') }}" class="text-xs font-semibold text-primary-400 hover:underline">Ubah</a>
                    @endif
                </div>
                <dl class="mt-4 space-y-3 text-sm">
                    <div><dt class="text-xs text-text-secondary">Nama lengkap</dt><dd class="font-medium text-text-primary">{{ $applicant->full_name ?: 'Belum diisi' }}</dd></div>
                    <div><dt class="text-xs text-text-secondary">NIK (tersamar)</dt><dd class="font-mono font-medium text-text-primary">{{ $maskedNik }}</dd></div>
                    <div><dt class="text-xs text-text-secondary">Tempat, tanggal lahir</dt><dd class="font-medium text-text-primary">{{ $applicant->birth_place ?: '—' }}, {{ $applicant->birth_date?->translatedFormat('d F Y') ?? '—' }}</dd></div>
                    <div><dt class="text-xs text-text-secondary">Jenis kelamin</dt><dd class="font-medium text-text-primary">{{ $applicant->gender?->value === 'L' ? 'Laki-laki' : ($applicant->gender?->value === 'P' ? 'Perempuan' : '—') }}</dd></div>
                    <div><dt class="text-xs text-text-secondary">NISN</dt><dd class="font-medium text-text-primary">{{ $applicant->nisn ?: '—' }}</dd></div>
                    <div><dt class="text-xs text-text-secondary">No. handphone calon siswa</dt><dd class="font-medium text-text-primary">{{ $applicant->student_phone ?: '—' }}</dd></div>
                    <div><dt class="text-xs text-text-secondary">Anak ke- / jumlah saudara</dt><dd class="font-medium text-text-primary">{{ $applicant->child_order ?? '—' }} / {{ $applicant->siblings_count ?? '—' }}</dd></div>
                    <div><dt class="text-xs text-text-secondary">Usia pada tanggal acuan periode</dt><dd class="font-medium text-text-primary">{{ $age['formatted'] ?? 'Belum dapat dihitung' }}</dd></div>
                </dl>
            </x-ui.card>

            <x-ui.card class="p-5">
                <div class="flex items-start justify-between gap-3">
                    <h2 class="text-base font-bold text-text-primary">Alamat Domisili</h2>
                    @if ($canEdit)
                        <a href="{{ route('applicant.address.edit') }}" class="text-xs font-semibold text-primary-400 hover:underline">Ubah</a>
                    @endif
                </div>
                @if ($address)
                    <p class="mt-4 text-sm leading-relaxed text-text-primary">{{ $address->full_address }}</p>
                    <p class="mt-3 text-xs text-text-secondary">Jarak ke madrasah: {{ $address->distance_to_school_km ?? '—' }} km</p>
                @else
                    <p class="mt-4 text-sm text-accent-400">Data alamat belum diisi.</p>
                @endif
            </x-ui.card>

            <x-ui.card class="p-5">
                <div class="flex items-start justify-between gap-3">
                    <h2 class="text-base font-bold text-text-primary">Data Ayah</h2>
                    @if ($canEdit)
                        <a href="{{ route('applicant.parents.edit') }}" class="text-xs font-semibold text-primary-400 hover:underline">Ubah</a>
                    @endif
                </div>
                @include('applicant.registration.partials.parent-summary', ['parent' => $father])
            </x-ui.card>

            <x-ui.card class="p-5">
                <div class="flex items-start justify-between gap-3">
                    <h2 class="text-base font-bold text-text-primary">Data Ibu</h2>
                    @if ($canEdit)
                        <a href="{{ route('applicant.parents.edit') }}" class="text-xs font-semibold text-primary-400 hover:underline">Ubah</a>
                    @endif
                </div>
                @include('applicant.registration.partials.parent-summary', ['parent' => $mother])
            </x-ui.card>

            <x-ui.card class="p-5">
                <div class="flex items-start justify-between gap-3">
                    <h2 class="text-base font-bold text-text-primary">Data Wali</h2>
                    @if ($canEdit)
                        <a href="{{ route('applicant.parents.edit') }}" class="text-xs font-semibold text-primary-400 hover:underline">Ubah</a>
                    @endif
                </div>
                @if ($guardian)
                    @include('applicant.registration.partials.parent-summary', ['parent' => $guardian])
                @else
                    <p class="mt-4 text-sm text-text-secondary">Tidak ada wali tambahan yang dicatat (opsional).</p>
                @endif
            </x-ui.card>

            <x-ui.card class="p-5">
                <div class="flex items-start justify-between gap-3">
                    <h2 class="text-base font-bold text-text-primary">Pendidikan Sebelumnya</h2>
                    @if ($canEdit)
                        <a href="{{ route('applicant.education.edit') }}" class="text-xs font-semibold text-primary-400 hover:underline">Ubah</a>
                    @endif
                </div>
                @if ($education)
                    <dl class="mt-4 space-y-3 text-sm">
                        <div><dt class="text-xs text-text-secondary">Jenjang</dt><dd class="font-medium text-text-primary">{{ strtoupper($education->education_level?->value ?? '—') }}</dd></div>
                        <div><dt class="text-xs text-text-secondary">Nama sekolah/lembaga</dt><dd class="font-medium text-text-primary">{{ $education->school_name ?: 'Tidak sekolah formal' }}</dd></div>
                        <div><dt class="text-xs text-text-secondary">NPSN / Kota</dt><dd class="font-medium text-text-primary">{{ $education->npsn ?: '—' }} / {{ $education->city ?: '—' }}</dd></div>
                    </dl>
                @else
                    <p class="mt-4 text-sm text-accent-400">Riwayat pendidikan belum diisi.</p>
                @endif
            </x-ui.card>

            <x-ui.card class="p-5">
                <div class="flex items-start justify-between gap-3">
                    <h2 class="text-base font-bold text-text-primary">Jalur, Program, dan Periode</h2>
                    @if ($canEditProgram)
                        <a href="{{ route('applicant.program.edit') }}" class="text-xs font-semibold text-primary-400 hover:underline">Ubah</a>
                    @endif
                </div>
                <dl class="mt-4 space-y-3 text-sm">
                    <div><dt class="text-xs text-text-secondary">Jalur</dt><dd class="font-medium text-text-primary">{{ $registration?->pathwayLabel() ?? 'Umum' }}</dd></div>
                    <div><dt class="text-xs text-text-secondary">Program</dt><dd class="font-medium text-text-primary">{{ $program?->name ?? 'Belum dipilih' }}</dd></div>
                    <div><dt class="text-xs text-text-secondary">Periode akademik</dt><dd class="font-medium text-text-primary">{{ $period?->academic_year ?? 'Belum tersedia' }}</dd></div>
                    <div><dt class="text-xs text-text-secondary">Jadwal pendaftaran</dt><dd class="font-medium text-text-primary">{{ ($registration?->pathway === 'prestasi' ? $period?->prestasi_start_date : $period?->start_date)?->translatedFormat('d F Y') ?? '—' }} s.d. {{ ($registration?->pathway === 'prestasi' ? $period?->prestasi_end_date : $period?->end_date)?->translatedFormat('d F Y') ?? '—' }}</dd></div>
                </dl>
            </x-ui.card>

            <x-ui.card class="p-5 md:col-span-2">
                <div class="flex items-start justify-between gap-3">
                    <h2 class="text-base font-bold text-text-primary">Ringkasan Dokumen</h2>
                    @if ($canEdit)
                        <a href="{{ route('applicant.documents.index') }}" class="text-xs font-semibold text-primary-400 hover:underline">Kelola dokumen</a>
                    @endif
                </div>
                @if ($documents->isEmpty())
                    <p class="mt-4 text-sm text-accent-400">Belum ada dokumen yang diunggah.</p>
                @else
                    <ul class="mt-4 divide-y divide-ink/10">
                        @foreach ($documents as $document)
                            <li class="flex flex-col justify-between gap-1 py-3 text-sm sm:flex-row sm:items-center">
                                <span class="font-medium text-text-primary">{{ $document['requirement_name'] }}</span>
                                <span class="break-all text-xs text-text-secondary">{{ $document['original_name'] }} &middot; {{ $document['uploaded_at']?->format('d-m-Y H:i') }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-ui.card>
        </section>

        @if (! $registration?->isSubmitted() || ($canResubmit ?? false))
            @if ($canSubmit && $registration && isset($expectedDataRevision))
                <x-ui.card class="border-accent-500/30 bg-accent-500/10 p-5 sm:p-6">
                    <h2 class="text-base font-bold text-text-primary">Pernyataan Orang Tua/Wali</h2>
                    <p class="mt-2 text-sm leading-relaxed text-text-primary">{{ $consentStatement }}</p>
                    <p class="mt-1 text-xs text-text-secondary">Versi pernyataan: {{ $consentVersion }}</p>
                    <div class="mt-4 rounded-xl border border-accent-500/30 bg-elevated p-4 text-sm leading-relaxed text-accent-300">
                        <strong>Perhatian:</strong> {{ ($canResubmit ?? false) ? 'Pengiriman ulang yang sah masuk kembali di belakang antrean siap. Nomor resmi yang telah terbit tetap dipertahankan.' : 'Nomor resmi diterbitkan setelah berkas disahkan panitia.' }} Perubahan data setelah pengiriman memerlukan tinjauan dan pengiriman ulang. Selama sesi pemeriksaan petugas aktif, data tidak dapat diubah.
                    </div>

                    <form method="POST" action="{{ route('applicant.registration.submit') }}" class="mt-5 space-y-4" data-busy="Mengirim pendaftaran…">
                        @csrf
                        <input type="hidden" name="registration_id" value="{{ $registration->id }}">
                        <input type="hidden" name="expected_data_revision" value="{{ $expectedDataRevision }}">
                        <label class="flex items-start gap-3 text-sm text-text-primary">
                            <input type="checkbox" name="consent" value="1" class="mt-1 rounded border-ink/10 text-primary-400 focus:ring-primary-600" required>
                            <span>Saya telah membaca pernyataan di atas dan menyetujuinya.</span>
                        </label>
                        <div>
                            <label for="consent-name" class="mb-1 block text-sm font-semibold text-text-primary">Nama orang tua/wali yang menyetujui</label>
                            <input id="consent-name" type="text" name="consent_name" value="{{ old('consent_name') }}" maxlength="255" required class="form-input w-full sm:max-w-md">
                        </div>
                        <button type="submit" class="btn btn-primary inline-flex w-full justify-center font-semibold sm:w-auto">
                            {{ ($canResubmit ?? false) ? 'Kirim Ulang Pendaftaran' : 'Kirim Pendaftaran Final' }}
                        </button>
                    </form>
                </x-ui.card>
            @elseif ($registration?->isDraft() || ($canResubmit ?? false))
                <x-ui.card class="border-accent-500/30 bg-accent-500/10 p-5">
                    <h2 class="font-bold text-text-primary">Pendaftaran Belum Siap Dikirim</h2>
                    <p class="mt-1 text-sm text-text-primary">Lengkapi daftar kesiapan dan perbaiki dokumen yang dikembalikan. Jika sesi petugas aktif atau periode ditutup, hubungi panitia.</p>
                </x-ui.card>
            @else
                <x-ui.card class="p-5">
                    <p class="text-sm text-text-secondary">Pilih program pada periode pendaftaran yang sedang dibuka untuk memulai pendaftaran.</p>
                </x-ui.card>
            @endif
        @endif
    </x-applicant.form-page>
</x-layouts.applicant>
