# Livetest pendaftar: registrasi dan aktivasi OTP — 1 Desember 2026

Lingkungan: situs uji `https://ahmaddanyfn.biz.id/`, Chromium headed, akun pendaftar sintetis baru, nomor WhatsApp uji pemilik. Situs ini bukan panel resmi MIN. Identitas uji, OTP, password, token gateway, dan sesi browser tidak disimpan di laporan.

| Langkah | Hasil yang teramati |
| --- | --- |
| Buka beranda dan `/daftar` | PASS; halaman registrasi tampil. Tantangan Cloudflare pertama memberi 403 sementara, lalu halaman terbuka. |
| Kirim registrasi | PASS; `POST /daftar` mengarah ke `/aktivasi`. |
| Tampilan OTP | PASS; input OTP terlihat dan kartu memiliki `opacity: 1`, sehingga bug kartu transparan tidak muncul pada situs ini. |
| Pengiriman dan verifikasi OTP asli | PASS; pemilik mengonfirmasi pesan masuk, memasukkan kode sendiri di browser, lalu situs mengarah ke `/login` dengan pemberitahuan verifikasi berhasil. |
| Password sementara | PASS penerimaan; pemilik mengonfirmasi pesan terpisah masuk. Nilainya tidak dibaca atau dicatat agen. |
| Login pendaftar | PASS; pemilik memasukkan password sendiri, dashboard pendaftar terbuka. Muat ulang dashboard menghasilkan HTTP 200 dan sesi tetap aktif. |
| Kesalahan aplikasi | Tidak terlihat HTTP 500 atau uncaught page error pada rangkaian ini. Satu console error 403 berasal dari tantangan Cloudflare awal. |

**Keputusan aturan:** Login pertama membuka dashboard dan UI memberi label **“Ganti Kata Sandi (Opsional)”**. Pemilik menegaskan ganti password pertama opsional dan password awal berasal dari tanggal lahir dalam NIK. Dokumen rancangan diperbarui mengikuti keputusan tersebut. Pola password dapat ditebak; mitigasi sebelum peluncuran panel resmi tetap menjadi pekerjaan terbuka.

**Batas uji:** Form biodata, unggahan, submit, PDF/QR, lupa password, kirim ulang OTP, akses lintas akun, dan admin tidak diuji pada putaran ini. Akun sintetis DRAFT tetap ada pada situs uji; belum ada penghapusan atau reset data. Hasil ini membuktikan alur di situs uji pada waktu pengujian, bukan kesiapan panel resmi.
