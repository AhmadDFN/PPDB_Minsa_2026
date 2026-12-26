<x-layouts.app title="Aktivasi Akun melalui PTSP">
    <div class="min-h-[calc(100vh-16rem)] flex items-center justify-center px-4 py-10">
        <x-ui.card class="w-full max-w-lg p-6 sm:p-8">
            <h1 class="text-2xl font-bold text-ink">Buat Kata Sandi</h1>
            <p class="mt-2 text-sm text-text-secondary">Tautan bantuan PTSP berlaku 10 menit dan hanya dapat digunakan sekali. Pilih jenis kata sandi secara pribadi; petugas tidak dapat melihatnya.</p>

            <form method="POST" action="{{ route('ptsp.activation.redeem') }}" id="ptsp-activation-form" class="mt-6 space-y-5">
                @csrf
                <input type="hidden" name="token" id="ptsp-token" value="" />

                <div id="ptsp-manual-group" class="hidden">
                    <x-forms.input name="manual_code" label="Kode Aktivasi Manual" type="text" help="Masukkan 12 karakter kode yang diberikan petugas." />
                </div>

                {{-- AUTH-15: guardian can choose auto-generated or custom password --}}
                <div class="space-y-3">
                    <label class="block text-sm font-medium text-text-primary">Pilih Jenis Kata Sandi</label>
                    <label class="flex items-start gap-3 cursor-pointer rounded-lg border border-ink/10 bg-surface p-3 transition hover:border-primary-600/50">
                        <input type="radio" name="password_choice" value="auto" class="mt-0.5 text-primary-600 focus:ring-primary-600/30" onchange="togglePasswordChoice()" />
                        <div>
                            <span class="block text-sm font-medium text-text-primary">Otomatis (disarankan)</span>
                            <span class="block text-xs text-text-secondary">Sistem membuat kata sandi aman untuk Anda. Ditampilkan satu kali setelah aktivasi.</span>
                        </div>
                    </label>
                    <label class="flex items-start gap-3 cursor-pointer rounded-lg border border-ink/10 bg-surface p-3 transition hover:border-primary-600/50">
                        <input type="radio" name="password_choice" value="custom" class="mt-0.5 text-primary-600 focus:ring-primary-600/30" onchange="togglePasswordChoice()" checked />
                        <div>
                            <span class="block text-sm font-medium text-text-primary">Buat Sendiri</span>
                            <span class="block text-xs text-text-secondary">Masukkan kata sandi pribadi minimal 12 karakter.</span>
                        </div>
                    </label>
                </div>

                <div id="ptsp-password-group" class="space-y-5">
                    <x-forms.input name="password" label="Kata Sandi Baru" type="password" help="Minimal 12 karakter." />
                    <x-forms.input name="password_confirmation" label="Konfirmasi Kata Sandi" type="password" />
                </div>

                <x-ui.button type="submit" variant="accent" class="w-full justify-center">Aktifkan Akun</x-ui.button>
            </form>
        </x-ui.card>
    </div>

    @push('scripts')
    <script>
        (function () {
            var fragment = window.location.hash.replace(/^#/, '');
            var tokenInput = document.getElementById('ptsp-token');

            if (fragment && /^[a-f0-9]{64}$/.test(fragment)) {
                tokenInput.value = fragment;
                // Clear the fragment from the address bar so the secret does not
                // linger in browser history or shoulder-surfing view (AUTH-14).
                history.replaceState(null, '', window.location.pathname + window.location.search);
            } else {
                // No link token present — reveal the manual activation code field.
                document.getElementById('ptsp-manual-group').classList.remove('hidden');
            }

            // AUTH-15: toggle password fields based on choice
            window.togglePasswordChoice = function () {
                var isAuto = document.querySelector('input[name="password_choice"]:checked')?.value === 'auto';
                var group = document.getElementById('ptsp-password-group');
                group.style.display = isAuto ? 'none' : '';
                // Clear password fields when switching to auto to avoid stale values
                if (isAuto) {
                    group.querySelectorAll('input').forEach(function (el) { el.value = ''; });
                }
            };
        })();
    </script>
    @endpush
</x-layouts.app>
