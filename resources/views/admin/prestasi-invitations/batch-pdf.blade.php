{{-- Kartu undangan A4, delapan per halaman. Tautan memakai fragmen, bukan query string. --}}
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Undangan Pendaftaran - {{ $batch->issuer_name }}</title>
    <style>
        @page { margin: 10mm; }
        body { font-family: sans-serif; font-size: 8.5pt; margin: 0; }
        table { border-collapse: collapse; table-layout: fixed; width: 100%; }
        .sheet > tbody > tr { page-break-inside: avoid; }
        .card { border: 1pt dashed #888; height: 62mm; padding: 3mm; vertical-align: top; width: 50%; }
        .title { font-size: 10.5pt; font-weight: bold; }
        .qr { width: 37mm; }
        .qr img { height: 35mm; width: 35mm; }
        .card td { vertical-align: top; }
        .code { font-family: monospace; font-size: 9.5pt; margin-top: 1.5mm; text-align: center; }
        p { margin: 1mm 0 0; }
    </style>
</head>
<body>
    <table class="sheet"><tbody>
        @foreach (array_chunk($rows, 2) as $pair)
            <tr>
                @foreach ($pair as $row)
                    <td class="card">
                        <div class="title">Undangan Pendaftaran MIN 1 Kota Madiun</div>
                        <table><tr>
                            <td class="qr"><img src="{{ $row['qr'] }}" alt=""></td>
                            <td>
                                <p>Dari: <strong>{{ \Illuminate\Support\Str::limit($batch->issuer_name, 60) }}</strong></p>
                                <p>Berlaku sampai:<br><strong>{{ $batch->expires_at->translatedFormat('d F Y, H.i') }} WIB</strong></p>
                                <p>Pindai kode QR, atau buka {{ route('invitation.register') }} lalu ketik kode di bawah.</p>
                                <p>Untuk satu anak. Jangan dibagikan.</p>
                            </td>
                        </tr></table>
                        <div class="code">{{ implode(' ', str_split($row['code'], 4)) }}</div>
                    </td>
                @endforeach
                @if (count($pair) === 1)
                    <td></td>
                @endif
            </tr>
        @endforeach
    </tbody></table>
</body>
</html>
