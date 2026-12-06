# 03 — PPDB Launch Refactoring Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans after owner approval. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Menutup gap bisnis, keamanan, aksesibilitas, dan operasi agar PPDB dapat diluncurkan pada panel resmi setelah bukti UAT dan persetujuan pemilik.

**Architecture:** Pertahankan monolit Laravel, Action/Service, Blade dan database queue. Pecah pengesahan, pemetaan, dan kirim jadwal menjadi transaksi bisnis terpisah; catat intent pesan tanpa rahasia lalu proses melalui worker dengan limiter bersama. Migrasi additive dan urutkan pekerjaan menurut risiko.

**Tech Stack:** Laravel 13, PHP 8.3+, MySQL/MariaDB InnoDB UTF8MB4; SQLite `:memory:` untuk tes, Spatie Permission 8.5+ guard `web`, Blade, Tailwind CSS v4, Vanilla JS, Vite, Fonnte.

**Spec:** `docs/tasks/01-prd-dan-alur-terbaru.md` dan temuan/kontrak `docs/tasks/02-arsitektur-dan-audit.md`.

## Global Constraints

- Bahasa Indonesia; `Asia/Jakarta`; PTSP hari kerja 07.00–15.00 WIB.
- Nomor `YYNNNN` global per tahun, maksimal 9.999, terbit saat semua dokumen wajib disahkan.
- Status registrasi hanya `DRAFT`/`SUBMITTED`; tidak ada seleksi, ranking, atau kuota pendaftaran.
- NIK terenkripsi dan lookup HMAC, OTP 6 digit berlaku 5 menit maksimal 5 salah; tidak ada rahasia plaintext pada log/job.
- Batch hanya dikelola superadmin; admin PPDB dan superadmin boleh mengirim jadwal setelah review. Rentang nomor menentukan kuota batch.
- Untuk OTP pendaftaran mandiri, AUTH-01 menetapkan WhatsApp wajib dan AUTH-16 PTSP untuk wali tanpa WhatsApp. Komunikasi tujuan lain serta penggantian nomor mengikuti AUTH v2.
- Migrasi additive; tidak ada `migrate:fresh` pada staging/produksi, push/deploy/ubah rahasia memerlukan izin tertulis terpisah.
- **Gerbang saat ini:** AUTH v2 disetujui sebagai kebijakan produk; status implementasi berada di `docs/PROJECT_STATUS.md`. Perubahan lokal tetap harus diuji dan ditinjau; MariaDB/load/accessibility menunggu proposal dan persetujuan instalasi. Tidak ada migrasi, commit, push, atau deployment tanpa izin terpisah.
- **Superseded untuk kebijakan AUTH:** checklist historis yang mewajibkan pergantian kata sandi login pertama dan cabang consent WhatsApp opsional tidak berlaku; lihat AUTH v2 dan keputusan Owner. Pertahankan langkah-langkah itu hanya sebagai catatan historis.

## Review Focus

- NIK dan nama cocok tetapi nomor baru: pemulihan mandiri harus menolak pembaruan nomor dan mengarahkan ke PTSP.
- Periode aktif kosong: pendaftaran tidak boleh membuat periode atau memilih periode lama diam-diam.
- Operator mengubah batch setelah membuka pratinjau: konfirmasi kirim harus menolak snapshot usang dan tidak membuat pesan.
- Provider menerima permintaan tetapi respons terputus: status tidak pasti harus direkonsiliasi sebelum retry agar tidak menduplikasi pesan.
- QR bukti pengiriman lama dipindai setelah nomor terbit: tetap terverifikasi sebagai versi lama tanpa PII dan memberi petunjuk versi terbaru.

**Status:** Checklist rencana, **belum dieksekusi**. Konsolidasi dokumentasi yang disetujui pemilik tidak memberi izin menulis kode, membuat commit, push, migrasi live, atau deployment. Mulai implementasi hanya setelah pemilik menyetujui rencana kerja; tindakan Git/hosting tetap mengikuti persetujuan eksplisit masing-masing. Kerjakan dalam urutan risiko; setiap item memerlukan bukti dan pembaruan `docs/PROJECT_STATUS.md` serta checklist di berkas ini.

## Fase A — Audit ulang menyeluruh (sebelum perbaikan)

