# Dokumen Temuan Error & Saran Perbaikan
## Sistem Informasi PPDB MIN 1 Kota Madiun (MINSATAMA)

**Tanggal penilaian:** 30 November 2026 (WIB)
**Versi:** Hasil full test suite + quality gate + audit manual
**Commit:** `18fd9d8` (latest)

---

## 1. Ringkasan Quality Gate (30 Nov 2026)

| Gate | Hasil | Catatan |
|---|---|---|
| `php artisan test` | **PASS** 405/405 (389 lulus, 16 skipped, 0 gagal, 1.861 assertions) | 16 skipped = tes MySQL khusus (concurrency/schema) — environment dependent |
| `vendor/bin/pint --test` | **PASS** | Kode style bersih |
| `npm run build` | **PASS** (3.07s) | Aset Vite terkompilasi bersih |
| `composer audit` | **PASS** | 0 vulnerability advisories |
| `npm audit --audit-level=high` | **PASS** | 0 vulnerabilities |
| `git diff --check` | **PASS** | No whitespace errors |
| E2E Playwright | **PASS** 5/5 skenario, 0 error, 61s | User→Admin→Superadmin, IDOR, RBAC, PDF, responsif |

**Kesimpulan:** Semua quality gate **LULUS**. Aplikasi stabil untuk pengujian manual dan UAT lanjutan.

---

## 2. Tes Manual (Smoke Test)

| Check | Hasil |
|---|---|
| Route list (135+ route) | OK |
| Storage writable | OK |
| APP_KEY ter-set | OK |
| Migration status | Semua `Ran` (tidak ada pending) |
| PHP version | 8.3.31 ZTS (sesuai requirement) |
| E2E full flow (User→Admin→Superadmin) | OK — 5 skenario lulus |

---

## 3. Temuan Terbuka dari Audit Kode (docs/tasks/02-arsitektur-dan-audit.md)

Berikut daftar temuan prioritas **P0** (risiko identitas/data/alur utama) dan **P1** (menghambat operasi/aksesibilitas) yang masih terbuka per audit 29 Nov 2026. Status diperbarui berdasarkan kondisi kode saat ini.

### P0 — Risiko Utama (9 item)

| # | Area | File/Line | Temuan | Saran Perbaikan |
|---|---|---|---|---|
| 1 | Recovery nomor WA | `RegisterApplicantAction.php:100-151` | Akun pending bisa ganti nomor WA hanya pakai NIK+nama, lalu dapat OTP. | Batasi recovery ke nomor tersimpan. Pindahkan ganti nomor ke PTSP dengan verifikasi fisik + audit. |
| 2 | Fallback periode | `RegisterApplicantAction.php:46-75` | Jika tidak ada periode aktif, kode pakai periode terbaru lalu bikin periode 2026/2027 otomatis. | Hilangkan fallback. Tampilkan error "periode belum dibuka" dan tolak registrasi. |
| 3 | Pengesahan mengirim WA | `ApproveAndAssignQueueNumberAction.php:34-123,135-181` | Pengesahan memetakan batch & mengirim WA di dalam transaksi. Kalau batch belum ada, pakai jam palsu `07:30 WIB` / `Gelombang 1`. | Pisahkan: (a) pengesahan nomor, (b) pemetaan batch, (c) review daftar, (d) konfirmasi kirim. Hapus jadwal rekaan. |
| 4 | Edit pasca-pengesahan | `RegistrationEditService.php:66-85` | `canEdit()` izin edit saat periode terbuka meski sudah disahkan. | Kunci data pasca-pengesahan kecuali jendela reopen berizin. Tahan wawancara saat revisi. |
| 5 | Verifikasi QR versi lama | `GenerateRegistrationPdfAction.php` + `RegistrationPdfVerificationService.php:23-52` | PDF `SUBMISSION_RECEIPT` sudah bisa dibuat & lolos E2E. Tapi verifikator publik hanya cari tipe `FINAL` & wajib nomor. | Lengkapi verifikasi publik untuk QR versi lama (tanpa nomor, tanpa PII). Uji setelah PDF bernomor terbit. |
| 6 | Generator nomor & seeder lama | `LiveTestSeeder.php` + `RegistrationNumberGeneratorService.php` | Seeder lama taruh `270001` tanpa naikkan penghitung. Generator sekarang perbaiki tapi **hanya diuji SQLite**. | Uji MariaDB/concurrency pada DB tes terisolasi sebelum rilis. |
| 7 | Kirim ulang sandi sementara | `ApplicantActivationController.php:188-245` | Resend password mengganti hash sebelum keberhasilan WA dipastikan. | Pastikan gagal kirim tidak hapus akses. Uji idempotensi & rate limit. |
| 8 | OTP dibuat sebelum antrean | `OtpService.php` + `RegisterApplicantAction.php:144-151,215-220` | OTP dibuat/dinilai berlaku sebelum kirim sinkron, dalam transaksi registrasi, tanpa limiter global. | Desain antrean terukur: OTP dibuat saat worker punya slot, masa berlaku sejak kirim diproses. Jangan simpan OTP plaintext di job/outbox/log. |
| 9 | Gate wawancara — cek berkas fisik | `LookupApplicantForInterviewAction.php:65-132` | Gate cek pengesahan/tahap, tapi **belum ada kewajiban catatan pemeriksaan berkas fisik asli terbaru + hold**. | Tambah gate server: wajib catatan pemeriksaan fisik cocok & tidak ada hold baru. Riwayat pemeriksaan wajib. |

