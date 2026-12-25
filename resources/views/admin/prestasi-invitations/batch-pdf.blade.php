{{-- P06A batch PDF: one A4 snapshot with QR codes (fragment links, no query strings). --}}
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Undangan Prestasi Batch {{ $batch->id }}</title>
    <style>
        body { font-family: sans-serif; font-size: 12px; }
        .grid { width: 100%; }
        .cell { display: inline-block; width: 45%; margin: 10px; padding: 10px; border: 1px solid #ccc; text-align: center; }
        .code { font-family: monospace; font-size: 14px; letter-spacing: 1px; margin-top: 6px; }
        .muted { color: #666; font-size: 10px; }
    </style>
</head>
<body>
    <h2>Undangan Jalur Prestasi — {{ $batch->issuer_name }}</h2>
    <p class="muted">
        Periode: {{ $batch->admissionPeriod->name ?? $batch->admission_period_id }} ·
        Batch: {{ $batch->id }} · Berlaku hingga: {{ $batch->expires_at->format('d-m-Y H:i') }}
    </p>
    <p class="muted">Pindai QR atau buka halaman pendaftaran, lalu masukkan kode undangan. Kode bersifat rahasia dan sekali pakai.</p>

    <div class="grid">
        @foreach ($rows as $row)
            <div class="cell">
                {!! $row['qr'] !!}
                <div class="code">{{ $row['code'] }}</div>
            </div>
        @endforeach
    </div>
</body>
</html>
