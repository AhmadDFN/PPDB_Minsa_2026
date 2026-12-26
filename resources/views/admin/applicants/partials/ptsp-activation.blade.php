<div class="sm:col-span-2 rounded-lg border border-amber-200 bg-amber-50 p-4">
    <h3 class="text-sm font-semibold text-amber-900">Aktivasi Akun melalui PTSP</h3>
    <p class="mt-1 text-xs text-amber-800">Akun ini belum aktif. Gunakan bila kode OTP WhatsApp tidak diterima. Kode berlaku 10 menit dan hanya sekali pakai; membuat kode baru membatalkan kode sebelumnya.</p>
    <form method="POST" action="{{ route('admin.applicants.ptsp-activation.issue', $applicant) }}" id="ptsp-issue-form" class="mt-3 grid gap-3">
        @csrf
        <label class="flex items-start gap-2 text-sm text-gray-700">
            <input type="checkbox" name="identity_verified" value="1" required class="mt-0.5 rounded border-gray-300">
            Saya telah memeriksa identitas orang tua/wali di PTSP.
        </label>
        <p id="ptsp-issue-error" class="hidden text-xs text-red-600" role="alert"></p>
        <button type="submit" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-amber-600 px-4 py-2 text-sm font-semibold text-white hover:bg-amber-700">Buat Kode Aktivasi</button>
    </form>
    <div id="ptsp-issue-result" class="hidden mt-3 rounded-lg border border-gray-200 bg-white p-4 text-center" role="status">
        <p class="text-sm text-gray-700">Minta wali memindai QR ini dengan ponselnya:</p>
        <div id="ptsp-issue-qr" class="mx-auto mt-3 mb-3 w-56"></div>
        <p class="text-sm text-gray-700">Atau buka <strong class="break-all">{{ route('ptsp.activation.form') }}</strong> dan masukkan kode:</p>
        <p id="ptsp-issue-code" class="mt-3 mb-3 select-all break-all rounded-lg bg-gray-100 p-3 font-mono text-xl font-semibold"></p>
        <p class="text-xs text-gray-600">Berlaku sampai pukul <strong id="ptsp-issue-expiry"></strong>. Wali membuat kata sandinya sendiri. Jangan memotret atau menyimpan kode ini.</p>
    </div>
</div>
<script>
    (function () {
        const form = document.getElementById('ptsp-issue-form');
        const button = form.querySelector('button[type="submit"]');
        const error = document.getElementById('ptsp-issue-error');
        const result = document.getElementById('ptsp-issue-result');
        const qr = document.getElementById('ptsp-issue-qr');
        const code = document.getElementById('ptsp-issue-code');
        let expiryTimer = null;

        function clearSecrets() {
            clearTimeout(expiryTimer);
            qr.replaceChildren();
            code.textContent = '';
            result.classList.add('hidden');
        }

        function showError(message) {
            error.textContent = message;
            error.classList.remove('hidden');
        }

        form.addEventListener('submit', async function (event) {
            event.preventDefault();
            clearSecrets();
            error.classList.add('hidden');
            button.disabled = true;
            try {
                const response = await fetch(form.action, {
                    method: 'POST',
                    headers: { Accept: 'application/json' },
                    body: new FormData(form),
                });
                const data = await response.json();
                if (!response.ok) {
                    showError(response.status === 422 ? data.message : 'Kode belum dapat dibuat. Muat ulang halaman, lalu coba lagi.');
                    return;
                }
                const expiresAt = new Date(data.expires_at);
                qr.innerHTML = data.qr_svg;
                code.textContent = data.manual_code;
                document.getElementById('ptsp-issue-expiry').textContent = expiresAt.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' });
                result.classList.remove('hidden');
                expiryTimer = setTimeout(function () {
                    clearSecrets();
                    showError('Kode sudah kedaluwarsa. Buat kode baru bila masih diperlukan.');
                }, Math.max(0, expiresAt.getTime() - Date.now()));
            } catch (exception) {
                showError('Kode belum dapat dibuat. Periksa koneksi, lalu coba lagi.');
            } finally {
                button.disabled = false;
            }
        });

        window.addEventListener('pagehide', clearSecrets);
    })();
</script>
