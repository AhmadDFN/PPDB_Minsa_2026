<x-layouts.admin title="Pusat Komunikasi">
    <x-slot:header>
        <div class="flex flex-col gap-1">
            <p class="text-xs font-bold uppercase tracking-wider text-primary-600">Pusat Komunikasi</p>
            <h1 class="text-2xl font-bold text-gray-900 tracking-tight">Provider &amp; Gateway</h1>
            <p class="text-sm text-gray-500">Kelola satu kanal WhatsApp aktif secara manual. Credential tidak pernah ditampilkan kembali.</p>
        </div>
    </x-slot:header>

    <div class="space-y-6">
        <div class="rounded-xl border border-purple-200 bg-purple-50 p-4 text-sm text-purple-900">
            <strong>Mode pengiriman:</strong>
            @if ($databaseModeEnabled)
                Database channel aktif. Provider tidak melakukan automatic failover.
            @else
                Legacy environment configuration{{ $legacyConfigured ? ' terdeteksi' : ' belum dikonfigurasi' }}. Menyimpan dan mengaktifkan channel database akan memindahkan pengiriman secara eksplisit.
            @endif
        </div>

        <div class="bg-white rounded-xl border border-gray-200 shadow-xs p-6">
            <h2 class="text-base font-bold text-gray-900">Kirim Pesan Uji</h2>
            <p class="mt-1 text-sm text-gray-600">Kirim satu pesan biasa untuk memeriksa gateway aktif. Pesan tidak memuat OTP atau password. Respons gateway belum membuktikan pesan diterima di HP.</p>
            <form method="POST" action="{{ route('admin.communication.test-message.send') }}" class="mt-4 flex flex-col gap-3 sm:flex-row sm:items-end">
                @csrf
                <label class="flex-1 text-xs font-semibold text-gray-700">Nomor WhatsApp tujuan
                    <input name="phone" type="tel" required inputmode="tel" autocomplete="off" placeholder="08xxxxxxxxxx" value="{{ old('phone') }}" class="mt-1 w-full rounded-lg border-gray-300 text-sm" />
                </label>
                <button class="rounded-lg bg-primary-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-primary-700">Kirim Pesan Uji</button>
            </form>
            @error('phone')<p class="mt-2 text-sm text-red-700">{{ $message }}</p>@enderror
        </div>

        <div class="bg-white rounded-xl border border-gray-200 shadow-xs p-6">
            <h2 class="text-base font-bold text-gray-900">Tambah Kanal WhatsApp</h2>
            <p class="mt-1 text-sm text-gray-600">Salin data dari dashboard provider, lalu klik Validasi &amp; Simpan. Setelah tersimpan, klik Aktifkan pada daftar di bawah.</p>
            @if ($errors->hasAny(['channel_name', 'device_token', 'api_key', 'number_key', 'daily_message_limit']))
                <ul role="alert" class="mt-3 text-sm text-red-700">@foreach ($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul>
            @endif
            @php($selectedProvider = old('provider_code', 'watzap'))
            <form id="channel-form" method="POST" action="{{ route('admin.communication.channels.store') }}" class="mt-5 space-y-5">
                @csrf
                <fieldset class="text-sm text-gray-700">
                    <legend class="text-xs font-semibold text-gray-700">Provider</legend>
                    <div class="mt-1 flex gap-4">
                        <label><input type="radio" name="provider_code" value="watzap" @checked($selectedProvider === 'watzap')> WatZap</label>
                        <label><input type="radio" name="provider_code" value="fonnte" @checked($selectedProvider === 'fonnte')> Fonnte</label>
                    </div>
                </fieldset>
                <label class="block text-xs font-semibold text-gray-700">Nama konfigurasi<input name="channel_name" required maxlength="120" value="{{ old('channel_name', 'WhatsApp Utama') }}" class="mt-1 w-full rounded-lg border-gray-300 text-sm" /></label>
                <fieldset data-provider="watzap" class="grid gap-4 md:grid-cols-3" @if ($selectedProvider !== 'watzap') hidden disabled @endif>
                    <label class="text-xs font-semibold text-gray-700">API Key<input name="api_key" type="password" required autocomplete="new-password" class="mt-1 w-full rounded-lg border-gray-300 text-sm" /><span class="mt-1 block font-normal text-gray-600">Dari panel kredensial WatZap.</span></label>
                    <label class="text-xs font-semibold text-gray-700">Number Key<input name="number_key" type="password" required autocomplete="new-password" class="mt-1 w-full rounded-lg border-gray-300 text-sm" /><span class="mt-1 block font-normal text-gray-600">Dari baris nomor yang berstatus Terhubung.</span></label>
                    <label class="text-xs font-semibold text-gray-700">Batas pesan per hari<input name="daily_message_limit" type="number" min="1" max="10000" required value="{{ old('daily_message_limit', $dailyMessageLimit ?? 200) }}" class="mt-1 w-full rounded-lg border-gray-300 text-sm" /><span class="mt-1 block font-normal text-gray-600">Pengiriman berhenti setelah batas ini tercapai.</span></label>
                </fieldset>
                <fieldset data-provider="fonnte" @if ($selectedProvider !== 'fonnte') hidden disabled @endif>
                    <label class="block text-xs font-semibold text-gray-700">Device Token<input name="device_token" type="password" required autocomplete="new-password" class="mt-1 w-full rounded-lg border-gray-300 text-sm" /></label>
                </fieldset>
                <button class="rounded-lg bg-primary-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-primary-700">Validasi &amp; Simpan</button>
            </form>
            <script>
                document.getElementById('channel-form').addEventListener('change', function (event) {
                    if (event.target.name !== 'provider_code') return;
                    this.querySelectorAll('[data-provider]').forEach(function (group) {
                        group.hidden = group.disabled = group.dataset.provider !== event.target.value;
                    });
                });
            </script>
        </div>

        <div class="bg-white rounded-xl border border-gray-200 shadow-xs overflow-hidden">
            <div class="px-6 py-4 border-b border-gray-100"><h2 class="text-base font-bold text-gray-900">Konfigurasi Provider</h2></div>
            @forelse ($channels as $channel)
                <div class="p-6 border-b border-gray-100 last:border-0 space-y-4">
                    <div class="flex flex-col gap-3 md:flex-row md:items-start md:justify-between">
                        <div>
                            <div class="flex items-center gap-2"><h3 class="font-bold text-gray-900">{{ $channel->channel_name }}</h3><span class="rounded bg-gray-100 px-2 py-0.5 text-[10px] font-semibold uppercase text-gray-600">{{ $channel->provider_code }}</span></div>
                            <p class="mt-1 text-xs text-gray-500">Sender: {{ $channel->sender_name ?: '-' }} &bull; {{ $channel->sender_identifier ?: '-' }}</p>
                            <p class="mt-1 text-xs text-gray-500">Validasi terakhir: {{ $channel->last_validated_at?->setTimezone('Asia/Jakarta')->translatedFormat('d M Y H:i').' WIB' ?: 'Belum pernah' }}</p>
                        </div>
                        <div class="flex items-center gap-2">
                            <span class="rounded-full px-2.5 py-1 text-xs font-semibold {{ $channel->connection_status === 'connected' ? 'bg-green-100 text-green-700' : 'bg-amber-100 text-amber-700' }}">{{ $channel->connection_status }}</span>
                            @if ($activeChannelId === $channel->id)<span class="rounded-full bg-primary-100 px-2.5 py-1 text-xs font-semibold text-primary-700">ACTIVE</span>@endif
                        </div>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <form method="POST" action="{{ route('admin.communication.channels.validate', $channel) }}">@csrf<button class="rounded-lg border border-gray-300 px-3 py-2 text-xs font-semibold text-gray-700 hover:bg-gray-50">Test connection</button></form>
                        @if ($activeChannelId !== $channel->id)
                            <form method="POST" action="{{ route('admin.communication.channels.activate', $channel) }}" onsubmit="return confirm('Aktifkan channel ini? Provider aktif sebelumnya akan dinonaktifkan.')">@csrf<button class="rounded-lg bg-primary-600 px-3 py-2 text-xs font-semibold text-white hover:bg-primary-700">Aktifkan</button></form>
                        @else
                            <form method="POST" action="{{ route('admin.communication.channels.deactivate', $channel) }}" onsubmit="return confirm('Nonaktifkan channel ini?')">@csrf<button class="rounded-lg border border-red-200 px-3 py-2 text-xs font-semibold text-red-700 hover:bg-red-50">Nonaktifkan</button></form>
                        @endif
                    </div>
                    <details class="rounded-lg border border-gray-200 p-4">
                        <summary class="cursor-pointer text-xs font-semibold text-gray-700">Perbarui nama atau kredensial</summary>
                        <form method="POST" action="{{ route('admin.communication.channels.update', $channel) }}" class="mt-4 grid gap-4 md:grid-cols-3">
                            @csrf @method('PATCH')
                            <input type="hidden" name="credential_version" value="{{ $channel->credential?->credential_version ?? 0 }}" />
                            <label class="text-xs font-semibold text-gray-700">Nama konfigurasi<input name="channel_name" value="{{ $channel->channel_name }}" required class="mt-1 w-full rounded-lg border-gray-300 text-sm" /></label>
                            @if ($channel->provider_code === 'watzap')
                                <label class="text-xs font-semibold text-gray-700">API Key baru<input name="api_key" type="password" autocomplete="new-password" placeholder="Kosongkan jika tidak diganti" class="mt-1 w-full rounded-lg border-gray-300 text-sm" /></label>
                                <label class="text-xs font-semibold text-gray-700">Number Key baru<input name="number_key" type="password" autocomplete="new-password" placeholder="Kosongkan jika tidak diganti" class="mt-1 w-full rounded-lg border-gray-300 text-sm" /></label>
                            @else
                                <label class="text-xs font-semibold text-gray-700">Device Token baru<input name="device_token" type="password" autocomplete="new-password" placeholder="Kosongkan jika tidak diganti" class="mt-1 w-full rounded-lg border-gray-300 text-sm" /></label>
                            @endif
                            <div class="flex items-end"><button class="w-full rounded-lg border border-primary-300 px-4 py-2.5 text-xs font-semibold text-primary-700 hover:bg-primary-50">Simpan perubahan</button></div>
                        </form>
                    </details>
                </div>
            @empty
                <div class="p-8 text-center text-sm text-gray-500">Belum ada channel database. Pengiriman legacy tetap berjalan sampai channel diaktifkan.</div>
            @endforelse
        </div>

        <div class="bg-white rounded-xl border border-gray-200 shadow-xs p-6">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <h2 class="text-base font-bold text-gray-900">Template Isi Chat WhatsApp</h2>
                    <p class="mt-1 text-xs text-gray-500">Template tersimpan ditampilkan di bawah; jika belum ada, sistem memakai contoh bawaan. Gunakan placeholder persis seperti daftar pada setiap pesan, tanpa spasi di dalam kurung.</p>
                </div>
            </div>
            <form method="POST" action="{{ route('admin.communication.message-templates.update') }}" class="mt-5 space-y-5">
                @csrf @method('PUT')
                @php($templateFields = [
                    'otp_activation' => 'OTP Aktivasi Akun',
                    'otp_password_reset' => 'OTP Pemulihan Password',
                    'temporary_password' => 'Password Sementara Setelah Aktivasi',
                    'temporary_password_resend' => 'Kirim Ulang Password Sementara',
                ])
                @foreach ($templateFields as $key => $label)
                    <label class="block text-xs font-semibold text-gray-700">{{ $label }}
                        <span class="mt-1 block font-normal text-gray-600">Variabel tersedia: @foreach ($templatePlaceholders[$key] as $placeholder)<code class="mr-1">&#123;&#123;{{ $placeholder }}&#125;&#125;</code>@endforeach</span>
                        <textarea name="{{ $key }}" rows="12" required class="mt-1 w-full rounded-lg border-gray-300 text-sm font-mono leading-relaxed">{{ old($key, $messageTemplates[$key] ?? '') }}</textarea>
                    </label>
                @endforeach
                <div class="flex justify-end"><button class="rounded-lg bg-primary-600 px-4 py-2.5 text-sm font-semibold text-white hover:bg-primary-700">Simpan Template Chat</button></div>
            </form>
        </div>
    </div>
</x-layouts.admin>
