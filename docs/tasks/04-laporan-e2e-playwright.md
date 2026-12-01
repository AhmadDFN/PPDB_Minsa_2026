# Laporan E2E Playwright PPDB

**Pembaruan:** 30 November 2026 (WIB)

**Kode yang diuji:** basis commit `9ad8634` beserta perbaikan kartu periode dan nomor `YYNNNN` yang dicatat bersama laporan ini.

**Lingkungan:** Laravel lokal, SQLite sementara, storage sementara, Chromium via `@playwright/test` 1.65.1. Situs live dan panel resmi tidak disentuh.

## Hasil

Run terakhir setelah perbaikan lokal: **1 spesifikasi lulus, 5 langkah lulus, 0 kegagalan Playwright**, durasi 66.123 ms (sekitar 1,1 menit). Bukti mesin: `tests/e2e/test-results/results.json` dan `tests/e2e/test-results/last-run.txt` (keduanya diabaikan Git). Assertions Playwright tidak diberi angka total oleh reporter ini.

| Langkah berurutan | Hasil | Bukti utama |
| --- | --- | --- |
| Pendaftar dummy | Lulus | Landing menampilkan nama periode aktif dari database, login NIK, biodata, alamat bertingkat, ayah/ibu, pendidikan, program, 6 unggahan PDF/PNG, tinjau, consent, `SUBMITTED`, unduh bukti pengiriman HTTP 200 dengan isi >0 byte. Dokumen pendaftar lain dan detail admin ditolak 403/404. |
| Admin PPDB | Lulus | Login email, menemukan pendaftar, melihat detail, pratinjau lampiran HTTP 200 dengan isi >0 byte, menyetujui seluruh lampiran, mengesahkan dan memperoleh nomor enam digit. `/admin/roles` ditolak 403/302. |
| Superadmin | Lulus | Login, pengaturan, akun admin, role, laporan, audit log semuanya HTTP 200; aktivitas verifikasi muncul. |
| PDF bernomor setelah pengesahan | Lulus | Pendaftar masuk kembali; PDF final dapat diunduh HTTP 200, lebih dari 1.000 byte, berawalan `%PDF`. |
| Responsif dan pemantauan error | Lulus sesuai pemeriksaan otomatis | Viewport 1280×720 dan 390×844 untuk landing, login, dashboard pendaftar/admin, pengaturan: HTTP 200 dan lebar dokumen tidak melampaui viewport. Tidak ada console error, page error, HTTP 500, atau request aplikasi yang gagal menurut filter tes. |

Screenshot dan trace **tidak dihasilkan pada run lulus**. Reporter menyimpan tangkapan hanya ketika gagal. Ini bukan klaim bahwa QR telah dipindai secara fisik, semua elemen bebas tumpang tindih, atau seluruh halaman sudah memenuhi WCAG. Tes memeriksa unduhan dari fitur bukti ber-QR, HTTP 200, dan ukuran berkas; isi QR, endpoint verifikasi, serta pemindaian QR lama dan baru tetap harus diuji terpisah. `requestfailed` untuk aset statis disaring karena PHP development server satu proses dapat menggagalkan permintaan aset paralel; pemeriksaan di nginx/Apache belum dilakukan.

## Isolasi dan pembersihan

- Skill `playwright` dan `playwright-interactive` dari `openai/skills` tersedia global di `C:/Users/ASUS/.codex/skills/`. Paket dan Chromium dipasang untuk pengujian terisolasi di `tests/e2e/` dan cache browser pengguna.
- `tests/e2e/run.ps1` membuat `APP_KEY`, kunci HMAC, dan sandi dummy acak tiap run; nilai rahasia tidak ditulis ke laporan. `OTP_DRIVER=null` dan token Fonnte kosong, sehingga tidak ada pengiriman WA/OTP sungguhan.
- Server hanya `127.0.0.1:8765`. Probe `tests/e2e/router.php` memastikan storage Laravel menunjuk `.runtime/storage` sebelum browser berjalan. Seeder `tests/e2e/seed.php` menolak lingkungan selain SQLite `testing`.
- Setelah run, `.runtime/` beserta SQLite, akun, unggahan, dan PDF uji terhapus; pemeriksaan `Test-Path tests/e2e/.runtime` bernilai `False`. Tidak ada folder unggahan uji `storage/app/private/ppdb/documents/2` pada storage utama. Pada percobaan awal sebelum probe, 30 berkas uji sempat dibuat di storage utama; berkas tersebut dicocokkan melalui isi, waktu, dan jalur, lalu dihapus. Tidak ada data situs live yang diubah.

## Temuan dan batas bukti

1. **Risiko penghitung nomor terhadap data lama atau seeder — ditutup pada SQLite, MariaDB belum diuji.** Run awal gagal saat `LiveTestSeeder` sudah menaruh `270001`, tetapi `yearly_registration_sequences.last_sequence` masih 0. Generator sekarang mempertimbangkan nomor yang sudah terbit dan urutan antrean tahun yang sama sebelum mengeluarkan nomor baru. Dua tes regresi untuk penghitung kosong/tertinggal lulus. Fixture E2E masih mengosongkan nomor pendaftar pembanding; karena itu E2E tidak secara mandiri membuktikan kasus data lama. Uji MariaDB/concurrency tetap diperlukan sebelum rilis.
2. **Bukti pengiriman sebelum pengesahan — ditutup pada kode yang diuji.** Run awal pada kode lebih lama gagal karena hanya ada PDF `DRAFT` dan `FINAL`. Commit `9ad8634` menambahkan `SUBMISSION_RECEIPT`; run terakhir lulus. Verifikasi publik QR versi lama masih memerlukan uji khusus sesuai `docs/tasks/03-refactoring-plan.md`.
3. **Detail SQL di pesan gagal pengesahan — ditutup pada kode yang diuji.** Run awal memperlihatkan SQLSTATE dan query ketika nomor bentrok. Controller saat ini mengirim pesan generik; perubahan tercatat di commit `9ad8634` dan memiliki tes fitur. Penelusuran pola serupa di controller lain belum selesai.
4. **Cakupan:** Aktivasi/OTP nyata, WhatsApp, pemeriksaan berkas fisik, pengiriman jadwal, pewawancara, pemindaian QR fisik, aksesibilitas manual, dan MariaDB tidak diuji dalam run ini. Hasil lokal bukan sertifikasi panel resmi.

