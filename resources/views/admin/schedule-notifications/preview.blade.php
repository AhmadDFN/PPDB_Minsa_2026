<x-layouts.admin title="Preview Notifikasi — {{ $batch->title }}">
    <x-slot:header>
        <div class="flex items-center gap-3">
            <a href="{{ route('admin.schedule-notifications.index') }}" class="text-sm text-gray-500 hover:text-gray-700">&larr; Kembali</a>
            <h1 class="text-2xl font-bold text-gray-900">Preview Notifikasi</h1>
        </div>
    </x-slot>

    <div class="space-y-6">
        @if (session('error'))
            <x-ui.alert type="danger">{{ session('error') }}</x-ui.alert>
        @endif

        {{-- Batch summary --}}
        <x-ui.card class="p-5">
            <h2 class="text-lg font-semibold text-gray-900">{{ $batch->title }}</h2>
            <dl class="mt-3 grid grid-cols-2 sm:grid-cols-4 gap-4 text-sm">
                <div><dt class="text-gray-500">Tanggal</dt><dd class="font-medium text-gray-900">{{ $batch->interview_date?->format('d M Y') }}</dd></div>
                <div><dt class="text-gray-500">Waktu</dt><dd class="font-medium text-gray-900">{{ $batch->start_time }} - {{ $batch->end_time }}</dd></div>
                <div><dt class="text-gray-500">Total Pendaftar</dt><dd class="font-medium text-gray-900">{{ $recipients->count() }}</dd></div>
                <div><dt class="text-gray-500">Consent WhatsApp</dt><dd class="font-medium text-gray-900">{{ $recipients->where('has_whatsapp_consent', true)->count() }}/{{ $recipients->count() }}</dd></div>
            </dl>
        </x-ui.card>

        {{-- Sample message --}}
        <x-ui.card class="p-5">
            <h3 class="text-sm font-semibold text-gray-700 mb-2">Contoh Pesan</h3>
            <pre class="bg-gray-50 rounded-lg p-4 text-xs text-gray-700 whitespace-pre-wrap font-mono max-h-64 overflow-y-auto">{{ $sampleMessage }}</pre>
        </x-ui.card>

        {{-- Recipients list --}}
        <div class="overflow-x-auto bg-white rounded-lg shadow-sm ring-1 ring-gray-900/5">
            <div class="px-4 py-3 border-b border-gray-200">
                <h3 class="text-sm font-semibold text-gray-700">Daftar Penerima</h3>
            </div>
            <table class="min-w-full divide-y divide-gray-200">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">No. Urut</th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Nama</th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Telepon</th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Consent</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @foreach ($recipients as $recipient)
                        <tr>
                            <td class="px-4 py-2 text-sm text-gray-900">{{ $recipient['registration_number'] }}</td>
                            <td class="px-4 py-2 text-sm text-gray-900">{{ $recipient['applicant_name'] }}</td>
                            <td class="px-4 py-2 text-sm text-gray-600">{{ $recipient['phone'] }}</td>
                            <td class="px-4 py-2 text-sm">
                                @if ($recipient['has_whatsapp_consent'])
                                    <span class="inline-flex px-2 py-0.5 text-xs font-semibold text-green-800 bg-green-50 rounded-full">WhatsApp</span>
                                @else
                                    <span class="inline-flex px-2 py-0.5 text-xs font-semibold text-amber-800 bg-amber-50 rounded-full">Telepon</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        {{-- Send confirmation --}}
        @if ($recipients->where('has_whatsapp_consent', true)->isNotEmpty())
            <x-ui.card class="p-5">
                <form method="POST" action="{{ route('admin.schedule-notifications.send', $batch) }}" onsubmit="return confirm('Kirim jadwal wawancara lewat WhatsApp kepada {{ $recipients->where('has_whatsapp_consent', true)->count() }} wali sekarang? Pesan yang sudah terkirim tidak bisa ditarik.');">
                    @csrf
                    <p class="text-sm text-gray-600 mb-3">Pesan akan dikirim kepada <strong>{{ $recipients->where('has_whatsapp_consent', true)->count() }}</strong> wali yang telah memberikan consent WhatsApp. Wali tanpa consent dapat dihubungi melalui telepon.</p>
                    <x-ui.button type="submit" variant="accent">Kirim Notifikasi Jadwal</x-ui.button>
                </form>
            </x-ui.card>
        @else
            <x-ui.alert type="info">Tidak ada wali dengan consent WhatsApp pada gelombang ini. Semua wali dapat dihubungi melalui telepon.</x-ui.alert>
        @endif

        {{-- Non-consent contacts link --}}
        @if ($recipients->where('has_whatsapp_consent', false)->isNotEmpty())
            <a href="{{ route('admin.schedule-notifications.contacts', $batch) }}" class="inline-flex items-center px-4 py-2 text-sm font-semibold text-primary-700 bg-primary-50 rounded-md hover:bg-primary-100">Daftar Kontak Telepon ({{ $recipients->where('has_whatsapp_consent', false)->count() }})</a>
        @endif
    </div>
</x-layouts.admin>
