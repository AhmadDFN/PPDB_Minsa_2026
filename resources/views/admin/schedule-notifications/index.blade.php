<x-layouts.admin title="Notifikasi Jadwal Wawancara">
    <x-slot:header>
        <div>
            <h1 class="text-2xl font-bold text-gray-900">Notifikasi Jadwal Wawancara</h1>
            <p class="text-sm text-gray-500 mt-1">Kirim jadwal wawancara kepada wali pendaftar melalui WhatsApp.</p>
        </div>
    </x-slot>

    <div class="space-y-4">
        @if (session('success'))
            <x-ui.alert type="success">{{ session('success') }}</x-ui.alert>
        @endif
        @if (session('error'))
            <x-ui.alert type="danger">{{ session('error') }}</x-ui.alert>
        @endif

        @if ($batches->isEmpty())
            <x-ui.card class="p-6 text-center">
                <p class="text-gray-500">Belum ada gelombang wawancara. Buat gelombang terlebih dahulu pada halaman Jadwal Wawancara.</p>
            </x-ui.card>
        @else
            <div class="overflow-x-auto bg-white rounded-lg shadow-sm ring-1 ring-gray-900/5">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Gelombang</th>
                            <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Tanggal</th>
                            <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Waktu</th>
                            <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Pendaftar</th>
                            <th class="px-4 py-3 text-right text-xs font-semibold text-gray-500 uppercase">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200">
                        @foreach ($batches as $batch)
                            <tr class="hover:bg-gray-50">
                                <td class="px-4 py-3 text-sm font-medium text-gray-900">{{ $batch->title }}</td>
                                <td class="px-4 py-3 text-sm text-gray-600">{{ $batch->interview_date?->format('d M Y') ?? '—' }}</td>
                                <td class="px-4 py-3 text-sm text-gray-600">{{ $batch->start_time }} - {{ $batch->end_time }}</td>
                                <td class="px-4 py-3 text-sm text-gray-600">{{ $batch->registrations_count }}</td>
                                <td class="px-4 py-3 text-right whitespace-nowrap">
                                    <a href="{{ route('admin.schedule-notifications.status', $batch) }}" class="inline-flex items-center px-3 py-1.5 mr-1 text-xs font-semibold text-primary-700 bg-primary-50 rounded-md hover:bg-primary-100">Status Kirim</a>
                                    <a href="{{ route('admin.schedule-notifications.preview', $batch) }}" class="inline-flex items-center px-3 py-1.5 text-xs font-semibold text-white bg-primary-600 rounded-md hover:bg-primary-700">Preview & Kirim</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</x-layouts.admin>
