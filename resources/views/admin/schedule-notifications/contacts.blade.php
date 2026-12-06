<x-layouts.admin title="Kontak Telepon — {{ $batch->title }}">
    <x-slot:header>
        <div class="flex items-center gap-3">
            <a href="{{ route('admin.schedule-notifications.preview', $batch) }}" class="text-sm text-gray-500 hover:text-gray-700">&larr; Kembali</a>
            <h1 class="text-2xl font-bold text-gray-900">Daftar Kontak Telepon</h1>
        </div>
    </x-slot>

    <div class="space-y-4">
        @if (session('success'))
            <x-ui.alert type="success">{{ session('success') }}</x-ui.alert>
        @endif

        <p class="text-sm text-gray-600">Wali berikut tidak memberikan consent WhatsApp. Hubungi melalui telepon dan catat hasilnya.</p>

        <div class="overflow-x-auto bg-white rounded-lg shadow-sm ring-1 ring-gray-900/5">
            <table class="min-w-full divide-y divide-gray-200">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Nama</th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Telepon</th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Status</th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Catatan</th>
                        <th class="px-4 py-2 text-right text-xs font-semibold text-gray-500 uppercase">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @forelse ($contacts as $contact)
                        <tr>
                            <td class="px-4 py-2 text-sm font-medium text-gray-900">{{ $contact->applicant_name }}</td>
                            <td class="px-4 py-2 text-sm text-gray-600">{{ $contact->phone }}</td>
                            <td class="px-4 py-2 text-sm">
                                @foreach (['not_contacted' => ['Hubungi', 'text-gray-800 bg-gray-50'], 'contacted_success' => ['Berhasil', 'text-green-800 bg-green-50'], 'contacted_failed' => ['Gagal', 'text-red-800 bg-red-50']] as $status => [$label, $badgeClasses])
                                    @if ($contact->status === $status)
                                        <span class="inline-flex px-2 py-0.5 text-xs font-semibold {{ $badgeClasses }} rounded-full">{{ $label }}</span>
                                    @endif
                                @endforeach
                            </td>
                            <td class="px-4 py-2 text-xs text-gray-500">{{ $contact->note ?? '—' }}</td>
                            <td class="px-4 py-2 text-right">
                                <form method="POST" action="{{ route('admin.schedule-notifications.update-contact', [$batch, $contact]) }}" class="inline-flex gap-2">
                                    @csrf
                                    <select name="status" class="text-xs rounded-md border-gray-300 py-1">
                                        <option value="contacted_success">Berhasil</option>
                                        <option value="contacted_failed">Gagal</option>
                                    </select>
                                    <input type="text" name="note" placeholder="Catatan" class="text-xs rounded-md border-gray-300 py-1 w-32" />
                                    <x-ui.button type="submit" variant="accent" class="!py-1 !text-xs">Simpan</x-ui.button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-4 py-6 text-center text-sm text-gray-500">
                                Tidak ada kontak telepon untuk batch ini. Semua wali telah memberikan consent WhatsApp.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-layouts.admin>
