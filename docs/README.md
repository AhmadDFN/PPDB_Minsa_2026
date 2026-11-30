# Dokumentasi PPDB MIN 1 Kota Madiun

Mulai dari dokumen berikut, sesuai keperluan:

| Kebutuhan | Acuan utama |
| --- | --- |
| Aturan bisnis, alur pendaftar/panitia, kriteria penerimaan | [`tasks/01-prd-dan-alur-terbaru.md`](tasks/01-prd-dan-alur-terbaru.md) |
| Arsitektur, skema/route usulan, gap kode dan keamanan | [`tasks/02-arsitektur-dan-audit.md`](tasks/02-arsitektur-dan-audit.md) |
| Urutan perbaikan dan checklist siap luncur | [`tasks/03-refactoring-plan.md`](tasks/03-refactoring-plan.md) |
| Hasil E2E Playwright User → Admin → Superadmin | [`tasks/04-laporan-e2e-playwright.md`](tasks/04-laporan-e2e-playwright.md) |
| Status implementasi dan bukti uji aktual | [`PROJECT_STATUS.md`](PROJECT_STATUS.md) |
| Ringkasan pekerjaan berikutnya | [`TODO_ROADMAP.md`](TODO_ROADMAP.md) |
| Lingkungan uji, backup, migrasi, kanal pesan, gerbang rilis | [`OPERATIONS.md`](OPERATIONS.md) |

Tiga berkas `tasks/` adalah **rancangan terbaru yang disahkan sebagai acuan dokumentasi**, bukan klaim bahwa seluruhnya sudah berjalan di kode. `PROJECT_STATUS.md` membedakan bukti implementasi dari rencana. Jika aturan lama berbeda, gunakan keputusan pemilik pada `tasks/01` dan catat gap di `tasks/02`/`tasks/03`.

Catatan uji lapangan bertanggal ada di `livetest/` dan `adminlivetest/` pada akar repositori. Laporan fase, manual, blueprint, dan UAT lama yang bertentangan atau terduplikasi telah dibersihkan dari dokumentasi aktif; versi historisnya tetap dapat dilihat di riwayat Git sebelum konsolidasi 29 November 2026. Jangan menganggap hasil lama sebagai bukti kesiapan panel resmi.

`ahmaddanyfn.biz.id` adalah situs **uji dummy** meski memakai `APP_ENV=production`. Panel resmi MIN akan terpisah dan membutuhkan penerimaan serta persetujuan peluncuran sendiri.
