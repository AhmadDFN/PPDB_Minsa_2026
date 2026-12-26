<x-layouts.applicant title="Langkah 4: Riwayat Pendidikan Asal — PPDBM MIN 1 Kota Madiun">
    <x-applicant.form-page :step="4" heading="Riwayat Pendidikan Asal" lead="TK, RA, atau PAUD yang diikuti anak sebelum mendaftar.">
        <x-ui.card class="ap-sheet">
            @php
                $currentLevel = old('education_level', $education?->education_level?->value ?? ($education?->education_level ?? 'tk'));
            @endphp

            <form method="POST" action="{{ route('applicant.education.update') }}" class="ap-fields" novalidate id="educationForm">
                @csrf
                @if (request()->attributes->has('manualRevision'))
                    <input type="hidden" name="registration_id" value="{{ old('registration_id', request()->attributes->get('manualRegistrationId')) }}">
                    <input type="hidden" name="expected_data_revision" value="{{ old('expected_data_revision', request()->attributes->get('manualRevision')) }}">
                    @unless (request()->attributes->get('sectionCanEdit'))
                        <p role="status" class="text-sm">Bagian ini terkunci. Hubungi panitia untuk membuka akses koreksi.</p>
                    @endunless
                @endif

                <!-- Pilihan Jenjang Pendidikan Sebelumnya -->
                <div class="ap-group" role="radiogroup" aria-labelledby="education_level">
                    <h2 id="education_level">Anak sebelumnya sekolah di mana? <span class="text-red-400 font-bold">*</span></h2>
                    <p class="ap-hint">Pilih yang pernah atau sedang diikuti.</p>

                    <div class="ap-choices">
                        <label class="ap-choice">
                            <input
                                type="radio"
                                name="education_level"
                                value="ra"
                                {{ $currentLevel === 'ra' ? 'checked' : '' }}
                            />
                            <div>
                                <span class="block text-sm font-bold text-text-primary">Raudhatul Athfal (RA)</span>
                                <span class="text-xs text-text-secondary">Pendidikan pra-dasar Kemenag</span>
                            </div>
                        </label>

                        <label class="ap-choice">
                            <input
                                type="radio"
                                name="education_level"
                                value="tk"
                                {{ $currentLevel === 'tk' ? 'checked' : '' }}
                            />
                            <div>
                                <span class="block text-sm font-bold text-text-primary">Taman Kanak-kanak (TK)</span>
                                <span class="text-xs text-text-secondary">Pendidikan pra-dasar Kemendikbud</span>
                            </div>
                        </label>

                        <label class="ap-choice">
                            <input
                                type="radio"
                                name="education_level"
                                value="paud"
                                {{ $currentLevel === 'paud' ? 'checked' : '' }}
                            />
                            <div>
                                <span class="block text-sm font-bold text-text-primary">PAUD / Kelompok Bermain</span>
                                <span class="text-xs text-text-secondary">Pendidikan anak usia dini</span>
                            </div>
                        </label>

                        <label class="ap-choice">
                            <input
                                type="radio"
                                name="education_level"
                                value="other"
                                {{ $currentLevel === 'other' ? 'checked' : '' }}
                            />
                            <div>
                                <span class="block text-sm font-bold text-text-primary">Lainnya</span>
                                <span class="text-xs text-text-secondary">Homeschooling / Sanggar Belajar</span>
                            </div>
                        </label>

                        <label class="ap-choice">
                            <input
                                type="radio"
                                name="education_level"
                                value="none"
                                {{ $currentLevel === 'none' ? 'checked' : '' }}
                            />
                            <div>
                                <span class="block text-sm font-bold text-text-primary">Tidak / Belum Sekolah</span>
                                <span class="text-xs text-text-secondary">Langsung mendaftar MI/SD</span>
                            </div>
                        </label>
                    </div>
                    <x-forms.error name="education_level" />
                </div>

                <section class="ap-group" aria-labelledby="bagian-sekolah">
                    <h2 id="bagian-sekolah">Data sekolahnya</h2>
                    {{-- Server tetap mewajibkan nama sekolah dan NPSN, jadi isiannya tidak disembunyikan. --}}
                    <p id="no-school-note" class="ap-note" role="status" @if ($currentLevel !== 'none') hidden @endif>
                        Anak yang belum sekolah tetap boleh mendaftar. Nama sekolah dan NPSN masih diminta di sini, jadi tanyakan ke loket PTSP apa yang harus ditulis.
                    </p>
                    <div class="ap-grid">
                        <div class="wide">
                            <x-forms.input name="school_name" label="Nama RA / TK / PAUD Asal" type="text" placeholder="Contoh: RA Perwanida 1 Kota Madiun" :value="old('school_name', $education?->school_name)" required />
                        </div>
                        <x-forms.input name="npsn" label="NPSN Sekolah Asal" type="text" maxlength="8" inputmode="numeric" placeholder="8 angka" :value="old('npsn', $education?->npsn)" required help="Nomor sekolah, tanyakan ke guru TK, RA, atau PAUD." />
                        <x-forms.input name="city" label="Kota / Kabupaten Sekolah Asal" type="text" placeholder="Contoh: Kota Madiun" :value="old('city', $education?->city ?? 'Kota Madiun')" />
                    </div>
                </section>

                <x-applicant.form-actions next="Simpan dan lanjut ke Program" back="Orang tua" :back-url="route('applicant.parents.edit')" />
            </form>
        </x-ui.card>
    </x-applicant.form-page>

    @push('scripts')
    <script>
        document.querySelectorAll('[name="education_level"]').forEach((radio) => {
            radio.addEventListener('change', () => {
                document.getElementById('no-school-note').hidden = radio.value !== 'none';
            });
        });
    </script>
    @endpush
</x-layouts.applicant>
