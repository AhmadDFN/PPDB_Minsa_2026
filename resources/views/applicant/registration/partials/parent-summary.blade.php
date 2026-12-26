@if ($parent)
    <dl class="mt-4 space-y-3 text-sm">
        <div><dt class="text-xs text-text-secondary">Nama</dt><dd class="font-medium text-text-primary">{{ $parent['name'] }}</dd></div>
        <div><dt class="text-xs text-text-secondary">NIK (tersamar)</dt><dd class="font-mono font-medium text-text-primary">{{ $parent['nik'] }}</dd></div>
        <div><dt class="text-xs text-text-secondary">Pekerjaan / pendidikan</dt><dd class="font-medium text-text-primary">{{ $parent['occupation'] ?: '—' }} / {{ $parent['education'] ?: '—' }}</dd></div>
        <div><dt class="text-xs text-text-secondary">Nomor telepon</dt><dd class="font-medium text-text-primary">{{ $parent['phone'] ?: '—' }}</dd></div>
        <div><dt class="text-xs text-text-secondary">Status</dt><dd class="font-medium text-text-primary">{{ $parent['living_status'] }}</dd></div>
    </dl>
@else
    <p class="mt-4 text-sm text-accent-400">Data belum diisi.</p>
@endif
