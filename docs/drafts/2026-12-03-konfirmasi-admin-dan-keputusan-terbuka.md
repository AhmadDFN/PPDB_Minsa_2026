# Draft konfirmasi admin dan keputusan terbuka

**Status:** Draft untuk pembahasan. Belum menjadi keputusan bisnis atau izin implementasi.
**Disiapkan:** 3 Desember 2026 (WIB)
**Konteks:** Aplikasi masih diuji dengan data dummy. Situs pribadi adalah lingkungan uji; situs resmi PPDBM terpisah. Pembukaan PPDBM direncanakan Juli 2027, menurut pemilik.

## Cara menggunakan draft

Admin bertugas meninjau pertanyaan di bawah dan mencatat keputusan, alasan, penanggung jawab, serta tanggal. Sampai dikonfirmasi, keputusan yang sudah tercatat pada PRD tetap menjadi acuan; jangan mengubah perilaku aplikasi, menjalankan migrasi, atau deploy berdasarkan draft ini.

| Status | Makna |
| --- | --- |
| Diputuskan | Sudah disepakati oleh pemilik/admin berwenang dan dicatat pada PRD |
| Perlu konfirmasi | Belum ada keputusan operasional dari admin bertugas |
| Perlu audit | Perlu diperiksa pada kode atau bukti uji |
| Tertunda | Tidak dikerjakan sebelum keputusan/prasyarat terpenuhi |

## 1. Consent WhatsApp dan layanan PTSP

**Kebijakan yang saat ini tercatat di PRD:** nomor wali tetap wajib sebagai kontak; persetujuan pengiriman WhatsApp terpisah dan opsional; tanpa persetujuan tidak ada pengiriman WA ke nomor tersebut dan aktivasi dibantu melalui PTSP. Ini tetap kebijakan dokumentasi sampai perubahan disahkan.

**Usulan pemilik untuk dibahas:** meninjau ulang rancangan kanal komunikasi karena WhatsApp diperkirakan menjadi kanal utama yang diharapkan keluarga saat PPDBM.

**Pertanyaan untuk admin bertugas:**

1. Apakah WA hanya kanal pilihan utama, atau akan diwajibkan sebagai syarat layanan? Apa kebijakan sekolah untuk wali yang tidak memiliki/menolak WA?
2. Persetujuan apa yang diperlukan, siapa yang memberikan persetujuan untuk anak, dan bagaimana cara mencatat persetujuan, pencabutan, tujuan pesan, serta versi pemberitahuan?
3. Apakah kanal yang disetujui sekolah WhatsApp Business Platform, Fonnte, atau opsi lain? Siapa pemilik akun, nomor pengirim, template, biaya, serta pemantauan operasional?
4. Pesan apa yang boleh dikirim melalui WA (OTP, sandi, status berkas, jadwal)? Informasi apa yang tidak boleh dimasukkan ke pesan?
5. Kapan PTSP menjadi fallback, siapa yang berwenang memverifikasi identitas dan membantu aktivasi/perubahan nomor, serta bukti minimal apa yang dicatat?
6. Apakah admin ingin aturan layanan melalui telepon tetap tersedia untuk kasus tanpa WA atau gangguan kanal?

**Batas keputusan:** jangan menganggap popularitas WA membuktikan semua wali memilikinya atau menyetujui pesan. Perubahan dari consent opsional ke wajib (atau model lain) adalah keputusan kebijakan sekolah dan harus disahkan sebelum mengubah PRD atau kode.

**Catatan admin:**

- Keputusan: _belum dikonfirmasi_
- Alasan/kebijakan sekolah: _menunggu admin bertugas_
- Penanggung jawab dan tanggal: _belum diisi_

## 2. Keamanan akun dan pemulihan

**Status:** Perlu audit. Risiko password awal yang diturunkan dari tanggal lahir pada NIK, penggunaan OTP, pemulihan akun, dan perubahan nomor belum menjadi bukti kesiapan produksi.

**Pertanyaan audit:**

- Apakah pola password awal masih diterima untuk penggunaan resmi? Mitigasi apa yang harus selesai sebelum Juli 2027?
- Bagaimana menangani OTP yang masih menunggu, gagal, atau status gateway-nya tidak pasti tanpa membuat akun terkunci atau mengirim duplikat?
- Jalur perubahan nomor apa yang memerlukan verifikasi PTSP, izin khusus, dan catatan audit?

