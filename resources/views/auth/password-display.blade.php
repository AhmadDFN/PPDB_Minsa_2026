<x-layouts.app title="Kata Sandi Sementara - {{ \App\Models\SystemSetting::getInstitutionName() }}">
    <div class="min-h-[calc(100vh-16rem)] flex items-center justify-center py-10 px-4 sm:px-6 lg:px-8">
        <div class="w-full max-w-md">
            <!-- Header -->
            <div class="text-center mb-8">
                <div class="inline-flex items-center justify-center w-20 h-20 mb-3">
                    <img src="{{ asset('images/logo-minsatama.png') }}" alt="Logo MIN 1 Kota Madiun" class="w-full h-full object-contain drop-shadow-xs">
                </div>
                <h1 class="text-2xl font-extrabold text-[#F0F4F8] tracking-tight">Akun Anda Telah Aktif</h1>
                <p class="mt-2 text-sm text-[#8892A8]">
                    Berikut adalah kata sandi sementara Anda. Catat baik-baik.
                </p>
            </div>

            <!-- Flash alerts -->
            @if (session('success'))
                <div class="mb-5">
                    <x-ui.alert type="success" dismissible>{{ session('success') }}</x-ui.alert>
                </div>
            @endif

            @if (session('warning'))
                <div class="mb-5">
                    <x-ui.alert type="warning" dismissible>{{ session('warning') }}</x-ui.alert>
                </div>
            @endif

            <x-ui.card class="p-6 sm:p-8">
                <!-- Warning banner -->
                <div class="mb-6 rounded-xl bg-amber-500/10 border border-amber-500/30 px-4 py-3">
                    <div class="flex items-start gap-3">
                        <svg class="w-5 h-5 text-amber-400 flex-shrink-0 mt-0.5" fill="currentColor" viewBox="0 0 20 20">
                            <path fill-rule="evenodd" d="M8.485 2.495c.673-1.167 2.357-1.167 3.03 0l6.28 10.875c.673 1.167-.17 2.625-1.516 2.625H3.72c-1.347 0-2.189-1.458-1.515-2.625L8.485 2.495zM10 5a.75.75 0 01.75.75v3.5a.75.75 0 01-1.5 0v-3.5A.75.75 0 0110 5zm0 9a1 1 0 100-2 1 1 0 000 2z" clip-rule="evenodd"/>
                        </svg>
                        <p class="text-xs text-amber-300 leading-relaxed">
                            Kata sandi ini hanya ditampilkan <strong>satu kali</strong>. Refresh halaman akan menghapusnya. Jika Anda kehilangan kata sandi, gunakan fitur Lupa Kata Sandi.
                        </p>
                    </div>
                </div>

                <!-- Registration number -->
                @if (! empty($registrationNumber) && $registrationNumber !== '—')
                    <div class="mb-4 text-center">
                        <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-bold bg-[#0B6E3F]/15 text-[#0B6E3F] border border-[#0B6E3F]/30">
                            No. Pendaftaran: <strong class="ml-1 font-mono text-[#0B6E3F]">{{ $registrationNumber }}</strong>
                        </span>
                    </div>
                @endif

                <!-- Password display -->
                <div class="mb-6">
                    <label class="block text-sm font-medium text-[#F0F4F8] text-center mb-3">
                        Kata Sandi Sementara
                    </label>
                    <div class="relative">
                        <input
                            type="text"
                            id="initial-password"
                            readonly
                            value="{{ $password }}"
                            class="w-full text-center text-2xl font-mono tracking-wider py-4 px-4 pr-14 border rounded-xl bg-[#131829] text-[#F0F4F8] border-white/10 select-all"
                            autocomplete="off"
                            spellcheck="false"
                            aria-label="Kata sandi sementara"
                        />
                        <button
                            type="button"
                            id="btn-copy"
                            class="absolute right-3 top-1/2 -translate-y-1/2 p-2 rounded-lg text-[#8892A8] hover:text-[#0F7FA3] hover:bg-[#0F7FA3]/10 transition cursor-pointer"
                            aria-label="Salin kata sandi"
                            title="Salin"
                        >
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <rect x="9" y="9" width="13" height="13" rx="2"/>
                                <path d="M5 15H4a2 2 0 01-2-2V4a2 2 0 012-2h9a2 2 0 012 2v1"/>
                            </svg>
                        </button>
                    </div>
                    <p id="copy-feedback" class="mt-2 text-xs text-center text-[#0B6E3F] opacity-0 transition-opacity" role="status">
                        Kata sandi berhasil disalin
                    </p>
                </div>

                <!-- WhatsApp delivery status -->
                <div class="mb-6 text-center">
                    @if ($passwordDispatched)
                        <p class="text-xs text-[#0B6E3F]">
                            <svg class="inline w-4 h-4 mr-1" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/></svg>
                            Kata sandi juga dikirim via WhatsApp ke nomor Anda.
                        </p>
                    @else
                        <p class="text-xs text-amber-400">
                            <svg class="inline w-4 h-4 mr-1" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M8.485 2.495c.673-1.167 2.357-1.167 3.03 0l6.28 10.875c.673 1.167-.17 2.625-1.516 2.625H3.72c-1.347 0-2.189-1.458-1.515-2.625L8.485 2.495zM10 5a.75.75 0 01.75.75v3.5a.75.75 0 01-1.5 0v-3.5A.75.75 0 0110 5zm0 9a1 1 0 100-2 1 1 0 000 2z" clip-rule="evenodd"/></svg>
                            Pengiriman WhatsApp belum dipastikan. Catat kata sandi di atas.
                        </p>
                    @endif
                </div>

                <!-- Acknowledge button -->
                <form method="POST" action="{{ route('activation.password_acknowledge') }}">
                    @csrf
                    <x-ui.button type="submit" variant="primary" class="w-full justify-center py-3 text-base font-semibold">
                        Saya Sudah Mencatat, Lanjut ke Login
                    </x-ui.button>
                </form>

                @if (! $passwordDispatched)
                    <div class="mt-6 pt-6 border-t border-white/10 text-center">
                        <p class="text-sm text-[#8892A8]">Pengiriman kata sandi belum terkonfirmasi. Jangan meminta pengiriman ulang dari tautan ini. Hubungi PTSP untuk bantuan aktivasi.</p>
                    </div>
                @endif
            </x-ui.card>

            <div class="mt-6 text-center">
                <p class="text-xs text-[#4A5378]">
                    Gunakan NIK sebagai nama pengguna saat login.
                </p>
            </div>
        </div>
    </div>

    <script>
        document.getElementById('btn-copy')?.addEventListener('click', async () => {
            const input = document.getElementById('initial-password');
            const feedback = document.getElementById('copy-feedback');
            try {
                input.select();
                await navigator.clipboard.writeText(input.value);
                feedback.style.opacity = '1';
                setTimeout(() => { feedback.style.opacity = '0'; }, 2000);
            } catch (e) {
                input.select();
                document.execCommand('copy');
                feedback.style.opacity = '1';
                setTimeout(() => { feedback.style.opacity = '0'; }, 2000);
            }
        });
    </script>
</x-layouts.app>
