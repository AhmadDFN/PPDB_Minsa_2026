<x-layouts.applicant title="Langkah 1: Biodata Calon Siswa">
    <x-applicant.form-page :step="1" heading="Data anak" lead="Isi sesuai akta kelahiran dan Kartu Keluarga. Tanda * wajib diisi.">
        <x-ui.card class="ap-sheet">
            <dl class="ap-idcard">
                <div>
                    <x-applicant.icon name="card" />
                    <dt>NIK anak, dipakai untuk masuk</dt>
                    <dd class="font-mono">{{ $maskedNik }}</dd>
                    <dd class="sub">NIK terkunci demi keamanan data.</dd>
                </div>
                <div>
                    <x-applicant.icon name="calendar" />
                    <dt>Usia per {{ $age['reference_date'] ?? 'tanggal acuan '.\App\Models\SystemSetting::getShortName() }}</dt>
                    <dd>{{ $age['formatted'] ?? '-' }}</dd>
                    <dd class="sub">Dihitung otomatis dari tanggal lahir.</dd>
                </div>
            </dl>

            <form method="POST" action="{{ route('applicant.biodata.update') }}" class="ap-fields" novalidate>
                @csrf
                @if (request()->attributes->has('manualRevision'))
                    <input type="hidden" name="registration_id" value="{{ old('registration_id', request()->attributes->get('manualRegistrationId')) }}">
                    <input type="hidden" name="expected_data_revision" value="{{ old('expected_data_revision', request()->attributes->get('manualRevision')) }}">
                    @unless (request()->attributes->get('sectionCanEdit'))
                        <p role="status" class="text-sm">Bagian ini terkunci. Hubungi panitia untuk membuka akses koreksi.</p>
                    @endunless
                @endif

                <section class="ap-group" aria-labelledby="bagian-identitas">
                    <h2 id="bagian-identitas">Identitas</h2>
                    <div class="ap-grid">
                        <div class="wide">
                            <x-forms.input name="full_name" label="Nama Lengkap Calon Siswa" type="text" autocomplete="off" :value="old('full_name', $applicant->full_name)" required help="Tulis sama persis dengan akta kelahiran." />
                        </div>
                        <x-forms.select name="gender" label="Jenis Kelamin" placeholder="Pilih jenis kelamin" :selected="old('gender', $applicant->gender?->value ?? $applicant->gender)" :options="['L' => 'Laki-laki', 'P' => 'Perempuan']" required />
                        <x-forms.select name="religion" label="Agama" placeholder="Pilih agama" :selected="old('religion', $applicant->religion)" :options="['Islam'=>'Islam','Kristen Protestan'=>'Kristen Protestan','Katolik'=>'Katolik','Hindu'=>'Hindu','Buddha'=>'Buddha','Konghucu'=>'Konghucu']" required />
                        <x-forms.input name="birth_place" label="Tempat Lahir" type="text" :value="old('birth_place', $applicant->birth_place)" required />
                        <x-forms.input name="birth_date" label="Tanggal Lahir" type="date" :value="old('birth_date', $applicant->birth_date?->format('Y-m-d'))" required />
                    </div>
                </section>

                <section class="ap-group" aria-labelledby="bagian-nomor">
                    <h2 id="bagian-nomor">Nomor resmi</h2>
                    <div class="ap-grid">
                        {{-- Isian NISN dan pilihan "belum punya" sengaja satu kotak supaya jawabannya selalu berdekatan. --}}
                        <div class="ap-nisn wide" id="nisn-box">
                            <x-forms.input name="nisn" id="nisn" label="Nomor Induk Siswa Nasional (NISN)" type="text" inputmode="numeric" maxlength="10" placeholder="10 angka" :value="old('nisn', $applicant->nisn)" required aria-describedby="nisn-note" />
                            <label for="nisn_unavailable" class="ap-check">
                                <input id="nisn_unavailable" name="nisn_unavailable" type="checkbox" value="1" aria-describedby="nisn-note" @checked(old('nisn_unavailable', $education?->nisn_unavailable ?? false)) />
                                <span>Anak belum punya NISN</span>
                            </label>
                            <p id="nisn-note" role="status" data-has="Tanyakan NISN ke TK atau RA. Kalau belum punya, centang saja." data-none="Tidak apa-apa, NISN dilewati. Bukti NISN juga tidak wajib diunggah.">Tanyakan NISN ke TK atau RA. Kalau belum punya, centang saja.</p>
                        </div>
                        <x-forms.input name="family_card_number" label="Nomor Kartu Keluarga" type="text" inputmode="numeric" maxlength="16" :value="old('family_card_number', $applicant->family_card_number)" required help="16 angka di bagian atas Kartu Keluarga. Disimpan terenkripsi." />
                        <x-forms.input name="social_assistance_number" label="Nomor KIP / PKH / KKS" type="text" :value="old('social_assistance_number', $applicant->social_assistance_number)" help="Boleh dikosongkan kalau tidak punya kartunya." />
                    </div>
                </section>

                <section class="ap-group" aria-labelledby="bagian-keluarga">
                    <h2 id="bagian-keluarga">Di keluarga</h2>
                    <div class="ap-grid three">
                        <x-forms.select name="family_status" label="Status Dalam Keluarga" placeholder="Pilih status" :selected="old('family_status', $applicant->family_status)" :options="['anak_kandung'=>'Anak Kandung','anak_sambung'=>'Anak Sambung']" :required="!($historicalBiodata ?? false)" />
                        <x-forms.input name="child_order" label="Anak ke-" type="number" inputmode="numeric" min="1" max="12" placeholder="Contoh: 1" :value="old('child_order', $applicant->child_order)" required />
                        <x-forms.input name="siblings_count" label="Jumlah Saudara Kandung" type="number" inputmode="numeric" min="0" :max="max(12, (int) $applicant->siblings_count)" placeholder="0 kalau anak tunggal" :value="old('siblings_count', $applicant->siblings_count)" required help="Tidak termasuk anak ini." />
                    </div>
                </section>

                <section class="ap-group" aria-labelledby="bagian-keseharian">
                    <h2 id="bagian-keseharian">Fisik dan keseharian</h2>
                    <div class="ap-grid">
                        <x-forms.input name="height_cm" label="Tinggi Badan (cm)" type="number" step="0.1" min="1" max="300" inputmode="decimal" placeholder="Contoh: 115" :value="old('height_cm', $applicant->height_cm)" :required="!($historicalBiodata ?? false)" />
                        <x-forms.input name="weight_kg" label="Berat Badan (kg)" type="number" step="0.1" min="1" max="500" inputmode="decimal" placeholder="Contoh: 22" :value="old('weight_kg', $applicant->weight_kg)" :required="!($historicalBiodata ?? false)" />
                        <div class="ap-pair">
                            <x-forms.select name="hobby" label="Hobi" placeholder="Pilih hobi" :selected="old('hobby', $applicant->hobby)" :options="['Olahraga'=>'Olahraga','Kesenian'=>'Kesenian','Membaca'=>'Membaca','Menulis'=>'Menulis','Jalan-jalan'=>'Jalan-jalan','Lainnya'=>'Lainnya']" required data-other="hobby_other" />
                            <x-forms.input name="hobby_other" label="Hobi lainnya" type="text" :value="old('hobby_other', $applicant->hobby_other)" />
                        </div>
                        <div class="ap-pair">
                            <x-forms.select name="aspiration" label="Cita-cita" placeholder="Pilih cita-cita" :selected="old('aspiration', $applicant->aspiration)" :options="['PNS'=>'PNS','TNI/POLRI'=>'TNI/POLRI','Guru/Dosen'=>'Guru/Dosen','Dokter'=>'Dokter','Politikus'=>'Politikus','Wiraswasta'=>'Wiraswasta','Seniman/Artis'=>'Seniman/Artis','Ilmuwan'=>'Ilmuwan','Agamawan'=>'Agamawan','Lainnya'=>'Lainnya']" required data-other="aspiration_other" />
                            <x-forms.input name="aspiration_other" label="Cita-cita lainnya" type="text" :value="old('aspiration_other', $applicant->aspiration_other)" />
                        </div>
                        <x-forms.select name="residence_status" label="Status Tempat Tinggal" placeholder="Pilih status tempat tinggal" :selected="old('residence_status', $applicant->residence_status)" :options="['Rumah orang tua'=>'Rumah orang tua','Rumah Saudara/ kerabat'=>'Rumah Saudara/kerabat','Rumah Dinas'=>'Rumah Dinas','Rumah Sewa / kontrak'=>'Rumah Sewa/kontrak','Lainnya'=>'Lainnya']" required />
                        <x-forms.select name="transportation" label="Transportasi ke Sekolah" placeholder="Pilih transportasi" :selected="old('transportation', $applicant->transportation)" :options="['Jalan Kaki'=>'Jalan Kaki','Sepeda'=>'Sepeda','Antar Jemput Sekolah'=>'Antar Jemput Sekolah']" required />
                        <x-forms.select name="travel_time" label="Waktu Tempuh" placeholder="Pilih waktu tempuh" :selected="old('travel_time', $applicant->travel_time)" :options="['1 - 10 menit'=>'1 - 10 menit','10 - 19 menit'=>'10 - 19 menit','20 - 29 menit'=>'20 - 29 menit','30 - 39 menit'=>'30 - 39 menit','> 1 jam'=>'> 1 jam']" required />
                    </div>
                </section>

                <x-applicant.form-actions next="Simpan dan lanjut ke Alamat" back="Kembali ke Beranda" :back-url="route('applicant.dashboard')" />
            </form>
        </x-ui.card>
    </x-applicant.form-page>
</x-layouts.applicant>
