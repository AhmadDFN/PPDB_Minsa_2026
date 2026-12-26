@php
    $canReview = auth()->user()?->can('verify_documents') ?? false;
    $canViewApplicants = auth()->user()?->can('view_applicants') ?? false;
    $reviewUrl = fn (string $queue): ?string => $canReview && $activePeriod
        ? route('admin.document-verification.index', ['period_id' => $activePeriod->id, 'queue' => $queue])
        : null;

    $workCards = [
        ['Siap diperiksa', $work['ready'], 'Berkas sudah lengkap, giliran petugas.', $reviewUrl('ready'), 'border-l-primary-500'],
        ['Menunggu perbaikan', $work['correction'], 'Wali perlu memperbaiki dan mengirim ulang.', $reviewUrl('correction'), 'border-l-amber-500'],
        ['Belum dikirim', $stats['draft'], 'Wali masih mengisi formulir.', $canViewApplicants && $activePeriod ? route('admin.applicants.index', ['period_id' => $activePeriod->id, 'status' => 'DRAFT']) : null, 'border-l-gray-400'],
        ['Sudah disahkan', $work['completed'], 'Nomor pendaftaran sudah terbit.', $reviewUrl('completed'), 'border-l-emerald-500'],
    ];

    $activityLabels = [
        'submitted' => 'Formulir dikirim',
        'resubmitted' => 'Formulir dikirim ulang',
        'verified_and_queued' => 'Pendaftaran disahkan',
        'reverified' => 'Pendaftaran disahkan ulang',
        'returned_for_correction' => 'Dikembalikan untuk diperbaiki',
        'updated_after_submission' => 'Data diubah setelah dikirim',
        'program_changed' => 'Program diganti',
        'reopen_window_opened' => 'Akses perbaikan dibuka',
        'reopen_window_closed' => 'Akses perbaikan ditutup',
        'pdf_generated' => 'PDF dibuat',
        'pdf_generation_failed' => 'PDF gagal dibuat',
    ];
@endphp

