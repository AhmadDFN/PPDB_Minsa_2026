# 01 — PRD dan alur terbaru PPDB

**Tanggal rancangan:** 29 November 2026 (WIB)

**Status:** Acuan rancangan terbaru yang ditetapkan pemilik untuk konsolidasi dokumentasi; persetujuan perubahan kode dan kesiapan peluncuran tetap terpisah.

> **Keputusan pemilik 3 Desember 2026 — Authentication & Security v2.0:** spec [`../superpowers/specs/2026-12-03-auth-security-v2-design.md`](../superpowers/specs/2026-12-03-auth-security-v2-design.md) disetujui untuk AUTH-01–AUTH-19 dan mengesampingkan ketentuan auth yang berlawanan pada rancangan lama. WhatsApp wajib sebagai kanal OTP pendaftaran mandiri; wali tanpa WhatsApp dibantu via PTSP (AUTH-01, AUTH-16). Password awal hanya dibuat setelah OTP sah, mengikuti format AUTH-03, dan perubahan pertama bersifat opsional (AUTH-02–05). Seluruh persetujuan tetap terpisah dari bukti implementasi; status teknis mengacu ke `PROJECT_STATUS.md` dan checklist `tasks/03-refactoring-plan.md`.
**Catatan perubahan:** aturan consent WA opsional untuk OTP pendaftaran mandiri pada rancangan lama telah digantikan AUTH-01 (WhatsApp wajib; tanpa WhatsApp gunakan PTSP). AUTH-10 menetapkan resend petugas ber-rate-limit lalu fallback PTSP; AUTH-15 menetapkan pilihan password otomatis atau pribadi pada aktivasi PTSP. Keputusan settled; implementasi tetap dibuktikan terpisah di `PROJECT_STATUS.md`.
**Sumber status aktual:** `docs/PROJECT_STATUS.md`. Keputusan AUTH v2 yang disetujui pemilik mengatasi aturan auth lama yang berlawanan; aturan lain tetap mengikuti tabel PRD.

## 1. Tujuan dan batas lingkup

Menyiapkan aplikasi Laravel PPDB MIN 1 Kota Madiun yang sudah ada agar alur pendaftar, panitia, superadmin, dan pewawancara dapat diuji menyeluruh dan akhirnya diluncurkan di panel resmi. Pekerjaan berikutnya dimulai dengan audit penuh kode dan bukti uji, lalu perbaikan berprioritas. Bahasa antarmuka Indonesia, waktu `Asia/Jakarta`, layanan PTSP hari kerja 07.00–15.00 WIB.

Sistem mencakup pendaftaran kelas 1, verifikasi **berkas unggahan** untuk pengesahan, nomor antrean, pemetaan dan pengiriman jadwal wawancara, pemeriksaan berkas fisik asli saat hadir, pelaksanaan wawancara, rekap serta koreksi nilai berjejak audit. Sistem tidak menetapkan kelulusan/penolakan, ranking, seleksi akhir, daftar ulang, atau kuota pendaftaran.

**Lingkungan:** `ahmaddanyfn.biz.id` adalah situs publik untuk uji dengan data dummy meski `APP_ENV=production`. Panel resmi MIN akan berada di tempat terpisah, dimulai tanpa data dummy, akun/kata sandi staf lama, atau kunci uji. Deployment ke lingkungan mana pun memerlukan persetujuan eksplisit pemilik dan prosedur rilis tersendiri.

## 2. Keputusan bisnis yang disahkan

