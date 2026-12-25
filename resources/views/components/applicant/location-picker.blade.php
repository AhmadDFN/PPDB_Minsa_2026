{{--
    Letak rumah: wali menggeser peta di bawah pin, seperti memesan ojek daring.
    Peta berpindah sendiri ke desa yang dipilih memakai titik tengah desa dari
    public/maps/wilayah, jadi alamat yang ditulis tidak dikirim ke mana pun.
--}}
@props(['address' => null, 'required' => false])

@php
    $latitude = old('latitude', $address?->latitude);
    $longitude = old('longitude', $address?->longitude);
    $pinError = $errors->first('latitude') ?: ($errors->first('longitude') ?: $errors->first('distance_to_school_km'));
@endphp

<div
    id="distance-locator"
    class="ap-map"
    data-mode="{{ filled($latitude) && filled($longitude) ? 'set' : 'move' }}"
    data-campus-lat="{{ config('ppdb.school.campus_one.latitude') }}"
    data-campus-lon="{{ config('ppdb.school.campus_one.longitude') }}"
    data-tile-url="{{ config('ppdb.map.tile_url') }}"
    data-max-zoom="{{ config('ppdb.map.max_zoom') }}"
    data-map-url="{{ asset('maps/min1-madiun-campus.json') }}"
    data-regions-url="{{ asset('maps/wilayah') }}"
>
    <p class="ap-hint">
        @if ($required)<b>Titik lokasi wajib.</b> @endif
        Pilih desa atau kelurahan di atas, lalu geser petanya sampai pin tepat di rumah.
    </p>

    @if ($pinError)
        <p class="ap-map-error" id="location-error">{{ $pinError }}</p>
    @endif

    <button type="button" id="use-device-location" class="btn btn-outline ap-locate">
        <x-applicant.icon name="locate" />Saya sedang di rumah, pakai lokasi HP ini
    </button>

    <div class="frame">
        <div
            id="location-map"
            class="view"
            role="application"
            tabindex="0"
            aria-label="Peta letak rumah. Geser peta dengan jari, tetikus, atau tombol panah. Tombol tambah dan kurang untuk memperbesar."
            aria-describedby="location-feedback"
        >
            <canvas id="offline-campus-map" class="spare" aria-hidden="true" hidden></canvas>
            <div class="tiles" aria-hidden="true"></div>
            <span class="school" aria-hidden="true" hidden><i></i>MIN 1 Kampus 1</span>
        </div>
        <span class="pin" aria-hidden="true">
            <svg viewBox="0 0 40 52"><path d="M20 51C31 37 38 28 38 19a18 18 0 1 0-36 0c0 9 7 18 18 32z"/><path class="roof" d="M11 20l9-8 9 8M14 18.5V27h12v-8.5"/></svg>
            <i></i>
        </span>
        <div class="zoom">
            <button type="button" data-zoom="1" aria-label="Perbesar peta"><x-applicant.icon name="plus" :stroke="2.6" /></button>
            <button type="button" data-zoom="-1" aria-label="Perkecil peta"><x-applicant.icon name="minus" :stroke="2.6" /></button>
        </div>
        <a class="credit" href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener noreferrer">© OpenStreetMap contributors</a>
    </div>

    <div class="bar">
        <p id="location-feedback" role="status" aria-live="polite">Memuat peta…</p>
        <button type="button" id="confirm-location" class="go">Pakai titik ini</button>
        <button type="button" id="change-location" class="keep">Ubah titik</button>
    </div>

    <details class="manual" @if ($errors->hasAny(['latitude', 'longitude'])) open @endif>
        <summary>Punya angka koordinat? Tulis di sini<x-applicant.icon name="down" :stroke="2.5" /></summary>
        <div class="ap-grid">
            <x-forms.input name="latitude" label="Lintang (latitude)" type="number" step="any" min="-90" max="90" inputmode="text" placeholder="Contoh: -7.659100" :value="$latitude" />
            <x-forms.input name="longitude" label="Bujur (longitude)" type="number" step="any" min="-180" max="180" inputmode="text" placeholder="Contoh: 111.514600" :value="$longitude" />
        </div>
    </details>

    {{-- Server menghitung ulang jarak dari titik; nilai ini hanya menjaga data lama yang belum punya titik. --}}
    <input type="hidden" name="distance_to_school_km" id="distance_to_school_km" value="{{ old('distance_to_school_km', $address?->distance_to_school_km) }}">

    <p class="privacy">Titik rumah hanya disimpan di sistem pendaftaran madrasah. Gambar peta diambil dari OpenStreetMap, yang hanya tahu daerah mana yang dibuka, bukan nama, alamat, atau titik rumah Anda.</p>
</div>
