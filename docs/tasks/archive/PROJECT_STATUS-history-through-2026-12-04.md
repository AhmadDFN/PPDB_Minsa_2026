# Historical status snapshots

<!-- Archived during documentation consolidation; not current implementation status. -->

## 

<!-- HISTORICAL SNAPSHOT: semua isi berikutnya mempertahankan laporan lama dengan tanggal dan konteks aslinya. -->

**Snapshot 3 Desember 2026, sebelum closure:** isi lama dipertahankan untuk audit trail dan tidak menjadi status teknis terbaru. Semua angka gate, klaim implementasi, serta rekomendasi/policy yang muncul di bawah ini adalah historical record, bukan keadaan aktif.

## Verifikasi working tree — 4 Desember 2026

Test terarah saat ini: `php artisan test --filter=PtspActivationTest --compact` menghasilkan 9 tes, 8 lulus, 1 gagal, 26 assertions. Kegagalan aktual ialah `PtspActivationController::show()` mendeklarasikan `View` tetapi mengembalikan `Response`; suite terarah ini juga belum mereproduksi klaim lama tentang token sepanjang 64 karakter. Perbaikan berada pada lingkup WP-10 dan diserahkan kepada worker WP-10; jangan menganggap kegagalan selesai sampai tes diulang.

<!-- stale snapshot continues below -->

## Status working tree dan rilis

Working tree lokal memuat perubahan consent WhatsApp, pemulihan, PTSP, model, route, migrasi, UI, dan tes. Perubahan tersebut **belum seluruhnya diverifikasi, belum mendapat review keamanan independen, dan bukan fitur siap pakai**. Belum ada migrasi atau deployment atas perubahan itu. Jangan menyamakan keberadaan file dengan implementasi yang diterima.

Situs uji tetap memakai data dummy; situs resmi tetap lingkungan terpisah. Migrasi, deployment, dan perubahan rahasia harus mengikuti persetujuan serta prosedur dalam `AGENTS.md`. Pembukaan PPDBM yang direncanakan Juli 2027 bukan bukti bahwa rilis telah disetujui.

## Bukti implementasi versus rancangan

| Area | Bukti kode saat ini | Gap terhadap rancangan 29 November |
| --- | --- | --- |
| Registrasi dan aktivasi | Baseline di `origin/main`: NIK lookup HMAC, OTP, password awal dari tanggal lahir NIK setelah verifikasi OTP; ganti password pertama opsional menurut keputusan pemilik 1 Desember. Perubahan consent WA/PTSP ada di working tree lokal dan belum ditinjau/dikirim. | Pola password dapat ditebak dan perlu mitigasi sebelum panel resmi; uji serta review consent/PTSP belum lengkap; audit pemulihan dan konfigurasi periode masih diperlukan. |
| Berkas dan nomor | Unggahan privat/revisi dan penerbitan `YYNNNN` setelah berkas wajib disetujui ada. | Generator format lama masih ada; pengesahan masih mengirim WA jadwal, termasuk tanggal/jam cadangan yang tidak sah; edit setelah pengesahan belum terkunci dengan benar. |
| PDF dan QR | Draft, bukti pengiriman ber-QR tanpa nomor (`SUBMISSION_RECEIPT`), dan PDF final bernomor dengan QR ada. | Verifikasi QR versi lama belum tersedia. |
| Batch dan jadwal | Batch serta pemetaan ketika pengesahan tersedia. | Kuota terpisah dari rentang, pendaftar bernomor sebelum batch belum dipetakan ulang; belum ada review dan tombol kirim jadwal/perubahan untuk admin PPDB dan superadmin; belum ada catatan telepon bagi wali yang menolak WA. |
| Wawancara | Tahap, sesi, nilai, rekap dan koreksi ada. | Pemeriksaan berkas fisik asli untuk semua dan hold server sebelum sesi belum tersedia. |
| Komunikasi | Fonnte memiliki timeout dan editor template tersedia; satu pesan uji pernah dikonfirmasi diterima pemilik. | Limiter bersama, outbox, prioritas OTP, status pengiriman pasti/tidak pasti, monitoring worker, dan fallback PTSP belum dibuktikan. |
| UI | Blade/Tailwind, landing dengan GSAP/Lenis. Kolom **Usia Siswa** (runtime) pada Data Pendaftar: usia saat ini (WIB) + usia pada `age_reference_date` periode masing-masing. | Kontras otomatis pada empat halaman publik masih bermasalah; modal admin dan akses keyboard penuh belum lulus audit. |

