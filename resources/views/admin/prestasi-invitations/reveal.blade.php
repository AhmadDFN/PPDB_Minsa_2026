<x-layouts.admin title="Kode Undangan Prestasi">
    <x-slot:header><div><p class="text-xs font-bold uppercase tracking-wider text-primary-600">Undangan Prestasi</p><h1 class="text-2xl font-bold text-gray-900">Kode Undangan</h1><p class="mt-1 text-sm text-gray-500">Kode ini ditampilkan satu kali. Simpan dengan aman; jangan dibagikan selain kepada pihak yang berhak.</p></div></x-slot:header>

    <div class="max-w-2xl space-y-4">
        <div class="rounded-xl border border-gray-200 bg-white p-6">
            <div class="font-mono text-2xl tracking-widest bg-gray-100 rounded-lg p-4 text-center">{{ $code }}</div>
            <p class="text-xs text-gray-500 mt-3">ID undangan: {{ $invitation->id }} · Status: {{ $invitation->status }}</p>
            <a href="{{ route('admin.prestasi-invitations.index') }}" class="inline-block mt-4 text-sm font-semibold text-primary-700 hover:underline">Kembali ke daftar undangan</a>
        </div>
    </div>
</x-layouts.admin>
