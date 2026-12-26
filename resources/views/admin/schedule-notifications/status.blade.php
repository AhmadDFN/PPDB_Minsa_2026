<x-layouts.admin title="Status Pengiriman — {{ $batch->title }}">
    <x-slot:header>
        <div class="flex items-center gap-3">
            <a href="{{ route('admin.schedule-notifications.index') }}" class="text-sm text-gray-500 hover:text-gray-700">&larr; Kembali</a>
            <h1 class="text-2xl font-bold text-gray-900">Status Pengiriman</h1>
        </div>
    </x-slot>

    <div class="space-y-6">
        {{-- Summary cards --}}
        <div class="grid grid-cols-2 sm:grid-cols-5 gap-3">
            @foreach (['pending' => 'Menunggu', 'processing' => 'Memproses', 'sent' => 'Terkirim', 'failed' => 'Gagal', 'unknown' => 'Tidak Pasti'] as $status => $label)
                <x-ui.card class="p-4 text-center">
                    <div class="text-2xl font-bold text-gray-900">{{ $summary[$status] ?? 0 }}</div>
                    <div class="text-xs text-gray-500 mt-1">{{ $label }}</div>
                </x-ui.card>
            @endforeach
        </div>

        {{-- Retry button --}}
        @if (($summary['failed'] ?? 0) > 0)
            <form method="POST" action="{{ route('admin.schedule-notifications.retry', $batch) }}" onsubmit="return confirm('Kirim ulang {{ $summary['failed'] }} pesan yang gagal sekarang?');">
                @csrf
                <x-ui.button type="submit" variant="accent">Retry Pesan Gagal ({{ $summary['failed'] }})</x-ui.button>
            </form>
        @endif

        {{-- Schedule change --}}
        <x-ui.card class="p-5">
            <h3 class="text-sm font-semibold text-gray-700 mb-2">Perubahan Jadwal</h3>
            <p class="text-sm text-gray-600 mb-3">Kirim notifikasi perubahan jadwal hanya kepada pendaftar yang sudah diberi tahu sebelumnya.</p>
            <form method="POST" action="{{ route('admin.schedule-notifications.send-change', $batch) }}" onsubmit="return confirm('Kirim pemberitahuan perubahan jadwal lewat WhatsApp kepada semua pendaftar yang sudah diberi tahu sebelumnya?');">
                @csrf
                <x-ui.button type="submit" variant="accent">Kirim Notifikasi Perubahan Jadwal</x-ui.button>
            </form>
        </x-ui.card>

        <x-admin.status-tabs
            label="Saring menurut status pengiriman"
            param="status"
            :current="$status"
            :tabs="['' => 'Semua', 'pending' => 'Menunggu', 'processing' => 'Memproses', 'sent' => 'Terkirim', 'failed' => 'Gagal', 'unknown' => 'Tidak Pasti']"
            :counts="['' => $summary['total'] ?? 0] + $summary"
        />

        {{-- Detail list --}}
        <div class="overflow-x-auto bg-white rounded-lg shadow-sm ring-1 ring-gray-900/5">
            <table class="min-w-full divide-y divide-gray-200">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Nama</th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Telepon</th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Status</th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Attempt</th>
                        <th class="px-4 py-2 text-left text-xs font-semibold text-gray-500 uppercase">Error</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @foreach ($entries as $entry)
                        <tr>
                            <td class="px-4 py-2 text-sm font-medium text-gray-900">{{ $entry->registration?->applicant?->full_name ?? '-' }}</td>
                            <td class="px-4 py-2 text-sm text-gray-900">{{ $entry->recipient_phone }}</td>
                            <td class="px-4 py-2 text-sm">
                                @foreach (['pending' => 'text-gray-800 bg-gray-50', 'processing' => 'text-blue-800 bg-blue-50', 'sent' => 'text-green-800 bg-green-50', 'failed' => 'text-red-800 bg-red-50', 'unknown' => 'text-amber-800 bg-amber-50'] as $status => $badgeClasses)
                                    @if ($entry->status === $status)
                                        <span class="inline-flex px-2 py-0.5 text-xs font-semibold {{ $badgeClasses }} rounded-full">{{ $entry->status }}</span>
                                    @endif
                                @endforeach
                            </td>
                            <td class="px-4 py-2 text-sm text-gray-600">{{ $entry->attempts }}</td>
                            <td class="px-4 py-2 text-xs text-gray-500 max-w-xs truncate">{{ $entry->last_error ?? '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <x-admin.list-footer :paginator="$entries" />
    </div>
</x-layouts.admin>