Temuan beserta file/baris dan batas bukti dijabarkan di `tasks/02`. Kategori “ada” tidak berarti seluruh cabang, keamanan, atau penerimaan lapangan sudah lulus.

## Quality gate terakhir yang dijalankan

Audit lokal 3 Desember 2026 — audit PTSP, perbaikan Form Request, pengujian keamanan tambahan, dan quality gate:

| Gate | Hasil |
| --- | --- |
| `php artisan test` | **458 tes: 442 lulus, 0 gagal, 16 dilewati, 2.058 assertions.** 4 tes baru PTSP (token-bound-to-account, no-leak, expires_at match, password validation) lulus. Total targeted PTSP + phone change + registrasi + E2E: 64/64, 417 assertions. |
| `vendor/bin/pint` (file yang diubah) | Lulus. |
| `npm.cmd run build` | Lulus. |
| Composer 2.7.1 `audit --locked` | **1 advisory medium:** CVE-2026-142611, laravel/framework, "Empty array key validation bypass", affected `<12.73.0|>=13.0.0,<13.43.0`. Bukan kode yang diubah sesi ini; pemutakhiran dependensi memerlukan persetujuan terpisah. |
| `npm.cmd audit --omit=dev` (3 Desember 2026) | `found 0 vulnerabilities`. Hanya dependensi production. |
| `git diff --check` | Lulus. |

Audit aksesibilitas otomatis pa11y WCAG2AA lokal mendeteksi masalah kontras: beranda 2, daftar 7, login pendaftar 5, login admin 6. Pemeriksaan keyboard, pembaca layar, dan halaman terautentikasi masih perlu dilakukan. Bukti MariaDB dan panel resmi tetap diperlukan sebelum rilis.

### Audit PTSP 3 Desember 2026

Audit read-only terhadap implementasi token aktivasi PTSP dilakukan pada 3 Desember 2026. Hasil:

- **Token acak 256-bit, hash-only storage, TTL 10 menit, single-use, lockForUpdate:** terbukti di kode dan tes.
- **Penerbitan hanya petugas berizin + verifikasi identitas wajib:** terbukti di route middleware, action, dan tes 403.
- **Invalidasi token lama + OTP saat penerbitan ulang:** terbukti di tes.
- **Token kedaluwarsa dan token terpakai ditolak:** terbukti di tes.
- **Token terikat akun spesifik:** terbukti di tes baru `test_token_cannot_activate_different_account`.
- **Petugas tidak melihat password wali:** terbukti di tes; wali memilih password di form pribadi.

Perbaikan kode yang dilakukan sesi ini (local, belum di-commit):
- `Admin/PtspActivationController`: `Request` diganti dengan `IssuePtspActivationTokenRequest` (Form Request); `expires_at` respons sekarang mengambil dari record token aktual, bukan `now()->addMinutes(10)`.
- `Auth/PtspActivationController`: `Request` diganti dengan `RedeemPtspActivationTokenRequest` (Form Request).
- `PtspActivationTest.php`: 2 bug ekstraksi token diperbaiki (`PHP_URL_FRAGMENT` → `basename(parse_url(..., PHP_URL_PATH))`); 4 tes keamanan baru ditambahkan.

Temuan yang tersisa (perlu persetujuan):
- **P0:** Token di URL path, bukan fragment + POST body. Proposal desain di AUTH v2 spec WP-10. Menunggu persetujuan pemilik sebelum implementasi.
- **P0:** Password awal berbasis tanggal lahir NIK berisiko ditebak. Pemilik telah menetapkan ganti password pertama opsional. Mitigasi perlu selesai sebelum panel resmi.

## Uji lapangan dan operasi yang belum tertutup

