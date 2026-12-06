# Panduan pendaftar dan wali murid

[Alur sistem dan peran](./00-alur-sistem-dan-peran.md)

Gunakan **satu akun untuk satu anak**. Saudara kandung menggunakan NIK masing-masing dan dapat memakai nomor kontak wali yang sama. Siapkan KK, akta kelahiran, data orang tua dan data sekolah asal sebelum mulai.

```mermaid
flowchart LR
    A[Daftar] --> B[Aktivasi dan masuk]
    B --> C[Isi formulir]
    C --> D[Pilih program dan unggah]
    D --> E[Tinjau dan kirim]
    E --> F[Unduh bukti pengiriman]
    F --> G[Pantau catatan panitia]
    G -->|Perlu perbaikan| H[Ganti lampiran]
    H --> G
    G -->|Disahkan| I[Unduh bukti final]
```

## 1. Baca informasi jalur

Buka beranda dan baca bagian **Unggulan & Reguler**. Periksa kegiatan khas masing-masing program dan jadwal periode. Pilihan yang tersimpan pada pendaftaran ditentukan di langkah **Program** dalam portal anak.

![Perbandingan Program Unggulan dan Reguler pada beranda](./assets/01-user/02-jalur.png)

## 2. Daftarkan akun dan verifikasi nomor wali

1. Buka **Daftar**. Masukkan NIK anak sebanyak 16 digit, nama lengkap persis seperti di akta, dan nomor telepon wali. Untuk pendaftaran mandiri, nomor WhatsApp dan persetujuan kanal WhatsApp diperlukan agar OTP dapat dikirim; bila wali tidak menggunakan WhatsApp, minta bantuan aktivasi melalui PTSP.
2. Baca pernyataan, setujui penggunaan data, setujui komunikasi WhatsApp, lalu tekan **Daftar & Kirim Kode OTP**.
3. Masukkan enam digit OTP pada halaman aktivasi. Kode berlaku lima menit dengan batas lima percobaan salah. Gunakan kode terbaru jika meminta pengiriman ulang.
4. Setelah verifikasi berhasil, kata sandi awal dibuat dan ditampilkan satu kali, serta dikirim melalui WhatsApp. Catat secara pribadi. Masuk dengan NIK anak dan kata sandi itu; penggantian pertama tidak wajib. Dashboard mengingatkan wali selama kata sandi awal masih digunakan.
5. Jika kata sandi hilang, gunakan **Lupa Kata Sandi** untuk verifikasi OTP dan membuat kata sandi baru sendiri. Jangan gunakan tautan lama kirim ulang kata sandi. Jika tidak memiliki akses WhatsApp/nomor terdaftar, hubungi PTSP untuk verifikasi identitas.

![Formulir pendaftaran akun anak](./assets/01-user/03-daftar.png)

![Halaman aktivasi dan pengisian OTP](./assets/01-user/04-aktivasi.png)

![Halaman masuk menggunakan NIK anak](./assets/01-user/05-masuk.png)

## 3. Isi formulir secara bertahap

**Biodata.** Salin nama, tempat dan tanggal lahir dari akta. Lengkapi jenis kelamin, identitas keluarga dan kolom lain sesuai kondisi anak. Sistem menghitung usia terhadap tanggal acuan periode. Simpan dan lanjutkan.

![Formulir biodata calon siswa](./assets/01-user/06-biodata.png)

**Alamat.** Isi jalan, RT, RW, kode pos dan jarak ke madrasah. Pilih wilayah secara berurutan dari provinsi, kabupaten/kota, kecamatan, lalu desa/kelurahan. Jika mengubah wilayah induk, pilih kembali wilayah di bawahnya.

![Pilihan wilayah berjenjang dan rincian alamat](./assets/01-user/07-alamat.png)

**Orang tua atau wali.** Lengkapi bagian ayah dan ibu sesuai status masing-masing. Periksa nama, kontak, pekerjaan, pendidikan serta alamat. Jika ada wali, ikuti kolom yang sesuai dengan kondisi keluarga.

![Rincian orang tua dan alamat keluarga](./assets/01-user/08-orang-tua.png)

**Pendidikan asal.** Pilih jenis pendidikan yang pernah diikuti. Jika berasal dari TK/RA, cocokkan nama lembaga, NPSN dan kota dengan keterangan sekolah.

![Pilihan pendidikan dan identitas sekolah asal](./assets/01-user/09-pendidikan.png)

**Program.** Pilih salah satu program yang tersedia pada periode berjalan dan simpan. Periksa program yang tercatat sebelum mengirim pendaftaran.

![Pemilihan program pada periode aktif](./assets/01-user/10-program.png)

## 4. Unggah berkas digital

