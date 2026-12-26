<x-layouts.applicant title="Langkah 5: Pilihan Program Pendidikan">
    <x-applicant.form-page :step="5" heading="Pilihan Program Pendidikan" lead="Pilih satu program. Masih bisa diganti sebelum pendaftaran dikirim.">
        @if (! $activePeriod)
            <!-- Tidak Ada Periode Aktif -->
            <x-ui.card class="p-8 text-center border-accent-500/30 bg-accent-500/10">
                <div class="w-14 h-14 rounded-2xl bg-accent-500/15 text-accent-400 flex items-center justify-center mx-auto mb-4">
                    <svg class="w-8 h-8" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                    </svg>
                </div>
                <h3 class="text-lg font-bold text-text-primary">Periode Pendaftaran Sedang Ditutup</h3>
                <p class="text-sm text-text-secondary max-w-md mx-auto mt-2">
                    Saat ini belum ada periode pendaftaran {{ \App\Models\SystemSetting::getShortName() }} yang berstatus aktif di MIN 1 Kota Madiun. Silakan pantau pengumuman resmi madrasah.
                </p>
                <div class="mt-6">
                    <a href="{{ route('applicant.dashboard') }}" class="btn btn-primary inline-flex">
                        Kembali ke Beranda
                    </a>
                </div>
            </x-ui.card>
        @elseif (! $canEditProgram)
            <x-ui.card class="border-accent-500/30 bg-accent-500/10 p-6">
                <h2 class="font-bold text-text-primary">Program Tidak Dapat Diubah</h2>
                <p class="mt-2 text-sm text-text-primary">Pilihan program menjadi bagian dari identitas pendaftaran dan tidak dapat diubah setelah pendaftaran dikirim.</p>
                <a href="{{ route('applicant.registration.review') }}" class="btn btn-primary mt-4 inline-flex">Kembali ke Tinjauan Pendaftaran</a>
            </x-ui.card>
        @else
            <!-- Form Pemilihan Program -->
            <form method="POST" action="{{ route('applicant.program.update') }}" class="ap-fields" novalidate>
                @csrf
                @if ($registration?->data_revision !== null)
                    <input type="hidden" name="registration_id" value="{{ $registration->id }}">
                    <input type="hidden" name="expected_data_revision" value="{{ old('expected_data_revision', $registration->data_revision) }}">
                @endif

                <!-- Banner Periode Pendaftaran Aktif -->
                <x-ui.card class="p-6 border-primary-500/30 bg-primary-500/10">
                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                        <div>
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-bold bg-secondary-500/15 text-secondary-300 mb-2">
                                <span class="w-2 h-2 rounded-full bg-secondary-500 animate-pulse"></span> Periode Terbuka
                            </span>
                            <h2 class="text-lg sm:text-xl font-bold text-text-primary">
                                {{ $activePeriod->name }}
                            </h2>
                            <p class="text-xs text-text-secondary mt-0.5">
                                Tahun Ajaran {{ $activePeriod->academic_year }} &bull; Tanggal Acuan Usia:
                                <strong class="text-text-primary">{{ $activePeriod->age_reference_date?->translatedFormat('d F Y') ?? $activePeriod->age_reference_date?->format('d F Y') }}</strong>
                            </p>
                        </div>
                        <div class="text-left sm:text-right shrink-0">
                            <p class="text-xs text-text-secondary">Jadwal Pendaftaran:</p>
                            <p class="text-xs font-semibold text-text-primary">
                                {{ $activePeriod->start_date?->translatedFormat('d M Y') ?? $activePeriod->start_date?->format('d M Y') }} s/d {{ $activePeriod->end_date?->translatedFormat('d M Y') ?? $activePeriod->end_date?->format('d M Y') }}
                            </p>
                        </div>
                    </div>
                </x-ui.card>

                <!-- Pilihan Program -->
                <x-ui.card class="ap-sheet">
                    <h3 class="text-base font-bold text-text-primary mb-1">
                        Pilih Salah Satu Program Pendidikan <span class="text-red-400 font-bold">*</span>
                    </h3>
                    <p class="text-xs text-text-secondary mb-6">
                        Setiap calon siswa hanya dapat memilih 1 (satu) program peminatan dalam satu periode pendaftaran.
                    </p>

                    @php
                        $selectedId = (int) old('admission_period_program_id', $registration?->admission_period_program_id);
                        $periodPrograms = $activePeriod->periodPrograms->where('is_active', true);
                    @endphp

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        @forelse ($periodPrograms as $periodProgram)
                            @php
                                $program = $periodProgram->program;
                                $isSelected = $selectedId === $periodProgram->id;
                            @endphp
                            <label class="ap-choice program">
                                <div class="flex items-start justify-between gap-3 mb-3">
                                    <div class="flex items-center gap-3">
                                        <div class="w-10 h-10 rounded-xl bg-ink/5 text-text-secondary flex items-center justify-center font-bold text-sm shrink-0">
                                            {{ strtoupper(substr($program->code, 0, 3)) }}
                                        </div>
                                        <div>
                                            <h4 class="text-base font-bold text-text-primary">{{ $program->name }}</h4>
                                            <span class="inline-block text-[11px] font-semibold text-text-secondary uppercase tracking-wider">
                                                Kode: {{ $program->code }}
                                            </span>
                                        </div>
                                    </div>
                                    <input
                                        type="radio"
                                        name="admission_period_program_id"
                                        value="{{ $periodProgram->id }}"
                                        {{ $isSelected ? 'checked' : '' }}
                                        required
                                    />
                                </div>

                                <p class="text-xs text-text-secondary leading-relaxed flex-1">
                                    {{ $program->description ?? 'Program pendidikan unggulan MIN 1 Kota Madiun yang berfokus pada pengembangan akademik dan karakter Qurani.' }}
                                </p>

                                @if ($periodProgram->notes)
                                    <div class="mt-3 pt-3 border-t border-ink/10 text-[11px] text-text-secondary italic">
                                        Catatan: {{ $periodProgram->notes }}
                                    </div>
                                @endif
                            </label>
                        @empty
                            <div class="col-span-2 p-6 text-center text-sm text-text-secondary bg-ink/5 rounded-xl">
                                Belum ada program pendidikan yang dibuka pada periode ini.
                            </div>
                        @endforelse
                    </div>

                    <x-forms.error name="admission_period_program_id" />

                    <x-applicant.form-actions next="Simpan dan lanjut ke Berkas" back="Sekolah asal" :back-url="route('applicant.education.edit')" :save="false" />
                </x-ui.card>
            </form>
        @endif
    </x-applicant.form-page>
</x-layouts.applicant>