| Area | Aturan |
| --- | --- |
| Identitas | Satu NIK untuk satu akun global; nomor WA orang tua boleh dipakai saudara kandung. NIK terenkripsi dan dicari melalui HMAC. |
| Registrasi & consent | Form awal: NIK, nama lengkap, nomor telepon wali, dan persetujuan data. OTP pendaftaran mandiri menggunakan WhatsApp wajib menurut AUTH-01; wali tanpa WhatsApp diarahkan ke PTSP (AUTH-16). Consent untuk tujuan pesan lain mengikuti ketentuan AUTH dan tidak boleh diasumsikan dari consent data. Pemulihan memakai nomor terdaftar; **penggantian nomor hanya setelah verifikasi identitas PTSP** (AUTH-08–09). |
| Aktivasi & password | Password awal baru dibuat setelah OTP sah (AUTH-02), memakai format/aturan AUTH-03 dan ditampilkan satu kali serta dikirim melalui kanal yang ditetapkan AUTH-06. Perubahan password pertama opsional (AUTH-04), dengan pengingat selama password awal digunakan (AUTH-05). Reset password memakai OTP pada nomor terdaftar (AUTH-07). Status teknis dan risiko ada di `PROJECT_STATUS.md`; keputusan bukan bukti implementasi. |
| Status | Registrasi hanya `DRAFT` dan `SUBMITTED`; submit atomik dan idempoten. Pengesahan adalah metadata/tahap terpisah, bukan status registrasi ketiga. |
| Dokumen | Maksimum 5 MB per berkas; simpan privat; penggantian menyimpan riwayat. Nomor tidak keluar sebelum semua dokumen wajib `APPROVED` dan panitia mengesahkan. |
| Bukti pengiriman | Setelah `SUBMITTED`, wali dapat mengunduh PDF bukti pengiriman ber-QR tanpa nomor. Setelah pengesahan, sistem menerbitkan versi bukti pendaftaran bernomor `YYNNNN`; versi dan perubahan dapat ditelusuri. QR lama tetap terverifikasi sebagai bukti pengiriman versi lama, dengan petunjuk mengunduh versi terbaru di portal. Keduanya bukan bukti kelulusan. |
| Nomor | `YYNNNN`, satu urutan global per tahun penerimaan di semua program; contoh `270001`; maksimal 9.999. Nomor stabil saat pemulihan, koreksi, atau penjadwalan ulang. |
| Jadwal | Saat pengesahan, tanggal/jam boleh `menyusul`. Superadmin mengatur batch; rentang nomor menentukan peserta dan kuota otomatis sama dengan panjang rentang. Setelah pemetaan, **admin PPDB atau superadmin** memeriksa daftar lalu menekan **Kirim Jadwal**. Tidak ada pengiriman jadwal otomatis saat pengesahan/pemetaan. Untuk wali tanpa persetujuan WA, panitia menelepon dan mencatat hasilnya; jadwal tetap terlihat di portal. |
| Perubahan jadwal | Admin PPDB atau superadmin memeriksa penerima terdampak lalu menekan **Kirim Perubahan Jadwal**; hanya penerima terdampak mendapat pesan/telepon sesuai persetujuan WA. |
| Koreksi setelah pengesahan | Data/berkas terkunci. Panitia dapat membuka akses koreksi terbatas dengan alasan dan jejak audit; nomor tetap; berkas pengganti perlu persetujuan ulang; wawancara ditahan sampai aman dilanjutkan. |
| Pemeriksaan fisik | **Semua** wali menunjukkan berkas asli kepada panitia sebelum sesi wawancara. Pengesahan daring dan nomor tidak menunggu pemeriksaan fisik; sesi wawancara wajib menunggu catatan cocok/selesai dari panitia. |
| Selisih dokumen fisik | Nomor tetap, panitia mencatat selisih dan menahan wawancara sampai koreksi serta pemeriksaan ulang selesai. |
| Nomor hampir habis | Tampilkan peringatan sebelum 9.999; pendaftaran tetap dapat masuk; jika habis, tahan pengesahan berikutnya dan eskalasi ke pemilik. Tidak diam-diam mengganti format nomor. Perkiraan volume kurang dari 7.000/tahun. |
| WhatsApp | Pilihan utama kelak WhatsApp Business Platform resmi; **Fonnte yang teruji cukup sebagai kanal awal** jika persetujuan resmi belum siap, dengan pemantauan dan fallback PTSP. Tidak ada angka laju kirim yang dijamin bebas pemblokiran. |
| Gangguan WA | Saat antrean ramai, tampilkan perkiraan tunggu/kondisi sibuk dan kesempatan mencoba lagi; saat kanal gagal berkepanjangan atau wali menolak WA, ada jalur bantuan PTSP dengan verifikasi identitas dan aktivasi sekali pakai yang diaudit. |

## 3. Alur dan kriteria penerimaan

### Pendaftar dan wali

1. Wali menyetujui pernyataan data dan secara terpisah memilih persetujuan WA. Nomor telepon tetap wajib sebagai kontak, tetapi penolakan WA berarti sistem tidak mengirim WA dan menawarkan jalur PTSP. Sistem mencegah NIK ganda dan tetap mengizinkan nomor yang sama untuk saudara.
2. OTP aktivasi/pemulihan berlaku 5 menit sejak **benar-benar diproses untuk kirim**, 6 digit, paling banyak 5 salah; tidak ada OTP plaintext di log, respons, atau payload antrean. Resend tidak merusak OTP yang masih berguna sebelum pesan baru siap dikirim. Saat kapasitas penuh, UI menyatakan bahwa pesan belum terkirim, memberi estimasi/anjuran tunggu tanpa mengaku sudah diterima HP. Pemulihan sandi dan aktivasi dipisah konteksnya. Nomor tujuan yang berbeda dari nomor tersimpan tidak diterima oleh pemulihan mandiri; wali diarahkan ke PTSP.
3. Setelah aktivasi, wali mengisi biodata, alamat, orang tua, pendidikan, program, dan berkas; melihat kelengkapan, pratinjau privat dan PDF draf. Umur dihitung dari tanggal acuan periode, tidak disimpan.
4. Submit final menghasilkan `SUBMITTED` tepat satu kali dan PDF bukti pengiriman ber-QR **tanpa nomor**. Setelah panitia mengesahkan berkas, terbit versi bukti pendaftaran dengan nomor `YYNNNN`. Kedua versi dapat dibedakan dan diverifikasi tanpa membuka PII; keduanya bukan bukti kelulusan.
5. Setelah disahkan, formulir terkunci. Portal menampilkan nomor dan status jadwal `menyusul` sampai panitia menerbitkan jadwal. Koreksi hanya lewat pembukaan akses panitia.

