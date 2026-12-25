<x-layouts.applicant title="Langkah 2: Alamat Domisili — PPDBM MIN 1 Kota Madiun">
    <x-applicant.form-page :step="2" heading="Alamat Domisili Tempat Tinggal" lead="Isi alamat yang ditempati anak sekarang, sesuai Kartu Keluarga.">
        <x-ui.card class="ap-sheet">
            <form method="POST" action="{{ route('applicant.address.update') }}" class="ap-fields" novalidate>
                @csrf
                @if (request()->attributes->has('manualRevision'))
                    <input type="hidden" name="registration_id" value="{{ old('registration_id', request()->attributes->get('manualRegistrationId')) }}">
                    <input type="hidden" name="expected_data_revision" value="{{ old('expected_data_revision', request()->attributes->get('manualRevision')) }}">
                    @unless (request()->attributes->get('sectionCanEdit'))
                        <p role="status" class="text-sm">Bagian ini terkunci. Hubungi panitia untuk membuka akses koreksi.</p>
                    @endunless
                @endif

                <section class="ap-group">
                    <x-applicant.region-selects
                        label="Wilayah"
                        :codes="['province' => old('province_code', $address?->province_code), 'city' => old('city_code', $address?->city_code), 'kecamatan' => old('district_code', $address?->district_code), 'kelurahan' => old('village_code', $address?->village_code)]"
                        :names="['province' => old('province', $address?->province ?? 'Jawa Timur'), 'city' => old('city', $address?->city ?? 'Kota Madiun'), 'kecamatan' => old('kecamatan', $address?->kecamatan), 'kelurahan' => old('kelurahan', $address?->kelurahan)]"
                        student
                    />
                </section>

                <section class="ap-group" aria-labelledby="bagian-jalan">
                    <h2 id="bagian-jalan">Jalan dan nomor rumah</h2>
                    <div class="ap-grid three">
                        <div class="wide">
                            <label for="address_line">Alamat Jalan / Dusun / Lingkungan <span class="text-red-500 font-bold" title="Wajib diisi">*</span></label>
                            <textarea name="address_line" id="address_line" rows="2" maxlength="500" required placeholder="Contoh: Jl. Pahlawan No. 45, Dusun Krajan" @class(['border-red-500/60 bg-red-500/10' => $errors->has('address_line')])>{{ old('address_line', $address?->address_line) }}</textarea>
                            <x-forms.error name="address_line" />
                        </div>
                        <x-forms.input name="rt" label="RT" type="text" inputmode="numeric" maxlength="5" placeholder="Contoh: 002" :value="old('rt', $address?->rt)" required />
                        <x-forms.input name="rw" label="RW" type="text" inputmode="numeric" maxlength="5" placeholder="Contoh: 005" :value="old('rw', $address?->rw)" required />
                        <x-forms.input name="postal_code" label="Kode Pos" type="text" inputmode="numeric" maxlength="5" placeholder="5 angka" :value="old('postal_code', $address?->postal_code)" required />
                    </div>
                </section>

                <section class="ap-group" aria-labelledby="bagian-peta">
                    <h2 id="bagian-peta">Letak rumah di peta</h2>
                    <x-applicant.location-picker :address="$address" :required="$pinRequired ?? false" />
                </section>

                <x-applicant.form-actions next="Simpan dan lanjut ke Orang tua" back="Data anak" :back-url="route('applicant.biodata.edit')" />
            </form>
        </x-ui.card>
    </x-applicant.form-page>
</x-layouts.applicant>
