<x-layouts.admin title="Kelola Akses Edit Ulang Pendaftaran">
    <x-slot:header>
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-gray-900">Akses Edit Ulang Pendaftaran</h1>
            <p class="mt-1 text-sm text-gray-500">Buka akses sementara untuk satu pendaftaran yang telah dikirim dan periode pendaftarannya sudah ditutup.</p>
        </div>
    </x-slot:header>

    <form method="GET" action="{{ route('admin.registrations.index') }}" class="mb-6 grid grid-cols-2 gap-4 rounded-xl border border-gray-200 bg-white p-5 shadow-xs lg:grid-cols-4">
        <label class="col-span-2 text-sm font-medium text-gray-700 lg:col-span-1">Cari
            <input name="search" type="search" value="{{ $search }}" placeholder="Nomor pendaftaran atau nama" class="mt-1 w-full rounded-lg border-gray-300 text-sm">
        </label>
        <label class="text-sm font-medium text-gray-700">Periode
            <select name="period_id" class="mt-1 w-full rounded-lg border-gray-300 text-sm">
                <option value="">Semua periode</option>
                @foreach ($periods as $period)
                    <option value="{{ $period->id }}" @selected(request()->integer('period_id') === $period->id)>{{ $period->name }} ({{ $period->academic_year }})</option>
                @endforeach
            </select>
        </label>
        <label class="text-sm font-medium text-gray-700">Akses edit ulang
            <select name="access" class="mt-1 w-full rounded-lg border-gray-300 text-sm">
                <option value="">Semua</option>
                <option value="active" @selected(request('access') === 'active')>Sedang aktif</option>
            </select>
        </label>
        <div class="flex items-end gap-2">
            <button class="min-h-11 rounded-lg bg-primary-600 px-4 py-2 text-sm font-semibold text-white hover:bg-primary-700">Filter</button>
            <a href="{{ route('admin.registrations.index') }}" class="inline-flex min-h-11 items-center rounded-lg border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700">Reset</a>
        </div>
    </form>

    <x-ui.card class="overflow-hidden p-0">
        <div class="overflow-x-auto">
            <table class="table-cards min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                    <tr>
                        <th class="px-5 py-3">Nomor pendaftaran</th>
                        <th class="px-5 py-3">Calon siswa</th>
                        <th class="px-5 py-3">Periode / program</th>
                        <th class="px-5 py-3">Akses edit ulang</th>
                        <th class="px-5 py-3">Tindakan</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 bg-white">
                    @forelse ($registrations as $registration)
                        <tr>
                            <td data-label="Nomor pendaftaran" class="whitespace-nowrap px-5 py-4 font-mono text-xs font-semibold text-gray-800">{{ $registration->registration_number ?? 'Belum terbit' }}</td>
                            <td data-label="Calon siswa" class="px-5 py-4 font-medium text-gray-800">{{ $registration->applicant?->full_name }}</td>
                            <td data-label="Periode / program" class="px-5 py-4 text-gray-600">
                                <span class="block">{{ $registration->admissionPeriod?->academic_year }}</span>
                                <span class="text-xs">{{ $registration->admissionPeriodProgram?->program?->name }}</span>
                            </td>
                            <td data-label="Akses edit ulang" class="px-5 py-4">
                                @if ($registration->activeReopenWindow)
                                    <span class="font-semibold text-amber-700">Aktif sampai {{ $registration->activeReopenWindow->expires_at->format('d-m-Y H:i') }}</span>
                                    <p class="mt-1 max-w-xs text-xs text-gray-500">{{ $registration->activeReopenWindow->reason }}</p>
                                @else
                                    <span class="text-gray-500">Tidak aktif</span>
                                @endif
                            </td>
                            <td data-actions class="whitespace-nowrap px-5 py-4">
                                <a href="{{ route('admin.registrations.reopen.create', $registration) }}" class="font-semibold text-primary-700 hover:underline">
                                    {{ $registration->activeReopenWindow ? 'Kelola / lihat riwayat' : 'Buka akses' }}
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-5 py-12 text-center text-gray-500">Tidak ada pendaftaran terkirim yang sesuai.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($registrations->isNotEmpty())
            <x-admin.list-footer :paginator="$registrations" class="border-t border-gray-100 px-5 py-4" />
        @endif
    </x-ui.card>
</x-layouts.admin>