## Quality gate proyek

Gate dijalankan pada 30 November 2026 setelah perbaikan kartu periode dan rekonsiliasi nomor:

| Gate | Hasil |
| --- | --- |
| `php artisan test` | 405 tes: 389 lulus, 0 gagal, 16 dilewati; 1.861 assertions. Dua tes kartu periode dan dua tes nomor baru lulus. |
| `vendor/bin/pint --test` | Lulus. |
| `npm.cmd run build` | Lulus. |
| `composer audit --no-interaction` | Tidak ada advisory. |
| `npm.cmd audit --audit-level=high` | 0 vulnerability. |
| `git diff --check` | Lulus. |

Kegagalan `LandingPeriodCardTest` pada laporan sebelumnya sudah ditutup oleh perbaikan lokal. Empat tes integrasi MySQL khusus ditandai skipped karena server database tes tidak tersedia di mesin ini. Tes lokal yang lulus tidak menggantikan pembuktian MariaDB dan UAT panel resmi.

## Cara menjalankan ulang

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File tests/e2e/run.ps1
```

Prasyarat: Composer dependencies, `tests/e2e/node_modules`, Chromium Playwright, dan aset Vite sudah terpasang. `run.ps1` hanya boleh dijalankan pada workspace lokal; runner membuat lalu membersihkan database dan storage E2E miliknya sendiri.

## Uji interaktif OTP asli — 1 Desember 2026

Pengujian ini terpisah dari E2E dummy di atas. Browser Chromium **headed**, server lokal `127.0.0.1`, SQLite sementara, dan driver Fonnte dari `.env` lokal dipakai untuk tiga permintaan OTP ke nomor uji pemilik. Tidak ada OTP, NIK, kata sandi, atau token gateway yang dicetak pada laporan.

| Pemeriksaan | Hasil |
| --- | --- |
| Registrasi awal | `POST /daftar` menghasilkan `302` ke `/aktivasi`, lalu `200`; session aktivasi bertahan. Tidak ada console error atau HTTP 500. |
| Form OTP sebelum perbaikan | Input ada di DOM, tetapi kartu `.reveal` memiliki `opacity: 0` karena layout aktivasi tidak menjalankan script reveal. Bukti: [`evidence/2026-12-01-otp-sebelum.png`](evidence/2026-12-01-otp-sebelum.png). |
| Form OTP sesudah perbaikan | Kelas `reveal` dihapus dari kartu. Opasitas `1` pada desktop 1280×800 dan mobile 390×844; tes Playwright baru gagal sebelum perubahan dan lulus sesudahnya. Bukti: [`evidence/2026-12-01-otp-sesudah.png`](evidence/2026-12-01-otp-sesudah.png). |
| Kirim pertama | Fonnte timeout; pemilik mengonfirmasi pesan **masuk**, tetapi kode lama tidak menyimpan token, sehingga OTP ini tidak dapat diverifikasi. |
| Kirim ulang kedua | Timeout; pemilik mengonfirmasi pesan **tidak masuk**. |
| Kirim ulang ketiga sesudah perbaikan timeout | Gateway tetap tidak memberi jawaban pasti; sistem menampilkan peringatan dan menyimpan **1 hash token** dengan masa berlaku 5 menit. Pemilik mengonfirmasi pesan **tidak masuk**. Tidak ada percobaan kirim berikutnya. |
| Verifikasi dan dashboard | **Belum dapat diuji manual** karena OTP terakhir tidak diterima. Tes fitur menguji verifikasi hash pada simulasi timeout; itu bukan bukti penerimaan WhatsApp nyata. |

Perbaikan kode lokal memakai pengecualian khusus pada koneksi Fonnte yang tidak pasti, sehingga OTP yang mungkin sudah diterima tetap dapat diverifikasi tanpa mengklaim gateway menerima pesan. Penolakan Fonnte yang pasti tetap gagal. Kirim ulang OTP menampilkan status tidak pasti; permintaan lupa sandi memakai pesan generik yang tidak mengklaim pesan sudah diterima. Uji lengkap perlu diulang setelah kanal Fonnte stabil atau fallback resmi tersedia.

Gate setelah perbaikan: `php artisan test` **416 tes, 400 lulus, 0 gagal, 16 dilewati, 1.902 assertions**; `vendor/bin/pint --test`, `npm.cmd run build`, `composer audit --no-interaction`, `npm.cmd audit --audit-level=high`, dan `git diff --check` lulus. E2E Playwright **2 tes lulus** (regresi visual OTP dan alur dummy lintas role). Hasil ini tidak menggantikan verifikasi OTP asli yang belum selesai.

Browser headed dan kedua server lokal telah dihentikan. Screenshot yang aman disimpan di `docs/tasks/evidence/`. Penghapusan berkas SQLite uji di `%TEMP%/ppdb-otp-interactive-912920c9e2ef4ec0b92e8333c9768025/otp.sqlite` ditolak oleh pemeriksaan otomatis alat meski path terisolasi sudah diverifikasi; berkas ini masih perlu dibersihkan secara manual. Tidak ada database situs live yang disentuh.
