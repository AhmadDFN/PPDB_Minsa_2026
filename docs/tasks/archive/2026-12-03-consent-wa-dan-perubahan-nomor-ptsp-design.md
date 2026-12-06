# Desain: Consent WhatsApp dan Perubahan Nomor melalui PTSP

## Tujuan

Membuat pilihan komunikasi WhatsApp terpisah dari persetujuan kebenaran data serta menutup perubahan nomor melalui pemulihan mandiri. Wali tetap dapat mendaftarkan akun tanpa menyetujui WA; tanpa izin WA tidak boleh ada pesan ke nomor tersebut, dan aktivasi diarahkan melalui PTSP. Nomor akun hanya dapat diubah staf berwenang setelah pemeriksaan identitas di PTSP.

## Bukan tujuan

- Membangun antrean/outbox WhatsApp atau sistem pengiriman jadwal. Fallback aktivasi PTSP termasuk paket ini karena PRD mensyaratkan bantuan bagi wali yang menolak WA atau mengalami gangguan kanal.
- Menyimpan salinan/foto dokumen identitas, nomor identitas wali, atau NIK lengkap dalam catatan perubahan nomor.
- Mengubah aturan bisnis lain, skema data yang tidak diperlukan, atau memodifikasi produksi/situs uji.

## Temuan kondisi sekarang

`ApplicantRegisterRequest` meminta satu consent, yaitu persetujuan kebenaran data. `RegisterApplicantAction` merekam persetujuan tersebut dan mengirim OTP setelah transaksi untuk nomor yang dimasukkan; belum ada consent WA terpisah maupun gate izin WA. Pemulihan akun pending sudah menolak nomor yang berbeda. Belum ditemukan route/controller perubahan nomor PTSP. Pengiriman OTP masih berjalan melalui `OtpService` sinkron, bukan outbox.

## Pendekatan yang dipilih

1. Tambahkan pilihan consent WA yang opsional, terpisah dari checkbox kebenaran data, dengan teks tujuan komunikasi yang jelas dan versi yang dapat diaudit. Simpan keputusan, versi teks, dan waktu; pertahankan jejak perubahan keputusan bila wali mengubah pilihannya. Nomor telepon tetap kontak wajib.
2. Bila consent tidak diberikan, sistem tidak mengirim OTP atau pesan WA dan tidak mengaktifkan akun melalui pemulihan mandiri; UI menyampaikan langkah bantuan aktivasi di PTSP tanpa mengklaim pesan telah dikirim. Jangan membuat jalur pintas dengan mengungkap apakah NIK tertentu terdaftar.
3. Bila consent diberikan, perilaku OTP saat ini tetap berlaku untuk paket ini, dengan tes bahwa pesan hanya terkirim setelah izin diberikan. Ketahanan antrean dan limiter bersama tetap backlog terpisah.
4. Sediakan alur staf berizin untuk mengubah nomor pendaftar pending setelah checklist verifikasi identitas PTSP dan alasan wajib. Simpan nomor baru, alasan, petugas, waktu, dan fakta bahwa pemeriksaan dilakukan; jangan simpan salinan/nomor identitas. Perubahan harus atomik, menginvalidasi OTP aktivasi/pemulihan yang masih aktif, mempertahankan akun/registrasi yang sama, dan tidak mengubah nomor registrasi.
5. Terapkan izin khusus yang mengikuti pola Spatie dan pembatasan route/controller/Form Request. Jangan memberikan hak perubahan nomor ke seluruh peran admin secara implisit; peran yang tepat dicocokkan dengan daftar role/permission aktual saat implementasi.

## Alternatif

- Mewajibkan consent WA: ditolak karena keputusan pemilik mengizinkan pendaftaran tanpa WA dan menetapkan jalur PTSP.
- Membiarkan staf biasa mengganti nomor dengan catatan bebas: ditolak karena verifikasi identitas dan batas akses tidak cukup terjamin.
- Menyimpan salinan identitas: ditolak karena melebihi kebutuhan audit dan menambah paparan data pribadi.

## Batas implementasi dan kriteria penerimaan

- Form meminta persetujuan kebenaran data; consent WA terpisah dan tidak dicentang sebelumnya.
- Consent WA ditolak/tidak diberikan: akun/registrasi tetap dapat dibuat sesuai periode aktif, tidak ada kiriman WA, tidak ada OTP valid yang disimpan, dan UI memberi instruksi PTSP.
- Consent WA disetujui: alur aktivasi OTP tetap bekerja; catatan consent menunjukkan keputusan/versi/waktu.
- Pemulihan dengan nomor berbeda tetap ditolak tanpa mengubah akun, nomor, atau OTP.
- Perubahan nomor tanpa izin, tanpa alasan, atau tanpa konfirmasi pemeriksaan PTSP ditolak; perubahan sah mencatat metadata, menginvalidasi OTP lama, mempertahankan registrasi/nomor antrean, dan tidak menyimpan dokumen identitas.
- Perubahan nomor, consent, dan penanganan OTP diuji; jalankan suite penuh dan quality gates proyek sebelum dianggap selesai.

## Panggilan desain yang tersisa untuk implementer

- Cocokkan role/permission aktual yang paling sesuai untuk petugas PTSP; bila permission spesifik belum ada, usulkan nama dan seeding-nya tanpa memberi akses luas.
- Pilih bentuk tabel/relasi additive paling kecil untuk consent WA dan audit perubahan nomor setelah memeriksa skema/migrasi aktual.
- Pastikan jalur pemulihan yang sudah ada tetap generik agar tidak membocorkan status akun.

## Persetujuan dan batas

Dokumen ini hanya desain paket kerja. Belum memberi izin mengubah kode, migrasi, situs uji, atau panel resmi. Setelah desain disetujui, rencana implementasi terperinci disusun dan disetujui sebelum eksekusi. Push, deployment, dan migrasi pada lingkungan bersama mengikuti izin eksplisit sesuai `AGENTS.md`.