> **Kebijakan AUTH lama:** langkah yang masih menyebut password berbasis tanggal lahir NIK sebagai aturan aktif, ganti password wajib, consent WA opsional, atau meminta Owner memilih ulang AUTH-04/10/15 adalah SUPERSEDED oleh spec AUTH v2. Checklist implementasi hanya berlaku jika tidak bertentangan; status implementasi hanya di `PROJECT_STATUS.md`.

- [ ] Tetapkan baseline git, branch, migration status, versi dependensi, config tanpa membocorkan rahasia; inventaris modul/route/model/migration/tes dan bandingkan dengan PRD ini.
- [ ] Audit setiap alur pendaftar: registrasi, NIK/sibling, OTP aktivasi dan pemulihan, password awal satu kali saat aktivasi pertama dan ganti opsional menurut AUTH v2, bagian formulir yang benar-benar ada, upload/revisi, submit, PDF/QR tanpa nomor dan versi bernomor, reopen, status jadwal.
- [ ] Audit setiap alur panitia/superadmin: verifikasi/pengesahan, sequence, pencarian/ekspor, periode/program/berkas, akun/permission, komunikasi/template/contoh, audit viewer, batch/pemetaan/jadwal, dan indikator operasional.
- [ ] Audit wawancara: gate role dan tahap, pemeriksaan fisik semua pendaftar sebelum sesi, hold, session locking, nilai, koreksi, rekap/ekspor, tanpa hasil seleksi.
- [ ] Audit kualitas kode: controller tipis, reuse Action/Service, validasi Form Request, transaksi/locking, error handling, query N+1/performa 7.000 pendaftar, duplikasi generator/kontrak, dead code, penamaan, aksesibilitas dan konsistensi UI. Catat temuan dengan file/baris dan prioritas.
- [ ] Audit keamanan: IDOR, CSRF, XSS, injeksi CSV, rate limit, enumeration NIK, OTP/HMAC, sesi/role, file privat/MIME, QR tanpa PII, pengungkapan kredensial di repo/log/UI, provider timeout, backup/restore.
- [ ] Audit dokumentasi lama terhadap kode dan keputusan pemilik: nomor terbit saat submit vs pengesahan, aktivasi sandi, verifikasi fisik, jadwal langsung, branding `PPDB`, jam PTSP, status hasil UAT. Daftar konflik; jangan mengubah aturan sepihak.
- [ ] Reproduksi dan perbaiki dua tes `LandingPeriodCardTest` yang gagal pada baseline 29 November 2026 (periode aktif dan keadaan tanpa periode); cek kesesuaian tampilan landing dengan data periode aktual sebelum mengubah ekspektasi tes.
- [ ] Audit situs uji secara read-only dahulu dan catat gap yang tidak dapat dibuktikan tanpa operasi live. Pisahkan temuan situs dummy dari kesiapan panel resmi.
- [ ] Hasilkan matriks **sudah ada / salah / belum ada / belum terbukti** dan backlog P0/P1/P2 dengan bukti, pemilik keputusan, dependensi dan perkiraan risiko. Minta keputusan hanya bila perubahan aturan bisnis memang diperlukan.

## Fase B — Perbaikan P0 identitas, nomor, dan integritas data

> Catatan policy closure: butir AUTH lama di checklist ini ditandai `superseded` bila berlawanan dengan AUTH v2. Status implementasi tetap hanya di `docs/PROJECT_STATUS.md`; jangan menafsirkan checkbox legacy sebagai kondisi kode terkini.


