@php
    $isFix = in_array($home['state'], ['fix', 'fix_locked'], true);
    $turnLabel = match ($home['turn']) {
        'applicant' => 'Giliran Anda',
        'committee' => 'Giliran panitia',
        default => null,
    };
    $cardClasses = $isFix
        ? 'border-red-700 bg-red-50'
        : ($home['turn'] === 'applicant' ? 'border-secondary-600 bg-secondary-50' : 'border-gray-500 bg-gray-50');
    $turnClasses = $isFix ? 'text-red-700' : ($home['turn'] === 'applicant' ? 'text-secondary-600' : 'text-gray-700');
    $hasPrimaryAction = $home['turn'] === 'applicant' && ! in_array($home['state'], ['come_to_school', 'schedule_passed'], true);
    $textLink = 'inline-flex min-h-12 items-center font-bold text-secondary-600 underline';
@endphp

<x-layouts.applicant-home title="Beranda">
    {{-- 1. Satu langkah sekarang --}}
    <section aria-labelledby="langkah-sekarang" class="rounded-2xl border-2 p-5 {{ $cardClasses }}" data-state="{{ $home['state'] }}">
        @if ($turnLabel)
            <p class="text-base font-bold {{ $turnClasses }}">{{ $turnLabel }}</p>
        @endif

        <h1 id="langkah-sekarang" class="mt-1 text-2xl font-extrabold leading-tight text-gray-900">{{ $home['title'] }}</h1>

        @if ($home['message'])
            <p class="mt-2 text-lg leading-relaxed text-gray-900">{{ $home['message'] }}</p>
        @endif

        @if (count($home['fixes']) === 1)
            @if ($home['fixes'][0]['note'])
                <p class="mt-2 text-lg leading-relaxed text-gray-900">Catatan panitia: {{ $home['fixes'][0]['note'] }}</p>
            @endif
        @elseif ($home['fixes'] !== [])
            <ul class="mt-3 space-y-3">
                @foreach ($home['fixes'] as $fix)
                    <li class="text-lg leading-relaxed text-gray-900">
                        <strong class="block">{{ $fix['name'] }}</strong>
                        {{ $fix['note'] ? 'Catatan panitia: '.$fix['note'] : 'Perlu dikirim ulang.' }}
                    </li>
                @endforeach
            </ul>
        @endif

        @if ($home['action'])
            <div class="mt-5">
                <x-applicant.home-action :action="$home['action']" :primary="$hasPrimaryAction" />
            </div>
        @endif

        @if ($home['hint'])
            <p class="mt-4 text-base leading-relaxed text-gray-800">{{ $home['hint'] }}</p>
        @endif
    </section>

    {{-- 2. Lima tahap, selalu terlihat --}}
    <section aria-labelledby="tahap-pendaftaran">
        <h2 id="tahap-pendaftaran" class="text-lg font-bold text-gray-900">Tahap pendaftaran</h2>
        <ol class="mt-2">
            @foreach ($home['steps'] as $step)
                <li class="flex min-h-12 items-center justify-between gap-4 border-b border-gray-300 py-2 text-base last:border-b-0 {{ $step['status'] === 'current' ? 'font-bold text-gray-900' : 'text-gray-700' }}" @if ($step['status'] === 'current') aria-current="step" @endif>
                    <span>{{ $loop->iteration }}. {{ $step['name'] }}</span>
                    @if ($step['note'])
                        <span class="shrink-0 whitespace-nowrap text-right {{ $step['status'] === 'done' ? 'font-semibold text-secondary-600' : '' }}">{{ $step['note'] }}</span>
                    @endif
                </li>
            @endforeach
        </ol>
    </section>

    @if ($user->password_is_initial)
        <p class="text-base leading-relaxed text-gray-800">
            Anda masih memakai kata sandi awal. Supaya akun lebih aman,
            <a href="{{ route('applicant.password.change') }}" class="font-bold text-secondary-600 underline">ganti kata sandi</a>.
            Pendaftaran tetap bisa dilanjutkan tanpa menggantinya.
        </p>
    @endif

    {{-- 3. Hal lain, tertutup sampai dibutuhkan --}}
    <div>
        <x-applicant.home-details title="Butuh bantuan?" id="bantuan">
            <p class="text-base leading-relaxed">
                Datang ke loket PTSP MIN 1 Kota Madiun, Senin sampai Jumat, pukul 07.00 sampai 15.00 WIB.
                Tunjukkan halaman ini kepada petugas.
            </p>
            <p class="text-base leading-relaxed">
                Nomor WhatsApp berganti? <a href="{{ route('applicant.phone_change.form') }}" class="{{ $textLink }}">Ganti nomor</a>
            </p>
        </x-applicant.home-details>

        <x-applicant.home-details :title="$canEdit ? 'Lihat atau ubah isian' : 'Isian saya'">
            <ul>
                @foreach ($home['sections'] as $section)
                    <li class="flex min-h-14 items-center justify-between gap-4 border-b border-gray-200 text-base">
                        <span>
                            <span class="block font-semibold">{{ $section['name'] }}</span>
                            <span class="{{ $section['done'] ? 'text-secondary-600' : 'text-gray-700' }}">{{ $section['done'] ? 'Sudah lengkap' : 'Belum lengkap' }}</span>
                        </span>
                        @if ($canEdit && ($section['name'] !== 'Pilihan Program' || $canEditProgram))
                            <a href="{{ $section['url'] }}" class="{{ $textLink }}" aria-label="{{ $section['done'] ? 'Ubah' : 'Isi' }} {{ $section['name'] }}">{{ $section['done'] ? 'Ubah' : 'Isi' }}</a>
                        @endif
                    </li>
                @endforeach
                <li class="flex min-h-14 items-center justify-between gap-4 text-base">
                    <span>
                        <span class="block font-semibold">Berkas</span>
                        <span class="text-gray-700">
                            @if ($completion['documents']['required_count'] === 0)
                                Daftar berkas belum tersedia
                            @else
                                {{ $completion['documents']['uploaded_count'] }} dari {{ $completion['documents']['required_count'] }} berkas wajib sudah masuk
                            @endif
                        </span>
                    </span>
                    <a href="{{ route('applicant.documents.index') }}" class="{{ $textLink }}" aria-label="Lihat berkas">Lihat</a>
                </li>
            </ul>
            @if ($registration)
                <a href="{{ route('applicant.registration.review') }}" class="{{ $textLink }}">Lihat ringkasan pendaftaran</a>
            @endif
        </x-applicant.home-details>

        @if ($registration)
            <x-applicant.home-details title="Bukti dan cetakan">
                @if ($registration->isSubmitted())
                    <p class="text-base leading-relaxed">Bukti ini menandakan pendaftaran sudah terkirim, bukan hasil seleksi.</p>
                    @if ($proofAction)
                        <x-applicant.home-action :action="$proofAction" :primary="false" />
                    @endif
                @else
                    <p class="text-base leading-relaxed">Cetakan sementara ini bukan bukti resmi. Bukti resmi tersedia setelah pendaftaran dikirim.</p>
                    <x-applicant.home-action
                        :action="['label' => 'Buat cetakan sementara', 'url' => route('applicant.registration.pdf.draft'), 'method' => 'POST']"
                        :primary="false"
                    />
                @endif

                @if ($pdfVersions->isNotEmpty())
                    @php
                        $pdfStatusLabels = [
                            'current' => 'Versi terbaru sesuai data',
                            'outdated' => 'Data berubah - perlu diperbarui',
                            'superseded' => 'Versi terdahulu',
                            'archived' => 'Arsip draf sebelum pengiriman',
                        ];
                    @endphp
                    <ul>
                        @foreach ($pdfVersions as $pdfVersion)
                            <li class="flex min-h-14 items-center justify-between gap-4 border-t border-gray-200 text-base">
                                <span>
                                    <span class="block font-semibold">{{ $pdfVersion->document_type->label() }} v{{ $pdfVersion->version_number }}</span>
                                    <span class="text-gray-700">{{ $pdfStatusLabels[$pdfVersionStatuses[$pdfVersion->id]] ?? 'Tersimpan' }}</span>
                                </span>
                                <a href="{{ route('applicant.registration.pdf.download', $pdfVersion) }}" class="{{ $textLink }}" aria-label="Unduh {{ $pdfVersion->document_type->label() }} v{{ $pdfVersion->version_number }}">Unduh</a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-applicant.home-details>
        @endif

        <x-applicant.home-details title="Akun saya">
            <dl class="space-y-3 text-base">
                @if ($registration?->isSubmitted())
                    <div><dt class="text-gray-700">Nomor pendaftaran</dt><dd class="font-semibold">{{ $registration->registration_number ?? 'Muncul setelah berkas diterima panitia' }}</dd></div>
                @endif
                <div><dt class="text-gray-700">NIK anak</dt><dd class="font-semibold">{{ $maskedNik }}</dd></div>
                <div><dt class="text-gray-700">Nomor WhatsApp</dt><dd class="font-semibold">{{ $user->phone }}</dd></div>
                @if ($applicant->birth_date)
                    <div><dt class="text-gray-700">Usia anak per {{ $age['reference_date'] }}</dt><dd class="font-semibold">{{ $age['formatted'] }}</dd></div>
                @endif
            </dl>
            <a href="{{ route('applicant.password.change') }}" class="{{ $textLink }}">Ganti kata sandi</a>
        </x-applicant.home-details>
    </div>
</x-layouts.applicant-home>