<x-layouts.admin :title="'Dashboard Admin '.\App\Models\SystemSetting::getShortName()">
    <x-slot:header>
        <div class="flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between">
            <div>
                <h1 class="text-2xl font-bold tracking-tight text-gray-900">Dashboard Admin {{ \App\Models\SystemSetting::getShortName() }}</h1>
                <p class="mt-1 text-sm text-gray-600">{{ \Carbon\Carbon::now('Asia/Jakarta')->translatedFormat('l, d F Y') }}</p>
            </div>
            @if ($activePeriod)
                <div class="text-sm text-gray-600 lg:text-right">
                    <p class="font-semibold text-gray-900">{{ $activePeriod->name }} <span class="whitespace-nowrap">(TP {{ $activePeriod->academic_year }})</span></p>
                    <p>
                        <strong class="font-semibold text-primary-700">{{ $periodTimeInfo['countdown_text'] }}</strong>
                        <span class="block sm:inline">{{ $periodTimeInfo['start_formatted'] }} sampai {{ $periodTimeInfo['end_formatted'] }}</span>
                    </p>
                </div>
            @endif
        </div>
    </x-slot:header>

    <div class="space-y-6">
        @unless ($activePeriod)
            <div class="rounded-xl border border-amber-200 bg-amber-50 p-5 text-amber-900">
                <h2 class="text-base font-bold">Tidak Ada Periode Pendaftaran Aktif</h2>
                <p class="mt-1 text-sm">Semua angka di bawah menunjukkan nol sampai Superadmin mengaktifkan satu periode.</p>
            </div>
        @endunless

        {{-- Pekerjaan: tiap angka membuka daftarnya. --}}
        <section aria-labelledby="work-heading">
            <h2 id="work-heading" class="mb-3 text-base font-bold text-gray-900">Pekerjaan hari ini</h2>
            <div class="grid grid-cols-2 gap-3 lg:grid-cols-4 lg:gap-4">
                @foreach ($workCards as [$label, $count, $hint, $url, $accent])
                    <{{ $url ? 'a' : 'div' }}
                        @if ($url) href="{{ $url }}" @endif
                        @class([
                            'block rounded-xl border border-l-4 border-gray-200 bg-white p-4 shadow-xs lg:p-5',
                            $accent,
                            'transition-colors hover:bg-gray-50' => $url,
                        ])
                    >
                        <span class="block text-sm font-semibold text-gray-700">{{ $label }}</span>
                        <span class="mt-1 block text-3xl font-extrabold tabular-nums tracking-tight text-gray-900">{{ number_format($count, 0, ',', '.') }}</span>
                        <span class="mt-1 block text-xs text-gray-600">{{ $hint }}</span>
                    </{{ $url ? 'a' : 'div' }}>
                @endforeach
            </div>
            @if ($work['blocked'] > 0)
                <p class="mt-3 text-sm text-gray-700">
                    {{ $work['blocked'] }} pendaftaran sudah dikirim tetapi isiannya belum bisa diperiksa.
                    @if ($reviewUrl('blocked'))
                        <a href="{{ $reviewUrl('blocked') }}" class="inline-flex min-h-11 items-center font-semibold text-primary-700 underline">Lihat daftarnya</a>
                    @endif
                </p>
            @endif
        </section>

        <div class="grid grid-cols-1 gap-6 xl:grid-cols-3">
            {{-- Antrean: urutannya sama dengan yang diwajibkan saat pengesahan. --}}
            <section class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-xs xl:col-span-2" aria-labelledby="next-heading">
                <div class="border-b border-gray-200 px-5 py-4">
                    <h2 id="next-heading" class="text-base font-bold text-gray-900">Berikutnya diperiksa</h2>
                    <p class="mt-0.5 text-sm text-gray-600">Yang mengirim lebih dulu disahkan lebih dulu.</p>
                </div>
                @if ($nextReviews->isNotEmpty())
                    <ol class="divide-y divide-gray-200">
                        @foreach ($nextReviews as $registration)
                            <li class="flex items-center gap-4 px-5 py-3">
                                <span class="w-5 shrink-0 text-sm font-bold tabular-nums text-gray-500">{{ $loop->iteration }}</span>
                                <div class="min-w-0 flex-1">
                                    <p class="font-semibold text-gray-900">{{ $registration->applicant?->full_name ?? '-' }}</p>
                                    <p class="text-sm text-gray-600">
                                        {{ $registration->pathwayLabel() }}, {{ $registration->admissionPeriodProgram?->program?->name ?? 'program belum dipilih' }},
                                        dikirim {{ $registration->submitted_at?->setTimezone('Asia/Jakarta')->translatedFormat('d M, H.i') }}
                                    </p>
                                </div>
                                @if ($canReview)
                                    <a
                                        href="{{ route('admin.document-verification.index', ['registration_id' => $registration->id]) }}"
                                        @class([
                                            'inline-flex min-h-11 shrink-0 items-center rounded-lg px-4 text-sm font-semibold transition-colors',
                                            'bg-primary-600 text-white hover:bg-primary-700' => $loop->first,
                                            'border border-gray-300 text-gray-700 hover:bg-gray-100' => ! $loop->first,
                                        ])
                                        aria-label="Periksa {{ $registration->applicant?->full_name }}"
                                    >Periksa</a>
                                @endif
                            </li>
                        @endforeach
                    </ol>
                @else
                    <p class="px-5 py-8 text-sm text-gray-600">Tidak ada berkas yang menunggu. Pendaftaran yang baru dikirim akan muncul di sini.</p>
                @endif
            </section>

            {{-- Angka ringkas periode --}}
            <section class="rounded-xl border border-gray-200 bg-white p-5 shadow-xs" aria-labelledby="stats-heading">
                <h2 id="stats-heading" class="text-base font-bold text-gray-900">Statistik Pendaftaran Periode Ini</h2>
                <dl class="mt-3 divide-y divide-gray-200 text-sm">
                    @foreach ([
                        ['Semua pendaftar', $stats['total']],
                        ['Sudah dikirim', $stats['submitted']],
                        ['Jalur Undangan', $stats['undangan']],
                        ['Jalur Umum', $stats['umum']],
                        ['Program Reguler', $stats['reguler']],
                        ['Program Unggulan', $stats['unggulan']],
                    ] as [$label, $count])
                        <div class="flex items-center justify-between py-2">
                            <dt class="text-gray-600">{{ $label }}</dt>
                            <dd class="font-bold tabular-nums text-gray-900">{{ number_format($count, 0, ',', '.') }}</dd>
                        </div>
                    @endforeach
                </dl>

                @php $trendMax = max(1, max(array_column($submissionTrend, 'count'))); @endphp
                <h3 class="mt-4 text-sm font-semibold text-gray-700">Dikirim dalam 7 hari terakhir</h3>
                <ol class="mt-2 grid grid-cols-7 items-end gap-2">
                    @foreach ($submissionTrend as $point)
                        <li class="flex flex-col items-center gap-1 text-xs">
                            <span class="font-bold tabular-nums text-gray-700">{{ $point['count'] }}</span>
                            <span @class(['w-full max-w-8 rounded-t-sm', 'bg-primary-500' => $point['count'] > 0, 'bg-gray-300' => $point['count'] === 0]) style="height: {{ max(2, (int) round($point['count'] / $trendMax * 56)) }}px" aria-hidden="true"></span>
                            <span class="whitespace-nowrap text-[11px] text-gray-600">{{ $point['label'] }}</span>
                        </li>
                    @endforeach
                </ol>
            </section>
        </div>

        <div class="grid grid-cols-1 gap-6 xl:grid-cols-3">
            <section class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-xs xl:col-span-2" aria-labelledby="latest-heading">
                <div class="flex items-center justify-between gap-3 border-b border-gray-200 px-5 py-2">
                    <h2 id="latest-heading" class="text-base font-bold text-gray-900">Pendaftaran Terbaru</h2>
                    @if ($canViewApplicants)
                        <a href="{{ route('admin.applicants.index') }}" class="inline-flex min-h-11 items-center text-sm font-semibold text-primary-700 hover:underline">Lihat semua</a>
                    @endif
                </div>

                @if ($latestSubmissions->isNotEmpty())
                    <table class="table-cards w-full text-left text-sm">
                        <thead class="border-b border-gray-200 bg-gray-50 text-xs font-semibold text-gray-600">
                            <tr>
                                <th scope="col" class="px-5 py-3">Nama calon siswa</th>
                                <th scope="col" class="px-3 py-3">Nomor</th>
                                <th scope="col" class="px-3 py-3">Jalur dan program</th>
                                <th scope="col" class="px-3 py-3">Dikirim</th>
                                @if ($canViewApplicants)<th scope="col" class="px-5 py-3"><span class="sr-only">Aksi</span></th>@endif
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200">
                            @foreach ($latestSubmissions as $submission)
                                <tr class="hover:bg-gray-50">
                                    <td data-label="Nama calon siswa" class="px-5 py-3 font-semibold text-gray-900">
                                        <div>{{ $submission->applicant?->full_name ?? '-' }}</div>
                                        @if ($canViewApplicants)
                                            <x-ui.whatsapp-link :phone="$submission->applicant?->user?->phone" :name="$submission->applicant?->full_name" class="mt-1.5" />
                                        @endif
                                    </td>
                                    <td data-label="Nomor" class="px-3 py-3 font-semibold tabular-nums text-gray-800">{{ $submission->registration_number ?? 'Belum terbit' }}</td>
                                    <td data-label="Jalur dan program" class="px-3 py-3 text-gray-700">{{ $submission->pathwayLabel() }}, {{ $submission->admissionPeriodProgram?->program?->name ?? '-' }}</td>
                                    <td data-label="Dikirim" class="whitespace-nowrap px-3 py-3 text-gray-600">{{ $submission->submitted_at?->setTimezone('Asia/Jakarta')->translatedFormat('d M, H.i') ?? '-' }}</td>
                                    @if ($canViewApplicants)
                                        <td data-actions class="px-5 py-3 text-right">
                                            <a
                                                href="{{ route('admin.applicants.show', $submission) }}"
                                                class="inline-flex min-h-11 items-center rounded-lg border border-gray-300 px-4 text-sm font-semibold text-gray-700 transition-colors hover:bg-gray-100"
                                                aria-label="Detail {{ $submission->applicant?->full_name }}"
                                            >Detail</a>
                                        </td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @else
                    <p class="px-5 py-8 text-sm text-gray-600">Belum ada formulir yang dikirim.</p>
                @endif
            </section>

            <section class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-xs" aria-labelledby="activity-heading">
                <div class="border-b border-gray-200 px-5 py-4">
                    <h2 id="activity-heading" class="text-base font-bold text-gray-900">Aktivitas terakhir</h2>
                </div>
                @if ($recentActivities->isNotEmpty())
                    <ul class="divide-y divide-gray-200">
                        @foreach ($recentActivities as $activity)
                            <li class="px-5 py-3 text-sm">
                                <p class="font-semibold text-gray-900">{{ $activityLabels[$activity->action] ?? ucfirst(str_replace('_', ' ', $activity->action)) }}</p>
                                <p class="text-gray-700">{{ $activity->registration?->applicant?->full_name ?? '-' }}</p>
                                <p class="text-xs text-gray-600">{{ $activity->user?->name ?? 'Sistem' }}, {{ $activity->created_at?->diffForHumans() ?? '-' }}</p>
                            </li>
                        @endforeach
                    </ul>
                @else
                    <p class="px-5 py-8 text-sm text-gray-600">Belum ada aktivitas.</p>
                @endif
            </section>
        </div>
    </div>
</x-layouts.admin>
