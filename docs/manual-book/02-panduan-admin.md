# Panduan panitia verifikator

[Alur sistem dan peran](./00-alur-sistem-dan-peran.md)

## 1. Masuk dan temukan pendaftaran

1. Buka halaman masuk administrator di `/admin/login`. Gunakan email dan kata sandi staf. Hak akses mengikuti penugasan akun.
2. Di dashboard, baca ringkasan pendaftaran. Buka daftar pendaftar untuk menelusuri peserta atau menu verifikasi untuk memeriksa unggahan.
3. Cari nama anak. Setelah nomor terbit, nomor tersebut juga dapat digunakan pada pencarian verifikasi. Cocokkan periode, program dan identitas pada detail peserta sebelum bertindak. Kolom **Usia Siswa** pada daftar pendaftar menampilkan usia saat ini (dihitung saat halaman dibuka, zona WIB) dan usia pada tanggal acuan periode pendaftaran tersebut; keduanya dihitung dari tanggal lahir dan tidak disimpan permanen. Informasi usia hanya bersifat administratif, bukan dasar kelulusan atau penolakan otomatis.

![Formulir masuk panitia](./assets/02-admin/01-masuk.png)

![Dashboard operasional panitia](./assets/02-admin/02-dashboard.png)

![Daftar pendaftar untuk menemukan peserta](./assets/02-admin/03-antrean.png)

![Detail peserta dengan data pendaftaran](./assets/02-admin/04-detail.png)

## 2. Periksa isi setiap lampiran

Pada **Verifikasi Dokumen**, buka **Pratinjau** di baris dokumen. Periksa jenis dokumen, keterbacaan seluruh halaman, kecocokan nama dan data anak. Untuk foto, periksa bahwa gambar peserta jelas. Tutup tab pratinjau untuk kembali ke kartu peserta. **Riwayat** dapat digunakan untuk membandingkan unggahan pengganti dengan versi sebelumnya.

![Pratinjau berkas latihan yang dibuka dari baris Kartu Keluarga](./assets/02-admin/05-pratinjau.png)

| Tindakan pada baris berkas | Kapan digunakan | Apa yang perlu dilakukan |
|---|---|---|
| **Setujui** | Berkas sesuai persyaratan, terbaca dan data cocok | Periksa kembali jenis lampiran dan klik **Setujui** pada baris tersebut. |
| **Revisi** | Wali dapat memperbaiki masalah, misalnya satu sudut KK terpotong | Isi **Alasan revisi** dengan letak masalah dan tindakan yang diminta. Tekan **Revisi**. |
| **Tolak** | Berkas tersebut tidak dapat diterima untuk persyaratan yang dipilih, misalnya dokumen milik anak lain | Isi **Alasan penolakan** secara spesifik lalu tekan **Tolak**. Keputusan ini berlaku pada lampiran. |

Contoh catatan yang dapat langsung ditindaklanjuti wali adalah “Mohon unggah kembali Kartu Keluarga secara utuh agar nama anak dan keempat sudut halaman terlihat.” Setelah wali mengganti berkas, buka ulang pratinjau versi terbaru dan ambil keputusan baru.

![Catatan panitia pada kartu peserta sesudah permintaan revisi](./assets/02-admin/06-revisi.png)

## 3. Tangani koreksi data

Untuk kesalahan pada biodata atau alamat, tunjukkan kepada wali bagian formulir yang perlu diperbaiki. Wali melakukan perubahan dari akunnya sendiri selama akses edit tersedia. Permintaan revisi pada baris lampiran hanya mencatat masalah dokumen tersebut.

Jika akses edit sudah tertutup dan koreksi diizinkan, buka detail peserta lalu **Akses Edit Ulang**. Isi alasan dan batas waktu, lalu tekan **Buka akses edit ulang**. Minta wali menyimpan koreksi. Periksa hasilnya beserta riwayat sebelum menuntaskan pemeriksaan. Untuk mengakhiri dispensasi lebih cepat, isi alasan penutupan dan tekan **Tutup akses sekarang**. Eskalasikan kepada superadmin jika tombol yang diperlukan tidak tersedia.

## 4. Sahkan berkas dan periksa nomor

1. Pastikan formulir sudah dikirim dan **seluruh berkas wajib** telah disetujui. Periksa kembali kartu peserta untuk memastikan tidak ada permintaan revisi yang masih menunggu. Piagam opsional dapat kosong.
2. Klik **Sahkan Berkas & Terbitkan Nomor** pada kartu anak yang benar. Baca konfirmasi dan setujui sekali.
3. Tunggu konfirmasi, lalu pastikan label berubah menjadi **Terverifikasi** dan kolom **No. Reg** menampilkan enam digit. Jika respons terlambat, muat ulang dan periksa status peserta terlebih dahulu.
4. Beri tahu wali bahwa bukti final sudah dapat dibuat dari dashboard pendaftar. Cocokkan penempatan gelombang dan jadwal dengan informasi resmi panitia. Siapkan pemeriksaan dokumen asli sebelum wawancara.

![Semua lampiran disetujui dan tindakan pengesahan tersedia](./assets/02-admin/07-pengesahan.png)

![Peserta terverifikasi dengan nomor resmi sesudah pengesahan](./assets/02-admin/08-nomor.png)

**Jika pengesahan belum berhasil**, periksa status formulir dan setiap persyaratan wajib. Jika seluruh syarat sudah terpenuhi tetapi nomor tetap belum terbit, sampaikan waktu kejadian dan nama periode kepada superadmin agar riwayat tindakan dapat ditelusuri. Untuk membantu wali, PTSP melayani pada hari kerja pukul **07.00 – 15.00 WIB**.
