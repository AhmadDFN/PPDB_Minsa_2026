<x-layouts.app title="Pendaftaran Akun Baru — {{ \App\Models\SystemSetting::getInstitutionName() }}">
    <div class="min-h-[calc(100vh-16rem)] flex items-center justify-center py-10 px-4 sm:px-6 lg:px-8">
        <div class="w-full max-w-xl">
            <div class="text-center mb-8">
                <div class="inline-flex items-center justify-center w-20 h-20 mb-4 rounded-2xl bg-white/5 border border-white/10 p-2">
                    <img src="{{ asset('images/logo-minsatama.png') }}" alt="Logo MIN 1 Kota Madiun" class="w-full h-full object-contain" width="64" height="64">
                </div>
                <h1 class="text-2xl sm:text-3xl font-extrabold text-white tracking-tight">Pendaftaran Akun Baru</h1>
                <p class="mt-2 text-sm text-[#8892A8]">{{ \App\Models\SystemSetting::getInstitutionName() }}</p>
            </div>

            <x-ui.card class="p-6 sm:p-8">
                @if ($closedNotice !== null)
                    <div role="status" class="mb-6 rounded-xl border border-amber-500/30 bg-amber-500/10 p-4 text-sm text-amber-300">
                        <p class="font-semibold">{{ $closedNotice }}.</p>
                        <p class="mt-1">Saat ini formulir hanya menerima pendaftar dengan kode undangan Prestasi yang masih berlaku.</p>
                    </div>
                @endif
                <div class="bg-emerald-600/10 border border-emerald-600/30 rounded-xl p-4 mb-6">
                    <div class="flex items-start gap-3">
                        <svg class="w-5 h-5 text-emerald-400 shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                        <div class="text-xs text-[#E8F0EC] leading-relaxed space-y-1">
                            <p class="font-semibold">Panduan Pendaftaran Awal:</p>
                            <p>Cukup masukkan NIK dan nama lengkap calon siswa sesuai <strong>Kartu Keluarga (KK) / Akta Kelahiran</strong>, serta nomor telepon orang tua/wali.</p>
                            <p class="text-emerald-300">Jika Anda menyetujui komunikasi WhatsApp, kode OTP dan kata sandi sementara akan dikirim melalui WhatsApp. Tanpa persetujuan, aktivasi akun dibantu di loket PTSP.</p>
                        </div>
                    </div>
                </div>

                <form method="POST" action="{{ route('register.store') }}" class="space-y-5" novalidate>
                    @csrf
                    <x-forms.input name="nik" label="Nomor Induk Kependudukan (NIK) Calon Siswa" type="text" maxlength="16" pattern="[0-9]*" inputmode="numeric" placeholder="16 digit NIK calon siswa (contoh: 357301...)" required help="Tepat 16 digit angka yang tertera pada Kartu Keluarga / Akta Kelahiran anak." />
                    <x-forms.input name="full_name" label="Nama Lengkap Calon Siswa" type="text" placeholder="Nama lengkap calon siswa sesuai Akta Kelahiran" required help="Gunakan nama lengkap resmi sesuai dokumen kependudukan." />
                    <x-forms.input name="phone" label="Nomor Telepon Orang Tua / Wali" type="tel" placeholder="Contoh: 081234567890" required help="Nomor WhatsApp aktif. Kode OTP dan kata sandi akan dikirim melalui WhatsApp." />
                    <div>
                        <label for="invitation_code" class="block text-sm font-medium text-[#F0F4F8] mb-1.5">Kode Undangan Prestasi <span class="font-normal text-[#8892A8]">(opsional)</span></label>
                        <input
                            type="text"
                            name="invitation_code"
                            id="invitation_code"
                            maxlength="32"
                            autocomplete="off"
                            autocapitalize="characters"
                            spellcheck="false"
                            placeholder="Kode 32 karakter bila Anda menerima undangan"
                            class="w-full rounded-lg px-4 py-2.5 text-sm transition focus:outline-none {{ $errors->has('invitation_code') ? 'border-red-500/60 text-red-300 placeholder-red-400/70 focus:border-red-500 focus:ring-2 focus:ring-red-500/20 bg-red-500/10' : 'border-white/10 text-[#F0F4F8] placeholder-[#8490AB] focus:border-[#0F7FA3] focus:ring-2 focus:ring-[#0F7FA3]/30 bg-[#131829]' }}"
                        >
                        @if ($errors->has('invitation_code'))
                            <p class="mt-1 text-xs text-red-400">Kode undangan tidak dapat digunakan. Periksa kembali atau hubungi panitia.</p>
                        @endif
                        <p class="mt-1 text-xs text-[#8490AB]">Hanya untuk pendaftaran Jalur Prestasi. Biarkan kosong bila tidak memiliki kode undangan.</p>
                    </div>
                    <div class="pt-2">
                        <label class="flex items-start gap-3 cursor-pointer">
                            <input type="checkbox" name="whatsapp_consent" value="1" required {{ old('whatsapp_consent') ? 'checked' : '' }} class="mt-1 h-4 w-4 rounded border-white/10 bg-[#131829] text-[#0F7FA3] focus:ring-[#0F7FA3]" />
                            <span class="text-xs text-[#8892A8] leading-relaxed">Saya menyetujui penggunaan nomor WhatsApp ini untuk menerima kode OTP, kata sandi sementara, dan informasi pendaftaran PPDBM melalui WhatsApp. <strong class="text-[#F0F4F8]">Wajib untuk pendaftaran mandiri.</strong></span>
                        </label>
                        <x-forms.error name="whatsapp_consent" />
                    </div>
                    <div class="pt-2">
                        <label class="flex items-start gap-3 cursor-pointer">
                            <input type="checkbox" name="consent" value="1" {{ old('consent') ? 'checked' : '' }} class="mt-1 h-4 w-4 rounded border-white/10 bg-[#131829] text-[#0F7FA3] focus:ring-[#0F7FA3]" required />
                            <span class="text-xs text-[#8892A8] leading-relaxed">Saya selaku orang tua/wali menyatakan bahwa seluruh data yang diisikan adalah benar dan dapat dipertanggungjawabkan. <span class="text-red-500 font-bold">*</span></span>
                        </label>
                        <x-forms.error name="consent" />
                    </div>
                    <div class="pt-3">
                        <x-ui.button type="submit" variant="accent" class="w-full justify-center py-3 text-base shadow-md font-semibold">Daftar &amp; Kirim Kode OTP</x-ui.button>
                    </div>
                    <p role="status" aria-live="polite" hidden>Memproses pendaftaran… Tunggu hasilnya dan jangan tutup halaman.</p>
                </form>
                <script>
                    const registrationForm = document.currentScript.previousElementSibling;
                    const sendButton = registrationForm.querySelector('button[type="submit"]');
                    const progressText = registrationForm.querySelector('p[role="status"]');
                    registrationForm.addEventListener('submit', event => {
                        if (event.defaultPrevented) return;
                        if (sendButton.disabled) return event.preventDefault();
                        sendButton.disabled = true;
                        progressText.hidden = false;
                    });
                    window.addEventListener('pageshow', () => {
                        sendButton.disabled = false;
                        progressText.hidden = true;
                    });
                </script>
                <div class="mt-6 pt-6 border-t border-white/10 text-center">
                    <p class="text-sm text-[#8892A8]">Sudah pernah mendaftar?
                        <a href="{{ route('login') }}" class="font-semibold text-emerald-400 hover:text-emerald-300 underline underline-offset-2">Masuk di sini</a>
                    </p>
                </div>
            </x-ui.card>
        </div>
    </div>

    <script>
        (function () {
            var field = document.getElementById('invitation_code');
            if (!field) {
                return;
            }

            function applyInvitationFragment() {
                var prefix = '#undangan=';
                var hash = window.location.hash || '';
                if (hash.indexOf(prefix) !== 0) {
                    return;
                }

                var code = hash.slice(prefix.length);
                window.history.replaceState(null, '', window.location.pathname + window.location.search);

                if (!/^[0-9A-Fa-f]{32}$/.test(code)) {
                    return;
                }

                field.value = code.toUpperCase();
                field.dispatchEvent(new Event('input', { bubbles: true }));
            }

            window.addEventListener('hashchange', applyInvitationFragment);
            applyInvitationFragment();
        })();
    </script>
</x-layouts.app>
