@php
    $isSubmitted = (bool) $registration?->isSubmitted();
    $isFix = in_array($home['state'], ['fix', 'fix_locked'], true);
    $isApplicantTurn = $home['turn'] === 'applicant';
    // Tombol emas hanya untuk langkah yang harus dikerjakan wali.
    $isGold = $isApplicantTurn && ! in_array($home['state'], ['come_to_school', 'schedule_passed'], true);
    $turnLabel = match ($home['turn']) {
        'applicant' => 'Langkah Anda sekarang',
        'committee' => 'Giliran panitia',
        default => null,
    };
    $partIcons = [
        'biodata' => 'person', 'address' => 'pin', 'father' => 'person', 'mother' => 'mother',
        'education' => 'school', 'program' => 'program', 'documents' => 'camera',
    ];
    $canOpen = fn (array $part): bool => match ($part['key']) {
        'program' => $canEdit && $canEditProgram,
        'documents' => $registration !== null,
        default => $canEdit,
    };
    $todo = array_filter($home['parts'], fn (array $part): bool => ! $part['done']);
    $saved = array_filter($home['parts'], fn (array $part): bool => $part['done']);
    $serviceDesk = 'loket PTSP madrasah, Senin sampai Jumat, 07.00 sampai 15.00 WIB';
@endphp

