# Status Proyek PPDB MIN 1 Kota Madiun

> **Catatan historis:** detail audit, tabel, dan laporan lama setelah bagian “Snapshot status sebelum closure AUTH v2” menggambarkan kode pada tanggal yang tertulis dan bukan status aktif 4 Desember. Status aktif, run terbaru, serta residual risk hanya diringkas sebelum penanda tersebut.

**Pembaruan:** 6 Desember 2026 — Final Human UAT staging: **DEPLOYED — READY FOR HUMAN UAT (pending OTP end-to-end test by human tester)**. Kode commit `b73c484` di-deploy ke `_main_app_new` pada Hostinger `ahmaddanyfn.biz.id` melalui Git clone + cron-based deployment. Database `u925451093_PPDB` di-migrate:fresh --seed dengan PHP 8.4.28 (`/opt/alt/php84/usr/bin/php`); 7 akun petugas (1 superadmin, 3 admin, 3 pewawancara) terverifikasi, 0 pendaftar/registrasi/periode. `.env` disalin dari deployment lama + staging UAT vars ditambahkan; `APP_DEBUG=false` diterapkan. config/route/view cache aktif. Storage symlink linked. HTTPS, Asia/Jakarta, locale id. Backup DB (`db-backup.sql`) dan `.env.bak` tersedia. Deployment lama (`_main_app`) tetap sebagai fallback. OTP WhatsApp (Fonnte) dikonfigurasi dari `.env` lama tetapi **NOT TESTED** — pengujian penerimaan OTP asli dilakukan oleh penguji manusia. GitHub repo PRIVATE, auto-deploy Hostinger dinonaktifkan. SSH shell belum tersedia (key belum ditambahkan ke hPanel); deployment dilakukan melalui Hostinger cron job API + Git deploy API.

**Pembaruan historis:** 5 Desember 2026 — Phase 7A local UAT parsial; belum production-ready. Playwright isolated SQLite rerun: 3 passed, 1 skipped (custom PTSP activation), 0 failed; synthetic runtime dibersihkan. UAT targeted: 107 passed, 1 skipped, 591 assertions pada 11 test files (registrasi, dokumen, PDF, notifikasi, batch/wawancara, rekap/audit). Satu run E2E sebelumnya gagal pada assert link unduh receipt; screenshot menampilkan success flash, feature test PDF lulus, dan rerun bersih lulus—indikasi test flake/asumsi selector, bukan bug aplikasi terkonfirmasi. Build Phase 6 lulus; schedule notification mobile, keyboard, dan axe belum diuji browser. PHASE 6 tetap PARTIAL sampai Owner UAT UI tersebut. Tidak ada akses production, pesan WhatsApp nyata, commit/push/deploy atau reset data.
**Fungsi:** sumber tunggal status implementasi aktual. Aturan bisnis: [`tasks/01-prd-dan-alur-terbaru.md`](tasks/01-prd-dan-alur-terbaru.md). Analisis teknis: [`tasks/02-arsitektur-dan-audit.md`](tasks/02-arsitektur-dan-audit.md). Rencana kerja: [`tasks/03-refactoring-plan.md`](tasks/03-refactoring-plan.md). Bukti E2E: runner E2E terbaru (laporan lama diarsipkan). Indeks dokumen: [`00-INDEX.md`](00-INDEX.md).

> **Batas penting:** keputusan atau rancangan bukan bukti implementasi. Hasil tes lama hanya berlaku pada kode, tanggal, dan lingkungan yang disebutkan pada catatannya. Status ini tidak menyatakan sistem siap rilis.

## Ringkasan eksekutif

**Status: belum siap diluncurkan ke panel resmi.** Aplikasi Laravel mempunyai modul utama pendaftaran, aktivasi OTP, formulir pendaftar, unggahan dokumen privat, pemeriksaan berkas, PDF/QR, pengelolaan admin, batch, dan wawancara. Namun, beberapa alur penting masih menyimpang dari rancangan, belum selesai, atau belum dibuktikan lintas lingkungan dan peran.

**Lingkungan:** `ahmaddanyfn.biz.id` adalah situs uji pribadi berdata dummy. `ppdbm.min1kotamadiun.sch.id` adalah situs resmi terpisah. Menurut pemilik, PPDBM direncanakan dibuka Juli 2027. Hasil uji dummy tidak membuktikan kesiapan sistem atau data situs resmi.

