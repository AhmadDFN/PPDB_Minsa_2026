<x-layouts.app title="Verifikasi OTP Pemulihan - PPDBM MIN 1 Kota Madiun">
    <div class="min-h-[calc(100vh-16rem)] flex items-center justify-center py-10 px-4 sm:px-6 lg:px-8">
        <div class="w-full max-w-md">
            <!-- Header -->
            <div class="text-center mb-8">
                <div class="inline-flex items-center justify-center w-16 h-16 rounded-2xl bg-[#0F7FA3]/15 text-[#0F7FA3] border border-[#0F7FA3]/30 mb-4">
                    <svg class="w-8 h-8 text-[#0F7FA3]" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 18h.01M8 21h8a2 2 0 002-2V5a2 2 0 00-2-2H8a2 2 0 00-2 2v14a2 2 0 002 2z" />
                    </svg>
                </div>
                <h1 class="text-2xl font-extrabold text-[#F0F4F8] tracking-tight">Verifikasi OTP Pemulihan</h1>
                <p class="mt-2 text-sm text-[#8892A8]">
                    Masukkan 6 digit kode OTP pemulihan yang telah dikirimkan ke nomor WhatsApp terdaftar
                    @if ($maskedPhone)
                        : <strong class="text-[#F0F4F8]">{{ $maskedPhone }}</strong>
                    @endif
                </p>
            </div>

            <!-- Alerts -->
            @if (session('success'))
                <div class="mb-5">
                    <x-ui.alert type="success" dismissible>{{ session('success') }}</x-ui.alert>
                </div>
            @endif

            @if (session('info'))
                <div class="mb-5">
                    <x-ui.alert type="info" dismissible>{{ session('info') }}</x-ui.alert>
                </div>
            @endif

            @if (session('error'))
                <div class="mb-5">
                    <x-ui.alert type="danger" dismissible>{{ session('error') }}</x-ui.alert>
                </div>
            @endif

            <x-ui.card class="reveal p-6 sm:p-8">
                <form method="POST" action="{{ route('password.reset.verify') }}" class="space-y-6" novalidate>
                    @csrf

                    <div>
                        <label for="otp" class="block text-sm font-medium text-[#F0F4F8] text-center mb-2">
                            Kode OTP Pemulihan (6 Digit)
                        </label>
                        <input
                            type="text"
                            name="otp"
                            id="otp"
                            maxlength="6"
                            pattern="[0-9]*"
                            inputmode="numeric"
                            autocomplete="one-time-code"
                            placeholder="······"
                            required
                            autofocus
                            class="w-full text-center text-3xl font-mono tracking-[0.5em] py-3 px-4 border rounded-xl transition focus:outline-none focus:ring-2 bg-[#131829] text-[#F0F4F8] placeholder-[#4A5378] {{ $errors->has('otp') ? 'border-red-500/60 bg-red-500/10 text-red-300 focus:border-red-500 focus:ring-red-500/20' : 'border-white/10 focus:border-[#0F7FA3] focus:ring-[#0F7FA3]/30' }}"
                        />
                        <x-forms.error name="otp" />
                        <p class="mt-2 text-xs text-[#4A5378] text-center">
                            Kode OTP berlaku selama 5 menit.
                        </p>
                    </div>

                    <x-ui.button type="submit" variant="primary" class="w-full justify-center py-3 text-base font-semibold">
                        Verifikasi & Lanjut Ubah Kata Sandi &rarr;
                    </x-ui.button>
                </form>

                <div class="mt-6 pt-6 border-t border-white/10 text-center">
                    <p class="text-xs text-[#4A5378] mb-2">Belum menerima kode OTP pemulihan?</p>
                    <form method="POST" action="{{ route('password.reset.resend') }}">
                        @csrf
                        <button
                            type="submit"
                            class="text-sm font-semibold text-[#0F7FA3] hover:text-[#0F7FA3]/80 hover:underline transition"
                        >
                            Kirim Ulang Kode OTP
                        </button>
                    </form>
                </div>

                <div class="mt-4 text-center">
                    <a href="{{ route('password.request') }}" class="text-xs text-[#8892A8] hover:text-[#0F7FA3] underline">
                        &larr; Ubah NIK calon siswa
                    </a>
                </div>
            </x-ui.card>
        </div>
    </div>
</x-layouts.app>
