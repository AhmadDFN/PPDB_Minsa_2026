# Panduan superadmin

[Alur sistem dan peran](./00-alur-sistem-dan-peran.md)

Superadmin menyiapkan layanan sebelum pendaftaran dibuka dan memantau pelaksanaannya. Gunakan akun staf pribadi di `/admin/login`. Setelah masuk, pastikan panel menampilkan menu konfigurasi, akun administrator, laporan dan audit sesuai peran.

![Halaman masuk staf untuk akun superadmin](./assets/03-superadmin/01-masuk.png)

## 1. Siapkan periode dan jadwal

1. Buka **Periode Pendaftaran** dan tinjau tahun akademik, rentang waktu, status serta jumlah pendaftar yang sudah terkait dengan setiap periode.
2. Pilih **Tambah periode** untuk penerimaan baru atau **Edit** pada baris yang dimaksud. Isi nama periode, tahun akademik, tanggal dan jam mulai–selesai dalam WIB, tanggal referensi usia dan status. Tambahkan keterangan bila diperlukan.
3. Periksa tanggal referensi usia dengan saksama. Tanggal ini menjadi dasar penghitungan usia anak pada periode tersebut. **1 Juli adalah tanggal default yang disarankan** (mengikuti tahun pertama tahun akademik), tetapi Anda dapat menentukan tanggal lain sesuai kebijakan madrasah; tanggal yang sudah dipilih manual tidak ditimpa otomatis. Simpan formulir, periksa kembali baris periode, lalu gunakan **Aktifkan** ketika layanan siap dibuka. **Tutup** mengubah ketersediaan periode bagi pengguna.
4. Periksa program yang ditawarkan dan daftar persyaratan dokumen untuk periode itu. Cocokkan penandaan wajib/opsional, urutan, tipe file dan batas ukuran dengan petunjuk yang diberikan kepada wali.

![Daftar periode dengan rentang tanggal dan status](./assets/03-superadmin/02-periode.png)

![Formulir periode termasuk tanggal acuan usia](./assets/03-superadmin/02-periode-edit.png)

**Jadwal wawancara.** Pada modul gelombang wawancara, periksa periode aktif dan gelombang yang sudah ada. Untuk gelombang baru, isi nomor dan judul gelombang, tanggal, waktu mulai–selesai, kuota sesi, urutan awal–akhir serta lokasi/keterangan. Periksa rentang agar sesuai dengan peserta yang hendak dijadwalkan. Simpan jadwal dan cocokkan hasilnya dalam daftar. Kuota pada formulir ini mengatur kapasitas sesi wawancara. Pendaftaran anak tetap terbuka sesuai periode tanpa kuota pendaftaran.

Pada versi terdokumentasi, alur tinjau dan tombol khusus **Kirim Jadwal** atau **Kirim Perubahan Jadwal** masih tercatat sebagai pekerjaan terbuka. Konfirmasikan jadwal dengan panitia sebelum menyampaikan waktu hadir kepada wali.

## 2. Atur identitas institusi

Buka **Pengaturan Sistem & Branding**, tinjau bagian **Identitas Nama Institusi**, masukkan nama tampilan yang disahkan dan tekan **Simpan Perubahan**. Muat kembali halaman untuk memeriksa nilai tersimpan.

![Pengaturan nama tampilan institusi](./assets/03-superadmin/03-pengaturan.png)

## 3. Kelola akun panitia dan hak akses

Pada **Akun Administrator**, cari staf melalui nama atau email dan gunakan filter status. Periksa kembali alamat email sebelum mengirim undangan atau tautan pemulihan.

![Daftar akun staf, peran, status dan tindakan per akun](./assets/03-superadmin/04-panitia.png)

- **Tambah Admin** membuka formulir nama, email dan telepon untuk akun panitia. Tekan **Simpan**, lalu periksa status akun pada daftar. Staf menyelesaikan aktivasi melalui undangan. Jika masih menunggu aktivasi, tersedia **Kirim ulang undangan**.
- **Edit** digunakan untuk memperbarui data staf. **Reset password** mengirim tautan pemulihan ke alamat akun. **Nonaktifkan** digunakan ketika penugasan berakhir. Periksa identitas penerima dan baca konfirmasi sebelum menyimpan tindakan.

![Formulir tambah akun Admin PPDB](./assets/03-superadmin/04-tambah-admin.png)

Buka **Roles & Permissions** untuk melihat jumlah akun serta izin tiap peran. Pada baris `admin_ppdb`, klik **Atur permission**, tinjau izin yang dapat diubah, pilih sesuai penugasan dan simpan. Perubahan berlaku bagi seluruh pemegang peran tersebut. Peran yang bertanda **Dilindungi** dikelola sistem. Periksa akses operasional melalui akun staf dengan peran terkait.

![Daftar peran dan penanda peran yang dilindungi](./assets/03-superadmin/05-peran.png)

![Pengaturan izin pada peran Admin PPDB](./assets/03-superadmin/05-izin.png)

## 4. Baca rekap dan unduh laporan

Buka **Laporan PPDB**. Pilih periode, program, rentang tanggal pengiriman atau status verifikasi, lalu tekan **Terapkan Filter**. Baca jumlah formulir terkirim dan rincian per program, periode serta status dokumen. Jumlah pada bagian status dokumen menghitung lampiran, sehingga satu peserta dapat menyumbang beberapa baris hitungan.

Klik **Unduh CSV** pada tampilan yang sudah difilter. Buka hasilnya di aplikasi spreadsheet dan cocokkan periode serta cakupannya dengan filter. Simpan dan bagikan hanya kepada petugas yang berwenang. Pilih **Reset** untuk kembali ke tampilan awal.

![Filter, rekap pendaftaran dan tombol unduh CSV](./assets/03-superadmin/06-laporan.png)

## 5. Telusuri log aktivitas

Untuk menelusuri pengesahan atau perubahan berkas, buka menu audit dan batasi tanggal terlebih dahulu. Pilih **Sumber**, **Aktivitas**, atau **Aktor**. Gunakan pencarian aman berdasarkan nomor registrasi atau nama aktor. Cocokkan waktu, aktor, kategori, objek terkait dan ringkasan aktivitas dengan detail peserta.

Jika hasil kosong, longgarkan satu filter atau perluas rentang tanggal. Periksa status sumber audit yang ditampilkan. Jika ada sumber yang belum tersedia, laporkan sumber dan waktu pemeriksaan kepada pengelola teknis. Untuk eskalasi, catat nomor registrasi, tindakan dan waktu WIB. Jaga kerahasiaan identitas keluarga serta kredensial.

![Filter dan kronologi tindakan pada log audit](./assets/03-superadmin/07-audit.png)