## Kebijakan AUTH terkini

Spec AUTH v2.0 yang disetujui Owner pada 3 Desember 2026 adalah otoritas untuk AUTH-01–19. WhatsApp wajib untuk OTP pendaftaran mandiri; wali tanpa WhatsApp dibantu PTSP. Perubahan kata sandi pertama opsional. Password awal hanya dihasilkan saat aktivasi pertama, ditampilkan satu kali dan dikirim pada jalur reguler; password hilang dipulihkan dengan OTP baru dan wali menentukan password baru. Tidak ada rotasi password awal berdasarkan NIK atau sesi aktivasi lama. Dokumen historis di bawah tetap disimpan sebagai snapshot dan bukan aturan aktif.

AUTH-10 menetapkan petugas boleh membantu resend OTP dengan rate limit, lalu fallback PTSP. AUTH-15 menetapkan pilihan password otomatis atau password wali pada aktivasi PTSP; AUTH-04 menetapkan perubahan pertama opsional. Perilaku tersebut telah diputuskan Owner. Status implementasinya dibedakan di matriks bawah dan tetap perlu bukti uji; jangan meminta keputusan ulang.

## Alur sistem menurut rancangan

1. Wali memasukkan data awal dan nomor kontak, lalu menjalani aktivasi akun melalui OTP.
2. Setelah aktivasi, wali mengisi biodata, alamat, orang tua/wali, pendidikan, pilihan program, dan mengunggah berkas.
3. Wali meninjau dan mengirim formulir. Status menjadi `SUBMITTED`; bukti tahap ini dirancang tanpa nomor.
4. Panitia memeriksa berkas unggahan. Setelah seluruh berkas wajib disetujui, panitia mengesahkan dan sistem menerbitkan nomor `YYNNNN`.
5. Superadmin mengelola batch; petugas berwenang meninjau daftar sebelum jadwal dikirim atau diubah.
6. Panitia memeriksa berkas asli sebelum wawancara. Pewawancara menjalankan sesi dan mencatat nilai/koreksi berjejak audit.
7. Sistem tidak menetapkan kelulusan, penolakan, ranking, seleksi akhir, daftar ulang, atau kuota pendaftaran.

Alur di atas adalah gambaran rancangan, bukan pernyataan bahwa setiap tahap sudah lengkap di kode.

## Implementasi dan gap utama

| Area | Yang tercatat sudah ada | Gap atau batas bukti |
| --- | --- | --- |
| Registrasi dan identitas | Akun pendaftar, lookup NIK dengan HMAC, aktivasi OTP, serta dukungan nomor wali yang dapat dipakai saudara kandung. | Password awal hanya dihasilkan pada aktivasi pertama; password hilang dipulihkan via OTP baru dan password pilihan wali. Tidak ada rotasi password awal berdasarkan NIK/sesi aktivasi lama. Pemulihan, resend OTP, dan OTP gagal/tidak pasti tetap memerlukan audit implementasi. Perubahan consent/PTSP lokal berada dalam status yang dirinci pada matriks implementasi di bawah. |
| Formulir dan dokumen | Form pendaftar, unggahan privat/revisi, pemeriksaan berkas, dan submit tersedia. | Uji end-to-end lintas peran dan kondisi gagal belum lengkap; ukuran/kualitas tampilan PDF, foto, GPS/map dan semua dokumen belum seluruhnya diterima. |
| Status, nomor, bukti | `DRAFT`/`SUBMITTED`, nomor `YYNNNN`, PDF bukti pengiriman dan PDF final bernomor tercatat tersedia. | Generator legacy, verifikasi QR bukti lama, pengesahan atomik/concurrency MariaDB, serta penguncian edit pascapengesahan masih perlu ditutup/dibuktikan. |
| Batch dan jadwal | Modul batch dan pemetaan tersedia. | Kuota harus konsisten dengan rentang; nomor yang terbit sebelum batch perlu dipetakan; review, kirim/perubahan jadwal dan status tiap penerima belum dibuktikan menyeluruh. |
| WhatsApp dan PTSP | Integrasi Fonnte dan penanganan timeout pernah diuji sebagian. Perubahan consent/PTSP berada di working tree lokal; status acceptance mengacu pada matrix di bawah. | Policy AUTH v2 sudah dirujuk oleh PRD. OTP yang gagal/tidak pasti, otorisasi, audit, limiter, antrean dan fallback masih memerlukan bukti implementasi; keputusan kebijakannya tidak dibuka ulang. |
| Wawancara | Tahap, sesi, nilai, rekap, dan koreksi tercatat ada. | Pemeriksaan fisik asli seluruh pendaftar dan server-side hold sebelum wawancara belum dibuktikan tersedia. |
| UI dan aksesibilitas | Blade/Tailwind; landing mobile diuji pada beberapa lebar layar. | Pa11y menemukan masalah kontras pada empat halaman publik. Audit keyboard, pembaca layar, modal admin, dan seluruh halaman terautentikasi belum selesai. |
| Operasi | Ada catatan hosting, backup, antrean, dan rilis. | Migrasi/constraint/concurrency MariaDB terisolasi, backup-restore, worker, beban, UAT penuh, dan rehearsal panel resmi belum lengkap. |