### Panitia dan superadmin

1. Panitia memeriksa berkas unggahan, dapat menyetujui/meminta revisi/menolak berkas dengan alasan dan riwayat; pengesahan menolak dokumen wajib yang belum `APPROVED`, aman pada klik ganda/race, dan mengeluarkan satu nomor global.
2. Superadmin membuat batch rentang nomor tanpa tumpang tindih; kuota dihitung dari rentang; sistem memetakan juga pendaftar bernomor **yang lebih dulu disahkan**. Daftar pratinjau menunjukkan nomor, nama seperlunya, batch, tanggal/jam, belum terpetakan, yang tertahan, jumlah penerima WA, dan daftar tindak lanjut telepon. Admin PPDB dan superadmin dapat memeriksa sebelum pengiriman.
3. **Kirim Jadwal** mencatat keputusan operator dan snapshot batch/penerima, mengantrekan satu pesan per penerima yang berhak dan setuju WA, serta mencegah duplikasi. Untuk yang menolak WA, buat tugas telepon dan catatan hasil panitia tanpa kiriman WA. Kegagalan sebagian dicoba ulang terbatas; penerima yang masih gagal terlihat untuk tindak lanjut tanpa mengirim ke semua lagi.
4. Perubahan batch sesudah pengiriman menunjukkan perbedaan lama/baru dan daftar terdampak. **Kirim Perubahan Jadwal** memerlukan pemeriksaan panitia dan menghasilkan versi pemberitahuan baru hanya untuk terdampak.
5. Pengecualian koreksi pascapengesahan mencatat alasan, operator, jangka waktu, perubahan dan hasil verifikasi ulang; pemetaan/undangan wawancara tidak boleh mengabaikan status tertahan.
6. Superadmin mengelola identitas institusi, kanal WA, template beserta contoh dan variabelnya, akun/role staf, audit, serta kesehatan antrean. Hak akses biasa tidak boleh menjadi akses superadmin. Panitia PTSP yang berwenang memverifikasi identitas sebelum mengganti nomor kontak dan mencatat bukti minimal, alasan, operator, dan waktu tanpa mengungkap NIK utuh.

### Pewawancara

1. Hanya role tahap yang tepat dapat mencari nomor dan membuka sesi yang diizinkan; sistem mensyaratkan catatan pemeriksaan berkas fisik asli untuk setiap pendaftar. Registrasi tertahan atau belum selesai pemeriksaan fisik tidak dapat diwawancarai.
2. Nilai, penguncian sesi, rekap, koreksi dengan alasan dan ekspor berjejak audit berjalan tanpa menghasilkan keputusan seleksi.

### Operasional

1. Antrean bersama memprioritaskan OTP tanpa membuat jadwal terabaikan; laju kirim per pengirim dapat diatur dan dihentikan. Nilai awal rancangan **maksimum satu pesan/10 detik per pengirim** adalah batas internal konservatif untuk diuji, **bukan aturan WhatsApp atau jaminan aman**. Perubahan laju perlu pemantauan pesan tertunda, kegagalan, dan kondisi perangkat/akun.
2. Status provider `accepted` tidak disamakan dengan `delivered`; respons tidak pasti tidak dicoba ulang membabi buta. Status dan alasan aman tampil untuk operator. Kegagalan worker/cron memicu peringatan dan runbook.
3. Situs uji memakai dummy dan izin pengiriman ke nomor uji yang telah diberikan pemilik; panel resmi memerlukan data bersih, rahasia baru, kesiapan kanal, backup/restore, dan persetujuan peluncuran terpisah.

## 4. Pendekatan yang dibandingkan