- [x] Kebijakan AUTH v2 untuk registrasi/aktivasi/password menggantikan butir lama; perubahan pertama opsional, password awal sekali tampil/kirim, password hilang via recovery OTP. Pertahankan consent data dan consent komunikasi terpisah; audit seluruh caller sebelum mengubah cabang consent.
- [ ] Tutup penggantian nomor mandiri lewat NIK+nama; pemulihan hanya ke nomor lama. Buat alur perubahan nomor di PTSP dengan verifikasi identitas, izin panitia, audit, dan invalidasi OTP lama.
- [ ] Hapus fallback pembuatan periode otomatis; tampilkan periode belum dibuka jika tidak ada periode aktif.
- [ ] Cegah resend sandi sementara mengganti hash sebelum pengiriman dipastikan, dan uji cabang gagal/timeout secara terpisah.
- [ ] [SUPERSEDED untuk OTP pendaftaran mandiri] AUTH-01 menetapkan WhatsApp wajib; wali tanpa WhatsApp menggunakan PTSP (AUTH-16). Consent untuk tujuan lain tetap mengikuti spec. Status alur PTSP wajib dibuktikan di `PROJECT_STATUS.md`.
- [ ] Perbaiki OTP pendaftar dan lupa sandi end-to-end; uji pesan sampai perangkat uji dengan persetujuan eksplisit per putaran pengiriman. Jangan catat OTP/sandi.
- [x] Reproduksi dan perbaiki kartu OTP yang transparan; tes Playwright memeriksa opasitas desktop/mobile (lihat arsip laporan E2E; hasil terkini hanya dari run terbaru).
- [x] Bedakan timeout Fonnte yang tidak pasti dari penolakan pasti; pertahankan hash OTP lima menit agar kode yang tiba tetap dapat diverifikasi, dan tampilkan peringatan status tidak pasti. Tes terarah lulus.
- [x] Uji registrasi baru, OTP asli, pesan password awal, login, dan dashboard di situs uji pada 1 Desember; lihat `../../livetest/10-AKTIVASI-OTP-LIVE-2026-12-01.md`. Ganti password pertama diputuskan opsional. Uji lokal sebelumnya menunjukkan kirim ulang tidak diterima; cabang kirim ulang dan lupa password masih perlu diuji tersendiri.
- [ ] [SUPERSEDED] Audit risiko password awal berbasis tanggal lahir NIK. AUTH v2 menetapkan password awal sekali pada aktivasi pertama dan recovery dengan OTP baru + password pilihan wali. Tetap audit rate limit login/recovery sebagai implementasi, tanpa meminta keputusan ulang.
- [ ] Satukan generator dan validasi `YYNNNN`; hilangkan asumsi `YYNNN`/nomor saat submit dari kode, tes, PDF, pencarian, CSV, dan teks UI. Pertahankan identitas data lama melalui rencana rekonsiliasi yang ditinjau.
- [ ] Uji bukti dua tahap: PDF ber-QR tanpa nomor setelah submit; versi bernomor setelah pengesahan; verifikasi publik tanpa PII, riwayat versi, dan perilaku PDF lama setelah revisi.
- [ ] Uji pengesahan atomik/idempoten lintas program, tahun, klik ganda, concurrent request, rollback; peringatan mendekati 9.999 dan tahan pengesahan saat habis tanpa menutup pendaftaran.
- [ ] Kunci data/berkas setelah pengesahan; reopen terotorisasi dan berjangka, nomor tetap, berkas revisi butuh approval ulang, hold wawancara dengan alasan dan audit, penanganan mismatch dokumen fisik.
- [ ] Catat pemeriksaan asli untuk **setiap** pendaftar saat hadir; hasil cocok/selisih dan operator ber-audit; gate pembukaan sesi wawancara pada hasil cocok untuk versi berkas terbaru.
- [ ] Selesaikan dan validasi migration wilayah/relasi pada MariaDB menggunakan backup dan migration additive, termasuk keadaan tabel parsial; jangan `migrate:fresh` pada server resmi.

## Fase C — Antrean pesan dan jadwal

- [ ] Verifikasi kemampuan cron/worker situs uji; pilih cara operasional yang menjamin OTP dapat diproses cepat; ukur latensi dan skenario worker mati sebelum mengandalkan queue.
- [ ] Tambah outbox transaksional, idempotency key, prioritas, limiter global per pengirim, retry terbatas, status `UNKNOWN`, pause/resume, health/alarm, dan audit tanpa body rahasia.
- [ ] Pindahkan OTP/sandi sementara ke proses yang aman: token 5 menit baru dibuat saat slot pengiriman tersedia; kendalikan resend, percobaan salah, kapasitas dan tampilan tunggu/sibuk.
- [ ] Pindahkan semua pengiriman relevan (termasuk pesan uji superadmin dan pemberitahuan pengesahan bila tetap diperlukan) ke jalur pembatas bersama; pisahkan `accepted` dari `delivered`; uji Fonnte offline/timeout/state tak pasti dan adapter kanal resmi.
- [x] Rancang dan uji fallback PTSP: syarat gangguan/penolakan WA, pemeriksaan wali, token sekali pakai singkat, sandi dipilih wali, audit; pastikan tidak menjadi jalan pintas akun orang lain. **VERIFIED 4 Des 2026:** PTSP token single-use, 10-min TTL, `lockForUpdate`, hash-only. AUTH-15: auto + custom password choice. Concurrency 2/2 PASS MariaDB.
- [ ] Superadmin mengatur batch; hitung kuota otomatis dari rentang, petakan ulang nomor yang sudah ada ketika batch dibuat/diubah, cek benturan rentang, jadwal yang belum ada dan daftar tertahan.
- [ ] Beri admin PPDB dan superadmin izin khusus pratinjau/kirim, tanpa memberi admin PPDB hak ubah batch. Bangun snapshot/versi, tombol **Kirim Jadwal**, status per penerima, retry hanya yang gagal pasti, dan rekonsiliasi `UNKNOWN`.
- [ ] Buat daftar telepon bagi wali yang tidak menyetujui WA; catat hasil panggilan dan tindak lanjut, tetap tampilkan jadwal di portal tanpa membuat WA.
- [ ] Bangun pratinjau selisih dan **Kirim Perubahan Jadwal** hanya untuk terdampak; cegah pengiriman lama yang stale/duplikat.

