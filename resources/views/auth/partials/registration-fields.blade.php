<x-forms.input name="nik" label="Nomor Induk Kependudukan (NIK) Calon Siswa" type="text" maxlength="16" pattern="[0-9]*" inputmode="numeric" placeholder="16 digit NIK calon siswa (contoh: 357301...)" required help="Tepat 16 digit angka yang tertera pada Kartu Keluarga / Akta Kelahiran anak." />
<x-forms.input name="full_name" label="Nama Lengkap Calon Siswa" type="text" placeholder="Nama lengkap calon siswa sesuai Akta Kelahiran" required help="Gunakan nama lengkap resmi sesuai dokumen kependudukan." />
<x-forms.input name="phone" label="Nomor Telepon Orang Tua / Wali" type="tel" placeholder="Contoh: 081234567890" required help="Nomor WhatsApp aktif. Kode OTP dan kata sandi akan dikirim melalui WhatsApp." />
<div class="pt-2">
    <label class="flex items-start gap-3 cursor-pointer">
        <input type="checkbox" name="whatsapp_consent" value="1" required {{ old('whatsapp_consent') ? 'checked' : '' }} class="mt-1 h-4 w-4 rounded border-ink/10 bg-surface text-primary-600 focus:ring-primary-600" />
        <span class="text-xs text-text-secondary leading-relaxed">Saya menyetujui penggunaan nomor WhatsApp ini untuk menerima kode OTP, kata sandi sementara, dan informasi pendaftaran PPDBM melalui WhatsApp. <strong class="text-text-primary">Wajib untuk pendaftaran mandiri.</strong></span>
    </label>
    <x-forms.error name="whatsapp_consent" />
</div>
<div class="pt-2">
    <label class="flex items-start gap-3 cursor-pointer">
        <input type="checkbox" name="consent" value="1" {{ old('consent') ? 'checked' : '' }} class="mt-1 h-4 w-4 rounded border-ink/10 bg-surface text-primary-600 focus:ring-primary-600" required />
        <span class="text-xs text-text-secondary leading-relaxed">Saya selaku orang tua/wali menyatakan bahwa seluruh data yang diisikan adalah benar dan dapat dipertanggungjawabkan. <span class="text-red-500 font-bold">*</span></span>
    </label>
    <x-forms.error name="consent" />
</div>
<div class="pt-3">
    <x-ui.button type="submit" variant="accent" class="w-full justify-center py-3 text-base shadow-md font-semibold">Daftar &amp; Kirim Kode OTP</x-ui.button>
</div>
<p role="status" aria-live="polite" hidden>Memproses pendaftaran… Tunggu hasilnya dan jangan tutup halaman.</p>