Temuan per file, prioritas, dan usulan teknis ada di `tasks/02-arsitektur-dan-audit.md`. Checklist pekerjaan ada di `tasks/03-refactoring-plan.md`.

## Bukti verifikasi implementasi (checkpoint terakhir yang tercatat)

**Checkpoint terakhir yang dilaporkan (4 Des 2026):** full suite 497 tests, 479 passed, 18 skipped, 0 failed, 2193 assertions. Skip: 17 memerlukan MySQL/MariaDB Test Lab terisolasi (sudah diverifikasi terpisah: 36/36 PASS, 234 assertions); 1 memerlukan runtime PHP tanpa GD (GD terpasang, skip by design).

Tes auth terarah setelah perubahan resend: 33/33 lulus, 190 assertions. Tes `test_first_login_with_temporary_password_allows_dashboard_and_optional_password_change` membuktikan login langsung ke dashboard, dashboard dapat diakses tanpa redirect wajib, dan perubahan password opsional. Tes phone-change sendiri lulus 8/8 saat dijalankan terpisah.

Playwright lokal SQLite/mock: `powershell.exe -ExecutionPolicy Bypass -File tests/e2e/run.ps1` lulus 3/3 (1 skipped), 2.0m — OTP visibility, full RBAC/dokumen/responsif, dan PTSP activation auto-password flow (admin issue token → guest activation form → auto password → one-time display). `php vendor/bin/pint --test` PASS (348 files), `npm audit --omit=dev` (0 vulnerabilities), `composer audit --no-dev` (0 advisories), Vite build PASS (`✓ built in 4.06s`), `git diff --check` exit 0 dengan CRLF/LF warnings pre-existing.

Acceptance policy AUTH-01–19: **APPROVED** menurut spec. Matrix implementasi setelah AUTH v2 essential closure: AUTH-01 VERIFIED (WhatsApp wajib OTP); AUTH-02–05 VERIFIED (password lifecycle, `password_is_initial`, dashboard reminder); AUTH-06 VERIFIED (one-time encrypted display, `no-store`); AUTH-07 VERIFIED (OTP recovery); AUTH-08 VERIFIED (self-service phone change, dual OTP, 8/8 tests); AUTH-09 VERIFIED (PTSP phone change); AUTH-10 VERIFIED (admin-assisted OTP resend, rate limited); AUTH-11–14 VERIFIED (QR/link/manual, fragment+POST, `lockForUpdate`, single-use, 10-min TTL); AUTH-15 VERIFIED (auto + custom password choice, `password_is_initial` flag, one-time display); AUTH-16 VERIFIED (PTSP untuk wali tanpa WhatsApp); AUTH-17 BLOCKED (destructive reset perlu persetujuan terpisah); AUTH-18 VERIFIED (dependency audit lulus); AUTH-19 PARTIAL (hybrid testing done, load testing deferred). AUTH concurrency MariaDB: OTP single-use + PTSP token single-use, 2/2 PASS.

