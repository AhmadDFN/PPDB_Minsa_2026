<x-layouts.admin title="Verifikasi Berkas">
    <x-slot:header>
        <div>
            <h1 class="text-2xl font-bold text-gray-900">Verifikasi Berkas</h1>
            <p class="text-sm text-gray-500 mt-1">Tinjau berkas dari pendaftar yang sudah mengirimkan formulir.</p>
        </div>
    </x-slot:header>

    <div class="space-y-6">
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
            @foreach ([['complete', 'Pendaftaran lengkap disetujui', 'bg-emerald-50 text-emerald-700'], ['pending', 'Dokumen menunggu', 'bg-amber-50 text-amber-700'], ['revision', 'Dokumen perlu perbaikan', 'bg-red-50 text-red-700'], ['approved', 'Dokumen disetujui', 'bg-blue-50 text-blue-700']] as [$key, $label, $classes])
                <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-xs">
                    <p class="text-xs font-semibold uppercase tracking-wide text-gray-500">{{ $label }}</p>
                    <p class="mt-2 inline-flex rounded-lg px-2.5 py-1 text-2xl font-bold {{ $classes }}">{{ number_format($summary[$key]) }}</p>
                </div>
            @endforeach
        </div>

        <x-admin.status-tabs
            label="Saring menurut antrean"
            param="queue"
            :current="$queueState"
            :tabs="['' => 'Semua', 'ready' => 'Siap diperiksa', 'correction' => 'Menunggu perbaikan', 'blocked' => 'Belum siap', 'completed' => 'Sudah disahkan']"
            :counts="['' => array_sum($queueCounts)] + $queueCounts"
        />

        <form method="GET" action="{{ route('admin.document-verification.index') }}" class="grid grid-cols-2 gap-4 rounded-xl border border-gray-200 bg-white p-5 shadow-xs lg:grid-cols-4">
            <label class="col-span-2 text-sm font-medium text-gray-700 lg:col-span-1">Cari
                <input name="search" type="search" value="{{ $search }}" placeholder="Nomor pendaftaran atau nama" class="mt-1 w-full rounded-lg border-gray-300 text-sm">
            </label>
            <label class="text-sm font-medium text-gray-700">Periode
                <select name="period_id" class="mt-1 w-full rounded-lg border-gray-300 text-sm">
                    <option value="all">Semua periode</option>
                    @foreach ($periods as $period)
                        <option value="{{ $period->id }}" @selected($periodId === $period->id)>{{ $period->name }} ({{ $period->academic_year }})</option>
                    @endforeach
                </select>
            </label>
            <label class="text-sm font-medium text-gray-700">Jalur
                <select name="pathway" class="mt-1 w-full rounded-lg border-gray-300 text-sm">
                    <option value="">Semua jalur</option>
                    <option value="umum" @selected(request('pathway') === 'umum')>Umum</option>
                    <option value="prestasi" @selected(request('pathway') === 'prestasi')>Undangan</option>
                </select>
            </label>
            <label class="text-sm font-medium text-gray-700">Program
                <select name="program_id" class="mt-1 w-full rounded-lg border-gray-300 text-sm">
                    <option value="">Semua program</option>
                    @foreach ($programs as $program)
                        <option value="{{ $program->id }}" @selected(request()->integer('program_id') === $program->id)>{{ $program->name }}</option>
                    @endforeach
                </select>
            </label>
            <label class="text-sm font-medium text-gray-700">Status dokumen
                <select name="verification_status" class="mt-1 w-full rounded-lg border-gray-300 text-sm">
                    <option value="">Semua status</option>
                    @foreach ($statuses as $status)
                        <option value="{{ $status->value }}" @selected(request('verification_status') === $status->value)>{{ $status->label() }}</option>
                    @endforeach
                </select>
            </label>
            <div class="flex items-end gap-2">
                @if ($queueState)<input type="hidden" name="queue" value="{{ $queueState }}">@endif
                <button class="min-h-11 rounded-lg bg-primary-600 px-4 py-2 text-sm font-semibold text-white hover:bg-primary-700">Filter</button>
                <a href="{{ route('admin.document-verification.index') }}" class="inline-flex min-h-11 items-center rounded-lg border border-gray-300 px-4 py-2 text-sm font-semibold text-gray-700">Reset</a>
            </div>
        </form>

        @if ($errors->any())
            <div role="alert" class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
                @foreach ($errors->all() as $message)<p>{{ $message }}</p>@endforeach
            </div>
        @endif
        <p class="text-sm text-gray-600">Ambil sesi tinjauan untuk mengubah berkas. Petugas lain tetap dapat melihat pratinjau dan riwayat. Pengesahan mengikuti antrean siap pada tahun ajaran, bukan urutan filter.</p>
        <div class="space-y-5">
            @forelse ($registrations as $registration)
                @php
                    $meta = $reviewMeta[$registration->id] ?? [];
                    $state = $meta['state'] ?? 'blocked';
                    $generation = $meta['generation'] ?? null;
                    $leaseRoutes = \Illuminate\Support\Facades\Route::has('admin.document-verification.lease.acquire')
                        && \Illuminate\Support\Facades\Route::has('admin.document-verification.lease.heartbeat')
                        && \Illuminate\Support\Facades\Route::has('admin.document-verification.lease.release')
                        && \Illuminate\Support\Facades\Route::has('admin.document-verification.lease.force-release');
                    $canMutate = $leaseRoutes && ($meta['can_mutate'] ?? false) && $generation !== null
                        && $state === 'ready' && ! $registration->isVerified();
                    $stateLabels = ['ready' => 'Siap diperiksa', 'correction' => 'Menunggu perbaikan', 'completed' => 'Sudah disahkan', 'blocked' => 'Belum siap'];
                @endphp
                <section data-review-card
                    @if ($canMutate)
                        data-heartbeat-url="{{ route('admin.document-verification.lease.heartbeat', $registration) }}"
                        data-review-generation="{{ $generation }}"
                        data-lease-expiry="{{ $meta['expires_at'] ?? '' }}"
                    @endif class="rounded-xl border border-gray-200 bg-white shadow-xs overflow-hidden">
                    <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-3 border-b border-gray-100 px-5 py-4 bg-gray-50/50">
                        <div>
                            <div class="flex flex-wrap items-center gap-2">
                                <h2 class="font-bold text-gray-900">{{ $registration->applicant?->full_name ?? 'Calon peserta didik' }}</h2>
                                <span class="inline-flex rounded-full bg-gray-100 px-2 py-0.5 text-xs font-semibold text-gray-800">{{ $stateLabels[$state] ?? 'Belum siap' }}</span>
                            </div>
                            <p class="text-xs text-gray-500 font-mono mt-0.5">
                                @if ($registration->registration_number)
                                    No. Reg: <strong class="text-gray-800">{{ $registration->registration_number }}</strong> (Urut #{{ $registration->queue_sequence }})
                                @else
                                    <span class="text-amber-700 italic">Nomor Belum Terbit</span>
                                @endif
                                &bull; {{ $registration->admissionPeriod?->academic_year ?? '-' }}
                                &bull; {{ $registration->pathwayLabel() }}
                                &bull; {{ $registration->admissionPeriodProgram?->program?->name ?? '-' }}
                                @if ($registration->interviewBatch)
                                    &bull; <span class="text-primary-700 font-semibold">{{ $registration->interviewBatch->title }}</span>
                                @endif
                            </p>
                        </div>
                        <div class="flex flex-wrap items-center gap-3">
                            @can('view_applicants')
                                <x-ui.whatsapp-link :phone="$registration->applicant?->user?->phone" :name="$registration->applicant?->full_name" />
                            @endcan
                            @if ($canMutate && ($meta['can_approve'] ?? false))
                                <form method="POST" action="{{ route('admin.document-verification.approve-registration', $registration) }}" data-review-mutation onsubmit="return confirm('Sahkan pendaftaran ini sesuai antrean? Nomor resmi yang sudah ada tetap digunakan.');">
                                    @csrf
                                    <input type="hidden" name="review_generation" value="{{ $generation }}">
                                    <button type="submit" class="inline-flex items-center gap-1.5 rounded-lg bg-primary-700 px-3.5 py-1.5 text-xs font-bold text-white hover:bg-primary-800 shadow-xs transition-colors">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                        <span>{{ $registration->registration_number ? 'Sahkan Ulang' : 'Sahkan Berkas & Terbitkan Nomor' }}</span>
                                    </button>
                                </form>
                            @endif
                            <span class="text-xs text-gray-500">Dikirim {{ $registration->submitted_at?->format('d-m-Y H:i') }}</span>
                        </div>
                    </div>
                    <div class="space-y-2 border-b border-gray-100 px-5 py-3 text-sm">
                        <p>Petugas: <strong>{{ $meta['owner_name'] ?? 'Belum diambil' }}</strong>
                            @if (!empty($meta['expires_at']))
                                &bull; Berlaku hingga <time data-lease-time datetime="{{ $meta['expires_at'] }}">{{ \Illuminate\Support\Carbon::parse($meta['expires_at'])->timezone(config('app.timezone'))->format('d-m-Y H:i:s') }}</time>
                            @endif
                        </p>
                        @if ($leaseRoutes)
                            <div class="flex flex-wrap items-center gap-2">
                                @if (($meta['can_acquire'] ?? false) && $generation === null && $state === 'ready' && ! $registration->isVerified())
                                    <form method="POST" action="{{ route('admin.document-verification.lease.acquire', $registration) }}">
                                        @csrf
                                        <button class="rounded-md bg-primary-700 px-3 py-1.5 text-xs font-semibold text-white">Ambil sesi</button>
                                    </form>
                                @endif
                                @if ($canMutate)
                                    <button type="button" data-heartbeat-select class="rounded-md border border-gray-300 px-3 py-1.5 text-xs font-semibold">Pertahankan sesi di tab ini</button>
                                @endif
                                @if (($meta['can_release'] ?? false) && $generation !== null)
                                    <form method="POST" action="{{ route('admin.document-verification.lease.release', $registration) }}">
                                        @csrf
                                        <input type="hidden" name="review_generation" value="{{ $generation }}">
                                        <button class="rounded-md border border-gray-300 px-3 py-1.5 text-xs font-semibold">Lepas sesi</button>
                                    </form>
                                @endif
                                @if ($meta['can_force_release'] ?? false)
                                    <form method="POST" action="{{ route('admin.document-verification.lease.force-release', $registration) }}" class="flex flex-wrap gap-2" onsubmit="return confirm('Lepas sesi petugas lain?');">
                                        @csrf
                                        <label class="sr-only" for="force-reason-{{ $registration->id }}">Alasan lepas paksa</label>
                                        <input id="force-reason-{{ $registration->id }}" name="reason" required maxlength="255" placeholder="Alasan lepas paksa" class="w-48 rounded-md border-gray-300 text-xs">
                                        <button class="rounded-md border border-red-300 px-3 py-1.5 text-xs font-semibold text-red-800">Lepas paksa</button>
                                    </form>
                                @endif
                            </div>
                        @endif
                        <p data-review-message role="status" class="text-xs text-gray-600">{{ $canMutate ? 'Sesi Anda aktif. Pilih Pertahankan sesi untuk memperpanjang sesi selama meninjau.' : 'Mode lihat saja. Perubahan memerlukan sesi yang sah dan pendaftaran siap.' }}</p>
                        <a data-review-reload hidden href="{{ url()->full() }}" class="text-xs font-semibold text-primary-700 underline">Muat ulang antrean</a>
                    </div>
                    @php
                        $approvedDocuments = $registration->documents->filter(fn ($document) => $document->verification_status?->value === 'APPROVED')->count();
                    @endphp
                    <details class="group" @if ($canMutate || $registrations->total() === 1) open @endif>
                        <summary class="flex min-h-11 cursor-pointer list-none items-center justify-between gap-3 px-5 py-3 text-sm font-semibold text-primary-700 hover:bg-gray-50 [&::-webkit-details-marker]:hidden">
                            <span>Daftar berkas ({{ $approvedDocuments }} dari {{ $registration->documents->count() }} disetujui)</span>
                            <svg class="h-5 w-5 shrink-0 transition-transform group-open:rotate-180" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                        </summary>
                    <div class="divide-y divide-gray-100 border-t border-gray-100">
                        @forelse ($registration->documents as $document)
                            @php($status = $document->verification_status)
                            <div class="px-5 py-4 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3">
                                <div class="min-w-0">
                                    <p class="font-semibold text-sm text-gray-900">{{ $document->requirement?->name ?? 'Dokumen' }}</p>
                                    <p class="text-xs text-gray-500 truncate">{{ $document->original_name }} · {{ number_format($document->file_size_bytes / 1024, 1) }} KB</p>
                                    @if ($document->verification_reason)<p class="text-xs text-red-700 mt-1">Catatan: {{ $document->verification_reason }}</p>@endif
                                </div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="rounded-full px-2.5 py-1 text-xs font-semibold {{ $status?->value === 'APPROVED' ? 'bg-emerald-100 text-emerald-800' : ($status?->value === 'PENDING' ? 'bg-amber-100 text-amber-800' : 'bg-red-100 text-red-800') }}">{{ $status?->label() ?? 'Menunggu Verifikasi' }}</span>
                                    <a class="text-xs font-semibold text-primary-700 hover:underline" target="_blank" rel="noopener" href="{{ route('admin.document-verification.preview', [$registration, $document]) }}">Pratinjau</a>
                                    <a class="text-xs font-semibold text-gray-700 hover:underline" href="{{ route('admin.document-verification.history', [$registration, $document]) }}">Riwayat</a>
                                    @if ($canMutate)
                                        <form method="POST" data-review-mutation action="{{ route('admin.document-verification.approve', [$registration, $document]) }}">
                                            @csrf
                                            <input type="hidden" name="review_generation" value="{{ $generation }}">
                                            <button class="rounded-md bg-emerald-600 px-2.5 py-1.5 text-xs font-semibold text-white">Setujui</button>
                                        </form>
                                        <form method="POST" data-review-mutation action="{{ route('admin.document-verification.revision', [$registration, $document]) }}" class="flex gap-1">
                                            @csrf
                                            <input type="hidden" name="review_generation" value="{{ $generation }}">
                                            <input name="reason" required maxlength="255" aria-label="Alasan revisi" placeholder="Alasan revisi" class="w-32 rounded-md border-gray-300 text-xs">
                                            <button class="rounded-md bg-amber-600 px-2.5 py-1.5 text-xs font-semibold text-white">Revisi</button>
                                        </form>
                                        <form method="POST" data-review-mutation action="{{ route('admin.document-verification.reject', [$registration, $document]) }}" class="flex gap-1">
                                            @csrf
                                            <input type="hidden" name="review_generation" value="{{ $generation }}">
                                            <input name="reason" required maxlength="255" aria-label="Alasan penolakan" placeholder="Alasan penolakan" class="w-32 rounded-md border-gray-300 text-xs">
                                            <button class="rounded-md bg-red-600 px-2.5 py-1.5 text-xs font-semibold text-white">Tolak</button>
                                        </form>
                                    @endif
                                </div>
                            </div>
                        @empty
                            <p class="px-5 py-4 text-sm text-gray-500">Belum ada dokumen pada pendaftaran ini.</p>
                        @endforelse
                    </div>
                    </details>
                </section>
            @empty
                <div class="rounded-xl border border-dashed border-gray-300 bg-white px-5 py-10 text-center text-sm text-gray-500">Tidak ada pendaftaran terkirim yang sesuai filter.</div>
            @endforelse
        </div>
        <x-admin.list-footer :paginator="$registrations" />
    </div>
    <script>
        (() => {
            let selected = null;
            let timer = null;
            let controller = null;

            function stop() {
                if (timer !== null) clearTimeout(timer);
                timer = null;
                if (controller) controller.abort();
                controller = null;
                if (selected) {
                    const button = selected.querySelector('[data-heartbeat-select]');
                    if (button && !button.disabled) button.textContent = 'Pertahankan sesi di tab ini';
                }
                selected = null;
            }

            function invalidate(card, message) {
                if (selected === card) stop();
                card.dataset.leaseInvalid = '1';
                card.querySelectorAll('[data-review-mutation] button, [data-heartbeat-select]').forEach(button => button.disabled = true);
                card.querySelector('[data-review-message]').textContent = message;
                card.querySelector('[data-review-reload]').hidden = false;
            }

            function expired(card) {
                const expiry = Date.parse(card.dataset.leaseExpiry);
                return !Number.isFinite(expiry) || Date.now() >= expiry;
            }

            async function heartbeat(card) {
                if (selected !== card || document.hidden) return;
                if (expired(card)) {
                    invalidate(card, 'Sesi telah berakhir. Muat ulang sebelum melanjutkan.');
                    return;
                }
                const csrf = card.querySelector('input[name="_token"]')?.value;
                if (!csrf) {
                    invalidate(card, 'Sesi tidak dapat diperpanjang. Muat ulang halaman.');
                    return;
                }
                const request = new AbortController();
                controller = request;
                const timeout = setTimeout(() => request.abort(), 15000);
                try {
                    const response = await fetch(card.dataset.heartbeatUrl, {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: {'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf},
                        body: JSON.stringify({review_generation: Number(card.dataset.reviewGeneration)}),
                        signal: request.signal,
                        cache: 'no-store'
                    });
                    if (selected !== card || controller !== request) return;
                    if (!response.ok || response.redirected) throw new Error('heartbeat rejected');
                    const data = await response.json();
                    if (String(data.generation) !== card.dataset.reviewGeneration || !Number.isFinite(Date.parse(data.expires_at))) throw new Error('stale lease');
                    card.dataset.leaseExpiry = data.expires_at;
                    const time = card.querySelector('[data-lease-time]');
                    if (time) {
                        time.dateTime = data.expires_at;
                        time.textContent = new Date(data.expires_at).toLocaleString('id-ID', {timeZone: 'Asia/Jakarta'}) + ' WIB';
                    }
                    card.querySelector('[data-review-message]').textContent = 'Sesi tinjauan dipertahankan pada tab ini.';
                    timer = setTimeout(() => heartbeat(card), 60000);
                } catch (_) {
                    if (selected === card && controller === request) invalidate(card, 'Sesi tidak dapat diperpanjang atau telah berubah. Muat ulang sebelum melanjutkan.');
                } finally {
                    clearTimeout(timeout);
                    if (controller === request) controller = null;
                }
            }

            document.querySelectorAll('[data-review-card][data-heartbeat-url]').forEach(card => {
                const button = card.querySelector('[data-heartbeat-select]');
                button?.addEventListener('click', () => {
                    if (selected === card) {
                        stop();
                        card.querySelector('[data-review-message]').textContent = 'Perpanjangan dihentikan. Sesi tetap berlaku hingga batas waktu.';
                        return;
                    }
                    stop();
                    if (card.dataset.leaseInvalid || expired(card)) {
                        invalidate(card, 'Sesi telah berakhir. Muat ulang sebelum melanjutkan.');
                        return;
                    }
                    selected = card;
                    button.textContent = 'Hentikan perpanjangan';
                    heartbeat(card);
                });
                card.querySelectorAll('[data-review-mutation]').forEach(form => {
                    form.addEventListener('submit', event => {
                        if (card.dataset.leaseInvalid || expired(card)) {
                            event.preventDefault();
                            invalidate(card, 'Sesi telah berakhir atau berubah. Muat ulang sebelum melanjutkan.');
                        }
                    });
                });
            });

            document.addEventListener('visibilitychange', () => {
                if (document.hidden) {
                    if (selected) {
                        selected.querySelector('[data-review-message]').textContent = 'Perpanjangan dihentikan saat tab tidak aktif. Pilih kembali jika masih berlaku.';
                    }
                    stop();
                }
            });
            window.addEventListener('pagehide', stop);
            setInterval(() => {
                document.querySelectorAll('[data-review-card][data-heartbeat-url]').forEach(card => {
                    if (!card.dataset.leaseInvalid && expired(card)) invalidate(card, 'Sesi telah berakhir. Muat ulang sebelum melanjutkan.');
                });
            }, 1000);
        })();
    </script>
</x-layouts.admin>
