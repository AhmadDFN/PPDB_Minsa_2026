# Buku panduan PPDB MIN 1 Kota Madiun
## Alur sistem dan pembagian peran

Panduan ini mengikuti aplikasi lokal MINSATAMA pada 30 November 2026. Nama, tanggal periode, nomor dan lampiran pada gambar adalah data latihan. Untuk layanan berjalan, gunakan periode, persyaratan, serta informasi panitia yang tampil pada portal resmi madrasah.

![Beranda PPDB dengan informasi periode dan akses pendaftaran](./assets/01-user/01-beranda.png)

Wali murid dapat mengisi formulir, mengirim salinan berkas dan memperoleh bukti secara daring. Panitia memeriksa unggahan sebelum menerbitkan nomor pendaftaran. Simpan dokumen asli untuk pemeriksaan sebelum wawancara. Sistem melayani administrasi hingga wawancara. Keputusan penerimaan siswa berada di luar lingkup panduan dan aplikasi.

### Siapa melakukan apa?

| Kegiatan | [Pendaftar / wali](./01-panduan-pendaftar.md) | [Admin / panitia](./02-panduan-admin.md) | [Superadmin](./03-panduan-superadmin.md) |
|---|---|---|---|
| Masuk ke sistem | NIK anak, portal pendaftar | Email staf, panel admin | Email staf, panel admin |
| Mengisi formulir, mengganti unggahan dan mengunduh bukti | Pendaftaran sendiri | Meninjau data peserta sesuai izin | Meninjau data peserta sesuai izin |
| Memeriksa lampiran, meminta revisi dan mengesahkan | Membaca catatan dan memperbaiki | Ya, sesuai izin verifikasi dan pengesahan | Ya |
| Melihat rekap dan mengekspor laporan | — | Ya, bila memiliki izin ekspor | Ya |
| Mengatur periode, program, akun staf dan hak akses | — | — pada peran bawaan | Ya |
| Memantau log audit lintas modul | — | — pada peran bawaan | Ya |

### Dari pendaftaran hingga pengesahan

```mermaid
flowchart TD
    A[Wali mendaftarkan NIK anak] --> B[Verifikasi OTP dan ganti kata sandi sementara]
    B --> C[Isi formulir dan pilih program]
    C --> D[Unggah berkas dan periksa ringkasan]
    D --> E[Wali menyetujui dan mengirim]
    E --> F[Status SUBMITTED]
    F --> G[Wali dapat mengunduh bukti pengiriman ber-QR]
    F --> H[Panitia memeriksa unggahan]
    H --> I{Semua berkas wajib disetujui?}
    I -->|Belum| J[Panitia memberi catatan pada berkas]
    J --> K[Wali memperbaiki berkas]
    K --> H
    I -->|Ya| L[Panitia mengesahkan pendaftaran]
    L --> M[Nomor YYNNNN terbit]
    M --> N[Wali dapat mengunduh bukti final bernomor dan ber-QR]
    M --> O[Panitia menindaklanjuti jadwal wawancara]
```

**Cara membaca status.** `DRAFT` berarti formulir masih berupa draf. `SUBMITTED` berarti wali sudah mengirim formulir. Setiap lampiran memiliki status pemeriksaan sendiri. Pengesahan dapat dikenali dari nomor enam digit dan label **Terverifikasi** di panel panitia. Dua digit awal mengikuti tahun penerimaan dan empat digit berikutnya adalah urutan bersama lintas program.

**Setelah pengesahan.** Ikuti jadwal wawancara yang telah dikonfirmasi panitia dan bawa berkas asli. Pemeriksaan fisik merupakan langkah layanan tersendiri. Jika informasi jadwal meragukan, hubungi PTSP pada hari kerja pukul **07.00 – 15.00 WIB**.

**Akun uji.** Daftar akun dummy untuk pengujian manual lokal tersedia di [Akun uji untuk pengujian manual](./04-akun-uji-manual.md). Jangan gunakan kredensial uji pada panel resmi.