**Dipilih — monolit Laravel yang ada + antrean database.** Gunakan tabel `jobs` yang sudah ada, tambah outbox/ledger pesan transaksional, worker, pembatas laju global, prioritas OTP, pemantauan dan adapter provider. Cepat memanfaatkan Action/Service, model, dan kanal yang sudah ada. Kebutuhan operasional utama: membuktikan cron/worker Hostinger dan Supervisor di panel resmi.

**Alternatif — layanan pengiriman terpisah + Redis.** Pemisahan dan throughput lebih kuat, tetapi menambah server, operasi, deployment, dan ketergantungan sebelum peluncuran. Evaluasi ulang hanya jika pengukuran antrean Laravel tidak memenuhi kebutuhan.

**Tidak dipilih — kirim langsung/Fonnte `delay` saja.** Tidak memberi kontrol global saat banyak permintaan OTP individual dan tidak cukup untuk idempotensi, status per penerima, serta pemulihan kegagalan.

## 5. Batas bukti dan pertanyaan saat audit

> **Snapshot historis:** butir audit lama di bawah merekam temuan dan status pada 29 November 2026. Klaim yang mewajibkan penggantian kata sandi pertama atau menyebut consent WA opsional telah superseded oleh AUTH v2. Status implementasi terbaru ada di `docs/PROJECT_STATUS.md`.

- `docs/PROJECT_STATUS.md` melaporkan UAT pendaftar/admin/superadmin parsial dan sejumlah gate yang belum tertutup. Ini bukan bukti panel resmi siap.
- Gate lokal 29 November 2026: `php artisan test --compact` menghasilkan 399 tes, 381 lulus, 2 gagal (`LandingPeriodCardTest`), 16 skipped, 1.822 assertions. Pint, build, Composer audit, npm audit, dan diff check lulus. Ini baseline audit, bukan penerimaan peluncuran.
- Kode yang dibaca masih membuat OTP dan masa berlaku sebelum pengiriman sinkron; pengesahan masih mengirim WA saat transaksi; batch baru belum otomatis memetakan nomor lama; portal edit masih terbuka selama periode aktif. Alur PDF dua tahap di atas juga perlu diverifikasi terhadap kode saat ini. Semua ini adalah **temuan untuk audit/perbaikan berikutnya**, bukan fitur yang telah tersedia.
- Cabang aktivasi utama sudah membuat sandi sementara setelah OTP dan mewajibkan penggantian pada login pertama. Jalur set-password lama masih ada; evaluasi pemakaiannya sebelum menghapus. Pengiriman ulang sandi sementara mengubah hash sebelum keberhasilan WA dipastikan; ini risiko akun terkunci.
- Uji aksesibilitas otomatis halaman publik menemukan kontras teks rendah pada `/`, `/daftar`, `/login`, dan `/admin/login`; modal admin dan seluruh alur keyboard belum diaudit secara manual. Hasil awal ini tidak membuktikan seluruh UI lulus WCAG.

## 6. Standar antarmuka dan penerimaan UI

- Blade + Tailwind v4 + JavaScript biasa; GSAP/Lenis hanya di landing page bila manfaat terukur, dukungan `prefers-reduced-motion`, navigasi keyboard, dan kestabilan visual terbukti.
- Semua form mempunyai label terlihat yang terhubung ke kontrol, pesan kesalahan berbahasa Indonesia dan dapat diumumkan pembaca layar; validasi server tetap otoritatif. Fokus berpindah ke kesalahan pertama/ringkasan setelah submit gagal.
- Modal memiliki nama, fokus awal, perangkap fokus yang tepat, tombol tutup berlabel, penutupan Escape, dan pemulihan fokus. Tabel panjang responsif tanpa menyembunyikan informasi penting. Kontras teks minimal WCAG AA.
- Status OTP membedakan menunggu, diterima gateway, gagal, dan belum diketahui; tanggal/jam ditampilkan WIB. Bukti PDF dan laman QR membedakan bukti pengiriman lama dari bukti bernomor terkini.
- Audit perlu membandingkan dokumen lama dengan kode dan keputusan terbaru, tanpa menganggap checklist lama sudah selesai. Semua keputusan rinci yang tidak mengubah aturan bisnis boleh diselesaikan saat desain implementasi; perubahan aturan bisnis dikembalikan ke pemilik.

## 7. Rujukan aturan pesan

- [Kebijakan WhatsApp Business](https://business.whatsapp.com/policy/preview?lang=id_ID): persetujuan penerima dan pengelolaan komunikasi.
- [Panduan Fonnte](https://docs.fonnte.com/api-send-message/): `delay` untuk beberapa target; tidak menjadi pembatas bersama OTP individual.
- [Penjelasan Fonnte tentang status 0](https://docs.fonnte.com/about-state-0/): penerimaan API tidak selalu membuktikan penerimaan perangkat.