WP-01/02: PARTIAL (source/dependency changes exist; audit/test gates lulus, kriteria penerimaan lebih luas belum ditinjau). WP-03–06: VERIFIED for AUTH scope (auth focused tests lulus; full RBAC + PTSP E2E lulus). WP-07: VERIFIED (test coverage dan full suite lulus; MariaDB concurrency 36/36 PASS). WP-08: VERIFIED (DB concurrency MariaDB diverifikasi: communication 5/5, registration 4/4, auth 2/2). WP-09: PARTIAL. WP-10: VERIFIED (fragment/QR/manual code source/tests ada, PTSP E2E browser flow lulus). WP-11: PARTIAL/NOT VERIFIED. WP-12: PARTIAL (perubahan manual/status saja; UI/accessibility audit penuh belum dilakukan). WP-13: VERIFIED (SQLite full suite + MySQL Test Lab 36/36 diverifikasi terpisah). WP-14: BLOCKED menunggu keputusan scope k6. WP-15: PARTIAL. WP-16: PARTIAL (status, roadmap, checklist, manual pendaftar, dan dokumentasi inti diperbarui; audit silang seluruh manual tetap terbuka). WP-17: COMPLETED (independent security review AUTH-15 + deadlock fix — no issues found). WP-18: PARTIAL (full suite, build, lint, audits, E2E AUTH lulus; accessibility menyeluruh, load testing, dan registration numbering coverage belum selesai).

MariaDB concurrency diverifikasi (36/36 PASS). Aksesibilitas menyeluruh, load test, registration numbering coverage, dan rekonsiliasi seluruh manual masih belum selesai. Test Lab lokal tersedia: MariaDB 10.11.20 pada loopback, k6 v1.2.3 terpasang system-scope (scope tidak sesuai niat; jangan gunakan/uninstall sebelum keputusan Owner), dan axe-core 4.14.1 di `tests/e2e` saja.

Status WP-18: **PARTIAL**. Full suite, build, lint, audits, E2E AUTH, MariaDB concurrency, dan independent security review lulus. Accessibility menyeluruh, load testing, dan registration numbering coverage belum selesai. Jangan tandai production-ready.

FAQ landing dipertahankan tanpa perubahan pada finalisasi dokumentasi ini.

## Status working tree dan rilis

Working tree lokal memuat perubahan autentikasi, password lifecycle, pendaftaran, PTSP (termasuk AUTH-15 auto/custom password choice), nomor telepon, dokumentasi, dan aset build. Independent security review telah dilakukan terhadap perubahan AUTH-15 dan deadlock fix CommunicationConnectionService — tidak ditemukan masalah. Tidak ada klaim production-ready. Commit FAQ terpisah tidak membawa perubahan autentikasi lain.

Situs uji memakai data dummy; situs resmi adalah lingkungan terpisah. Tidak ada izin untuk data siswa nyata, pengiriman OTP/WhatsApp nyata, migrasi bersama, deployment, atau reset data existing.

## Bukti implementasi versus rancangan

Rancangan dan checklist tidak otomatis menjadi bukti implementasi. Gunakan acceptance matrix dalam `docs/superpowers/plans/2026-12-03-auth-security-v2.md` bersama hasil gate di atas; status WP-18 tetap PARTIAL sampai setiap gate yang memungkinkan selesai dan blocker dicatat.

## Audit PTSP historis — 3 Desember 2026

Audit sebelumnya menemukan token hash-only, TTL 10 menit, single-use dan lockForUpdate, tetapi token berada di URL path. Itu snapshot historis dan sudah digantikan oleh perubahan WP-10 lokal yang diuji pada 4 Desember. Rincian lama tetap menjadi riwayat, bukan status implementasi terkini.

## Uji lapangan dan operasi yang belum tertutup

Bukti livetest lama berlaku hanya pada kode/lingkungan saat diuji. Tidak ada uji komunikasi eksternal atau data nyata pada fase lokal ini. Kesiapan gateway, backup/restore, operasi worker, kapasitas production, migrasi MariaDB dan UAT tetap memerlukan pengujian/otorisasi tersendiri.

## Tata kelola perubahan

Tidak dilakukan commit/push/deployment atas perubahan auth/security. FAQ merupakan satu-satunya commit/push terotorisasi pada fase terbaru. Jangan jalankan migrasi, kirim OTP/WhatsApp nyata, reset data existing, atau deploy tanpa izin eksplisit dan prosedur `AGENTS.md`. Historical docs tetap dipertahankan sebagai snapshot; progres aktif dicatat pada status ini dan checklist `tasks/03`.

> Rincian status historis dan log lama dipindahkan ke arsip. Jangan gunakan untuk status terkini.
