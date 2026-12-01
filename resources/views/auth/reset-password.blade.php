<x-layouts.app title="Atur Ulang Kata Sandi - PPDBM MIN 1 Kota Madiun">
    <div class="min-h-[calc(100vh-16rem)] flex items-center justify-center py-10 px-4 sm:px-6 lg:px-8">
        <div class="w-full max-w-md">
            <!-- Header -->
            <div class="text-center mb-8">
                <div class="inline-flex items-center justify-center w-16 h-16 rounded-2xl bg-[#0B6E3F]/15 text-[#0B6E3F] border border-[#0B6E3F]/30 mb-4">
                    <svg class="w-8 h-8 text-[#0B6E3F]" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z" />
                    </svg>
                </div>
                <h1 class="text-2xl font-extrabold text-[#F0F4F8] tracking-tight">Atur Kata Sandi Baru</h1>
                <p class="mt-2 text-sm text-[#8892A8]">
                    Masukkan kata sandi baru untuk akun pendaftaran calon siswa:
                    <strong class="text-[#F0F4F8] block">{{ $user->name ?? 'Calon Siswa' }}</strong>
                </p>
            </div>

            <x-ui.card class="reveal p-6 sm:p-8">
                <form method="POST" action="{{ route('password.reset.store') }}" class="space-y-5" novalidate>
                    @csrf

                    <!-- Kata Sandi Baru -->
                    <div>
                        <label for="password" class="block text-sm font-medium text-[#F0F4F8] mb-1.5">
                            Kata Sandi Baru <span class="text-red-400 font-bold">*</span>
                        </label>
                        <div class="relative">
                            <input
                                type="password"
                                name="password"
                                id="password"
                                required
                                minlength="8"
                                placeholder="Minimal 8 karakter"
                                class="w-full rounded-lg px-4 py-2.5 text-sm transition focus:outline-none pr-10 bg-[#131829] text-[#F0F4F8] placeholder-[#4A5378] {{ $errors->has('password') ? 'border-red-500/60 bg-red-500/10 focus:border-red-500 focus:ring-2 focus:ring-red-500/20' : 'border-white/10 focus:border-[#0F7FA3] focus:ring-2 focus:ring-[#0F7FA3]/30' }}"
                            />
                            <button
                                type="button"
                                onclick="togglePasswordVisibility('password', this)"
                                class="absolute inset-y-0 right-0 flex items-center pr-3 text-[#8892A8] hover:text-[#F0F4F8]"
                                aria-label="Lihat kata sandi baru"
                            >
                                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                </svg>
                            </button>
                        </div>
                        <p class="mt-1 text-xs text-[#4A5378]">Gunakan kombinasi minimal 8 karakter.</p>
                        <x-forms.error name="password" />
                    </div>

                    <!-- Konfirmasi Kata Sandi Baru -->
                    <div>
                        <label for="password_confirmation" class="block text-sm font-medium text-[#F0F4F8] mb-1.5">
                            Konfirmasi Kata Sandi Baru <span class="text-red-400 font-bold">*</span>
                        </label>
                        <div class="relative">
                            <input
                                type="password"
                                name="password_confirmation"
                                id="password_confirmation"
                                required
                                minlength="8"
                                placeholder="Ulangi kata sandi baru"
                                class="w-full rounded-lg px-4 py-2.5 text-sm transition focus:outline-none pr-10 bg-[#131829] text-[#F0F4F8] placeholder-[#4A5378] border-white/10 focus:border-[#0F7FA3] focus:ring-2 focus:ring-[#0F7FA3]/30"
                            />
                            <button
                                type="button"
                                onclick="togglePasswordVisibility('password_confirmation', this)"
                                class="absolute inset-y-0 right-0 flex items-center pr-3 text-[#8892A8] hover:text-[#F0F4F8]"
                                aria-label="Lihat konfirmasi kata sandi baru"
                            >
                                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                </svg>
                            </button>
                        </div>
                    </div>

                    <div class="pt-2">
                        <x-ui.button type="submit" variant="primary" class="w-full justify-center py-3 text-base font-semibold">
                            Simpan Kata Sandi Baru &rarr;
                        </x-ui.button>
                    </div>
                </form>
            </x-ui.card>
        </div>
    </div>

    <script>
        function togglePasswordVisibility(fieldId, btn) {
            const input = document.getElementById(fieldId);
            if (!input) return;
            const isPassword = input.type === 'password';
            input.type = isPassword ? 'text' : 'password';
            btn.classList.toggle('text-[#0F7FA3]', isPassword);
        }
    </script>
</x-layouts.app>
