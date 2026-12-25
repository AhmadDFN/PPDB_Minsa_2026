<x-layouts.applicant title="Langkah 3: Data Orang Tua / Wali — PPDBM MIN 1 Kota Madiun">
    <div class="max-w-4xl mx-auto py-8 px-4 sm:px-6 lg:px-8">
        <!-- Header -->
        <div class="mb-6">
            <a href="{{ route('applicant.dashboard') }}" class="inline-flex items-center min-h-11 gap-1.5 text-xs font-semibold text-primary-400 hover:text-primary-300 hover:underline mb-1">
                &larr; Kembali ke Beranda
            </a>
            <h1 class="text-2xl sm:text-3xl font-extrabold text-[#F0F4F8] tracking-tight">Data Orang Tua & Wali</h1>
            <p class="mt-1 text-sm text-[#8892A8]">Pengisian data Ayah Kandung dan Ibu Kandung wajib diisi. Data Wali bersifat opsional.</p>
        </div>

        <!-- Step Indicator -->
        <x-applicant.form-steps :currentStep="3" />

        <!-- Alerts -->
        @if (session('warning'))
            <x-ui.alert type="warning">{{ session('warning') }}</x-ui.alert>
        @endif
        @if (session('success'))
            <div class="mb-6">
                <x-ui.alert type="success" dismissible>{{ session('success') }}</x-ui.alert>
            </div>
        @endif

        @if ($errors->any())
            <div id="form-error-summary" tabindex="-1" aria-labelledby="form-error-title" class="mb-6 rounded-xl border border-red-300/50 bg-red-950/30 p-4 text-[#F0F4F8] focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-400">
                <h2 id="form-error-title" class="text-sm font-bold text-red-200">Periksa kembali data yang perlu diperbaiki.</h2>
                <ul class="mt-2 list-inside list-disc space-y-1 text-sm">
                    @foreach ($errors->getMessages() as $field => $messages)
                        @foreach ($messages as $message)
                            <li><a href="#{{ $field }}" class="underline underline-offset-2 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-primary-400">{{ $message }}</a></li>
                        @endforeach
                    @endforeach
                </ul>
            </div>
        @endif

        @php
            $educations = [
                'Tidak Bersekolah' => 'Tidak Bersekolah',
                'SD/Sederajat' => 'SD/Sederajat',
                'SMP/Sederajat' => 'SMP/Sederajat',
                'SMA/Sederajat' => 'SMA/Sederajat',
                'D1' => 'D1',
                'D2' => 'D2',
                'D3' => 'D3',
                'D4/S1' => 'D4/S1',
                'S2' => 'Magister (S2)',
                'S3' => 'Doktor (S3)',
                'Lainnya' => 'Lainnya',
            ];

            $incomes = [
                'dibawah 800.000' => 'dibawah 800.000',
                '800.001 - 1.200.000' => '800.001 - 1.200.000',
                '1.200.001 - 1.800.000' => '1.200.001 - 1.800.000',
                '1.800.001 - 2.500.000' => '1.800.001 - 2.500.000',
                '2.500.001 - 3.500.000' => '2.500.001 - 3.500.000',
                '3.500.001 - 4.800.000' => '3.500.001 - 4.800.000',
                '4.800.001 - 6.500.000' => '4.800.001 - 6.500.000',
                '6.500.001 - 10.000.000' => '6.500.001 - 10.000.000',
                '10.000.001 - 20.000.000' => '10.000.001 - 20.000.000',
                'diatas 20.000.001' => 'diatas 20.000.001',
            ];

            $occupations = array_combine(
                ['Tidak bekerja', 'Pensiunan', 'PNS', 'TNI/POLRI', 'Guru/Dosen', 'Wiraswasta', 'Pegawai Swasta', 'Pengacara/Jaksa/Hakim/Notaris', 'Seniman/Pelukis/Artis', 'Dokter/Bidan/Perawat', 'Pilot/Pramugara', 'Buruh(Tani/Pabrik,Bangunan)', 'Politikus', 'Lainnya'],
                ['Tidak bekerja', 'Pensiunan', 'PNS', 'TNI/POLRI', 'Guru/Dosen', 'Wiraswasta', 'Pegawai Swasta', 'Pengacara/Jaksa/Hakim/Notaris', 'Seniman/Pelukis/Artis', 'Dokter/Bidan/Perawat', 'Pilot/Pramugara', 'Buruh(Tani/Pabrik,Bangunan)', 'Politikus', 'Lainnya'],
            );

            $residenceStatuses = [
                'Rumah Orangtua' => 'Rumah Orangtua',
                'Rumah Saudara/Kerabat' => 'Rumah Saudara/Kerabat',
                'Rumah Dinas' => 'Rumah Dinas',
                'Rumah Sewa/Kontrak' => 'Rumah Sewa/Kontrak',
                'Lainnya' => 'Lainnya',
            ];

            $guardianSelected = old('has_guardian', $guardian ? '1' : '0') == '1';
            $familyMembers = [
                'ayah' => ['label' => 'Ayah', 'prefix' => 'father', 'record' => $father],
                'ibu' => ['label' => 'Ibu', 'prefix' => 'mother', 'record' => $mother],
                'wali' => ['label' => 'Wali', 'prefix' => 'guardian', 'record' => $guardianSelected ? $guardian : null],
            ];
            $responsibilityChoices = [
                'ayah' => ['label' => 'Ayah', 'members' => ['ayah']],
                'ibu' => ['label' => 'Ibu', 'members' => ['ibu']],
                'ayah_dan_ibu' => ['label' => 'Ayah dan Ibu', 'members' => ['ayah', 'ibu']],
                'wali' => ['label' => 'Wali', 'members' => ['wali']],
            ];

            foreach ($responsibilityChoices as &$choice) {
                $missingMembers = array_filter(
                    $choice['members'],
                    static fn (string $member): bool => $familyMembers[$member]['record'] === null,
                );
                $choice['available'] = $missingMembers === [];
                $choice['unavailable_reason'] = $choice['available']
                    ? null
                    : 'data '.implode(' dan ', array_map(
                        static fn (string $member): string => $familyMembers[$member]['label'],
                        $missingMembers,
                    )).' belum tersedia';
            }
            unset($choice);

            $contactChoices = [];
            foreach ($familyMembers as $code => $member) {
                $record = $member['record'];
                $unavailableReason = $record === null
                    ? 'data '.strtolower($member['label']).' belum tersedia'
                    : (! $record->is_alive
                        ? 'status tidak hidup'
                        : (! filled($record->phone) ? 'nomor HP belum diisi' : null));

                $contactChoices[$code] = [
                    'label' => $member['label'],
                    'prefix' => $member['prefix'],
                    'unavailable_reason' => $unavailableReason,
                ];
            }

            $responsibilityValue = old('responsibility', $applicant->responsibility ?? '');
            $primaryContactValue = old('primary_contact', $applicant->primary_contact ?? '');
            $alternativeContactValue = old('alternative_contact', $applicant->alternative_contact ?? '');

            if (! is_string($responsibilityValue) || ! array_key_exists($responsibilityValue, $responsibilityChoices)) {
                $responsibilityValue = '';
            }
            if (! is_string($primaryContactValue) || ! array_key_exists($primaryContactValue, $contactChoices)) {
                $primaryContactValue = '';
            }
            if (! is_string($alternativeContactValue) || ! array_key_exists($alternativeContactValue, $contactChoices)) {
                $alternativeContactValue = '';
            }
        @endphp

        @push('styles')
            <style>
                .p04f-family-form .text-gray-700 {
                    color: #F0F4F8;
                }

                #copy-address-dialog {
                    width: min(32rem, calc(100% - 2rem));
                    max-height: calc(100dvh - 2rem);
                    overflow-y: auto;
                }

                #copy-address-dialog:modal {
                    overscroll-behavior: contain;
                }

                #copy-address-dialog::backdrop {
                    background-color: rgb(10 14 26 / 80%);
                    overflow: hidden;
                    overscroll-behavior: contain;
                }
            </style>
        @endpush

        <form method="POST" action="{{ route('applicant.parents.update') }}" class="p04f-family-form space-y-8 [&_.text-red-600]:text-red-300" novalidate>
            @csrf
                @if (request()->attributes->has('manualRevision'))
                    <input type="hidden" name="registration_id" value="{{ old('registration_id', request()->attributes->get('manualRegistrationId')) }}">
                    <input type="hidden" name="expected_data_revision" value="{{ old('expected_data_revision', request()->attributes->get('manualRevision')) }}">
                    @unless (request()->attributes->get('sectionCanEdit'))
                        <p role="status" class="text-sm">Bagian ini terkunci. Hubungi panitia untuk membuka akses koreksi.</p>
                    @endunless
                @endif

            <!-- ================= BAGIAN 1: DATA AYAH KANDUNG ================= -->
            <x-ui.card class="p-6 sm:p-8 border-white/10 shadow-md">
                <div class="flex items-center gap-3 mb-6 pb-4 border-b border-white/10">
                    <div class="w-10 h-10 rounded-xl bg-primary-500/15 text-primary-400 flex items-center justify-center font-bold text-sm shrink-0">
                        1
                    </div>
                    <div>
                        <h2 class="text-lg font-bold text-[#F0F4F8]">Data Ayah Kandung</h2>
                        <p class="text-xs text-[#8892A8]">Nama diisi jika diketahui; rincian selain nomor HP wajib saat status masih hidup.</p>
                    </div>
                </div>

                <div class="space-y-5">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
                        <x-forms.input
                            name="father_name"
                            label="Nama Lengkap Ayah"
                            type="text"
                            :value="old('father_name', $father?->name)"
                        />

                        <x-forms.input
                            name="father_nik"
                            label="NIK Ayah"
                            type="text"
                            maxlength="16"
                            placeholder="16 digit NIK ayah"
                            :value="old('father_nik', $father?->nik)"
                        />
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
                        <x-forms.input name="father_birth_place" label="Tempat Lahir Ayah" type="text" :value="old('father_birth_place', $father?->birth_place)" />
                        <x-forms.input name="father_birth_date" label="Tanggal Lahir Ayah" type="date" :value="old('father_birth_date', $father?->birth_date?->format('Y-m-d'))" />
                        <x-forms.select
                            name="father_status_label"
                            label="Status Ayah"
                            :selected="old('father_status_label', $father?->status_label ?? (($father?->is_alive ?? true) ? 'Masih Hidup' : 'Sudah Meninggal'))"
                            :options="['Masih Hidup' => 'Masih Hidup', 'Sudah Meninggal' => 'Sudah Meninggal', 'Tidak di ketahui' => 'Tidak diketahui']"
                            required
                        />

                        <x-forms.input
                            name="father_phone"
                            label="Nomor WhatsApp / HP Ayah"
                            type="tel"
                            placeholder="Contoh: 081234567890"
                            :value="old('father_phone', $father?->phone)"
                        />
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-5">
                        <x-forms.select
                            name="father_education"
                            label="Pendidikan Terakhir"
                            placeholder="-- Pilih Pendidikan --"
                            :selected="old('father_education', $father?->education)"
                            :options="$educations"
                        />

                        <x-forms.select
                            name="father_occupation"
                            label="Pekerjaan Utama Ayah"
                            :options="$occupations"
                            :selected="old('father_occupation', $father?->occupation)"
                        />

                        <x-forms.select
                            name="father_monthly_income"
                            label="Penghasilan Rata-rata / Bulan"
                            placeholder="-- Pilih Rentang --"
                            :selected="old('father_monthly_income', $father?->monthly_income)"
                            :options="$incomes"
                        />
                    </div>
                    <h3 class="pt-4 border-t text-sm font-bold text-[#F0F4F8]">Alamat dan tempat tinggal ayah</h3>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
                        @include('applicant.form.partials.parent-address-fields', ['prefix' => 'father', 'record' => $father, 'required' => false, 'studentAddress' => $studentAddress])
                        <x-forms.select name="father_residence_status" label="Status tempat tinggal ayah" :options="$residenceStatuses" :selected="old('father_residence_status', $father?->residence_status)" />
                    </div>
                </div>
            </x-ui.card>

            <!-- ================= BAGIAN 2: DATA IBU KANDUNG ================= -->
            <x-ui.card class="p-6 sm:p-8 border-white/10 shadow-md">
                <div class="flex items-center gap-3 mb-6 pb-4 border-b border-white/10">
                    <div class="w-10 h-10 rounded-xl bg-secondary-500/15 text-secondary-400 flex items-center justify-center font-bold text-sm shrink-0">
                        2
                    </div>
                    <div>
                        <h2 class="text-lg font-bold text-[#F0F4F8]">Data Ibu Kandung</h2>
                        <p class="text-xs text-[#8892A8]">Nama diisi jika diketahui; rincian selain nomor HP wajib saat status masih hidup.</p>
                    </div>
                </div>

                <div class="space-y-5">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
                        <x-forms.input
                            name="mother_name"
                            label="Nama Lengkap Ibu"
                            type="text"
                            :value="old('mother_name', $mother?->name)"
                        />

                        <x-forms.input
                            name="mother_nik"
                            label="NIK Ibu"
                            type="text"
                            maxlength="16"
                            placeholder="16 digit NIK ibu"
                            :value="old('mother_nik', $mother?->nik)"
                        />
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
                        <x-forms.input name="mother_birth_place" label="Tempat Lahir Ibu" type="text" :value="old('mother_birth_place', $mother?->birth_place)" />
                        <x-forms.input name="mother_birth_date" label="Tanggal Lahir Ibu" type="date" :value="old('mother_birth_date', $mother?->birth_date?->format('Y-m-d'))" />
                        <x-forms.select
                            name="mother_status_label"
                            label="Status Ibu"
                            :selected="old('mother_status_label', $mother?->status_label ?? (($mother?->is_alive ?? true) ? 'Masih Hidup' : 'Sudah Meninggal'))"
                            :options="['Masih Hidup' => 'Masih Hidup', 'Sudah Meninggal' => 'Sudah Meninggal', 'Tidak di ketahui' => 'Tidak diketahui']"
                            required
                        />

                        <x-forms.input
                            name="mother_phone"
                            label="Nomor WhatsApp / HP Ibu"
                            type="tel"
                            placeholder="Contoh: 081234567890"
                            :value="old('mother_phone', $mother?->phone)"
                        />
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-5">
                        <x-forms.select
                            name="mother_education"
                            label="Pendidikan Terakhir"
                            placeholder="-- Pilih Pendidikan --"
                            :selected="old('mother_education', $mother?->education)"
                            :options="$educations"
                        />

                        <x-forms.select
                            name="mother_occupation"
                            label="Pekerjaan Utama Ibu"
                            :options="$occupations"
                            :selected="old('mother_occupation', $mother?->occupation)"
                        />

                        <x-forms.select
                            name="mother_monthly_income"
                            label="Penghasilan Rata-rata / Bulan"
                            placeholder="-- Pilih Rentang --"
                            :selected="old('mother_monthly_income', $mother?->monthly_income)"
                            :options="$incomes"
                        />
                    </div>
                    <h3 class="pt-4 border-t text-sm font-bold text-[#F0F4F8]">Alamat dan tempat tinggal ibu</h3>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
                        @include('applicant.form.partials.parent-address-fields', ['prefix' => 'mother', 'record' => $mother, 'required' => false, 'studentAddress' => $studentAddress])
                        <x-forms.select name="mother_residence_status" label="Status tempat tinggal ibu" :options="$residenceStatuses" :selected="old('mother_residence_status', $mother?->residence_status)" />
                    </div>
                </div>
            </x-ui.card>

            <!-- ================= BAGIAN 3: DATA WALI (OPSIONAL) ================= -->
            <x-ui.card class="p-6 sm:p-8 border-white/10 shadow-md">
                <div class="flex items-center justify-between mb-4 pb-4 border-b border-white/10">
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 rounded-xl bg-accent-500/15 text-[#F0F4F8] flex items-center justify-center font-bold text-sm shrink-0">
                            3
                        </div>
                        <div>
                            <h2 class="text-lg font-bold text-[#F0F4F8]">Data Wali Calon Siswa (Opsional)</h2>
                            <p class="text-xs text-[#8892A8]">Status wali wajib dipilih jika dicentang; rincian selain nomor HP wajib saat status masih hidup.</p>
                        </div>
                    </div>
                </div>

                <div class="mb-4">
                    <label class="flex items-center gap-3 cursor-pointer p-3 rounded-xl bg-white/5 border border-white/10 hover:bg-white/5 transition">
                        <input type="hidden" name="has_guardian" value="0" />
                        <input
                            type="checkbox"
                            name="has_guardian"
                            id="has_guardian"
                            value="1"
                            {{ old('has_guardian', $guardian ? '1' : '0') == '1' ? 'checked' : '' }}
                            aria-controls="guardian_section"
                            aria-expanded="{{ old('has_guardian', $guardian ? '1' : '0') == '1' ? 'true' : 'false' }}"
                            class="h-4 w-4 rounded border-white/10 text-primary-600 focus:ring-primary-500"
                        />
                        <span class="text-sm font-semibold text-[#F0F4F8]">
                            Calon siswa tinggal bersama atau diasuh oleh Wali
                        </span>
                    </label>
                </div>

                <div id="guardian_section" class="space-y-5 pt-2 {{ old('has_guardian', $guardian ? '1' : '0') == '1' ? '' : 'hidden' }}">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
                        <x-forms.input
                            name="guardian_name"
                            label="Nama Lengkap Wali"
                            type="text"
                            :value="old('guardian_name', $guardian?->name)"
                        />

                        <x-forms.input
                            name="guardian_nik"
                            label="NIK Wali"
                            type="text"
                            maxlength="16"
                            placeholder="16 digit NIK wali"
                            :value="old('guardian_nik', $guardian?->nik)"
                        />
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
                        <x-forms.input name="guardian_birth_place" label="Tempat Lahir Wali" type="text" :value="old('guardian_birth_place', $guardian?->birth_place)" />
                        <x-forms.input name="guardian_birth_date" label="Tanggal Lahir Wali" type="date" :value="old('guardian_birth_date', $guardian?->birth_date?->format('Y-m-d'))" />
                        <x-forms.select name="guardian_status_label" label="Status Wali" :selected="old('guardian_status_label', $guardian?->status_label ?? (($guardian?->is_alive ?? true) ? 'Masih Hidup' : 'Sudah Meninggal'))" :options="['Masih Hidup'=>'Masih Hidup','Sudah Meninggal'=>'Sudah Meninggal','Tidak di ketahui'=>'Tidak diketahui']" />
                        <x-forms.select name="guardian_education" label="Pendidikan Terakhir Wali" :options="$educations" :selected="old('guardian_education', $guardian?->education)" />
                        <x-forms.select name="guardian_monthly_income" label="Penghasilan Rata-rata Wali" :options="$incomes" :selected="old('guardian_monthly_income', $guardian?->monthly_income)" />
                    </div>
                    <h3 class="pt-4 border-t text-sm font-bold text-[#F0F4F8]">Alamat dan tempat tinggal wali</h3>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
                        @include('applicant.form.partials.parent-address-fields', ['prefix' => 'guardian', 'record' => $guardian, 'required' => false, 'studentAddress' => $studentAddress])
                        <x-forms.select name="guardian_residence_status" label="Status tempat tinggal wali" :options="$residenceStatuses" :selected="old('guardian_residence_status', $guardian?->residence_status)" />
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
                        <x-forms.select
                            name="guardian_occupation"
                            label="Pekerjaan Utama Wali"
                            :options="$occupations"
                            :selected="old('guardian_occupation', $guardian?->occupation)"
                        />

                        <x-forms.input
                            name="guardian_phone"
                            label="Nomor WhatsApp / HP Wali"
                            type="tel"
                            placeholder="Contoh: 081234567890"
                            :value="old('guardian_phone', $guardian?->phone)"
                        />
                    </div>
                </div>
            </x-ui.card>

            <x-ui.card class="p-6 sm:p-8 border-white/10 shadow-md">
                <div class="mb-6">
                    <h2 class="text-lg font-bold text-[#F0F4F8]">Penanggung Jawab dan Kontak Keluarga</h2>
                    <p class="mt-1 text-sm text-[#8892A8]">
                        Pilih penanggung jawab dari anggota keluarga yang tercatat. Untuk pendaftaran baru, kontak utama dipilih sebelum pengajuan; formulir ini tetap dapat disimpan sebagai draf tanpa pilihan kontak.
                    </p>
                </div>

                <div class="grid grid-cols-1 gap-5 md:grid-cols-2">
                    <div class="md:col-span-2">
                        <x-forms.select
                            name="responsibility"
                            label="Penanggung jawab keluarga"
                            :options="[]"
                            aria-describedby="responsibility-guidance"
                            class="min-h-11"
                        >
                            <option value="" @selected($responsibilityValue === '')>Pilih penanggung jawab keluarga</option>
                            @foreach ($responsibilityChoices as $code => $choice)
                                <option
                                    value="{{ $code }}"
                                    data-responsibility-members="{{ implode(',', $choice['members']) }}"
                                    data-option-label="{{ $choice['label'] }}"
                                    @if ($choice['unavailable_reason']) data-unavailable-reason="{{ $choice['unavailable_reason'] }}" @endif
                                    {{ $choice['available'] ? '' : 'disabled' }}
                                    @selected($responsibilityValue === $code)
                                >
                                    {{ $choice['label'] }}@if ($choice['unavailable_reason']) — {{ ucfirst($choice['unavailable_reason']) }}@endif
                                </option>
                            @endforeach
                        </x-forms.select>
                        <p id="responsibility-guidance" class="mt-1 text-xs text-[#8892A8]">
                            Penanggung jawab harus tercatat sebagai keluarga; status hidup tidak membatasi pilihan ini.
                        </p>
                    </div>

                    <div>
                        <x-forms.select
                            name="primary_contact"
                            label="Kontak utama keluarga"
                            :options="[]"
                            aria-describedby="family-contact-guidance primary-contact-guidance"
                            class="min-h-11"
                        >
                            <option value="" @selected($primaryContactValue === '')>Pilih kontak utama</option>
                            @foreach ($contactChoices as $code => $choice)
                                <option
                                    value="{{ $code }}"
                                    data-family-contact="{{ $code }}"
                                    data-option-label="{{ $choice['label'] }}"
                                    {{ $choice['unavailable_reason'] ? 'disabled' : '' }}
                                    @selected($primaryContactValue === $code)
                                >
                                    {{ $choice['label'] }}@if ($choice['unavailable_reason']) — {{ ucfirst($choice['unavailable_reason']) }}@endif
                                </option>
                            @endforeach
                        </x-forms.select>
                        <p id="primary-contact-guidance" class="mt-1 text-xs text-[#8892A8]">
                            Kontak utama diperlukan sebelum pengajuan pendaftaran baru. Anda tetap dapat menyimpan draf sekarang.
                        </p>
                    </div>

                    <div>
                        <x-forms.select
                            name="alternative_contact"
                            label="Kontak alternatif keluarga (opsional)"
                            :options="[]"
                            aria-describedby="family-contact-guidance alternative-contact-guidance"
                            class="min-h-11"
                        >
                            <option value="" @selected($alternativeContactValue === '')>Tanpa kontak alternatif</option>
                            @foreach ($contactChoices as $code => $choice)
                                @php
                                    $alternativeUnavailableReason = $choice['unavailable_reason']
                                        ?? ($primaryContactValue === $code ? 'sama dengan kontak utama' : null);
                                @endphp
                                <option
                                    value="{{ $code }}"
                                    data-family-contact="{{ $code }}"
                                    data-option-label="{{ $choice['label'] }}"
                                    {{ $alternativeUnavailableReason ? 'disabled' : '' }}
                                    @selected($alternativeContactValue === $code)
                                >
                                    {{ $choice['label'] }}@if ($alternativeUnavailableReason) — {{ ucfirst($alternativeUnavailableReason) }}@endif
                                </option>
                            @endforeach
                        </x-forms.select>
                        <p id="alternative-contact-guidance" class="mt-1 text-xs text-[#8892A8]">
                            Pilihan alternatif tidak wajib dan harus berbeda dari kontak utama.
                        </p>
                    </div>
                </div>

                <p id="family-contact-guidance" class="mt-4 text-xs text-[#8892A8]">
                    Kontak dapat dipilih jika data keluarga tercatat, berstatus hidup, dan memiliki nomor HP. Nomor HP tidak ditampilkan dalam pilihan.
                </p>
            </x-ui.card>

            <!-- Action Buttons -->
            <div class="pt-4 flex flex-col sm:flex-row items-center justify-between gap-3">
                <a href="{{ route('applicant.address.edit') }}" class="btn btn-outline w-full sm:w-auto justify-center">
                    &larr; Sebelumnya: Alamat
                </a>

                <div class="flex flex-col sm:flex-row items-center gap-3 w-full sm:w-auto">
                    <button type="submit" name="nav_action" value="save" class="btn btn-secondary w-full sm:w-auto justify-center font-semibold">
                        Simpan Perubahan
                    </button>
                    <button type="submit" name="nav_action" value="next" class="btn btn-primary w-full sm:w-auto justify-center font-semibold shadow-md">
                        Simpan & Lanjut ke Pendidikan &rarr;
                    </button>
                </div>
            </div>

            <dialog
                id="copy-address-dialog"
                aria-labelledby="copy-address-dialog-title"
                aria-describedby="copy-address-dialog-description"
                class="m-auto max-w-lg rounded-2xl border border-white/10 bg-[#131829] p-6 text-[#F0F4F8] shadow-2xl"
            >
                <div class="space-y-5">
                    <h1 id="copy-address-dialog-title" class="text-lg font-bold">Konfirmasi salin alamat</h1>
                    <p id="copy-address-dialog-description" class="text-sm text-[#8892A8]">
                        Alamat tujuan akan diisi dari alamat calon siswa. Anda dapat meninjau dan mengubahnya sebelum menyimpan; data sumber tidak berubah.
                    </p>
                    <div class="flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                        <button type="button" data-copy-address-cancel autofocus class="btn btn-outline min-h-11 w-full justify-center sm:w-auto">
                            Batal
                        </button>
                        <button type="button" data-copy-address-confirm class="btn btn-primary min-h-11 w-full justify-center sm:w-auto">
                            Salin alamat
                        </button>
                    </div>
                </div>
            </dialog>
        </form>
    </div>

    <script>
        const copyAddressDialog = document.getElementById('copy-address-dialog');
        const copyAddressDescription = document.getElementById('copy-address-dialog-description');
        const copyAddressConfirm = document.querySelector('[data-copy-address-confirm]');
        const copyAddressCancel = document.querySelector('[data-copy-address-cancel]');
        let pendingCopyAddressButton = null;

        async function copyAddressToParent(button) {
            const prefix = button.dataset.copyAddress;
            document.querySelectorAll(`[data-parent="${prefix}"][data-parent-address]`).forEach((input) => {
                const studentInput = document.getElementById(input.dataset.parentAddress === 'residence' ? 'city' : input.dataset.parentAddress);
                const regionName = document.querySelector(`[data-region-group="student"] [data-region-name="${input.dataset.parentAddress}"]`);
                input.value = studentInput?.value || regionName?.value || input.dataset.studentAddress || '';
            });
            await window.copyStudentRegionToParent(prefix, JSON.parse(button.dataset.studentRegions || '{}'), JSON.parse(button.dataset.studentRegionNames || '{}'));
        }

        document.querySelectorAll('[data-copy-address]').forEach((button) => {
            button.addEventListener('click', () => {
                pendingCopyAddressButton = button;
                copyAddressDescription.textContent = `Alamat calon siswa akan disalin ke alamat ${button.dataset.copyLabel}. Anda dapat meninjau dan mengubahnya sebelum menyimpan; data sumber tidak berubah.`;
                copyAddressDialog.showModal();
            });
        });

        copyAddressCancel.addEventListener('click', () => copyAddressDialog.close());
        copyAddressConfirm.addEventListener('click', async () => {
            if (!pendingCopyAddressButton) {
                return;
            }

            await copyAddressToParent(pendingCopyAddressButton);
            copyAddressDialog.close();
        });
        copyAddressDialog.addEventListener('close', () => {
            pendingCopyAddressButton = null;
        });

        function toggleGuardianSection(show) {
            const el = document.getElementById('guardian_section');
            if (el) {
                if (show) {
                    el.classList.remove('hidden');
                } else {
                    el.classList.add('hidden');
                }
            }

            guardianToggle?.setAttribute('aria-expanded', String(show));
            updateParentRequiredFields('guardian');
        }

        const guardianToggle = document.getElementById('has_guardian');
        guardianToggle?.addEventListener('change', () => toggleGuardianSection(guardianToggle.checked));

        function updateParentRequiredFields(prefix) {
            const statusField = document.querySelector(`[name="${prefix}_status_label"]`);
            const guardianEnabled = prefix !== 'guardian' || document.getElementById('has_guardian')?.checked;
            const isLiving = statusField?.value === 'Masih Hidup' && guardianEnabled;

            if (statusField) {
                statusField.required = prefix !== 'guardian' || guardianEnabled;
            }

            document.querySelectorAll(`input[name^="${prefix}_"], select[name^="${prefix}_"]`).forEach((field) => {
                if (field === statusField || field.type === 'hidden') {
                    return;
                }

                field.required = Boolean(isLiving && !field.name.endsWith('_phone'));
            });
        }

        ['father', 'mother', 'guardian'].forEach((prefix) => {
            document.querySelector(`[name="${prefix}_status_label"]`)?.addEventListener('change', () => {
                updateParentRequiredFields(prefix);
            });
            updateParentRequiredFields(prefix);
        });

        if (guardianToggle) {
            toggleGuardianSection(guardianToggle.checked);
        }

        const familyLabels = { ayah: 'Ayah', ibu: 'Ibu', wali: 'Wali' };
        const familyRecordState = {
            ayah: { prefix: 'father', exists: @json($familyMembers['ayah']['record'] !== null), touched: false },
            ibu: { prefix: 'mother', exists: @json($familyMembers['ibu']['record'] !== null), touched: false },
            wali: { prefix: 'guardian', exists: @json($familyMembers['wali']['record'] !== null), touched: false },
        };
        const responsibilitySelect = document.getElementById('responsibility');
        const primaryContactSelect = document.getElementById('primary_contact');
        const alternativeContactSelect = document.getElementById('alternative_contact');

        function hasFamilyRecord(code) {
            const source = familyRecordState[code];
            if (!source || (code === 'wali' && !guardianToggle?.checked)) {
                return false;
            }

            const name = document.querySelector(`[name="${source.prefix}_name"]`)?.value.trim();
            const phone = document.querySelector(`[name="${source.prefix}_phone"]`)?.value.trim();

            return source.exists || source.touched || Boolean(name) || Boolean(phone);
        }

        function contactUnavailableReason(code) {
            const source = familyRecordState[code];
            if (!hasFamilyRecord(code)) {
                return `data ${familyLabels[code].toLowerCase()} belum tersedia`;
            }

            const status = document.querySelector(`[name="${source.prefix}_status_label"]`)?.value;
            if (status !== 'Masih Hidup') {
                return status ? 'status tidak hidup' : 'status belum dipilih';
            }

            if (!document.querySelector(`[name="${source.prefix}_phone"]`)?.value.trim()) {
                return 'nomor HP belum diisi';
            }

            return '';
        }

        function updateResponsibilityOptions() {
            responsibilitySelect.querySelectorAll('option[data-responsibility-members]').forEach((option) => {
                const missing = option.dataset.responsibilityMembers
                    .split(',')
                    .filter((member) => !hasFamilyRecord(member));
                const reason = missing.length
                    ? `data ${missing.map((member) => familyLabels[member]).join(' dan ')} belum tersedia`
                    : '';

                option.disabled = Boolean(reason);
                option.textContent = `${option.dataset.optionLabel}${reason ? ` — ${reason}` : ''}`;
            });
        }

        function updateContactOptions() {
            [primaryContactSelect, alternativeContactSelect].forEach((select) => {
                select.querySelectorAll('option[data-family-contact]').forEach((option) => {
                    const code = option.dataset.familyContact;
                    const reason = contactUnavailableReason(code)
                        || (select === alternativeContactSelect && primaryContactSelect.value === code ? 'sama dengan kontak utama' : '');

                    option.disabled = Boolean(reason);
                    option.textContent = `${option.dataset.optionLabel}${reason ? ` — ${reason}` : ''}`;
                });
            });
        }

        Object.entries(familyRecordState).forEach(([code, source]) => {
            document.querySelectorAll(`[name^="${source.prefix}_"]`).forEach((field) => {
                const refresh = () => {
                    source.touched = true;
                    updateResponsibilityOptions();
                    updateContactOptions();
                };
                field.addEventListener('input', refresh);
                field.addEventListener('change', refresh);
            });
        });

        guardianToggle?.addEventListener('change', () => {
            familyRecordState.wali.touched = true;
            updateResponsibilityOptions();
            updateContactOptions();
        });
        primaryContactSelect.addEventListener('change', updateContactOptions);
        updateResponsibilityOptions();
        updateContactOptions();

        @if ($errors->any())
            document.getElementById('form-error-summary')?.focus();
        @endif
    </script>
</x-layouts.applicant>
