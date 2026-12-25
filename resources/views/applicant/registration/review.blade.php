<x-layouts.applicant title="Tinjau Pendaftaran — PPDBM MIN 1 Kota Madiun">
    <div class="max-w-5xl mx-auto space-y-6 px-4 py-8 sm:px-6 lg:px-8">
        <div>
            <a href="{{ route('applicant.dashboard') }}" class="inline-flex items-center min-h-11 gap-1.5 text-xs font-semibold text-primary-400 hover:text-primary-300 hover:underline mb-1">
                &larr; Kembali ke Beranda
            </a>
            <h1 class="text-2xl font-extrabold tracking-tight text-[#F0F4F8] sm:text-3xl">Tinjau Pendaftaran</h1>
            <p class="mt-1 text-sm text-[#8892A8]">Periksa kembali data sebelum mengirim pendaftaran secara resmi.</p>
        </div>

        <x-applicant.form-steps :currentStep="7" />

        @if (session('success'))
            <x-ui.alert type="success" dismissible>{{ session('success') }}</x-ui.alert>
        @endif

        @if ($errors->any())
            <x-ui.alert type="danger">
                <ul class="list-inside list-disc space-y-1 text-xs">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </x-ui.alert>
        @endif

        @if ($registration?->isSubmitted() && !($canResubmit ?? false))
            <x-ui.card class="border-secondary-500/30 bg-secondary-500/10 p-6">
                <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                    <div>
                        <span class="inline-flex rounded-full bg-secondary-500/15 px-2.5 py-1 text-xs font-bold text-secondary-300">Pendaftaran Terkirim</span>
                        <h2 class="mt-3 text-lg font-bold text-[#F0F4F8]">Pendaftaran Anda telah dikirim</h2>
                        <p class="mt-1 text-sm text-[#8892A8]">Ini adalah tanda bukti pendaftaran, bukan keputusan penerimaan.</p>
                    </div>
                    <div class="rounded-xl border border-secondary-500/30 bg-[#1A1F35] px-4 py-3 sm:text-right">
                        <p class="text-xs font-semibold text-[#8892A8]">Nomor Registrasi</p>
                        <p class="mt-1 break-all font-mono text-lg font-extrabold text-primary-300">{{ $registration->registration_number ?: 'Menunggu Pengesahan Berkas' }}</p>
                    </div>
                </div>
                <dl class="mt-5 grid gap-4 border-t border-secondary-500/30 pt-4 text-sm sm:grid-cols-3">
                    <div>
                        <dt class="text-xs text-[#8892A8]">Nama calon siswa</dt>
                        <dd class="mt-1 font-semibold text-[#F0F4F8]">{{ $applicant->full_name }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-[#8892A8]">Jalur</dt>
                        <dd class="mt-1 font-semibold text-[#F0F4F8]">{{ in_array($registration?->pathway, ['umum', 'prestasi'], true) ? ucfirst($registration->pathway) : 'Umum' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-[#8892A8]">Program</dt>
                        <dd class="mt-1 font-semibold text-[#F0F4F8]">{{ $program?->name ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-[#8892A8]">Periode akademik</dt>
                        <dd class="mt-1 font-semibold text-[#F0F4F8]">{{ $period?->academic_year ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-[#8892A8]">Tanggal dan waktu pengiriman</dt>
                        <dd class="mt-1 font-semibold text-[#F0F4F8]">{{ $registration->submitted_at?->translatedFormat('d F Y, H:i') ?? '—' }} WIB</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-[#8892A8]">Status</dt>
                        <dd class="mt-1 font-semibold text-[#F0F4F8]">{{ $registration->status->label() }}</dd>
                    </div>
                </dl>
                <p class="mt-5 rounded-xl border border-primary-500/30 bg-primary-500/10 p-4 text-sm leading-relaxed text-primary-300">
                    Buat dan unduh bukti pendaftaran PDF melalui beranda, lalu cetak dan serahkan ke loket PTSP MIN 1 Kota Madiun.
                </p>
            </x-ui.card>
        @else
            <x-ui.card class="border-primary-500/30 bg-primary-500/10 p-5 sm:p-6">
                @if ($canResubmit ?? false)
                    <p class="mb-3 text-sm font-semibold text-[#F0F4F8]">Pendaftaran perlu dikirim ulang setelah koreksi.</p>
                    @if ($registration?->registration_number)
                        <p class="mb-3 text-sm text-[#F0F4F8]">Nomor resmi tetap: {{ $registration->registration_number }}. Menunggu pengesahan ulang.</p>
                    @endif
                @endif
                <h2 class="text-base font-bold text-[#F0F4F8]">Ringkasan Kesiapan</h2>
                <p class="mt-1 text-sm text-[#8892A8]">Bagian yang belum lengkap harus diperbaiki sebelum formulir dapat dikirim.</p>
                <ul class="mt-4 grid gap-2 sm:grid-cols-2">
                    @foreach ($readiness['sections'] as $section)
                        <li class="flex items-start gap-2 rounded-lg border {{ $section['is_complete'] ? 'border-secondary-500/30 bg-[#1A1F35]' : 'border-accent-500/30 bg-accent-500/10' }} p-3 text-sm">
                            <span class="font-bold {{ $section['is_complete'] ? 'text-secondary-400' : 'text-accent-400' }}">
                                {{ $section['is_complete'] ? '✓' : '!' }}
                            </span>
                            <span>
                                <span class="font-semibold text-[#F0F4F8]">{{ $section['label'] }}</span>
                                @if (! $section['is_complete'])
                                    <span class="mt-0.5 block text-xs text-[#8892A8]">{{ implode(', ', $section['missing']) }}</span>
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
                    <h2 class="text-base font-bold text-[#F0F4F8]">Identitas Calon Siswa</h2>
                    @if ($canEdit)
                        <a href="{{ route('applicant.biodata.edit') }}" class="text-xs font-semibold text-primary-400 hover:underline">Ubah</a>
                    @endif
                </div>
                <dl class="mt-4 space-y-3 text-sm">
                    <div><dt class="text-xs text-[#8892A8]">Nama lengkap</dt><dd class="font-medium text-[#F0F4F8]">{{ $applicant->full_name ?: 'Belum diisi' }}</dd></div>
                    <div><dt class="text-xs text-[#8892A8]">NIK (tersamar)</dt><dd class="font-mono font-medium text-[#F0F4F8]">{{ $maskedNik }}</dd></div>
                    <div><dt class="text-xs text-[#8892A8]">Tempat, tanggal lahir</dt><dd class="font-medium text-[#F0F4F8]">{{ $applicant->birth_place ?: '—' }}, {{ $applicant->birth_date?->translatedFormat('d F Y') ?? '—' }}</dd></div>
                    <div><dt class="text-xs text-[#8892A8]">Jenis kelamin</dt><dd class="font-medium text-[#F0F4F8]">{{ $applicant->gender?->value === 'L' ? 'Laki-laki' : ($applicant->gender?->value === 'P' ? 'Perempuan' : '—') }}</dd></div>
                    <div><dt class="text-xs text-[#8892A8]">NISN</dt><dd class="font-medium text-[#F0F4F8]">{{ $applicant->nisn ?: '—' }}</dd></div>
                    <div><dt class="text-xs text-[#8892A8]">No. handphone calon siswa</dt><dd class="font-medium text-[#F0F4F8]">{{ $applicant->student_phone ?: '—' }}</dd></div>
                    <div><dt class="text-xs text-[#8892A8]">Anak ke- / jumlah saudara</dt><dd class="font-medium text-[#F0F4F8]">{{ $applicant->child_order ?? '—' }} / {{ $applicant->siblings_count ?? '—' }}</dd></div>
                    <div><dt class="text-xs text-[#8892A8]">Usia pada tanggal acuan periode</dt><dd class="font-medium text-[#F0F4F8]">{{ $age['formatted'] ?? 'Belum dapat dihitung' }}</dd></div>
                </dl>
            </x-ui.card>

            <x-ui.card class="p-5">
                <div class="flex items-start justify-between gap-3">
                    <h2 class="text-base font-bold text-[#F0F4F8]">Alamat Domisili</h2>
                    @if ($canEdit)
                        <a href="{{ route('applicant.address.edit') }}" class="text-xs font-semibold text-primary-400 hover:underline">Ubah</a>
                    @endif
                </div>
                @if ($address)
                    <p class="mt-4 text-sm leading-relaxed text-[#F0F4F8]">{{ $address->full_address }}</p>
                    <p class="mt-3 text-xs text-[#8892A8]">Jarak ke madrasah: {{ $address->distance_to_school_km ?? '—' }} km</p>
                @else
                    <p class="mt-4 text-sm text-accent-400">Data alamat belum diisi.</p>
                @endif
            </x-ui.card>

            <x-ui.card class="p-5">
                <div class="flex items-start justify-between gap-3">
                    <h2 class="text-base font-bold text-[#F0F4F8]">Data Ayah</h2>
                    @if ($canEdit)
                        <a href="{{ route('applicant.parents.edit') }}" class="text-xs font-semibold text-primary-400 hover:underline">Ubah</a>
                    @endif
                </div>
                @include('applicant.registration.partials.parent-summary', ['parent' => $father])
            </x-ui.card>

            <x-ui.card class="p-5">
                <div class="flex items-start justify-between gap-3">
                    <h2 class="text-base font-bold text-[#F0F4F8]">Data Ibu</h2>
                    @if ($canEdit)
                        <a href="{{ route('applicant.parents.edit') }}" class="text-xs font-semibold text-primary-400 hover:underline">Ubah</a>
                    @endif
                </div>
                @include('applicant.registration.partials.parent-summary', ['parent' => $mother])
            </x-ui.card>

            <x-ui.card class="p-5">
                <div class="flex items-start justify-between gap-3">
                    <h2 class="text-base font-bold text-[#F0F4F8]">Data Wali</h2>
                    @if ($canEdit)
                        <a href="{{ route('applicant.parents.edit') }}" class="text-xs font-semibold text-primary-400 hover:underline">Ubah</a>
                    @endif
                </div>
                @if ($guardian)
                    @include('applicant.registration.partials.parent-summary', ['parent' => $guardian])
                @else
                    <p class="mt-4 text-sm text-[#8892A8]">Tidak ada wali tambahan yang dicatat (opsional).</p>
                @endif
            </x-ui.card>

            <x-ui.card class="p-5">
                <div class="flex items-start justify-between gap-3">
                    <h2 class="text-base font-bold text-[#F0F4F8]">Pendidikan Sebelumnya</h2>
                    @if ($canEdit)
                        <a href="{{ route('applicant.education.edit') }}" class="text-xs font-semibold text-primary-400 hover:underline">Ubah</a>
                    @endif
                </div>
                @if ($education)
                    <dl class="mt-4 space-y-3 text-sm">
                        <div><dt class="text-xs text-[#8892A8]">Jenjang</dt><dd class="font-medium text-[#F0F4F8]">{{ strtoupper($education->education_level?->value ?? '—') }}</dd></div>
                        <div><dt class="text-xs text-[#8892A8]">Nama sekolah/lembaga</dt><dd class="font-medium text-[#F0F4F8]">{{ $education->school_name ?: 'Tidak sekolah formal' }}</dd></div>
                        <div><dt class="text-xs text-[#8892A8]">NPSN / Kota</dt><dd class="font-medium text-[#F0F4F8]">{{ $education->npsn ?: '—' }} / {{ $education->city ?: '—' }}</dd></div>
                    </dl>
                @else
                    <p class="mt-4 text-sm text-accent-400">Riwayat pendidikan belum diisi.</p>
                @endif
            </x-ui.card>

            <x-ui.card class="p-5">
                <div class="flex items-start justify-between gap-3">
                    <h2 class="text-base font-bold text-[#F0F4F8]">Jalur, Program, dan Periode</h2>
                    @if ($canEditProgram)
                        <a href="{{ route('applicant.program.edit') }}" class="text-xs font-semibold text-primary-400 hover:underline">Ubah</a>
                    @endif
                </div>
                <dl class="mt-4 space-y-3 text-sm">
                    <div><dt class="text-xs text-[#8892A8]">Jalur</dt><dd class="font-medium text-[#F0F4F8]">{{ in_array($registration?->pathway, ['umum', 'prestasi'], true) ? ucfirst($registration->pathway) : 'Umum' }}</dd></div>
                    <div><dt class="text-xs text-[#8892A8]">Program</dt><dd class="font-medium text-[#F0F4F8]">{{ $program?->name ?? 'Belum dipilih' }}</dd></div>
                    <div><dt class="text-xs text-[#8892A8]">Periode akademik</dt><dd class="font-medium text-[#F0F4F8]">{{ $period?->academic_year ?? 'Belum tersedia' }}</dd></div>
                    <div><dt class="text-xs text-[#8892A8]">Jadwal pendaftaran</dt><dd class="font-medium text-[#F0F4F8]">{{ ($registration?->pathway === 'prestasi' ? $period?->prestasi_start_date : $period?->start_date)?->translatedFormat('d F Y') ?? '—' }} s.d. {{ ($registration?->pathway === 'prestasi' ? $period?->prestasi_end_date : $period?->end_date)?->translatedFormat('d F Y') ?? '—' }}</dd></div>
                </dl>
            </x-ui.card>

            <x-ui.card class="p-5 md:col-span-2">
                <div class="flex items-start justify-between gap-3">
                    <h2 class="text-base font-bold text-[#F0F4F8]">Ringkasan Dokumen</h2>
                    @if ($canEdit)
                        <a href="{{ route('applicant.documents.index') }}" class="text-xs font-semibold text-primary-400 hover:underline">Kelola dokumen</a>
                    @endif
                </div>
                @if ($documents->isEmpty())
                    <p class="mt-4 text-sm text-accent-400">Belum ada dokumen yang diunggah.</p>
                @else
                    <ul class="mt-4 divide-y divide-white/10">
                        @foreach ($documents as $document)
                            <li class="flex flex-col justify-between gap-1 py-3 text-sm sm:flex-row sm:items-center">
                                <span class="font-medium text-[#F0F4F8]">{{ $document['requirement_name'] }}</span>
                                <span class="break-all text-xs text-[#8892A8]">{{ $document['original_name'] }} &middot; {{ $document['uploaded_at']?->format('d-m-Y H:i') }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-ui.card>
        </section>

        @if (! $registration?->isSubmitted() || ($canResubmit ?? false))
            @if ($canSubmit && $registration && isset($expectedDataRevision))
                <x-ui.card class="border-accent-500/30 bg-accent-500/10 p-5 sm:p-6">
                    <h2 class="text-base font-bold text-[#F0F4F8]">Pernyataan Orang Tua/Wali</h2>
                    <p class="mt-2 text-sm leading-relaxed text-[#F0F4F8]">{{ $consentStatement }}</p>
                    <p class="mt-1 text-xs text-[#8892A8]">Versi pernyataan: {{ $consentVersion }}</p>
                    <div class="mt-4 rounded-xl border border-accent-500/30 bg-[#1A1F35] p-4 text-sm leading-relaxed text-accent-300">
                        <strong>Perhatian:</strong> {{ ($canResubmit ?? false) ? 'Pengiriman ulang yang sah masuk kembali di belakang antrean siap. Nomor resmi yang telah terbit tetap dipertahankan.' : 'Nomor resmi diterbitkan setelah berkas disahkan panitia.' }} Perubahan data setelah pengiriman memerlukan tinjauan dan pengiriman ulang. Selama sesi pemeriksaan petugas aktif, data tidak dapat diubah.
                    </div>

                    <form method="POST" action="{{ route('applicant.registration.submit') }}" class="mt-5 space-y-4">
                        @csrf
                        <input type="hidden" name="registration_id" value="{{ $registration->id }}">
                        <input type="hidden" name="expected_data_revision" value="{{ $expectedDataRevision }}">
                        <label class="flex items-start gap-3 text-sm text-[#F0F4F8]">
                            <input type="checkbox" name="consent" value="1" class="mt-1 rounded border-white/10 text-primary-400 focus:ring-primary-600" required>
                            <span>Saya telah membaca pernyataan di atas dan menyetujuinya.</span>
                        </label>
                        <div>
                            <label for="consent-name" class="mb-1 block text-sm font-semibold text-[#F0F4F8]">Nama orang tua/wali yang menyetujui</label>
                            <input id="consent-name" type="text" name="consent_name" value="{{ old('consent_name') }}" maxlength="255" required class="form-input w-full sm:max-w-md">
                        </div>
                        <button type="submit" class="btn btn-primary inline-flex w-full justify-center font-semibold sm:w-auto">
                            {{ ($canResubmit ?? false) ? 'Kirim Ulang Pendaftaran' : 'Kirim Pendaftaran Final' }}
                        </button>
                    </form>
                </x-ui.card>
            @elseif ($registration?->isDraft() || ($canResubmit ?? false))
                <x-ui.card class="border-accent-500/30 bg-accent-500/10 p-5">
                    <h2 class="font-bold text-[#F0F4F8]">Pendaftaran Belum Siap Dikirim</h2>
                    <p class="mt-1 text-sm text-[#F0F4F8]">Lengkapi daftar kesiapan dan perbaiki dokumen yang dikembalikan. Jika sesi petugas aktif atau periode ditutup, hubungi panitia.</p>
                </x-ui.card>
            @else
                <x-ui.card class="p-5">
                    <p class="text-sm text-[#8892A8]">Pilih program pada periode pendaftaran yang sedang dibuka untuk memulai pendaftaran.</p>
                </x-ui.card>
            @endif
        @endif
    </div>
</x-layouts.applicant>
