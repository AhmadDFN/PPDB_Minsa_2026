<x-layouts.admin title="Kata Sandi Awal Baru">
    <x-slot:header>
        <h1 class="text-xl font-bold text-gray-900">Kata Sandi Awal Baru</h1>
    </x-slot:header>
    <div class="mx-auto max-w-xl rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
        <p class="text-sm text-gray-700">Sampaikan kata sandi baru ini langsung kepada wali yang identitasnya sudah diperiksa. Kata sandi lama tidak berlaku.</p>
        <p id="ptsp-new-password" class="my-5 select-all break-all rounded-lg bg-gray-100 p-4 text-center font-mono text-2xl font-semibold" aria-label="Kata sandi awal baru">{{ $password }}</p>
        <p class="text-sm text-gray-600">Tampilan ini hanya tersedia sekali. Jangan mengambil foto atau menyimpan kata sandi pada perangkat petugas.</p>
        <a href="{{ route('admin.applicants.index') }}" class="mt-5 inline-flex min-h-11 items-center rounded-lg bg-primary-700 px-4 py-2 font-semibold text-white">Selesai</a>
    </div>
    <script>
        window.addEventListener('pagehide', () => {
            const secret = document.getElementById('ptsp-new-password');
            if (secret) secret.textContent = '';
        });
        window.addEventListener('pageshow', (event) => {
            if (event.persisted) window.location.reload();
        });
    </script>
</x-layouts.admin>
