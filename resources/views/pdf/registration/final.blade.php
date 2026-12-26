@php
    $applicant = $document['applicant'];
    $address = $document['address_detail'] ?? [];
    $guardian = $document['guardian'] ?? null;
    $distance = $document['distance_to_school_km'] ?? null;
    $isInvitation = ($document['pathway'] ?? null) === 'prestasi';
    $birth = static fn (array $person): string => implode(', ', array_filter([$person['birth_place'] ?? null, $person['birth_date'] ?? null]));
    $familyRows = static fn (array $person, bool $withEducation): array => [
        'Status' => $person['status'] ?? null,
        'Nama Lengkap' => $person['name'] ?? null,
        'NIK' => $person['nik'] ?? null,
        'TTL' => $birth($person),
        ...($withEducation ? ['Pendidikan' => $person['education'] ?? null] : []),
        'Pekerjaan' => $person['occupation'] ?? null,
        'Penghasilan' => $person['monthly_income'] ?? null,
        'No. HP' => $person['phone'] ?? null,
    ];
    $schedules = array_filter([
        'BTA dan Calistung' => $document['interview_batch'] ?? null,
        'Psikologi (Unggulan)' => $document['psychology_batch'] ?? null,
    ]);
    // Spacing follows the font size, so a smaller font also closes up the rows.
    $gap = round(($fontSize - 5.4) * ($guardian ? 0.22 : 0.42), 2);
