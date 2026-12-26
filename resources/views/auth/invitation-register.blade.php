<x-layouts.app title="Pendaftaran Jalur Undangan — {{ \App\Models\SystemSetting::getInstitutionName() }}">
    <div class="min-h-[calc(100vh-16rem)] flex items-center justify-center py-10 px-4 sm:px-6 lg:px-8">
        <div class="w-full max-w-xl">
            <div class="text-center mb-8">
                <div class="inline-flex items-center justify-center w-20 h-20 mb-4 rounded-2xl bg-ink/5 border border-ink/10 p-2">
                    <img src="{{ asset('images/logo-minsatama.png') }}" alt="Logo MIN 1 Kota Madiun" class="w-full h-full object-contain" width="64" height="64">
                </div>
                <h1 class="text-2xl sm:text-3xl font-extrabold text-ink tracking-tight">Pendaftaran Jalur Undangan</h1>
                <p class="mt-2 text-sm text-text-secondary">{{ \App\Models\SystemSetting::getInstitutionName() }}</p>
            </div>

            <x-ui.card class="p-6 sm:p-8">
                <form method="POST" action="{{ route('invitation.register.store') }}" class="space-y-5" novalidate data-registration-form>
                    @csrf
                    <div>
                        <label for="invitation_code" class="block text-sm font-medium text-text-primary mb-1.5">Kode Undangan</label>
                        <input
                            type="text"
                            name="invitation_code"
                            id="invitation_code"
                            maxlength="40"
                            required
                            autocomplete="off"
                            autocapitalize="characters"
                            spellcheck="false"
                            aria-describedby="invitation-help"
                            placeholder="32 huruf dan angka pada undangan"
                            class="w-full rounded-lg px-4 py-2.5 text-sm transition focus:outline-none {{ $errors->has('invitation_code') ? 'border-red-500/60 text-red-300 placeholder-red-400/70 focus:border-red-500 focus:ring-2 focus:ring-red-500/20 bg-red-500/10' : 'border-ink/10 text-text-primary placeholder-text-muted focus:border-primary-600 focus:ring-2 focus:ring-primary-600/30 bg-surface' }}"
                        >
                        <x-forms.error name="invitation_code" />
                        <p id="invitation-help" class="mt-1 text-xs text-text-muted">Terisi otomatis bila Anda memindai kode QR pada undangan. Satu undangan hanya untuk satu anak.</p>
                    </div>

                    <div id="invitation-status" role="status" aria-live="polite" class="rounded-xl border border-amber-500/30 bg-amber-500/10 p-4 text-sm text-amber-300" hidden></div>

                    <div id="invitation-fields" class="space-y-5">
                        @include('auth.partials.registration-fields')
                    </div>
                </form>
                @include('auth.partials.registration-submit-script')

                <div class="mt-6 pt-6 border-t border-ink/10 text-center">
                    <p class="text-sm text-text-secondary">Sudah pernah mendaftar?
                        <a href="{{ route('login') }}" class="font-semibold text-emerald-400 hover:text-emerald-300 underline underline-offset-2">Masuk di sini</a>
                    </p>
                </div>
            </x-ui.card>
        </div>
    </div>

    <script>
        (function () {
            // The code lives only in this tab, so a form error does not force another QR scan.
            const storageKey = 'ppdbm-undangan';
            const field = document.getElementById('invitation_code');
            const status = document.getElementById('invitation-status');
            const fields = document.getElementById('invitation-fields');
            let latest = 0;

            const showStatus = (...lines) => {
                status.replaceChildren(...lines.map((text, index) => {
                    const line = document.createElement('p');
                    line.textContent = text;
                    line.className = index === 0 ? 'font-semibold' : 'mt-1';
                    return line;
                }));
                status.hidden = lines.length === 0;
            };

            const check = async () => {
                const code = field.value.replace(/[^0-9A-Fa-f]/g, '').toUpperCase();
                const request = ++latest;
                fields.hidden = true;
                if (code.length !== 32) {
                    showStatus('Masukkan kode undangan untuk melihat jadwal dan membuka formulir.');
                    return;
                }
                showStatus('Memeriksa undangan…');
                try {
                    const response = await fetch(@js(route('invitation.check')), {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                        },
                        body: JSON.stringify({ invitation_code: code }),
                    });
                    const result = await response.json();
                    if (request !== latest) return;
                    if (response.status === 422) {
                        showStatus(result.message, 'Jika akun sudah aktif, silakan masuk. Jika belum, hubungi sekolah pemberi undangan.');
                        return;
                    }
                    if (!response.ok) throw new Error(String(response.status));

                    sessionStorage.setItem(storageKey, code);
                    const schedule = `Jadwal Jalur Undangan: ${result.starts_at} sampai ${result.ends_at}.`;
                    if (result.open) {
                        showStatus(`Undangan berlaku untuk tahun pelajaran ${result.academic_year}.`, schedule, 'Kirim formulir dan semua berkas sebelum jadwal berakhir.');
                        fields.hidden = false;
                    } else {
                        showStatus(result.not_started ? 'Pendaftaran Jalur Undangan belum dibuka.' : 'Pendaftaran Jalur Undangan sudah ditutup.', schedule);
                    }
                } catch (error) {
                    if (request !== latest) return;
                    showStatus('Undangan belum dapat diperiksa.', 'Periksa sambungan internet, lalu muat ulang halaman ini.');
                }
            };

            const readFragment = () => {
                const match = /^#undangan=([0-9A-Fa-f]{32})$/.exec(window.location.hash);
                if (window.location.hash.startsWith('#undangan=')) {
                    window.history.replaceState(null, '', window.location.pathname);
                }
                if (match) field.value = match[1].toUpperCase();
                return match !== null;
            };

            window.addEventListener('hashchange', () => { if (readFragment()) check(); });
            field.addEventListener('input', check);
            if (!readFragment()) field.value = sessionStorage.getItem(storageKey) ?? '';
            check();
        })();
    </script>
</x-layouts.app>
