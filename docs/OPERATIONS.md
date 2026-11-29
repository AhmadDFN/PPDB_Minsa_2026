# Catatan Operasional PPDB

**Status:** prasyarat dan prosedur pemeriksaan, bukan bukti panel resmi siap. Rancangan fitur di `tasks/`; status terakhir di `PROJECT_STATUS.md`.

## Lingkungan

- `ahmaddanyfn.biz.id` adalah situs uji dummy yang boleh direset meski `APP_ENV=production`. Panel resmi MIN 1 Kota Madiun berada di lingkungan lain. Jangan memindahkan data uji, akun seeder, atau rahasia uji ke panel resmi.
- Panel resmi perlu domain HTTPS, `APP_DEBUG=false`, PHP/ekstensi yang sesuai, MySQL/MariaDB InnoDB UTF8MB4, private storage di luar akses web, cron/worker antrean, serta monitoring dan petugas PTSP 07.00–15.00 WIB pada hari kerja.
- Sebelum rilis, periksa batas upload server terhadap maksimum berkas aplikasi 5 MB; verifikasi kemampuan render PDF termasuk foto PNG/JPG. Catat hasil aktual, bukan hanya nilai konfigurasi yang direncanakan.

## Perubahan skema dan data

1. Inventaris status migrasi, tabel, indeks/FK, dan volume data pada target; periksa khusus migrasi wilayah yang pernah gagal di situs uji.
2. Buat backup konsisten basis data **bersama** `storage/app/private`, termasuk metadata hash dokumen/PDF. Simpan salinan kunci rahasia dalam vault terpisah dan batasi aksesnya; jangan menaruh password database sebagai argumen CLI atau di dokumen/log.
3. Uji restore backup pada lingkungan terisolasi, cocokkan jumlah baris, berkas privat, hash, akses QR, dan login dummy. Jangan menguji restore di server yang melayani pendaftar.
4. Tinjau migrasi additive dan rencana rollback, lalu jalankan hanya setelah persetujuan rilis yang diperlukan. `migrate:fresh`, `migrate:refresh`, dan `db:wipe` dilarang pada staging dan panel resmi.

## WhatsApp, OTP, dan gangguan

- Kanal resmi WhatsApp Business Platform boleh dipakai setelah persetujuan akun/template. Jika belum tersedia, Fonnte dapat menjadi kanal awal hanya setelah uji operasional, consent, monitoring, pembatas laju bersama, prioritas OTP, dan fallback PTSP selesai.
- Respons `accepted` gateway tidak membuktikan pesan diterima perangkat. Periksa status pasti/tidak pasti, perangkat, saldo, queue, worker, dan log tersanitasi. Jangan mengulang pesan berstatus tidak pasti tanpa rekonsiliasi.
- Bila antrean padat, portal menjelaskan bahwa OTP sedang menunggu atau belum terkirim; jangan memulai masa berlaku 5 menit saat masih menunggu slot. Bila WA tidak disetujui/tidak dapat dipakai, panitia membantu melalui PTSP setelah verifikasi identitas. Ganti nomor juga hanya di PTSP.
- Jangan menulis NIK penuh, OTP, password sementara, token Fonnte, Authorization header, atau body pesan rahasia di dokumen, job, log, maupun respons.

## Gerbang rilis

Ikuti checklist rinci `tasks/03-refactoring-plan.md`: tes otomatis 100% lulus, audit dependensi, Pint/build, uji MariaDB, aksesibilitas, UAT lintas role, QR fisik, backup/restore, latihan worker gagal, dan keputusan tertulis pemilik. Uji di situs dummy bukan persetujuan panel resmi.