### P1 — Menghambat Operasi (11 item)

| # | Area | File/Line | Temuan | Saran Perbaikan |
|---|---|---|---|---|
| 10 | Kuota batch terpisah dari rentang | `SaveInterviewBatchAction.php:26-80` + `StoreInterviewBatchRequest.php:20-32` | Batch simpan quota terpisah dari rentang, tidak memetakan ulang nomor terbit sebelum batch. | Hitung kuota dari rentang (`sequence_end - sequence_start + 1`). Sinkronkan mapping dengan transaksi. |
| 11 | Izin kirim jadwal | `routes/web.php:245` + `StoreInterviewBatchRequest.php:13-15` | `interview.manage_master` hanya superadmin. Belum ada review/kirim jadwal untuk admin PPDB & superadmin. | Tambah permission terpisah `interview.dispatch_schedule` untuk admin PPDB+superadmin. Tes 403 lintas role. |
| 12 | Opt-in WA terpisah | `applicant-register.blade.php` + `RegisterApplicantAction.php` | Tidak ada opt-in WA terpisah, tugas telepon untuk yang menolak, atau prosedur PTSP saat aktivasi tak bisa via WA. | Catat consent WA berversi. Simpan preferensi kanal. Alur PTSP fallback saat WA tak bisa. |
| 13 | Legacy generator YYNNN | `RegistrationNumberGeneratorService.php` | Jalur `YYNNNN` canonical ada, tapi metode `YYNNN` legacy masih ada. | Audit seluruh pemanggil, constraint, data lama, tes MariaDB sebelum hapus. |
| 14 | Status delivered belum terbukti | `FonnteProvider.php` + `CommunicationChannelController.php` | Status `accepted` ≠ delivered. Controller sudah proteksi, route tidak punya permission langsung. | Tambah pertahanan berlapis (route middleware + controller). Uji `delivered` dengan bukti provider. |
| 15 | Aksesibilitas modal | `interview-batches/index.blade.php` + `modal.blade.php` | Dialog batch tanpa label eksplisit & manajemen fokus belum terbukti. | Uji keyboard (Escape, Tab, fokus), label semantik, ARIA. Perbaiki modal reusable. |
| 16 | Kontras halaman publik (a11y) | pa11y WCAG2AA lokal | `/` = 2 issue, `/daftar` = 7, `/login` = 5, `/admin/login` = 6. Ini hitungan alat, bukan jumlah user terdampak. | Audit manual panel login & semua role. Perbaiki kontras teks/background. Uji ulang. |
| 17 | Form Request coverage | Beberapa controller pakai `$request->validate()` | Standar repo = Form Request. Ada action lama (`CompleteApplicantActivationAction`) & controller tanpa Form Request. | Audit call sites. Hapus dead code action lama yang benar-benar tidak dipakai. |
| 18 | Data PDF batch | `GenerateRegistrationPdfAction.php:233-260` | Data PDF rujuk nama/deskripsi batch yang tampak tidak ada di model `InterviewBatch`. | Cocokkan field aktual. Tes PDF berjadwal. |
| 19 | Verifikasi nomor WA PTSP | (belum ada) | Tidak ada alur PTSP ganti nomor: verifikasi identitas fisik, alasan, operator, invalidasi OTP lama. | Implementasi route `POST /admin/applicants/{applicant}/change-phone` dengan audit penuh. |
| 20 | Hold wawancara | (belum ada) | Tidak ada mekanisme hold otomatis saat berkas direvisi setelah disahkan. | Implementasi `registration_interview_holds` + gate di `LookupApplicantForInterviewAction`. |

---

## 4. Temuan Tambahan dari Test Suite

| Item | Status | Detail |
|---|---|---|
| 16 tes skipped | **Wajar** | MySQL concurrency/schema tests — skip otomatis saat MySQL test server tidak tersedia. Perlu dijalankan di CI dengan MySQL terisolasi sebelum rilis. |
| LandingPeriodCardTest | **PASS** | Sebelumnya 2 fail, kini lulus (perbaikan di commit `83c1b09`). |
| E2E timeout config | **PASS** | Diperbesar ke 300s (PHP built-in server single-threaded lambat render PDF). |
| Static asset requestfailed noise | **Ditangani** | Filter di `ppdb.spec.js` — PHP built-in server gagal serve aset paralel, bukan bug aplikasi. |

