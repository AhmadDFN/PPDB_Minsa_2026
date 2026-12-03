# Status Proyek PPDB MIN 1 Kota Madiun

**Pembaruan:** 3 Desember 2026 — status consent WA dan jalur PTSP (WIB)
**Fungsi:** sumber tunggal status implementasi aktual. Aturan dan target ada di [`tasks/01-prd-dan-alur-terbaru.md`](tasks/01-prd-dan-alur-terbaru.md); temuan kode di [`tasks/02-arsitektur-dan-audit.md`](tasks/02-arsitektur-dan-audit.md); pekerjaan berikutnya di [`tasks/03-refactoring-plan.md`](tasks/03-refactoring-plan.md).

## Keadaan saat ini

**Belum siap diluncurkan pada panel resmi.** Aplikasi Laravel sudah memiliki pendaftaran, aktivasi OTP, form, unggahan privat, submit, PDF/QR bernomor, verifikasi berkas, dashboard panitia/superadmin, dan modul wawancara. Sebagian fungsi telah diuji lokal dan di situs uji. Rancangan terbaru **belum seluruhnya diimplementasikan**. Audit 29 November menemukan gap P0/P1 yang harus ditutup sebelum UAT akhir.

Situs `ahmaddanyfn.biz.id` adalah lingkungan **uji dummy yang boleh direset**, meskipun `APP_ENV=production`. Panel resmi MIN 1 Kota Madiun berada di lingkungan lain yang belum diluncurkan. Akun seeder, password dan kunci uji tidak boleh dipakai ulang di panel resmi.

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

Audit lokal 2 Desember 2026 (follow-up: final verification & gap closure) — kolom **Usia Siswa** runtime + default tanggal acuan periode (tanpa perubahan skema):

| Gate | Hasil |
| --- | --- |
| `php artisan test` | **442 tes: 426 lulus, 0 gagal, 16 dilewati, 1.987 assertions.** 13 tes baru (usia runtime/acuan, integritas historis, N+1, akurasi tanggal WIB, audit `age_reference_date`) lulus. |
| `vendor/bin/pint --test` (seluruh repo) | Lulus. |
| `npm.cmd run build` | Lulus. |
| Composer 2.7.1 `audit --locked --no-interaction` | **Belum terverifikasi:** pemanggilan langsung ke `composer.phar` berhasil dijalankan, tetapi kedua percobaan audit gagal menghubungi `https://packagist.org/api/security-advisories/` (`curl error 28`, timeout sekitar 10 detik). Hasil kerentanan tidak tersedia; ulangi saat koneksi tersedia. |
| `npm.cmd audit --omit=dev` (3 Desember 2026) | `found 0 vulnerabilities`. Hanya dependensi production yang diperiksa. |
| `git diff --check` | Lulus. |
| Verifikasi UI (browser, sesi admin sah) | Kolom Usia Siswa tampil benar pada desktop 1440×900, tablet 768×1024, mobile 390×844; horizontal scroll pada tablet/mobile; search/filter/pagination OK; auto-default tanggal acuan 1 Juli + pilihan manual tidak ditimpa. Evidence: `cache/scratch/usia_{desktop,tablet,mobile}.png`. |
| E2E Playwright | **2 tes lulus:** alur User→Admin→Superadmin dan regresi OTP form. Sprint 1 P0 selesai. |
| Landing mobile (baru) | `tests/browser/mobile_landing_check.py` lulus pada 320/360/390/430 px: tanpa horizontal scroll, target sentuh menu ≥44×44, tab ≥44 px, timer grid 2 kolom di mobile dan 4 kolom dari 768 px. |

Audit aksesibilitas otomatis pa11y WCAG2AA lokal mendeteksi masalah kontras: beranda 2, daftar 7, login pendaftar 5, login admin 6. Pemeriksaan keyboard, pembaca layar, dan halaman terautentikasi masih perlu dilakukan. Bukti MariaDB dan panel resmi tetap diperlukan sebelum rilis.

## Uji lapangan dan operasi yang belum tertutup