- Livetest situs uji 1 Desember membuktikan registrasi baru → input OTP terlihat → OTP asli diterima dan diverifikasi → password awal diterima → login dan dashboard HTTP 200 setelah reload. Tidak terlihat HTTP 500. Rincian di [`../livetest/10-AKTIVASI-OTP-LIVE-2026-12-01.md`](../livetest/10-AKTIVASI-OTP-LIVE-2026-12-01.md). Pemilik menegaskan ganti password pertama opsional dan password awal dari tanggal lahir NIK. Akun uji DRAFT masih ada di situs uji.
- Uji interaktif **lokal** 1 Desember pada SQLite terisolasi mereproduksi kartu OTP transparan (`.reveal` tanpa `.revealed`). Kelas penyebab dihapus; screenshot sebelum/sesudah dan tes Playwright opasitas desktop/mobile ada di runner E2E terbaru (laporan lama diarsipkan). OTP pertama masuk meskipun Fonnte timeout, tetapi kode saat itu tidak menyimpan token. Perbaikan lokal berikutnya membedakan respons tidak pasti, menyimpan hash OTP yang bisa diverifikasi, dan menampilkan peringatan jujur. Dua kiriman ulang pada uji lokal itu tidak diterima menurut pemilik; aktivasi lokal hingga dashboard belum terbukti. Uji **situs** berikutnya berhasil hingga dashboard sebagaimana dicatat di atas.
- `livetest/` dan `adminlivetest/` berisi catatan uji dummy bertanggal. Bukti lama berlaku pada kode/lingkungan saat diuji, bukan otomatis pada rancangan baru.
- OTP pernah tidak sampai pada uji pendaftar; satu pesan uji superadmin ke nomor pemilik pernah dikonfirmasi masuk walaupun UI gateway menampilkan gagal. Penyebab dan alur OTP perlu diuji ulang dengan pengiriman yang disetujui pemilik.
- Uji PDF/QR fisik, GPS/map pada form penuh, foto, alur admin/superadmin/pewawancara, serta backup/restore dan migrasi MariaDB aman belum seluruhnya diterima. Insiden migrasi wilayah pada situs uji memerlukan pemeriksaan basis data tanpa `migrate:fresh`.
- Kesiapan Fonnte/WhatsApp Business Platform, queue/worker dan fallback PTSP harus dibuktikan sebelum peluncuran. Tidak ada angka laju kirim yang menjamin bebas pembatasan WhatsApp.

## Tata kelola perubahan

Pembaruan dokumentasi ini **tidak mengubah kode aplikasi, data, server, atau perilaku live**. Working tree lokal memuat perubahan consent WA dan jalur PTSP yang belum selesai diverifikasi dan belum mendapat review keamanan independen; perubahan itu bukan fitur siap pakai. Draft pembahasan disiapkan, tetapi implementasi lanjutan tertunda sampai admin bertugas mengonfirmasi alur dan kewenangan. Jangan jalankan migrasi atau deploy sebelum ada konfirmasi tersebut dan review keamanan. Kebijakan PRD tetap menjadi acuan: consent WA terpisah dan opsional; tanpa consent tidak ada kiriman WA dan aktivasi dibantu PTSP; penggantian nomor hanya setelah verifikasi identitas PTSP. Situs/domain pribadi hanya untuk pengujian dengan data dummy; situs resmi tetap lingkungan terpisah. Push, deployment, perubahan rahasia, dan migrasi tetap mengikuti persetujuan tertulis pemilik di `AGENTS.md`.

Laporan fase/manual/blueprint lama merupakan snapshot historis dan sebagian berisi aturan yang kini salah. Riwayatnya tetap tersedia di Git sebelum konsolidasi ini; untuk progres baru, perbarui berkas status ini dan checklist di `tasks/03`, tanpa membuat master paralel.

Skill `superpowers` sudah tersedia global. Enam skill yang relevan dari `addyosmani/agent-skills`, `web-design-guidelines` dari Vercel, dan `ponytail` telah dipindah dari proyek ke `~/.codex/skills/` setelah jumlah file serta hash SHA-256 cocok. Sembilan belas skill lain dari koleksi Addy kemudian dipasang global lewat installer resmi; nama `test-driven-development` sudah dipakai versi `superpowers`, sehingga tidak ditimpa. Salinan berkas lokal skill tambahan telah dihapus. Direktori kosong yang tersisa tidak memuat instruksi; pemakaian skill relevan diatur dalam `AGENTS.md`.