<x-layouts.applicant title="Beranda">
    <div class="mx-auto max-w-6xl space-y-8 px-4 sm:px-6 lg:px-8">
        <div>
            {{-- 1. Satu langkah sekarang --}}
            <section class="ap-hero" aria-labelledby="langkah-sekarang" data-state="{{ $home['state'] }}">
                <svg class="orbit" viewBox="0 0 700 700" aria-hidden="true">
                    <circle cx="350" cy="350" r="190" /><circle cx="350" cy="350" r="262" /><circle cx="350" cy="350" r="340" />
                    <g><circle class="sat" cx="350" cy="160" r="4.5" /></g>
                    <g><circle class="sat" cx="88" cy="350" r="3.5" /></g>
                </svg>

                <p class="hi">Selamat datang, <b>{{ $applicant->full_name ?: $user->name }}</b><span class="count" aria-hidden="true"> {{ $home['progress']['done'] }} dari {{ $home['progress']['total'] }} {{ $home['progress']['unit'] }} selesai</span></p>

                <x-applicant.progress-ring :progress="$home['progress']" />

                <div class="do">
                    @if ($turnLabel)
                        <p @class(['lab', 'wait' => ! $isApplicantTurn])><i></i>{{ $turnLabel }}</p>
                    @endif

                    <h1 id="langkah-sekarang">{{ $home['title'] }}</h1>

                    @if ($home['message'])
                        <p class="msg">{{ $home['message'] }}</p>
                    @endif

                    @if ($home['fixes'] !== [])
                        <ul class="notes">
                            @foreach ($home['fixes'] as $fix)
                                <li>
                                    @if (count($home['fixes']) > 1)<b>{{ $fix['name'] }}</b>@endif
                                    {{ $fix['note'] ? 'Catatan panitia: '.$fix['note'] : 'Perlu dikirim ulang.' }}
                                </li>
                            @endforeach
                        </ul>
                    @endif

                    @if ($home['action'])
                        <x-applicant.home-button :action="$home['action']" :class="$isGold ? 'go' : 'go quiet'" />
                    @endif

                    @if ($home['hint'])
                        <p class="due">{{ $home['hint'] }}</p>
                    @endif
                    @if ($closesAt)
                        <p class="due">Pendaftaran dibuka sampai {{ $closesAt->translatedFormat('j F Y') }}.</p>
                    @endif
                </div>
            </section>

            {{-- 2. Data pendaftaran --}}
            <section class="ap-facts" aria-label="Data pendaftaran">
                <dl>
                    <div @class(['it', 'st' => $isApplicantTurn || ! $isSubmitted])>
                        <span class="ico"><x-applicant.icon name="send" /></span>
                        <dt>Status</dt>
                        <dd>{{ $home['status'] }}</dd>
                    </div>
                    <div class="it">
                        <span class="ico"><x-applicant.icon name="phone" /></span>
                        <dt>Nomor WhatsApp</dt>
                        <dd>{{ $phoneDisplay }}</dd>
                        <dd class="sub"><a href="{{ route('applicant.phone_change.form') }}" aria-label="Ganti nomor WhatsApp">Ganti</a></dd>
                    </div>
                    @if ($applicant->birth_date)
                        <div class="it">
                            <span class="ico"><x-applicant.icon name="calendar" /></span>
                            <dt>Usia anak per {{ ltrim($age['reference_date'], '0') }}</dt>
                            <dd>{{ preg_replace('/ \d+ hari$/', '', $age['formatted']) }}</dd>
                        </div>
                    @endif
                    <div class="it">
                        <span class="ico"><x-applicant.icon name="card" /></span>
                        <dt>NIK anak</dt>
                        <dd>{{ $nikDisplay }}</dd>
                    </div>
                </dl>
            </section>
        </div>

        @if ($user->password_is_initial)
            <p class="ap-notice">
                Anda masih memakai kata sandi awal. Supaya akun lebih aman,
                <a href="{{ route('applicant.password.change') }}">ganti kata sandi</a>.
                Pendaftaran tetap bisa dilanjutkan tanpa menggantinya.
            </p>
        @endif

        <div class="ap-panel">
            {{-- 3. Yang belum dan yang sudah --}}
            <section class="ap-parts" aria-label="Isian pendaftaran">
                <div>
                    @if ($isSubmitted)
                        <h2>Tahap pendaftaran</h2>
                        <p class="cap">Dari mengisi data sampai datang ke madrasah.</p>
                        <ol class="steps">
                            @foreach ($home['steps'] as $step)
                                <li @class(['done' => $step['status'] === 'done', 'now' => $step['status'] === 'current']) @if ($step['status'] === 'current') aria-current="step" @endif>
                                    <span class="mark" aria-hidden="true">@if ($step['status'] === 'done')<x-applicant.icon name="check" :stroke="3.6" />@else{{ $loop->iteration }}@endif</span>
                                    <span>
                                        <b>{{ $step['name'] }}</b>
                                        @if ($step['note'])<span class="d">{{ $step['note'] }}</span>@endif
                                    </span>
                                </li>
                            @endforeach
                        </ol>
                    @elseif ($todo === [])
                        <h2>Semua sudah terisi</h2>
                        <p class="cap">Tinggal diperiksa, lalu dikirim ke panitia.</p>
                        <ul class="todo">
                            <li class="nx">
                                <a href="{{ route('applicant.registration.review') }}">
                                    <span class="ico"><x-applicant.icon name="send" /></span>
                                    <span><b>Periksa dan kirim</b><span class="d">Panitia menerima setelah Anda mengirimnya.</span></span>
                                    <span class="act">Buka<x-applicant.icon name="arrow" :stroke="3" /></span>
                                </a>
                            </li>
                        </ul>
                    @else
                        <h2>Masih perlu diisi</h2>
                        <p class="cap">
                            @if ($canEdit)
                                Tinggal {{ count($todo) }} bagian lagi, lalu pendaftaran bisa dikirim.
                            @else
                                Isian terkunci sampai pendaftaran dibuka.
                            @endif
                        </p>
                        <ul class="todo">
                            @foreach ($todo as $part)
                                @php
                                    $isOpen = $canOpen($part) && $canEdit;
                                    $verb = $part['key'] === 'documents' ? 'Foto' : ($part['key'] === 'program' ? 'Pilih' : 'Isi');
                                @endphp
                                <li @class(['nx' => $part['current']])>
                                    <{{ $isOpen ? 'a' : 'div' }} @if ($isOpen) href="{{ $part['url'] }}" @endif>
                                        <span class="ico"><x-applicant.icon :name="$partIcons[$part['key']]" /></span>
                                        <span>
                                            <b>{{ $part['name'] }}</b>
                                            <span class="d">{{ $part['detail'] }}</span>
                                            @if ($part['key'] === 'documents' && $documents['required_count'] > 0)
                                                <span class="slot" aria-hidden="true">
                                                    @for ($slot = 1; $slot <= $documents['required_count']; $slot++)<i @class(['on' => $slot <= $documents['uploaded_count']])></i>@endfor
                                                </span>
                                            @endif
                                        </span>
                                        @if ($isOpen)
                                            <span class="act">{{ $verb }}{{ $part['current'] ? ' sekarang' : '' }}<x-applicant.icon name="arrow" :stroke="3" /></span>
                                        @endif
                                    </{{ $isOpen ? 'a' : 'div' }}>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>

                @if ($saved !== [])
                    <div>
                        <h2>{{ $isSubmitted ? 'Isian Anda' : 'Sudah tersimpan' }}</h2>
                        <p class="cap">
                            @if ($isSubmitted)
                                {{ $canEdit ? 'Masih bisa diubah.' : 'Sudah terkunci. Hubungi loket PTSP bila ada yang salah.' }}
                            @else
                                {{ $canEdit ? 'Masih bisa diubah sebelum dikirim.' : 'Tidak hilang meskipun pendaftaran ditutup.' }}
                            @endif
                        </p>
                        <ul class="ok">
                            @foreach ($saved as $part)
                                @php $link = $part['key'] === 'documents' ? 'Lihat' : 'Ubah'; @endphp
                                <li>
                                    <span class="tick"><x-applicant.icon name="check" :stroke="3.6" /></span>
                                    <span><b>{{ $part['name'] }}</b><span class="d">{{ $part['detail'] }}</span></span>
                                    @if ($canOpen($part))
                                        <a href="{{ $part['url'] }}" aria-label="{{ $link }} {{ $part['name'] }}">{{ $link }}</a>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                        @if ($isSubmitted)
                            <a class="more" href="{{ route('applicant.registration.review') }}">Lihat ringkasan pendaftaran</a>
                        @endif
                    </div>
                @endif
            </section>

            {{-- 4. Bukti pendaftaran dan penutup --}}
            <section class="ap-finish" aria-labelledby="bukti-pendaftaran">
                <div class="proof">
                    <div @class(['sheet', 'open' => $isSubmitted]) aria-hidden="true">
                        <i></i><i></i><i></i>
                        <div class="qr">
                            <x-applicant.qr-ornament />
                            <span class="lock"><x-applicant.icon :name="$isSubmitted ? 'check' : 'lock'" :stroke="$isSubmitted ? 3.4 : 2.2" /></span>
                        </div>
                    </div>
                    <div>
                        <h2 id="bukti-pendaftaran">Bukti pendaftaran Anda</h2>

                        @if ($isSubmitted)
                            <p>Cetak, lalu serahkan ke {{ $serviceDesk }}. Bukti ini menandakan pendaftaran sudah terkirim, bukan hasil seleksi.</p>
                            @if ($registration->registration_number)
                                <p class="number">Nomor pendaftaran <b>{{ $registration->registration_number }}</b></p>
                            @else
                                <p>Nomor pendaftaran muncul di sini setelah berkas diterima panitia.</p>
                            @endif
                            @if ($proofAction)
                                <div class="draft"><x-applicant.home-button :action="$proofAction" icon="printer" class="ln" /></div>
                            @endif
                        @else
                            <p>Bisa dibuat <b>setelah pendaftaran dikirim</b>. Cetak, lalu serahkan ke {{ $serviceDesk }}.</p>
                            @if ($registration)
                                <div class="draft">
                                    <p>Mau memeriksa isian di kertas? Cetakan ini bukan bukti resmi.</p>
                                    <x-applicant.home-button :action="['label' => 'Buat cetakan sementara', 'url' => route('applicant.registration.pdf.draft'), 'method' => 'POST']" icon="printer" class="ln" />
                                </div>
                            @endif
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
                            <details class="history">
                                <summary>Cetakan yang pernah dibuat ({{ $pdfVersions->count() }})</summary>
                                <ul>
                                    @foreach ($pdfVersions as $pdfVersion)
                                        <li>
                                            <span><b>{{ $pdfVersion->document_type->label() }} v{{ $pdfVersion->version_number }}</b>{{ $pdfStatusLabels[$pdfVersionStatuses[$pdfVersion->id]] ?? 'Tersimpan' }}</span>
                                            <a href="{{ route('applicant.registration.pdf.download', $pdfVersion) }}" aria-label="Unduh {{ $pdfVersion->document_type->label() }} v{{ $pdfVersion->version_number }}">Unduh</a>
                                        </li>
                                    @endforeach
                                </ul>
                            </details>
                        @endif
                    </div>
                </div>

                @if ($isGold && $home['action'])
                    <div class="end">
                        <div>
                            @if ($isSubmitted)
                                <strong>{{ $home['title'] }}</strong>
                                <p>Panitia menunggu ini dari Anda.</p>
                            @elseif ($todo === [])
                                <strong>Pendaftaran belum dikirim</strong>
                                <p>Semuanya sudah lengkap. Tinggal diperiksa, lalu dikirim.</p>
                            @else
                                <strong>Pendaftaran belum bisa dikirim</strong>
                                <p>Selesaikan {{ count($todo) }} bagian lagi. @if ($registration)<a href="{{ route('applicant.registration.review') }}">Lihat ringkasan isian</a>@endif</p>
                            @endif
                        </div>
                        <x-applicant.home-button :action="[...$home['action'], 'label' => $home['state'] === 'filling' ? $home['title'] : $home['action']['label']]" class="go" />
                    </div>
                @endif
            </section>
        </div>
    </div>
</x-layouts.applicant>