- Livetest situs uji 1 Desember membuktikan registrasi baru → input OTP terlihat → OTP asli diterima dan diverifikasi → password awal diterima → login dan dashboard HTTP 200 setelah reload. Tidak terlihat HTTP 500. Rincian di [`../livetest/10-AKTIVASI-OTP-LIVE-2026-12-01.md`](../livetest/10-AKTIVASI-OTP-LIVE-2026-12-01.md). Pemilik menegaskan ganti password pertama opsional dan password awal dari tanggal lahir NIK. Akun uji DRAFT masih ada di situs uji.
- Uji interaktif **lokal** 1 Desember pada SQLite terisolasi mereproduksi kartu OTP transparan (`.reveal` tanpa `.revealed`). Kelas penyebab dihapus; screenshot sebelum/sesudah dan tes Playwright opasitas desktop/mobile ada di [`tasks/04-laporan-e2e-playwright.md`](tasks/04-laporan-e2e-playwright.md). OTP pertama masuk meskipun Fonnte timeout, tetapi kode saat itu tidak menyimpan token. Perbaikan lokal berikutnya membedakan respons tidak pasti, menyimpan hash OTP yang bisa diverifikasi, dan menampilkan peringatan jujur. Dua kiriman ulang pada uji lokal itu tidak diterima menurut pemilik; aktivasi lokal hingga dashboard belum terbukti. Uji **situs** berikutnya berhasil hingga dashboard sebagaimana dicatat di atas.
- `livetest/` dan `adminlivetest/` berisi catatan uji dummy bertanggal. Bukti lama berlaku pada kode/lingkungan saat diuji, bukan otomatis pada rancangan baru.
- OTP pernah tidak sampai pada uji pendaftar; satu pesan uji superadmin ke nomor pemilik pernah dikonfirmasi masuk walaupun UI gateway menampilkan gagal. Penyebab dan alur OTP perlu diuji ulang dengan pengiriman yang disetujui pemilik.
- Uji PDF/QR fisik, GPS/map pada form penuh, foto, alur admin/superadmin/pewawancara, serta backup/restore dan migrasi MariaDB aman belum seluruhnya diterima. Insiden migrasi wilayah pada situs uji memerlukan pemeriksaan basis data tanpa `migrate:fresh`.
- Kesiapan Fonnte/WhatsApp Business Platform, queue/worker dan fallback PTSP harus dibuktikan sebelum peluncuran. Tidak ada angka laju kirim yang menjamin bebas pembatasan WhatsApp.

## Tata kelola perubahan

Pembaruan dokumentasi ini **tidak mengubah kode aplikasi, data, server, atau perilaku live**. Working tree lokal memuat perubahan consent WA dan jalur PTSP yang belum selesai diverifikasi dan belum mendapat review keamanan independen; perubahan itu bukan fitur siap pakai. Draft pembahasan disiapkan, tetapi implementasi lanjutan tertunda sampai admin bertugas mengonfirmasi alur dan kewenangan. Jangan jalankan migrasi atau deploy sebelum ada konfirmasi tersebut dan review keamanan. Kebijakan PRD tetap menjadi acuan: consent WA terpisah dan opsional; tanpa consent tidak ada kiriman WA dan aktivasi dibantu PTSP; penggantian nomor hanya setelah verifikasi identitas PTSP. Situs/domain pribadi hanya untuk pengujian dengan data dummy; situs resmi tetap lingkungan terpisah. Push, deployment, perubahan rahasia, dan migrasi tetap mengikuti persetujuan tertulis pemilik di `AGENTS.md`.

Laporan fase/manual/blueprint lama merupakan snapshot historis dan sebagian berisi aturan yang kini salah. Riwayatnya tetap tersedia di Git sebelum konsolidasi ini; untuk progres baru, perbarui berkas status ini dan checklist di `tasks/03`, tanpa membuat master paralel.

Skill `superpowers` sudah tersedia global. Enam skill yang relevan dari `addyosmani/agent-skills`, `web-design-guidelines` dari Vercel, dan `ponytail` telah dipindah dari proyek ke `~/.codex/skills/` setelah jumlah file serta hash SHA-256 cocok. Sembilan belas skill lain dari koleksi Addy kemudian dipasang global lewat installer resmi; nama `test-driven-development` sudah dipakai versi `superpowers`, sehingga tidak ditimpa. Salinan berkas lokal skill tambahan telah dihapus. Direktori kosong yang tersisa tidak memuat instruksi; pemakaian skill relevan diatur dalam `AGENTS.md`.