## Fase D — Perapian dan uji fungsional penuh

- [x] Kolom **Usia Siswa** (runtime) pada Data Pendaftar: usia saat ini (WIB) + usia pada `age_reference_date` periode masing-masing; default tanggal acuan 1 Juli tahun akademik dapat diubah Superadmin; tanpa perubahan skema. Tes unit/feature (AGE-01..22) dan verifikasi UI desktop/tablet/mobile lulus; lihat `PROJECT_STATUS.md`.
- [ ] Benahi temuan audit kode P1/P2 secara terukur; rapikan pola Action/Service dan Form Request tanpa refactor besar yang tidak perlu; tambah tes hanya untuk risiko nyata dan regresi.
- [ ] Rekonsiliasi teks/UI Blade pendaftar, panitia, superadmin, pewawancara, PDF, QR, contoh template WA, jam PTSP 07.00–15.00, nama `PPDB`, dan tidak ada klaim kelulusan. Perbaiki kontras halaman publik dan fokus/label modal, lalu uji keyboard serta pembaca layar.
- [ ] Uji automated SQLite lalu suite MariaDB untuk migration, constraint, race condition, dan transaksi; pastikan fixture tes memakai dummy konsisten. **VERIFIED 4 Des 2026:** SQLite 497 tests (479 passed, 18 skipped by env); MariaDB Test Lab 36/36 PASS (234 assertions) including concurrency (communication 5/5, registration 4/4, auth 2/2).
- [ ] Uji browser pada desktop dan ponsel: formulir, upload, PDF/QR fisik, admin dan role boundary, daftar jadwal, pesan gagal parsial, interview, aksesibilitas, serta error UI. **Phase 7A checkpoint:** existing Playwright 3 PASS/1 skipped on clean rerun and 107 targeted feature tests PASS/1 skipped; notification mobile view, keyboard, axe, interviewer browser journey, and full approval-to-interview cycle remain MANUAL UAT PENDING (see `PROJECT_STATUS.md` and `tasks/ACTIVE-TASK.md`).
- [ ] Uji beban sekitar 7.000 pendaftar, lonjakan OTP dan kirim jadwal massal: latensi, backlog, fairness OTP/jadwal, kehilangan worker, timeout provider, pemulihan, dan tidak ada pesan ganda.
- [ ] Jalankan `php artisan test`, `vendor/bin/pint --test`, `npm.cmd run build`, `composer audit`, `npm.cmd audit`, `git diff --check`; catat passed/failed/skipped/assertions yang faktual. Selesaikan advisory yang relevan sebelum menyatakan gate lulus. **VERIFIED 4 Des 2026:** Pint PASS (348 files), Vite build PASS (`✓ built in 4.06s`), Composer audit 0 advisories, NPM audit 0 vulnerabilities, git diff --check exit 0 (CRLF warnings pre-existing).
- [ ] Perbarui status, roadmap, manual, SOP insiden, dan hasil UAT berdasarkan bukti; hapus/arsipkan klaim lama yang salah melalui review agar satu sumber status tetap jelas.

## Fase E — Uji situs publik dummy dan persiapan panel resmi

