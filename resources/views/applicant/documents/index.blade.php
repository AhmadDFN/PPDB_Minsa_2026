<x-layouts.applicant title="Dokumen Persyaratan">
    <x-applicant.form-page :step="6" heading="Berkas persyaratan" lead="Satu kotak untuk satu berkas. Pilih filenya, lalu tekan Unggah.">
        @if (! $registration)
            <x-ui.card class="p-8 text-center border-accent-500/30 bg-accent-500/10">
                <h2 class="text-lg font-bold text-text-primary">Pilih Program Terlebih Dahulu</h2>
                <p class="text-sm text-text-secondary max-w-xl mx-auto mt-2">
                    Persyaratan dokumen tersedia setelah Anda memilih program pada periode pendaftaran aktif.
                </p>
                <a href="{{ route('applicant.program.edit') }}" class="btn btn-primary inline-flex mt-5">Pilih Program</a>
            </x-ui.card>
        @elseif ($requirements->isEmpty())
            <x-ui.card class="p-8 text-center border-accent-500/30 bg-accent-500/10">
                <h2 class="text-lg font-bold text-text-primary">Persyaratan Belum Tersedia</h2>
                <p class="text-sm text-text-secondary max-w-xl mx-auto mt-2">
                    Persyaratan dokumen untuk periode ini belum dikonfigurasi. Silakan hubungi panitia {{ \App\Models\SystemSetting::getShortName() }}.
                </p>
            </x-ui.card>
        @else
            <x-ui.card class="p-5 sm:p-6 border-primary-500/30 bg-primary-500/10">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    <div>
                        <h2 class="font-bold text-text-primary">{{ $registration->admissionPeriod?->name }}</h2>
                        <p class="text-xs text-text-secondary mt-1">
                            Kelengkapan dokumen wajib:
                            <strong>{{ $completeness['uploaded_count'] }} / {{ $completeness['required_count'] }}</strong>
                        </p>
                    </div>
                    <span class="text-xl font-extrabold {{ $completeness['is_complete'] ? 'text-secondary-400' : 'text-primary-400' }}">
                        {{ $completeness['percentage'] }}%
                    </span>
                </div>
                <div class="w-full bg-ink/10 rounded-full h-2.5 overflow-hidden mt-4">
                    <div class="h-full rounded-full {{ $completeness['is_complete'] ? 'bg-secondary-500' : 'bg-primary-600' }}" style="width: {{ $completeness['percentage'] }}%"></div>
                </div>
            </x-ui.card>

            <div class="space-y-5">
                @foreach ($requirements as $requirement)
                    @php
                        $document = $documents->get($requirement->id);
                        $effectiveMaxSizeKb = min($globalMaxSizeKb, (int) $requirement->max_size_kb);
                        $maxSizeText = $effectiveMaxSizeKb >= 1024 ? round($effectiveMaxSizeKb / 1024, 1).' MB' : $effectiveMaxSizeKb.' KB';
                        $isPhoto = $requirement->isApplicantPhoto();
                        $fileHint = $isPhoto ? 'Pastikan wajah anak terlihat jelas.' : 'Pastikan tulisannya terbaca.';
                        $isPrestasiRecommendation = $registration
                            && $registration->pathway === 'prestasi'
                            && strtoupper((string) $requirement->code) === 'SURAT_REKOMENDASI_PRESTASI';
                    @endphp

                    <x-ui.card id="berkas-{{ $requirement->id }}" class="p-5 sm:p-6 border-ink/10 scroll-mt-28">
                        <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-3">
                            <div>
                                <div class="flex items-center gap-2 flex-wrap">
                                    <h2 class="text-base font-bold text-text-primary">{{ $requirement->name }}</h2>
                                    @if ($requirement->is_required)
                                        <span class="inline-flex px-2 py-0.5 rounded-full text-[10px] font-bold bg-red-500/10 text-red-400">Wajib</span>
                                    @else
                                        <span class="inline-flex px-2 py-0.5 rounded-full text-[10px] font-bold bg-ink/5 text-text-secondary">Opsional</span>
                                    @endif
                                </div>
                                @if ($requirement->description)
                                    <p class="text-sm text-text-secondary mt-1">{{ $requirement->description }}</p>
                                @endif
                                @if ($isPhoto)
                                    <div class="mt-3 rounded-lg border border-accent-500/30 bg-accent-500/10 p-3 text-sm text-text-primary">
                                        <p class="font-semibold">Ketentuan foto</p>
                                        <ul class="mt-1 list-disc pl-4 space-y-1">
                                            <li>Foto anak sendiri, bukan foto bersama atau foto orang lain.</li>
                                            <li>Foto formal, wajah terlihat jelas.</li>
                                            <li>Pakaian bebas, yang penting rapi.</li>
                                        </ul>
                                    </div>
                                @endif
                                <p class="text-xs text-text-secondary mt-2">
                                    Format: {{ str_replace(['application/pdf', 'image/jpeg', 'image/png', ','], ['PDF', 'JPG/JPEG', 'PNG', ', '], $requirement->allowed_mimes) }}
                                    &bull; <span id="max-size-{{ $requirement->id }}">{{ $maxSizeText }}</span>
                                    @if ($requirement->is_required)
                                        <span class="text-red-400 text-xs ml-2">* Wajib sesuai format</span>
                                    @endif
                                </p>
                            </div>

                            @if ($document)
                                @php($verificationStatus = $document->verification_status)
                                <span class="ap-badge inline-flex shrink-0 px-2.5 py-1 rounded-full text-xs font-bold {{ $verificationStatus?->value === 'APPROVED' ? 'bg-secondary-500/15 text-secondary-300' : ($verificationStatus?->value === 'REVISION_REQUIRED' || $verificationStatus?->value === 'REJECTED' ? 'bg-red-500/15 text-red-300' : 'bg-accent-500/15 text-accent-300') }}">
                                    {{ $verificationStatus?->label() ?? 'Menunggu Verifikasi' }}
                                </span>
                            @else
                                <span class="ap-badge inline-flex shrink-0 px-2.5 py-1 rounded-full text-xs font-bold {{ $requirement->is_required ? 'bg-accent-500/15 text-accent-300' : 'bg-ink/5 text-text-secondary' }}">
                                    {{ $requirement->is_required ? 'Belum Diunggah' : 'Belum Ada' }}
                                </span>
                            @endif
                        </div>

                        @if ($document)
                            <div class="mt-4 p-4 rounded-xl bg-ink/5 border border-ink/10">
                                <p class="text-sm font-semibold text-text-primary break-all">{{ $document->original_name }}</p>
                                <p class="text-xs text-text-secondary mt-1">
                                    {{ number_format($document->file_size_bytes / 1024, 1) }} KB
                                    &bull; Diunggah {{ $document->uploaded_at?->format('d-m-Y H:i') }}
                                </p>
                                @if ($document->verification_reason)
                                    <p class="mt-2 text-xs text-red-400 bg-red-500/10 border border-red-500/20 rounded-lg px-3 py-2">
                                        Catatan verifikator: {{ $document->verification_reason }}
                                    </p>
                                @endif
                                <div class="flex flex-wrap gap-3 mt-3">
                                    <a href="{{ route('applicant.documents.preview', $document->id) }}" target="_blank" rel="noopener" class="text-xs font-semibold text-primary-400 hover:underline">Pratinjau</a>
                                    <a href="{{ route('applicant.documents.download', $document->id) }}" class="text-xs font-semibold text-primary-400 hover:underline">Unduh</a>
                                </div>
                            </div>
                        @endif

                        @if ($canEdit)
                            <form
                                method="POST"
                                action="{{ route('applicant.documents.upload', $requirement->id) }}"
                                enctype="multipart/form-data"
                                class="mt-4 space-y-3"
                                data-busy="Mengunggah {{ $requirement->name }}…"
                            >
                                @csrf
                                @if ($registration?->isSubmitted())
                                    <input type="hidden" name="registration_id" value="{{ old('registration_id', $registration->id) }}">
                                    <input type="hidden" name="expected_data_revision" value="{{ old('expected_data_revision', $registration->data_revision) }}">
                                @endif
                                @if ($isPrestasiRecommendation)
                                    <div>
                                        <label for="recommendation-source-{{ $requirement->id }}" class="block text-xs font-semibold text-text-primary">
                                            Sumber surat rekomendasi <span class="text-red-400">*</span>
                                        </label>
                                        <select
                                            id="recommendation-source-{{ $requirement->id }}"
                                            name="recommendation_source"
                                            class="form-input w-full"
                                            required
                                        >
                                            <option value="">Pilih sumber rekomendasi</option>
                                            <option value="tk_ra_paud_asal" @selected(old('recommendation_source', $registration?->recommendation_source) === 'tk_ra_paud_asal')>TK/RA/PAUD Asal</option>
                                            <option value="min_1_kota_madiun" @selected(old('recommendation_source', $registration?->recommendation_source) === 'min_1_kota_madiun')>MIN 1 Kota Madiun</option>
                                        </select>
                                        <p class="text-xs text-text-secondary">Pilih lembaga yang menerbitkan surat rekomendasi.</p>
                                    </div>
                                @endif
                                <label for="document-file-{{ $requirement->id }}" class="block text-xs font-semibold text-text-primary">
                                    {{ $document ? 'Pilih berkas pengganti' : 'Pilih berkas' }}
                                    @if ($requirement->is_required && ! $document)
                                        <span class="text-red-400">*</span>
                                    @endif
                                </label>
                                <input
                                    id="document-file-{{ $requirement->id }}"
                                    class="document-upload-input block w-full text-sm text-text-primary file:mr-3 file:rounded-lg file:border-0 file:bg-primary-500/10 file:px-4 file:py-2 file:text-xs file:font-semibold file:text-primary-300 hover:file:bg-primary-500/15"
                                    type="file"
                                    name="file"
                                    accept="{{ $requirement->allowed_mimes }}"
                                    data-max-size-kb="{{ $effectiveMaxSizeKb }}"
                                    data-max-size-text="{{ $maxSizeText }}"
                                    data-hint="{{ $fileHint }}"
                                    @if ($requirement->is_required && ! $document) required @endif
                                >
                                <p class="document-upload-feedback text-xs text-text-secondary">
                                    Ukuran paling besar {{ $maxSizeText }}. {{ $fileHint }}
                                </p>

                                @if ($document)
                                    <label for="document-reason-{{ $requirement->id }}" class="block text-xs font-semibold text-text-primary">Alasan penggantian (opsional)</label>
                                    <input
                                        id="document-reason-{{ $requirement->id }}"
                                        type="text"
                                        name="reason"
                                        maxlength="255"
                                        class="form-input w-full"
                                        placeholder="Contoh: memperbarui hasil pindai"
                                    >
                                @endif

                                <button type="submit" class="btn btn-primary inline-flex">
                                    {{ $document ? 'Ganti Dokumen' : 'Unggah Dokumen' }}
                                </button>
                            </form>
                        @else
                            <p class="mt-4 rounded-lg border border-accent-500/30 bg-accent-500/10 p-3 text-xs text-accent-300">
                                Perubahan dokumen terkunci karena periode pendaftaran tidak sedang dibuka.
                            </p>
                        @endif

                        @if ($document && $document->revisions->isNotEmpty())
                            <details class="mt-5 border-t border-ink/10 pt-4">
                                <summary class="cursor-pointer text-xs font-semibold text-text-primary">
                                    Riwayat penggantian ({{ $document->revisions->count() }})
                                </summary>
                                <ol class="mt-3 space-y-3">
                                    @foreach ($document->revisions as $revision)
                                        <li class="rounded-lg border border-ink/10 p-3">
                                            <p class="text-xs font-semibold text-text-primary break-all">{{ $revision->original_name }}</p>
                                            <p class="text-[11px] text-text-secondary mt-1">
                                                Revisi {{ $revision->revision_number }}
                                                &bull; {{ $revision->replaced_at?->format('d-m-Y H:i') }}
                                                &bull; {{ $revision->reason }}
                                            </p>
                                            <div class="flex gap-3 mt-2">
                                                <a href="{{ route('applicant.documents.revisions.preview', [$document->id, $revision->id]) }}" target="_blank" rel="noopener" class="text-xs font-semibold text-primary-400 hover:underline">Pratinjau</a>
                                                <a href="{{ route('applicant.documents.revisions.download', [$document->id, $revision->id]) }}" class="text-xs font-semibold text-primary-400 hover:underline">Unduh</a>
                                            </div>
                                        </li>
                                    @endforeach
                                </ol>
                            </details>
                        @endif
                    </x-ui.card>
                @endforeach
            </div>
        @endif

        @if ($registration && $requirements->isNotEmpty())
            @php($left = $completeness['required_count'] - $completeness['uploaded_count'])
            <div class="ap-end">
                <p>
                    <b>{{ $completeness['is_complete'] ? 'Semua berkas wajib sudah masuk' : ($left > 0 ? "Masih ada {$left} berkas wajib" : 'Berkas belum lengkap') }}</b>
                    {{ $completeness['is_complete'] ? 'Tinggal periksa isian, lalu kirim ke panitia.' : 'Boleh dilanjutkan nanti. Yang sudah diunggah tetap tersimpan.' }}
                </p>
                <div class="ap-actions">
                    <a href="{{ route('applicant.registration.review') }}" class="{{ $completeness['is_complete'] ? 'go' : 'keep' }}">Periksa dan kirim</a>
                </div>
            </div>
        @endif
    </x-applicant.form-page>

    <script>
        document.querySelectorAll('.document-upload-input').forEach((input) => {
            const status = document.createElement('p');
            status.setAttribute('role', 'status');
            const preview = document.createElement('img');
            preview.alt = 'Pratinjau berkas yang dipilih';
            preview.style.cssText = 'max-width:100%;max-height:220px;object-fit:contain';
            preview.hidden = true;
            input.after(preview, status);
            const submit = input.form.querySelector('button[type="submit"]');
            input.form.addEventListener('submit', (event) => {
                if (event.defaultPrevented) return;
                if (submit.disabled) return event.preventDefault();
                submit.disabled = true;
                status.textContent = 'Mengunggah dan memeriksa berkas… Tunggu konfirmasi sebelum menutup halaman.';
            });
            window.addEventListener('pageshow', () => {
                if (submit.disabled) { submit.disabled = false; status.textContent = ''; }
            });
            input.addEventListener('change', () => {
                if (preview.src) URL.revokeObjectURL(preview.src);
                preview.hidden = true;
                preview.removeAttribute('src');
                status.textContent = '';
                const feedback = input.parentElement.querySelector('.document-upload-feedback');
                const file = input.files[0];
                const maxBytes = Number(input.dataset.maxSizeKb) * 1024;

                if (file && file.size > maxBytes) {
                    feedback.textContent = `File ini terlalu besar. Paling besar ${input.dataset.maxSizeText}.`;
                    feedback.classList.add('text-red-400');
                    input.setCustomValidity('Ukuran file melebihi batas yang ditentukan.');
                } else {
                    feedback.textContent = `Ukuran paling besar ${input.dataset.maxSizeText}. ${input.dataset.hint}`;
                    feedback.classList.remove('text-red-400');
                    input.setCustomValidity('');
                    if (!file) return;
                    if (['image/jpeg', 'image/png'].includes(file.type)) {
                        preview.onload = () => {
                            preview.hidden = false;
                            const {naturalWidth: w, naturalHeight: h} = preview;
                            status.textContent = `${w} × ${h} piksel. ` + (w*h > 20000000
                                ? 'Maksimal 20 megapiksel. Perkecil gambar dahulu.'
                                : Math.min(w,h) < 480 ? `Resolusi rendah. ${input.dataset.hint}` : 'Periksa ketajaman dan tepi gambar.');
                        };
                        preview.onerror = () => { status.textContent = 'Pratinjau gagal. Periksa kembali gambar.'; };
                        preview.src = URL.createObjectURL(file);
                    } else {
                        status.textContent = 'Pratinjau hanya untuk gambar. Periksa berkas sebelum mengunggah.';
                    }
                }
            });
        });
    </script>
</x-layouts.applicant>
