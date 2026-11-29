@if ($parent)
    <dl class="mt-4 space-y-3 text-sm">
        <div><dt class="text-xs text-[#8892A8]">Nama</dt><dd class="font-medium text-[#F0F4F8]">{{ $parent['name'] }}</dd></div>
        <div><dt class="text-xs text-[#8892A8]">NIK (tersamar)</dt><dd class="font-mono font-medium text-[#F0F4F8]">{{ $parent['nik'] }}</dd></div>
        <div><dt class="text-xs text-[#8892A8]">Pekerjaan / pendidikan</dt><dd class="font-medium text-[#F0F4F8]">{{ $parent['occupation'] ?: '—' }} / {{ $parent['education'] ?: '—' }}</dd></div>
        <div><dt class="text-xs text-[#8892A8]">Nomor telepon</dt><dd class="font-medium text-[#F0F4F8]">{{ $parent['phone'] ?: '—' }}</dd></div>
        <div><dt class="text-xs text-[#8892A8]">Status</dt><dd class="font-medium text-[#F0F4F8]">{{ $parent['is_alive'] ? 'Hidup' : 'Meninggal' }}</dd></div>
    </dl>
@else
    <p class="mt-4 text-sm text-accent-400">Data belum diisi.</p>
@endif