- [ ] Dengan persetujuan rilis, deploy ke situs uji publik dan uji alur end-to-end memakai data dummy, termasuk satu siklus OTP dengan nomor uji pemilik dan konfirmasi manual penerimaan. Catat kirim sukses, accepted, delivered yang benar-benar terbukti, dan kegagalan.
- [ ] Uji panel admin/superadmin/pewawancara dengan akun dummy; buat bukti per skenario dan daftar bug sampai P0 habis. Uji backup/restore situs uji dan pemulihan worker tanpa memindahkan data dummy ke panel resmi.
- [ ] Siapkan panel resmi terpisah: backup awal, environment/URL/HTTPS, secrets baru, akun admin/superadmin dengan kata sandi baru, permission, storage privat, database MariaDB, Supervisor/cron, monitoring, template dan consent kanal resmi atau fallback Fonnte yang diawasi.
- [ ] Jalankan rehearsal migrasi additive dan restore pada salinan yang aman; verifikasi tidak ada fixture/dummy/kredensial uji di panel resmi; cek semua gate, SOP PTSP, dan daftar kontak operasional.
- [ ] Sajikan bukti UAT dan checklist go/no-go kepada pemilik. Peluncuran panel resmi hanya setelah keputusan tertulis pemilik; periode/jadwal aktual tetap menunggu penetapan sekolah.

## Definisi selesai

Audit selesai jika semua modul memiliki bukti dan backlog prioritas. P0 selesai jika aturan bisnis inti, keamanan, nomor, OTP, jadwal, dan migrasi terbukti. **Siap luncur** hanya jika seluruh gate kualitas, uji lintas role, pengiriman serta penerimaan yang relevan, backup/restore, operasi queue, perlindungan data, dan persetujuan pemilik terpenuhi. Tidak mengartikan keberhasilan di situs dummy sebagai kesiapan otomatis panel resmi.

## Paket teknis berurutan setelah gerbang persetujuan

Checklist fase di atas adalah cakupan. Setiap paket berikut memberi file awal, uji regresi, dan hasil yang dapat direview. Nama file **baru** adalah usulan; cocokkan skema/route aktual sebelum implementasi. Untuk tiap paket: tulis tes perilaku yang gagal, jalankan tes terarah, implementasikan perubahan minimum, jalankan tes terarah dan seluruh gate terkait, review diff, lalu perbarui `docs/PROJECT_STATUS.md` dan `docs/TODO_ROADMAP.md`. Commit hanya melalui review sesuai `AGENTS.md`; push/deploy memerlukan izin tertulis tersendiri.

### Task 1 — Periode aktif dan tes landing (P0)

**Files:** `app/Actions/Authentication/RegisterApplicantAction.php`; view/kontrol landing yang ditemukan saat reproduksi; `tests/Feature/LandingPeriodCardTest.php`, `tests/Feature/Auth/ApplicantRegistrationTest.php`.

- [ ] Tulis tes: tanpa periode aktif, `POST /daftar` tidak membuat periode/akun; halaman landing menunjukkan keadaan belum dibuka; periode aktif riil tampil tepat.
- [ ] Jalankan `php artisan test --filter=LandingPeriodCardTest` dan tes registrasi terkait; catat kegagalan awal.
- [ ] Hapus fallback periode terbaru/pembuatan 2026/2027; benahi sumber data kartu landing, lalu jalankan tes terarah sampai lulus.

### Task 2 — Recovery nomor dan PTSP (P0)

**Files:** `app/Actions/Authentication/RegisterApplicantAction.php`, `app/Http/Controllers/Auth/ApplicantPasswordResetController.php`, Form Request/route PTSP baru di `app/Http/Requests/Admin` dan `routes/web.php`, audit model/migration additive bila belum ada; `tests/Feature/Auth/PendingRegistrationRecoveryTest.php`, `tests/Feature/Auth/PasswordRecoveryTest.php`.

- [x] Tulis tes: NIK+nama dengan nomor berbeda tidak mengubah nomor/OTP; nomor lama tetap dapat memulihkan; staf tanpa izin mendapat 403; panitia PTSP yang memverifikasi dapat mengubah nomor dan audit mencatatnya. Token PTSP terikat akun, sekali pakai, kedaluwarsa ditolak, dan tidak bocor di database.
- [x] Jalankan kedua tes Feature; pastikan kasus nomor baru gagal sebelum perubahan. **VERIFIED 4 Des 2026:** PTSP activation 11/11 (including AUTH-15 auto/custom), phone change 5/5, recovery 43/43, E2E 3/3 (1 skipped). Token fragment+POST implemented (AUTH-14).
- [x] Tambah alur PTSP minimal sesuai permission dan Form Request; invalidasi OTP lama di transaksi; jalankan tes terarah dan cek tidak ada NIK/OTP bocor. **VERIFIED 4 Des 2026:** Form Request untuk kedua PTSP controller, AUTH-15 password_choice field, `lockForUpdate` single-use, `expires_at` dari record aktual, fragment+POST (AUTH-14). Independent security review: no issues found.