---

## 5. Saran Prioritas Perbaikan (Rekomendasi Urutan)

### Sprint 1 — Keamanan & Integritas Data (P0)
1. **#1 Recovery WA** — Batasi ke nomor tersimpan, pindah ganti nomor ke PTSP
2. **#2 Fallback periode** — Hapus auto-create periode, tampilkan error jelas
3. **#3 Pisahkan pengesahan & kirim WA** — Transaksi terpisah, hapus jadwal rekaan
4. **#4 Kunci edit pasca-sahkan** — `canEdit()` return false kecuali reopen berizin
5. **#6 Generator nomor + MariaDB concurrency test** — Wajib sebelum rilis
6. **#7 Resend password** — Jangan ganti hash sebelum kirim sukses
7. **#8 OTP queue design** — Antrean terukur, limiter global, tidak simpan plaintext

### Sprint 2 — Operasional & RBAC (P1)
8. **#10 Kuota batch dari rentang** — Hapus input quota independen
9. **#11 Permission dispatch jadwal** — `interview.dispatch_schedule` untuk admin PPDB+superadmin
10. **#12 Opt-in WA + PTSP fallback** — Consent berversi, alur telepon, PTSP activasi
11. **#13 Hapus legacy YYNNN** — Audit pemanggil, constraint, tes MariaDB
12. **#14 Delivered tracking** — Ledger outbox + status delivered dengan bukti provider
13. **#15 Aksesibilitas modal** — Label, fokus, keyboard, ARIA
14. **#16 Kontras a11y** — Perbaiki 4 halaman publik, audit manual panel

### Sprint 3 — Perapian & Standar (P2 + internal)
15. **#17 Form Request coverage** — Migrasi `$request->validate()` ke Form Request
16. **#18 Data PDF batch** — Cocokkan field model
17. **#5 Verifikasi QR versi lama** — Selesaikan verifikator publik untuk SUBMISSION_RECEIPT
18. **#9 Gate wawancara + hold** — Implementasi hold + physical check gate

---

## 6. Checklist Manual Book (Sudah Selesai)

| Dokumen | Status | Lokasi |
|---|---|---|
| Alur sistem & peran | ✅ | `docs/manual-book/00-alur-sistem-dan-peran.md` |
| Panduan pendaftar | ✅ | `docs/manual-book/01-panduan-pendaftar.md` |
| Panduan admin | ✅ | `docs/manual-book/02-panduan-admin.md` |
| Panduan superadmin | ✅ | `docs/manual-book/03-panduan-superadmin.md` |
| Akun uji manual | ✅ | `docs/manual-book/04-akun-uji-manual.md` |
| **Dokumen Word gabungan** | ✅ | `docs/manual-book/Panduan-Pengguna-MINSATAMA_PPDB.docx` (5.9MB, 221 paragraf, 11 tabel, 36 gambar, TOC, header/footer, valid) |

---

## 7. Catatan untuk Model Perbaikan Selanjutnya

1. **Jangan** `migrate:fresh` pada staging/produksi (AGENTS.md §6.5).
2. Semua migrasi harus **additive & backward-compatible** (indeks eksplisit pendek untuk MariaDB 10.4).
3. Setiap perubahan bisnis butuh **persetujuan tertulis pemilik** (AGENTS.md §12).
4. Tes SQLite ≠ sertifikasi MariaDB. Wajib uji concurrency & constraint di MariaDB terisolasi.
5. Data rahasia produksi (APP_KEY, NIK_HMAC_KEY, OTP_HMAC_KEY, FONNTE_TOKEN) disiapkan baru di panel resmi.
6. 16 tes MySQL skipped perlu dijalankan di CI dengan MySQL service sebelum rilis.
7. Dokumentasi (PROJECT_STATUS.md, 03-refactoring-plan.md, 04-laporan-e2e-playwright.md) harus di-update setelah setiap perbaikan.

---

## 8. File Referensi Utama

- `docs/tasks/01-prd-dan-alur-terbaru.md` — Rancangan bisnis resmi
- `docs/tasks/02-arsitektur-dan-audit.md` — Audit kode lengkap (sumber temuan di atas)
- `docs/tasks/03-refactoring-plan.md` — Checklist kerja per fase
- `docs/PROJECT_STATUS.md` — Status implementasi terkini
- `docs/tasks/04-laporan-e2e-playwright.md` — Laporan E2E detail
- `docs/manual-book/Panduan-Pengguna-MINSATAMA_PPDB.docx` — Manual gabungan untuk user

---

**Disiapkan untuk:** Tim perbaikan (model lain)
**Tingkatkan prioritas:** P0 items → Sprint 1
**Verifikasi ulang:** Jalankan full quality gate setelah setiap sprint