**Catatan keputusan:** _menunggu audit kode dan konfirmasi admin_. Tidak ada implementasi baru yang disetujui oleh draft ini.

## 3. Nomor, pengesahan, PDF dan QR

**Arah rancangan yang telah tercatat:** nomor `YYNNNN` diterbitkan setelah seluruh berkas wajib disetujui dan panitia mengesahkan. Bukti setelah submit tidak bernomor; bukti setelah pengesahan bernomor. Keduanya bukan bukti kelulusan.

**Pekerjaan audit:** periksa konsistensi generator lama dan canonical, klik ganda/konkurensi, edit dan reopen pascapengesahan, QR versi lama, PII pada verifikasi publik, serta PDF berjadwal. SQLite tidak menggantikan uji MariaDB terisolasi.

**Status:** Perlu audit kode dan uji; bukan seluruhnya telah diverifikasi.

## 4. Pesan dan penjadwalan

**Status kebijakan saat ini:** PRD merancang peninjauan sebelum jadwal dikirim dan status jadwal dapat `menyusul`. Jalur tindak lanjut non-WA serta pengiriman jadwal perlu dicocokkan lagi dengan keputusan kanal pada bagian 1.

**Usulan untuk evaluasi admin:** jika WA disepakati sebagai kanal utama, siapkan pencatatan izin, pemantauan, status provider, pembatasan kirim, serta penanganan gangguan/nomor yang tidak dapat menerima WA. Hindari mengirim jadwal otomatis sebelum daftar penerima ditinjau.

**Status teknis:** antrean/outbox, status per penerima, rekonsiliasi hasil tidak pasti, pemetaan batch, dan kirim perubahan jadwal masih memerlukan audit/perencanaan. Jangan menafsirkan usulan ini sebagai aturan final tentang kewajiban WA.

## 5. Berkas fisik dan wawancara

**Arah rancangan yang telah tercatat:** seluruh pendaftar menjalani pemeriksaan berkas asli sebelum wawancara; hasil terakhir yang cocok diperlukan untuk membuka sesi. Jika berkas berubah, pemeriksaan relevan perlu diulang.

**Pekerjaan audit:** pastikan kode benar-benar memblokir sesi pada kondisi yang belum memenuhi syarat dan mencatat pemeriksa/waktu/hasil tanpa menyimpan salinan identitas yang tidak diperlukan.

## 6. Aksesibilitas dan verifikasi lintas basis data

**Pekerjaan audit:** ulangi pemeriksaan kontras, keyboard, modal, dan halaman terautentikasi; uji alur browser menggunakan akun/data dummy. Jalankan pengujian migration, constraint, transaksi, dan konkurensi hanya di MariaDB tes yang terisolasi.

**Batas bukti:** audit otomatis bukan sertifikasi WCAG; hasil SQLite bukan bukti konkurensi MariaDB. Catat perintah, versi, lingkungan, hasil, dan pengecualian setiap pengujian.

## 7. Audit dependensi

- `npm.cmd audit --omit=dev` pada 3 Desember 2026: `found 0 vulnerabilities` untuk dependensi production yang diperiksa.
- Composer 2.7.1 `audit --locked --no-interaction`: belum terverifikasi karena koneksi ke `https://packagist.org/api/security-advisories/` timeout (`curl error 28`). Ulangi saat koneksi tersedia; jangan menyebut hasil ini bersih.

## Gerbang sebelum implementasi atau rilis

1. Admin bertugas mengonfirmasi keputusan pada bagian 1 dan catatan lain yang menyangkut kebijakan sekolah.
2. Pemilik meninjau rancangan teknis dan menyetujui rencana implementasi terperinci.
3. Perubahan diuji lokal/terisolasi dengan data dummy; catat bukti dan batas hasil.
4. Review keamanan serta seluruh quality gate yang relevan selesai.
5. Migrasi, push, dan deployment mengikuti izin terpisah dalam `AGENTS.md`; uji situs pribadi tidak berarti situs resmi siap.