### Task 3 — Consent dan aktivasi tahan gangguan (P0)

**Files:** `resources/views/auth/applicant-register.blade.php`, Form Request registrasi yang ada, `app/Http/Controllers/Auth/ApplicantActivationController.php`, `app/Services/Authentication/OtpService.php`; `tests/Feature/Auth/RegistrationSimplificationAndGeneratedPasswordTest.php`, `tests/Feature/Auth/OtpActivationTest.php`.

- [ ] Tulis tes: WA ditolak tetap boleh menyimpan kontak tanpa pesan, jalur PTSP tersedia; resend sandi gagal tidak menghapus hash sandi yang masih valid; OTP/password tetap dua pesan terpisah setelah verifikasi.
- [ ] Jalankan tes terarah dan catat kasus gagal.
- [ ] Catat consent berjejak minimal, pertahankan cabang utama yang sudah ada, rapikan resend; jalankan tes terarah serta tes Fonnte mock.

### Task 4 — PDF dua tahap dan QR lama (P0)

**Files:** `app/Actions/Registration/GenerateRegistrationPdfAction.php`, `app/Services/Registration/RegistrationPdfVerificationService.php`, `app/Http/Controllers/RegistrationPdfVerificationController.php`, view PDF/QR terkait, migration additive bila diperlukan; `tests/Feature/Applicant/RegistrationPdfTest.php`, `tests/Feature/RegistrationPdfVerificationTest.php`.

- [x] Tulis dan jalankan tes bukti pengiriman PDF tanpa nomor setelah SUBMITTED; E2E lokal User→Admin→Superadmin juga lulus pada basis `9ad8634` beserta perbaikan yang dicatat di arsip laporan E2E; hasil terkini hanya dari run terbaru.
- [x] Tambah tipe `SUBMISSION_RECEIPT` dan unduhan privat tanpa nomor; PDF final bernomor setelah pengesahan juga lulus E2E lokal.
- [ ] Lengkapi dan uji verifikasi publik QR bukti pengiriman versi lama serta PDF bernomor dengan jenis/versi tepat tanpa PII; uji pemindaian QR fisik dan status versi lama setelah pengesahan.
- [ ] Cocokkan field batch yang dipakai PDF dengan model aktual dan uji PDF berjadwal.

### Task 5 — Pengesahan, nomor, dan kunci koreksi (P0)

**Files:** `app/Actions/Registration/ApproveAndAssignQueueNumberAction.php`, `app/Services/Registration/RegistrationNumberGeneratorService.php`, `app/Services/Registration/RegistrationEditService.php`, `app/Http/Controllers/Admin/DocumentVerificationController.php`; `tests/Feature/Interview/QueueNumberAndVerificationTest.php`, `tests/Feature/Admin/RegistrationReopenTest.php`, `tests/Feature/Database/MySqlRegistrationConcurrencyTest.php`.

- [ ] Tulis tes: pengesahan tanpa semua berkas approved gagal; satu nomor `YYNNNN` global saat klik ganda; tidak ada pesan jadwal/placeholder; data terkunci setelah pengesahan kecuali reopen; nomor 9999 menahan pengesahan berikutnya.
- [x] Tambah tes SQLite untuk data lama/seeder yang sudah memiliki `YYNNNN` tetapi penghitung tahunan kosong/tertinggal; generator merekonsiliasi tanpa mengubah nomor lama.
- [ ] Buktikan rekonsiliasi nomor pada MariaDB tes terisolasi, termasuk klik bersamaan dan batas 9.999, sebelum peluncuran resmi.
- [ ] Jalankan tes terarah termasuk MariaDB pada database **tes terisolasi**; catat kegagalan.
- [ ] Pisahkan efek samping WA dari transaksi, kunci edit, pertahankan PK/FK dan nomor lama, lalu jalankan tes ulang. Hapus generator legacy hanya setelah semua pemanggil dan data cocok.

### Task 6 — Pemeriksaan fisik dan hold wawancara (P0)

**Files:** `app/Actions/Interview/LookupApplicantForInterviewAction.php`, `app/Actions/Interview/StartInterviewSessionAction.php`, route/Form Request panitia dan model/migration additive pemeriksaan fisik/hold; `tests/Feature/Interview/InterviewerPortalTest.php`, `tests/Feature/Admin/DocumentVerificationTest.php`.

