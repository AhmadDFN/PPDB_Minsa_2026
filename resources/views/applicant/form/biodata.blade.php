<x-layouts.applicant title="Langkah 1: Biodata Calon Siswa — PPDBM MIN 1 Kota Madiun">
    <div class="max-w-4xl mx-auto py-8 px-4 sm:px-6 lg:px-8">
        <!-- Header -->
        <div class="mb-6">
            <a href="{{ route('applicant.dashboard') }}" class="inline-flex items-center min-h-11 gap-1.5 text-xs font-semibold text-primary-400 hover:text-primary-300 hover:underline mb-1">
                &larr; Kembali ke Beranda
            </a>
            <h1 class="text-2xl sm:text-3xl font-extrabold text-[#F0F4F8] tracking-tight">Formulir Pendaftaran Siswa Baru</h1>
            <p class="mt-1 text-sm text-[#8892A8]">Lengkapi data identitas calon siswa sesuai dokumen resmi Akta Kelahiran dan Kartu Keluarga.</p>
        </div>

        <!-- Step Indicator -->
        <x-applicant.form-steps :currentStep="1" />

        <!-- Alerts -->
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

        <x-ui.card class="p-6 sm:p-8 border-white/10 shadow-md">
            <!-- NIK & Dynamic Age Informational Banner -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-6 p-4 rounded-xl bg-primary-500/10 border border-primary-500/20">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-lg bg-primary-500/15 text-primary-400 flex items-center justify-center shrink-0">
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2V8a2 2 0 00-2-2h-5m-4 0V5a2 2 0 114 0v1m-4 0a2 2 0 104 0m-5 8a2 2 0 100-4 2 2 0 000 4zm0 0c1.306 0 2.417.835 2.83 2M9 14a3.001 3.001 0 00-2.83 2M15 11h3m-3 4h2" />
                        </svg>
                    </div>
                    <div>
                        <span class="text-xs text-[#8892A8] font-medium block">NIK Calon Siswa (Username Masuk):</span>
                        <span class="text-sm font-mono font-bold text-[#F0F4F8]">{{ $maskedNik }}</span>
                        <span class="text-[11px] text-[#4A5378] block">*NIK terkunci demi keamanan data</span>
                    </div>
                </div>

                <div class="flex items-center gap-3 border-t md:border-t-0 md:border-l border-primary-500/30 pt-3 md:pt-0 md:pl-4">
                    <div class="w-10 h-10 rounded-lg bg-secondary-500/15 text-secondary-400 flex items-center justify-center shrink-0">
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                        </svg>
                    </div>
                    <div>
                        <span class="text-xs text-[#8892A8] font-medium block">Perhitungan Usia (Per {{ $age['reference_date'] ?? 'Acuan PPDBM' }}):</span>
                        <span class="text-sm font-bold text-secondary-300">{{ $age['formatted'] ?? '-' }}</span>
                        <span class="text-[11px] text-[#8892A8] block">*Dihitung otomatis tanpa mengubah data asli</span>
                    </div>
                </div>
            </div>

            <form method="POST" action="{{ route('applicant.biodata.update') }}" class="space-y-6 [&_.text-red-600]:text-red-300" novalidate>
                @csrf
                @if (request()->attributes->has('manualRevision'))
                    <input type="hidden" name="registration_id" value="{{ old('registration_id', request()->attributes->get('manualRegistrationId')) }}">
                    <input type="hidden" name="expected_data_revision" value="{{ old('expected_data_revision', request()->attributes->get('manualRevision')) }}">
                    @unless (request()->attributes->get('sectionCanEdit'))
                        <p role="status" class="text-sm">Bagian ini terkunci. Hubungi panitia untuk membuka akses koreksi.</p>
                    @endunless
                @endif

                <!-- Nama Lengkap -->
                <x-forms.input
                    name="full_name"
                    label="Nama Lengkap Calon Siswa"
                    type="text"
                    :value="old('full_name', $applicant->full_name)"
                    required
                    help="Tuliskan nama lengkap sesuai dengan Akta Kelahiran resmi."
                />

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
                    <!-- Jenis Kelamin -->
                    <x-forms.select
                        name="gender"
                        label="Jenis Kelamin"
                        :selected="old('gender', $applicant->gender?->value ?? $applicant->gender)"
                        :options="['L' => 'Laki-laki', 'P' => 'Perempuan']"
                        required
                    />

                    <!-- NISN -->
                    <x-forms.input
                        name="nisn"
                        id="nisn"
                        label="Nomor Induk Siswa Nasional (NISN)"
                        type="text"
                        maxlength="10"
                        placeholder="10 digit NISN"
                        :value="old('nisn', $applicant->nisn)"
                        required
                        help="Isi NISN, atau centang pilihan di bawah jika belum memiliki NISN."
                    />
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
                    <x-forms.input name="family_card_number" label="Nomor Kartu Keluarga" type="text" inputmode="numeric" maxlength="16" :value="old('family_card_number', $applicant->family_card_number)" required help="16 digit. Nomor disimpan terenkripsi." />
                    <x-forms.select name="religion" label="Agama" :selected="old('religion', $applicant->religion)" :options="['Islam'=>'Islam','Kristen Protestan'=>'Kristen Protestan','Katolik'=>'Katolik','Hindu'=>'Hindu','Buddha'=>'Buddha','Konghucu'=>'Konghucu']" required />
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-5">
                    <x-forms.select name="family_status" label="Status Dalam Keluarga" placeholder="Pilih status dalam keluarga" :selected="old('family_status', $applicant->family_status)" :options="['anak_kandung'=>'Anak Kandung','anak_sambung'=>'Anak Sambung']" :required="!($historicalBiodata ?? false)" />
                    <x-forms.input name="height_cm" label="Tinggi Badan (cm)" type="number" step="0.1" min="1" max="300" inputmode="decimal" placeholder="Contoh: 115" :value="old('height_cm', $applicant->height_cm)" :required="!($historicalBiodata ?? false)" />
                    <x-forms.input name="weight_kg" label="Berat Badan (kg)" type="number" step="0.1" min="1" max="500" inputmode="decimal" placeholder="Contoh: 22" :value="old('weight_kg', $applicant->weight_kg)" :required="!($historicalBiodata ?? false)" />
                </div>

                <label for="nisn_unavailable" class="flex items-start gap-3 rounded-xl border border-white/10 p-4 text-sm text-[#F0F4F8]">
                    <input id="nisn_unavailable" name="nisn_unavailable" type="checkbox" value="1" @checked(old('nisn_unavailable', $education?->nisn_unavailable ?? false)) class="mt-1 h-5 w-5 rounded border-white/10 text-primary-600" />
                    <span>Siswa belum mempunyai NISN dari asal TK</span>
                </label>
                <p class="-mt-4 text-xs text-[#8892A8]">Jika belum memiliki NISN, lampiran scan NISN tidak diwajibkan.</p>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
                    <x-forms.select name="hobby" label="Hobi" :selected="old('hobby', $applicant->hobby)" :options="['Olahraga'=>'Olahraga','Kesenian'=>'Kesenian','Membaca'=>'Membaca','Menulis'=>'Menulis','Jalan-jalan'=>'Jalan-jalan','Lainnya'=>'Lainnya']" required />
                    <x-forms.input name="hobby_other" label="Hobi lainnya" type="text" :value="old('hobby_other', $applicant->hobby_other)" />
                    <x-forms.select name="aspiration" label="Cita-cita" :selected="old('aspiration', $applicant->aspiration)" :options="['PNS'=>'PNS','TNI/POLRI'=>'TNI/POLRI','Guru/Dosen'=>'Guru/Dosen','Dokter'=>'Dokter','Politikus'=>'Politikus','Wiraswasta'=>'Wiraswasta','Seniman/Artis'=>'Seniman/Artis','Ilmuwan'=>'Ilmuwan','Agamawan'=>'Agamawan','Lainnya'=>'Lainnya']" required />
                    <x-forms.input name="aspiration_other" label="Cita-cita lainnya" type="text" :value="old('aspiration_other', $applicant->aspiration_other)" />
                    <x-forms.select name="residence_status" label="Status Tempat Tinggal" :selected="old('residence_status', $applicant->residence_status)" :options="['Rumah orang tua'=>'Rumah orang tua','Rumah Saudara/ kerabat'=>'Rumah Saudara/kerabat','Rumah Dinas'=>'Rumah Dinas','Rumah Sewa / kontrak'=>'Rumah Sewa/kontrak','Lainnya'=>'Lainnya']" required />
                    <x-forms.select name="travel_time" label="Waktu Tempuh" :selected="old('travel_time', $applicant->travel_time)" :options="['1 - 10 menit'=>'1 - 10 menit','10 - 19 menit'=>'10 - 19 menit','20 - 29 menit'=>'20 - 29 menit','30 - 39 menit'=>'30 - 39 menit','> 1 jam'=>'> 1 jam']" required />
                    <x-forms.select name="transportation" label="Transportasi ke Sekolah" :selected="old('transportation', $applicant->transportation)" :options="['Jalan Kaki'=>'Jalan Kaki','Sepeda'=>'Sepeda','Antar Jemput Sekolah'=>'Antar Jemput Sekolah']" required />
                    <x-forms.input name="social_assistance_number" label="Nomor KIP / PKH / KKS" type="text" :value="old('social_assistance_number', $applicant->social_assistance_number)" help="Opsional: isi nomor jika memiliki; biarkan kosong jika tidak memiliki kartu." />
                </div>

                <!-- Tempat & Tanggal Lahir -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
                    <x-forms.input
                        name="birth_place"
                        label="Tempat Lahir"
                        type="text"
                        :value="old('birth_place', $applicant->birth_place)"
                        required
                    />

                    <x-forms.input
                        name="birth_date"
                        label="Tanggal Lahir"
                        type="date"
                        :value="old('birth_date', $applicant->birth_date?->format('Y-m-d'))"
                        required
                    />
                </div>

                <!-- Anak ke & Jumlah Saudara -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
                    <x-forms.input
                        name="child_order"
                        label="Anak ke-"
                        type="number"
                        min="1"
                        max="12"
                        placeholder="Contoh: 1"
                        :value="old('child_order', $applicant->child_order)"
                        required
                        help="Urutan kelahiran anak dalam keluarga."
                    />

                    <x-forms.input
                        name="siblings_count"
                        label="Jumlah Saudara Kandung"
                        type="number"
                        min="0"
                        :max="max(12, (int) $applicant->siblings_count)"
                        placeholder="Contoh: 2 (isi 0 jika anak tunggal)"
                        :value="old('siblings_count', $applicant->siblings_count)"
                        required
                        help="Jumlah saudara kandung di luar calon siswa."
                    />
                </div>

                <!-- Action Buttons -->
                <div class="pt-6 border-t border-white/10 flex flex-col sm:flex-row items-center justify-between gap-3">
                    <a href="{{ route('applicant.dashboard') }}" class="btn btn-outline w-full sm:w-auto justify-center">
                        &larr; Beranda
                    </a>

                    <div class="flex flex-col sm:flex-row items-center gap-3 w-full sm:w-auto">
                        <button type="submit" name="nav_action" value="save" class="btn btn-secondary w-full sm:w-auto justify-center font-semibold">
                            Simpan Perubahan
                        </button>
                        <button type="submit" name="nav_action" value="next" class="btn btn-primary w-full sm:w-auto justify-center font-semibold shadow-md">
                            Simpan & Lanjut ke Alamat &rarr;
                        </button>
                    </div>
                </div>
            </form>
        </x-ui.card>
    </div>
    @push('scripts')
    <script>
        (() => {
            const checkbox = document.getElementById('nisn_unavailable');
            const nisn = document.getElementById('nisn');
            if (!checkbox || !nisn) return;
            const syncNisnRequirement = () => {
                nisn.required = !checkbox.checked;
                nisn.disabled = checkbox.checked;
            };
            checkbox.addEventListener('change', syncNisnRequirement);
            syncNisnRequirement();
        })();
        @if ($errors->any())
            document.getElementById('form-error-summary')?.focus();
        @endif
    </script>
    @endpush
</x-layouts.applicant>
