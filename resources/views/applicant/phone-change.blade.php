<x-layouts.applicant title="Ganti Nomor Telepon — PPDBM MIN 1 Kota Madiun">
    <div class="max-w-2xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
        <div class="text-center">
            <h1 class="text-2xl font-extrabold text-[#F0F4F8] tracking-tight">Ganti Nomor Telepon</h1>
            <p class="mt-2 text-sm text-[#8892A8]">
                Nomor saat ini: <span class="font-mono font-bold text-[#F0F4F8]">{{ $maskedPhone }}</span>
            </p>
        </div>

        @if (session('success'))
            <div class="mb-4"><x-ui.alert type="success" dismissible>{{ session('success') }}</x-ui.alert></div>
        @endif
        @if (session('error'))
            <div class="mb-4"><x-ui.alert type="danger" dismissible>{{ session('error') }}</x-ui.alert></div>
        @endif

        @if ($stage === 'initiate')
            <x-ui.card class="p-6 sm:p-8">
                <form method="POST" action="{{ route('applicant.phone_change.initiate') }}" class="space-y-5">
                    @csrf
                    <div>
                        <label class="block text-sm font-medium text-[#F0F4F8] mb-2">Kata Sandi Saat Ini</label>
                        <input type="password" name="current_password" required autocomplete="current-password"
                            class="w-full py-3 px-4 border rounded-xl bg-[#131829] text-[#F0F4F8] border-white/10 focus:border-[#0F7FA3] focus:ring-[#0F7FA3]/30"
                            placeholder="Masukkan kata sandi Anda" />
                        <x-forms.error name="current_password" />
                        <p class="mt-1 text-xs text-[#4A5378]">Verifikasi keamanan untuk melanjutkan.</p>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-[#F0F4F8] mb-2">Nomor Telepon Baru</label>
                        <input type="tel" name="new_phone" required pattern="^(\+62|62|0)8[0-9]{8,12}$"
                            class="w-full py-3 px-4 border rounded-xl bg-[#131829] text-[#F0F4F8] border-white/10 focus:border-[#0F7FA3] focus:ring-[#0F7FA3]/30"
                            placeholder="Contoh: 081234567890" />
                        <x-forms.error name="new_phone" />
                    </div>
                    <x-ui.button type="submit" variant="primary" class="w-full justify-center py-3">Mulai Perubahan Nomor</x-ui.button>
                </form>
            </x-ui.card>

        @elseif ($stage === 'old_sent')
            <x-ui.card class="p-6 sm:p-8">
                <div class="mb-4 rounded-xl bg-[#0F7FA3]/10 border border-[#0F7FA3]/30 px-4 py-3">
                    <p class="text-xs text-[#0F7FA3]">
                        Langkah 1 dari 2: Verifikasi nomor lama dengan OTP.
                    </p>
                </div>
                <form method="POST" action="{{ route('applicant.phone_change.verify_old') }}" class="space-y-5">
                    @csrf
                    <div>
                        <label class="block text-sm font-medium text-[#F0F4F8] mb-2">Kode OTP Nomor Lama</label>
                        <input type="text" name="old_otp" required maxlength="6" pattern="[0-9]*" inputmode="numeric"
                            autocomplete="one-time-code" autofocus
                            class="w-full text-center text-2xl font-mono tracking-[0.5em] py-3 px-4 border rounded-xl bg-[#131829] text-[#F0F4F8] border-white/10 focus:border-[#0F7FA3] focus:ring-[#0F7FA3]/30"
                            placeholder="······" />
                        <x-forms.error name="old_otp" />
                    </div>
                    <x-ui.button type="submit" variant="primary" class="w-full justify-center py-3">Verifikasi Nomor Lama</x-ui.button>
                </form>
            </x-ui.card>

        @elseif ($stage === 'new_sent')
            <x-ui.card class="p-6 sm:p-8">
                <div class="mb-4 rounded-xl bg-[#0B6E3F]/10 border border-[#0B6E3F]/30 px-4 py-3">
                    <p class="text-xs text-[#0B6E3F]">
                        Langkah 2 dari 2: Verifikasi nomor baru dengan OTP.
                    </p>
                </div>
                <form method="POST" action="{{ route('applicant.phone_change.verify_new') }}" class="space-y-5">
                    @csrf
                    <div>
                        <label class="block text-sm font-medium text-[#F0F4F8] mb-2">Kode OTP Nomor Baru</label>
                        <input type="text" name="new_otp" required maxlength="6" pattern="[0-9]*" inputmode="numeric"
                            autocomplete="one-time-code" autofocus
                            class="w-full text-center text-2xl font-mono tracking-[0.5em] py-3 px-4 border rounded-xl bg-[#131829] text-[#F0F4F8] border-white/10 focus:border-[#0F7FA3] focus:ring-[#0F7FA3]/30"
                            placeholder="······" />
                        <x-forms.error name="new_otp" />
                    </div>
                    <x-ui.button type="submit" variant="primary" class="w-full justify-center py-3">Verifikasi & Selesai</x-ui.button>
                </form>
            </x-ui.card>
        @endif

        <div class="text-center">
            <a href="{{ route('applicant.dashboard') }}" class="text-xs text-[#8892A8] hover:text-[#0F7FA3] underline">&larr; Kembali ke Beranda</a>
        </div>
    </div>
</x-layouts.applicant>