- [ ] Tulis tes: tanpa pemeriksaan fisik terakhir yang cocok sesi ditolak; selisih/revisi menahan; pemeriksaan ulang oleh panitia berizin membuka kembali; nomor tetap.
- [ ] Jalankan tes terarah; implementasikan catatan/versi dan gate pada awal sesi serta lookup; jalankan tes ulang dan uji role 403.

### Task 7 — Outbox OTP dan limiter bersama (P0)

**Files:** `app/Services/Authentication/OtpService.php`, `app/Services/Authentication/OtpDeliveryService.php`, `app/Services/Communication/CommunicationChannelService.php`, Job/Service/model/migration additive baru di direktori yang ada, `config/queue.php`; `tests/Unit/OtpServiceSecurityTest.php`, `tests/Feature/Auth/PasswordRecoveryTest.php`, `tests/Feature/Database/MySqlCommunicationCenterConcurrencyTest.php`.

- [ ] Tulis tes: OTP belum kedaluwarsa saat masih menunggu slot; beberapa worker tidak melewati limit per pengirim; OTP diprioritaskan; timeout menghasilkan status UNKNOWN tanpa retry buta; job/log tidak menyimpan rahasia.
- [ ] Jalankan tes Unit/Feature/MariaDB terarah; catat baseline gagal.
- [ ] Tambah intent/outbox minimal, lease/lock atomik, status aman dan limiter, baru hubungkan kiriman OTP/sandi; jalankan tes ulang serta uji worker mati/restart.

### Task 8 — Batch dan pemetaan nomor (P1)

**Files:** `app/Actions/Interview/SaveInterviewBatchAction.php`, `app/Http/Requests/Admin/StoreInterviewBatchRequest.php`, `app/Http/Requests/Admin/UpdateInterviewBatchRequest.php`, `resources/views/admin/interview-batches/index.blade.php`; `tests/Feature/Interview/InterviewMasterManagementTest.php`.

- [ ] Tulis tes: rentang 100 nomor menghasilkan kuota 100; input kuota independen tidak diterima; batch baru memetakan nomor lama; rentang overlap ditolak; admin PPDB tidak boleh mengubah batch.
- [ ] Jalankan tes terarah; hitung kuota di server dan sinkronkan mapping dalam transaksi; jalankan tes ulang.

### Task 9 — Review, kirim jadwal, dan telepon (P0)

**Files:** `routes/web.php`, `app/Http/Controllers/Admin/InterviewBatchController.php` atau controller jadwal terpisah bila perlu, Form Request/Action jadwal dan model snapshot/outbox tambahan, Blade daftar; `tests/Feature/Interview/InterviewMasterManagementTest.php` dan tes Feature jadwal baru.

- [ ] Tulis tes: admin PPDB/superadmin boleh tinjau/kirim, role lain 403; snapshot usang 409/422 tanpa pesan; klik ganda satu intent per penerima; WA ditolak menghasilkan tugas telepon tanpa WA; hasil telepon terjejak.
- [ ] Jalankan tes terarah; buat permission dispatch terpisah dari master batch, snapshot, daftar review, konfirmasi dan ledger; jalankan tes ulang termasuk perubahan jadwal hanya untuk peserta terdampak.

### Task 10 — UI, keamanan sisa, dan operasi (P1/P2)

**Files:** `resources/views/components/ui/modal.blade.php`, `resources/views/admin/interview-batches/index.blade.php`, view login/daftar/landing terkait, Form Request controller yang masih memvalidasi inline, dokumentasi operasi; tes Feature akses/CSV terkait.

- [ ] Reproduksi temuan kontras pa11y pada empat halaman publik dan uji modal keyboard; perbaiki warna/label/fokus, lalu uji ulang WCAG2AA dan manual keyboard/mobile.
- [ ] Audit serta perbaiki IDOR, CSRF, escaping, CSV injection, rate limit, dan Form Request yang benar-benar diperlukan; pasang tes regresi pada titik berisiko.
- [ ] Ukur antrean 7.000 pendaftar/tahun, lonjakan OTP, cron/Supervisor, backup/restore; jalankan seluruh gate `php artisan test`, Pint, build, audit dependensi, dan diff check. Catat kegagalan dan tindak lanjut sebelum UAT.
