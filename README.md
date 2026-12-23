<div align="center">

# PPDBM — MIN 1 Kota Madiun

Sistem Informasi Penerimaan Peserta Didik Baru

**PPDBM v2.0 · Modernisasi bertahap**

[![Laravel](https://img.shields.io/badge/Laravel-13.x-FF2D20?logo=laravel&logoColor=white)](https://laravel.com)
[![Svelte](https://img.shields.io/badge/Svelte-5-FF3E00?logo=svelte&logoColor=white)](https://svelte.dev)
[![Inertia](https://img.shields.io/badge/Inertia.js-3-9553E9)](https://inertiajs.com)
[![TypeScript](https://img.shields.io/badge/TypeScript-5.9-3178C6?logo=typescript&logoColor=white)](https://www.typescriptlang.org)
[![Tailwind](https://img.shields.io/badge/Tailwind_CSS-4-06B6D4?logo=tailwindcss&logoColor=white)](https://tailwindcss.com)

</div>

## Tentang proyek

PPDBM adalah aplikasi internal MIN 1 Kota Madiun untuk pendaftaran calon siswa, aktivasi akun, pengelolaan dokumen, verifikasi panitia, penerbitan nomor pendaftaran, dan wawancara. Sistem tidak menentukan kelulusan, ranking, seleksi akhir, daftar ulang, atau kuota pendaftaran.

## Status pengembangan

Snapshot repository: 24 Desember 2026. PPDBM v2.0 menggunakan pendekatan modernisasi bertahap, bukan rewrite backend atau database.

| Branch | Fungsi |
|---|---|
| [main](https://github.com/AhmadDFN/PPDB_Minsa_2026/tree/main) | Baseline Laravel/Blade yang masih tersedia di GitHub |
| [v2/inertia-svelte-poc](https://github.com/AhmadDFN/PPDB_Minsa_2026/tree/v2/inertia-svelte-poc) | Pengembangan integrasi Inertia dan Svelte; dependensi sudah tercatat |
| [plan/ppdbm-v2-implementation](https://github.com/AhmadDFN/PPDB_Minsa_2026/tree/plan/ppdbm-v2-implementation) | Branch perencanaan implementasi v2 |

Keberadaan dependensi atau branch tidak membuktikan seluruh halaman sudah dimigrasikan. Status implementasi, hasil pengujian dan blocker mengacu pada [PROJECT_STATUS.md](docs/PROJECT_STATUS.md); laporan lama bukan bukti kesiapan rilis v2.

## Teknologi

| Lapisan | Baseline main | Pengembangan v2 |
|---|---|---|
| Backend | Laravel 13, PHP | Laravel 13, PHP |
| Frontend | Blade, Vanilla JS | Inertia.js 3, Svelte 5, TypeScript 5.9 |
| Styling | Tailwind CSS 4 | Tailwind CSS 4; shadcn-svelte sebagai arah desain |
| Build | Vite 8 | Vite 8, Svelte Vite plugin |
| Database | MySQL/MariaDB | Pertahankan database existing |
| Otorisasi | Spatie Laravel Permission 8 | Dipertahankan |
| PDF dan QR | DomPDF 3, Bacon QR Code 3 | Dipertahankan |
| Testing | PHPUnit 12, Laravel test | PHPUnit 12, Laravel test, svelte-check |
| Developer tooling | Laravel Boost, Pint | Laravel Boost, Pint |

Versi mengikuti manifest pada masing-masing branch. Gunakan PHP 8.3 atau lebih baru sesuai persyaratan aktual Composer/lockfile (Laravel 13 dapat membutuhkan versi lebih tinggi); gunakan Node.js yang kompatibel dengan Vite 8, misalnya Node.js 22.12+ pada seri 22.

## Arsitektur

Laravel tetap menjadi otoritas untuk routing, session, autentikasi, otorisasi, validasi, dan aturan bisnis. Action/Service Pattern dan thin controllers dipertahankan. Inertia menghubungkan controller Laravel dengan halaman Svelte; tidak diperlukan pemisahan backend menjadi layanan API baru hanya untuk migrasi UI.

Migrasi dilakukan bertahap dengan menjaga integritas data, kontrak bisnis, akses berdasarkan peran, serta kompatibilitas alur existing. Blade dapat tetap digunakan pada bagian yang belum dimigrasikan atau membutuhkan rendering server seperti PDF.

## Modul dan ruang lingkup

| Modul | Ruang lingkup |
|---|---|
| Portal pendaftar | Registrasi, aktivasi OTP, pemulihan akun, formulir dan dokumen |
| PTSP | Bantuan aktivasi dan pemulihan bagi wali yang membutuhkan layanan petugas |
| Verifikasi | Pemeriksaan berkas, revisi, pengesahan dan nomor YYNNNN |
| PDF/QR | Bukti pengiriman dan bukti pendaftaran sesuai tahap |
| Superadmin | Periode, program, persyaratan, akun petugas dan konfigurasi |
| Wawancara | Batch, jadwal, tahap, kriteria dan penilaian sesuai hak akses |
| Rekapitulasi | Pelaporan dan ekspor sesuai aturan bisnis |

Tabel ini menjelaskan ruang lingkup produk, bukan checklist fitur v2 yang sudah lulus acceptance.

## Keamanan dan privasi

- NIK dan dokumen calon siswa merupakan data sensitif; pertahankan enkripsi, lookup hash, masking dan pemeriksaan otorisasi.
- OTP, token PTSP dan password harus mengikuti kebijakan AUTH yang berlaku, termasuk pembatasan percobaan, masa berlaku dan penggunaan sekali pakai bila relevan.
- Validasi dan kontrol akses wajib berada di server; UI bukan batas keamanan.
- Jangan menyimpan kredensial, data siswa nyata atau konfigurasi rahasia dalam repository.
- Gunakan data sintetis dan mock layanan eksternal untuk pengujian.

## Setup development

Gunakan lingkungan lokal terisolasi. Jangan mengarahkan konfigurasi ke database staging atau produksi.

```bash
git clone git@github.com:AhmadDFN/PPDB_Minsa_2026.git
cd PPDB_Minsa_2026

# Untuk mengembangkan frontend v2:
git switch v2/inertia-svelte-poc

composer install
npm install
cp .env.example .env
php artisan key:generate
```

Konfigurasikan database lokal dan kunci aplikasi sesuai `.env.example` serta [panduan operasi](docs/OPERATIONS.md). Setelah memastikan database benar-benar lokal:

```bash
php artisan migrate
npm run build
composer dev
```

Pada Windows PowerShell, gunakan `Copy-Item .env.example .env` sebagai pengganti `cp` bila diperlukan. Jangan menimpa file environment existing.

## Quality gates

```bash
php artisan test
php vendor/bin/pint --test
npm run check
npm run build
composer audit
npm audit
git diff --check
```

`npm run check` tersedia pada branch Svelte, bukan baseline main. Pengujian browser, aksesibilitas, RBAC, MariaDB/concurrency, dan UAT dijalankan sesuai perubahan. Hasil aktual dicatat di PROJECT_STATUS, bukan diduplikasi sebagai badge statis.

## Dokumentasi dan tata kelola

- [Indeks dokumentasi](docs/00-INDEX.md)
- [Status implementasi dan bukti pengujian](docs/PROJECT_STATUS.md)
- [Arsitektur](docs/01-ARCHITECTURE.md)
- [Sistem UI](docs/02-UI-SYSTEM.md)
- [Aturan domain](docs/03-DOMAIN-RULES.md)
- [Operasi dan deployment](docs/OPERATIONS.md)
- [Aturan kerja AI agent](AGENTS.md)

Dokumen baseline dapat masih mencerminkan arsitektur lama; perubahan kebijakan atau aturan agen memerlukan persetujuan pemilik. Tidak ada deployment, perubahan rahasia, pengiriman pesan nyata atau migrasi destruktif tanpa persetujuan terpisah.

## Lingkungan

- Situs uji: https://ahmaddanyfn.biz.id (data dummy menurut dokumentasi).
- Situs resmi: https://ppdbm.min1kotamadiun.sch.id (lingkungan terpisah).

Status operasional kedua situs tidak diverifikasi dalam pembaruan README ini.

---

Proyek internal MIN 1 Kota Madiun · Kementerian Agama Republik Indonesia.
