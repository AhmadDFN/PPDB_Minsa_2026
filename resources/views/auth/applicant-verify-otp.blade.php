<x-layouts.app title="Verifikasi Kode OTP - {{ \App\Models\SystemSetting::getInstitutionName() }}">
    <div class="min-h-[calc(100vh-16rem)] flex items-center justify-center py-10 px-4 sm:px-6 lg:px-8">
        <div class="w-full max-w-md">
            <!-- Header -->
            <div class="text-center mb-8">
                <div class="inline-flex items-center justify-center w-20 h-20 mb-3">
                    <img src="{{ asset('images/logo-minsatama.png') }}" alt="Logo MIN 1 Kota Madiun" class="w-full h-full object-contain drop-shadow-xs">
                </div>
                <h1 class="text-2xl font-extrabold text-[#F0F4F8] tracking-tight">Verifikasi Nomor WhatsApp</h1>
                <p class="mt-2 text-sm text-[#8892A8]">
                    Masukkan 6 digit kode OTP yang dikirimkan ke nomor WhatsApp:
                </p>
                <div class="mt-2 flex flex-wrap items-center justify-center gap-2">
                    <span class="inline-flex items-center px-3 py-1 rounded-full text-sm font-semibold bg-[#0F7FA3]/15 text-[#0F7FA3] border border-[#0F7FA3]/30">
                        {{ $maskedPhone ?? '08**********' }}
                    </span>
                    @if (! empty($registrationNumber) && $registrationNumber !== '—')
                        <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-bold bg-[#0B6E3F]/15 text-[#0B6E3F] border border-[#0B6E3F]/30">
                            No. Pendaftaran: <strong class="ml-1 font-mono text-[#0B6E3F]">{{ $registrationNumber }}</strong>
                        </span>
                    @endif
                </div>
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

            @if (session('error'))
                <div class="mb-5">
                    <x-ui.alert type="danger" dismissible>{{ session('error') }}</x-ui.alert>
                </div>
            @endif

            <x-ui.card class="p-6 sm:p-8">
                <form method="POST" action="{{ route('activation.verify') }}" class="space-y-6" novalidate>
                    @csrf

                    <div>
                        <label for="otp" class="block text-sm font-medium text-[#F0F4F8] text-center mb-2">
                            Kode Verifikasi (OTP)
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
                            Kode berlaku selama 5 menit. Jangan berikan kode ini kepada siapapun.
                        </p>
                    </div>

                    <x-ui.button type="submit" variant="primary" class="w-full justify-center py-3 text-base font-semibold">
                        Verifikasi Kode OTP
                    </x-ui.button>
                </form>

                <!-- Resend OTP Section -->
                <div class="mt-6 pt-6 border-t border-white/10 text-center">
                    <p class="text-xs text-[#4A5378] mb-2">Pesan WhatsApp mungkin tidak langsung tiba. Periksa nomor di atas dan tunggu sebelum meminta kode baru.</p>
                    <form method="POST" action="{{ route('activation.resend') }}">
                        @csrf
                        <button
                            type="submit"
                            id="btn-resend"
                            class="text-sm font-semibold text-[#0F7FA3] hover:text-[#0F7FA3]/80 hover:underline transition cursor-pointer"
                        >
                            Coba Kirim Ulang OTP
                        </button>
                    </form>
                </div>

                <div class="mt-4 text-center">
                    <a href="{{ route('register') }}" class="text-xs text-[#8892A8] hover:text-[#0F7FA3] underline font-medium">
                        &larr; Nomor salah? Kembali ke Formulir Pendaftaran
                    </a>
                </div>
            </x-ui.card>
        </div>
    </div>
</x-layouts.app>
