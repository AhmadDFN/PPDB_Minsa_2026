<x-layouts.app title="Pendaftaran Akun Baru — {{ \App\Models\SystemSetting::getInstitutionName() }}">
    <div class="min-h-[calc(100vh-16rem)] flex items-center justify-center py-10 px-4 sm:px-6 lg:px-8">
        <div class="w-full max-w-xl">
            <div class="text-center mb-8">
                <div class="inline-flex items-center justify-center w-20 h-20 mb-4 rounded-2xl bg-ink/5 border border-ink/10 p-2">
                    <img src="{{ asset('images/logo-minsatama.png') }}" alt="Logo MIN 1 Kota Madiun" class="w-full h-full object-contain" width="64" height="64">
                </div>
                <h1 class="text-2xl sm:text-3xl font-extrabold text-ink tracking-tight">Pendaftaran Akun Baru</h1>
                <p class="mt-2 text-sm text-text-secondary">{{ \App\Models\SystemSetting::getInstitutionName() }}</p>
            </div>

            <x-ui.card class="p-6 sm:p-8">
                @if ($closedNotice !== null)
                    <div role="status" class="mb-6 rounded-xl border border-amber-500/30 bg-amber-500/10 p-4 text-sm text-amber-300">
                        <p class="font-semibold">{{ $closedNotice }}.</p>
                        <p class="mt-1">{{ $notYetOpen ? 'Formulir Jalur Umum akan tampil di halaman ini setelah pendaftaran dibuka.' : 'Formulir ini hanya menerima pendaftar Jalur Umum.' }} Jika menerima undangan dari madrasah, pindai kode QR pada undangan tersebut.</p>
                    </div>
                @endif
                @unless ($notYetOpen)
                <div class="bg-emerald-600/10 border border-emerald-600/30 rounded-xl p-4 mb-6">
                    <div class="flex items-start gap-3">
                        <svg class="w-5 h-5 text-emerald-400 shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                        <div class="text-xs text-text-primary leading-relaxed space-y-1">
                            <p class="font-semibold">Panduan Pendaftaran Awal:</p>
                            <p>Cukup masukkan NIK dan nama lengkap calon siswa sesuai <strong>Kartu Keluarga (KK) / Akta Kelahiran</strong>, serta nomor telepon orang tua/wali.</p>
                            <p class="text-emerald-300">Jika Anda menyetujui komunikasi WhatsApp, kode OTP dan kata sandi sementara akan dikirim melalui WhatsApp. Tanpa persetujuan, aktivasi akun dibantu di loket PTSP.</p>
                        </div>
                    </div>
                </div>

                <form method="POST" action="{{ route('register.store') }}" class="space-y-5" novalidate data-registration-form>
                    @csrf
                    @include('auth.partials.registration-fields')
                </form>
                @include('auth.partials.registration-submit-script')
                @endunless
                <div class="mt-6 pt-6 border-t border-ink/10 text-center">
                    <p class="text-sm text-text-secondary">Sudah pernah mendaftar?
                        <a href="{{ route('login') }}" class="font-semibold text-emerald-400 hover:text-emerald-300 underline underline-offset-2">Masuk di sini</a>
                    </p>
                </div>
            </x-ui.card>
        </div>
    </div>
</x-layouts.app>