Buka **Dokumen**. Siapkan satu berkas yang jelas per jenis persyaratan. Pastikan semua tepi halaman terlihat dan tulisan terbaca saat diperbesar. Ikuti batas yang ditampilkan untuk periode Anda. Pada konfigurasi contoh, batas tiap berkas adalah **5 MB**.

| Jenis unggahan | Ketentuan pada contoh |
|---|---|
| Kartu Keluarga | Wajib. PDF, JPG atau PNG |
| Akta Kelahiran | Wajib. PDF, JPG atau PNG |
| Pas foto calon siswa ukuran 3×4 | Wajib. JPG atau PNG |
| Surat Keterangan Aktif TK/RA | Wajib. PDF, JPG atau PNG |
| Bukti NISN dari TK/RA | Wajib. PDF, JPG atau PNG |
| Sertifikat atau piagam kejuaraan | Opsional. PDF, JPG atau PNG |

Pilih file pada kartu yang sesuai, tekan tombol unggah, lalu periksa nama file serta statusnya. Ulangi untuk tiap jenis. Untuk mengganti salinan, pilih file baru pada kartu yang sama dan isi alasan penggantian bila perlu. Riwayat membantu panitia membedakan versi.

![Enam kartu dokumen dengan status dan tindakan unggah](./assets/01-user/11-dokumen.png)

## 5. Tinjau dan kirim

Buka **Tinjau**. Cocokkan biodata, alamat, data keluarga, sekolah, program dan kelengkapan dokumen. Kembali ke langkah terkait jika ada kesalahan. Baca pernyataan wali, centang persetujuan, masukkan nama wali dan tekan tombol kirim. Tunggu konfirmasi bahwa pendaftaran telah dikirim.

![Ringkasan pendaftaran dan persetujuan wali sebelum pengiriman](./assets/01-user/12-tinjau.png)

## 6. Unduh bukti sesuai tahap

**Sesudah mengirim.** Dari dashboard, tekan **Buat Bukti Pengiriman**. Pada **Riwayat versi PDF**, pilih **Unduh PDF** di baris terbaru. Bukti pengiriman (`SUBMISSION_RECEIPT`) memuat QR. Pada tahap ini nomor resmi masih menunggu pengesahan.

![Tautan unduh bukti pengiriman pada riwayat PDF](./assets/01-user/13-bukti-pengiriman-unduh.png)

![Halaman pertama bukti pengiriman yang diunduh](./assets/01-user/13-bukti-pengiriman.png)

![QR verifikasi pada halaman verifikasi bukti pengiriman](./assets/01-user/13-bukti-pengiriman-qr.png)

**Sesudah disahkan.** Kembali ke dashboard dan tekan **Buat Bukti PDF Final**, lalu **Unduh PDF** pada baris bukti final terbaru. Periksa nama, program, nomor enam digit dan QR. Simpan PDF untuk keperluan PTSP dan wawancara. Untuk mengecek bukti, pindai QR dan buka halaman verifikasi. Pada gambar latihan, QR mengarah ke lingkungan lokal.

![Riwayat unduh setelah bukti final diterbitkan](./assets/01-user/14-bukti-final-unduh.png)

![Halaman pertama bukti final dengan nomor pendaftaran](./assets/01-user/14-bukti-final.png)

![QR verifikasi pada halaman verifikasi bukti final](./assets/01-user/14-bukti-final-qr.png)

## Pertanyaan umum

**OTP belum sampai atau sudah kedaluwarsa.** Periksa nomor dan koneksi WhatsApp. Tunggu sampai tombol kirim ulang tersedia. Jika nomor lama sudah tidak dapat diakses, hubungi PTSP untuk verifikasi identitas. Jangan memberikan OTP atau kata sandi kepada siapa pun.

**NIK sudah terdaftar.** Untuk akun aktif, gunakan **Masuk** atau **Lupa Kata Sandi**. Untuk akun yang belum aktif, lanjutkan pemulihan dengan identitas anak yang sama. Hubungi PTSP jika data awal tidak cocok.

**Unggahan gagal atau persyaratan sekolah asal sulit dipenuhi.** Periksa format dan ukuran pada kartu. Jika dokumen wajib memang tidak tersedia untuk kondisi anak, mintalah petunjuk panitia sebelum mengirim formulir.

**Ada catatan revisi.** Buka kartu berkas yang disebut panitia, baca alasannya, ganti salinan dan periksa status kembali. Jika akses perubahan sudah ditutup, sampaikan permintaan koreksi kepada panitia.

**Bukti belum bernomor atau versinya kedaluwarsa.** Sebelum pengesahan, simpan bukti pengiriman. Setelah pengesahan, buat bukti final dari dashboard. Jika data berubah dan tersedia tombol **Perbarui**, buat ulang PDF dan simpan versi terbaru. Untuk kepastian jadwal, hubungi PTSP pada hari kerja pukul **07.00 – 15.00 WIB**.