@endphp
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Formulir Pendaftaran (PMB)</title>
    <style>
        @page { margin: 9mm 11mm 8mm; }
        body { color: #111; font-family: Helvetica, "DejaVu Sans", sans-serif; font-size: {{ $fontSize }}pt; line-height: 1.12; margin: 0; }
        table { border-collapse: collapse; table-layout: fixed; width: 100%; }
        th, td { padding: 0; text-align: left; vertical-align: top; word-wrap: break-word; }
        .header td { vertical-align: middle; }
        .title { font-size: 13pt; font-weight: bold; line-height: 1.15; }
        .number-box td { border: .7pt solid #111; padding: 1mm; text-align: center; }
        .number { font-size: 14pt; font-weight: bold; }
        .program { background: #d6d6d6; font-size: 10pt; font-weight: bold; }
        .bar { background: #d6d6d6; font-size: {{ $fontSize + 0.8 }}pt; font-weight: bold; margin: {{ $gap + 1 }}mm 0 {{ $gap + 0.4 }}mm; padding: .9mm; text-align: center; }
        .rows th, .rows td { padding: {{ $gap }}mm 1mm {{ $gap }}mm 0; }
        .rows th { width: 36%; }
        .identity .rows th { width: 26%; }
        .photo { border: .7pt solid #111; height: 38.67mm; text-align: center; width: 29mm; }
        .photo-empty { background: #d32f2f; color: #fff; font-size: 8pt; vertical-align: middle; }
        .qr { border: .7pt solid #111; height: 34mm; width: 34mm; }
        .schedule th, .schedule td { border: .5pt solid #888; padding: .7mm 1mm; }
        .schedule th { background: #eee; }
        .footer { page-break-inside: avoid; margin-top: {{ $gap + 1.5 }}mm; }
        .footer td { vertical-align: bottom; }
        .sign-space { height: 13mm; }
        .print-date { color: #555; font-size: 7pt; font-style: italic; }
    </style>
</head>
<body>
    <table class="header">
        <tr>
            <td style="width: 21%;">
                @foreach ($logos as $name => $logo)
                    <img src="{{ $logo }}" alt="{{ $name }}" style="height: 16mm; margin-right: 1.5mm;">
                @endforeach
            </td>
            <td style="width: 56%;">
                <div class="title">FORMULIR PENDAFTARAN (PMB)<br>MIN 1 KOTA MADIUN</div>
                <div style="font-size: 10pt;">TAHUN PELAJARAN {{ $document['academic_year'] }}</div>
            </td>
            <td style="width: 23%;">
                <table class="number-box">
                    <tr><td><span style="font-size: 8pt;">No. Pendaftaran</span><br><span class="number">{{ $document['registration_number'] }}</span></td></tr>
                    <tr><td class="program">{{ $document['program_code'] ?? $document['program_name'] }}{{ $isInvitation ? ' (UNDANGAN)' : '' }}</td></tr>
                </table>
            </td>
        </tr>
    </table>

    <div class="bar">DATA SISWA</div>
    <table>
        <tr>
            <td style="width: 18%;">
                <table style="width: 29mm;">
                    <tr>
                        @if ($photoSize)
                            <td class="photo" style="vertical-align: middle;"><img src="{{ $document['photo_data_uri'] }}" alt="Pasfoto siswa" style="width: {{ $photoSize['width'] }}mm; height: {{ $photoSize['height'] }}mm;"></td>
                        @else
                            <td class="photo photo-empty">PAS FOTO<br>3 x 4</td>
                        @endif
                    </tr>
                </table>
            </td>
            <td class="identity" style="width: 62%;">
                @include('pdf.registration.form-rows', ['rows' => [
                    'NISN' => ($applicant['nisn_unavailable'] ?? false) ? 'Belum memiliki NISN' : ($applicant['nisn'] ?? null),
                    'NIK' => $applicant['nik'] ?? null,
                    'Nama Lengkap' => $applicant['full_name'] ?? null,
                    'TTL' => $birth($applicant),
                    'Jenis Kelamin' => $applicant['gender'] ?? null,
                ]])
            </td>
            <td style="width: 20%; text-align: right;"><img class="qr" src="{{ $qrCodeDataUri }}" alt="QR nomor pendaftaran"></td>
        </tr>
    </table>
    <table style="margin-top: {{ $gap }}mm;">
        <tr>
            <td style="width: 50%;">
                @include('pdf.registration.form-rows', ['rows' => [
                    'Asal Sekolah' => $document['education']['school_name'] ?? null,
                    'Alamat Siswa' => $address['address_line'] ?? null,
                    'RT / RW' => implode(' / ', array_filter([$address['rt'] ?? null, $address['rw'] ?? null], filled(...))),
                    'Kelurahan / Desa' => $address['kelurahan'] ?? null,
                    'Kecamatan' => $address['kecamatan'] ?? null,
                    'Kota / Kabupaten' => $address['city'] ?? null,
                    'Provinsi' => $address['province'] ?? null,
                    'Kode Pos' => $address['postal_code'] ?? null,
                ]])
            </td>
            <td style="width: 50%;">
                @include('pdf.registration.form-rows', ['rows' => [
                    'No. KK' => $applicant['family_card_number'] ?? null,
                    'Anak Ke' => $applicant['child_order'] ?? null,
                    'Saudara' => $applicant['siblings_count'] ?? null,
                    'Status Keluarga' => $applicant['family_status'] ?? null,
                    'Tinggi Badan (cm)' => $applicant['height_cm'] ?? null,
                    'Berat Badan (kg)' => $applicant['weight_kg'] ?? null,
                    'Jarak Garis Lurus (m)' => $distance === null ? null : (int) round((float) $distance * 1000),
                    'Waktu Tempuh' => $applicant['travel_time'] ?? null,
                ]])
            </td>
        </tr>
    </table>

    <div class="bar">DATA ORANG TUA</div>
    <table>
        <tr>
            @foreach (['Ayah' => $document['father'], 'Ibu' => $document['mother']] as $relation => $parent)
                <td style="width: 50%;">
                    @include('pdf.registration.form-rows', ['rows' => ['Hubungan Keluarga' => $relation, ...$familyRows($parent, $guardian === null)]])
                </td>
            @endforeach
        </tr>
    </table>

    @if ($guardian)
        <div class="bar">DATA WALI</div>
        <table>
            <tr>
                @foreach (array_chunk([...$familyRows($guardian, true), 'Alamat' => $guardian['address'] ?? null, 'Status Tempat Tinggal' => $guardian['residence_status'] ?? null], 5, true) as $rows)
                    <td style="width: 50%;">@include('pdf.registration.form-rows', ['rows' => $rows])</td>
                @endforeach
            </tr>
        </table>
    @endif

    @if ($schedules)
        <div class="bar">JADWAL WAWANCARA</div>
        <table class="schedule">
            <tr><th style="width: 24%;">Jenis</th><th style="width: 27%;">Tanggal</th><th style="width: 33%;">Jam / Sesi</th><th style="width: 16%;">Ruang</th></tr>
            @foreach ($schedules as $kind => $schedule)
                <tr>
                    <td>{{ $kind }}</td>
                    <td>{{ $schedule['interview_date'] }}</td>
                    <td>{{ str_replace(' WIB', '', $schedule['start_time']) }} - {{ $schedule['end_time'] }}, {{ $schedule['name'] }}</td>
                    <td>{{ filled($schedule['description'] ?? null) ? $schedule['description'] : '-' }}</td>
                </tr>
            @endforeach
        </table>
    @endif

    <table class="footer">
        <tr>
            <td class="print-date" style="width: 50%;">Tanggal cetak: {{ $document['generated_at'] }} | Versi data {{ $document['data_revision'] }}</td>
            <td style="width: 50%;">
                Madiun, {{ $document['consent']['agreed_date'] ?? '-' }}<br>Yang membuat pernyataan,
                <div class="sign-space"></div>
                <strong>{{ $document['consent']['accepted_by_name'] ?? '-' }}</strong>
            </td>
        </tr>
    </table>
</body>
</html>
