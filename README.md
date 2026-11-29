<div align="center">

# PPDB Minsatama 2026

### Sistem Informasi Penerimaan Peserta Didik Baru
### MIN 1 Kota Madiun — Tahun Ajaran 2026/2027

[![Laravel](https://img.shields.io/badge/Laravel-13.x-FF2D20?logo=laravel&logoColor=white)](https://laravel.com)
[![PHP](https://img.shields.io/badge/PHP-8.3+-777BB4?logo=php&logoColor=white)](https://php.net)
[![Tailwind CSS](https://img.shields.io/badge/Tailwind_CSS-v4-06B6D4?logo=tailwindcss&logoColor=white)](https://tailwindcss.com)
[![Vite](https://img.shields.io/badge/Vite-8.x-646CFF?logo=vite&logoColor=white)](https://vitejs.dev)
[![Spatie Permission](https://img.shields.io/badge/Spatie_Permission-8.5+-F05340)](https://github.com/spatie/laravel-permission)
[![License](https://img.shields.io/badge/License-MIT-green)](LICENSE)
[![Tests](https://img.shields.io/badge/Tests-383%20passed-brightgreen)](#testing--quality-gates)
[![Status](https://img.shields.io/badge/Status-Phase_11_Launch_Readiness-orange)](#status-proyek)

</div>

---

## Tentang Proyek

**PPDB Minsatama** adalah sistem pendaftaran peserta didik baru berbasis web yang dikembangkan untuk Madrasah Ibtidaiyah Negeri (MIN) 1 Kota Madiun, di bawah Kementerian Agama Republik Indonesia. Sistem ini memodernisasi proses pendaftaran calon siswa kelas 1 MI menjadi transparan, aman, akuntabel, dan dapat diakses kapan saja oleh wali murid — tanpa perlu antre fisik untuk pengisian formulir.

### Tujuan Utama

- **Pendaftaran mandiri** — wali murid mendaftar online 24/7 selama periode aktif
- **Integritas data** — standarisasi data siswa, NIK, riwayat TK, data orang tua
- **Dokumen digital** — unggah KK, Akta Kelahiran, Pas Foto, Piagam Prestasi secara privat
- **Bukti PDF resmi** — bukti pendaftaran ber-QR verifikasi, bukan bukti kelulusan
- **Panel panitia** — verifikasi berkas, rekapitulasi, wawancara terstruktur

### Yang TIDAK Dikelola Sistem

PPDB Minsatama berhenti pada pendaftaran, verifikasi, penomoran, dan wawancara. Sistem **tidak** melakukan:

- Seleksi akhir, perankingan, atau keputusan penerimaan
- Pengumuman kelulusan/penolakan
- Daftar ulang (re-registration)
- Pembatasan kuota pendaftar

---

## Teknologi

| Lapisan | Teknologi |
|---|---|
| **Backend** | Laravel 13.x, PHP 8.3+ |
| **Database** | MySQL/MariaDB (InnoDB, UTF8MB4) — SQLite `:memory:` untuk test |
| **Frontend** | Blade Templates + Tailwind CSS v4 + Vanilla JS + Vite 8.x |
| **Otorisasi** | Spatie Laravel Permission 8.5+ (guard `web`) |
| **WhatsApp Gateway** | Fonnte API (OTP & password sementara) |
| **PDF Engine** | DomPDF 3.x + Bacon QR Code 3.x |
| **Animasi** | GSAP 3.x + Lenis 1.x (smooth scroll) |
| **Testing** | Pest PHP (50 file test, 1.825+ assertions) |

> **Larangan teknologi:** Tidak menggunakan Bootstrap, Inertia.js, Vue, React, Svelte, Angular, atau framework SPA apa pun.

---

## Arsitektur

### Pattern

Sistem mengadopsi **Service/Action Pattern** dengan Thin Controllers. Logika bisnis inti dipisahkan ke dalam Action classes dan Services, sementara controller hanya menerima request, mendelegasikan eksekusi, dan mengembalikan response.

```
app/
├── Actions/          # Action classes (logika bisnis per-operasi)
├── Contracts/        # Interface kontrak service
├── Data/             # Data transfer objects
├── Enums/            # PHP Enums (status, tipe, dll)
├── Exceptions/       # Custom exception handlers
├── Http/
│   ├── Controllers/
│   │   ├── Admin/        # 17 controller panel panitia & superadmin
│   │   ├── Applicant/    # 7 controller portal pendaftar
│   │   ├── Auth/         # 6 controller autentikasi (login, OTP, reset)
│   │   └── Interview/    # Portal pewawancara
│   └── Middleware/       # Rate limiter, role guard, admin check
├── Models/           # 31 Eloquent models
├── Notifications/    # WhatsApp notifications
├── Providers/        # Service providers
├── Services/         # Core services (Fonnte, PDF, NIK, OTP)
└── Support/          # Utilities (NikManager, OtpManager, dll)
```

### Database — 44 Migrasi, 16 Tabel Inti

```mermaid
erDiagram
    users ||--o{ user_otp_tokens : "memiliki token"
    users ||--|| applicants : "memiliki profil"
    applicants ||--|| applicant_addresses : "alamat"
    applicants ||--o{ applicant_guardians : "orang tua/wali"
    applicants ||--|| applicant_educations : "riwayat TK"
    applicants ||--o{ registrations : "pendaftaran"
    admission_periods ||--o{ registrations : "menaungi"
    admission_periods ||--o{ admission_period_programs : "menawarkan program"
    programs ||--o{ admission_period_programs : "didaftarkan"
    registrations }|--|| admission_period_programs : "memilih"
    registrations ||--o{ registration_documents : "berkas"
    document_requirements ||--o{ registration_documents : "jenis berkas"
    registration_documents ||--o{ registration_document_revisions : "revisi"
    registrations ||--o{ registration_pdf_versions : "versi PDF"
    registrations ||--|| registration_consents : "persetujuan"
    registrations ||--o{ registration_logs : "audit log"
```

### Single Guard, Single Table

Satu tabel `users`, satu guard `web`. Pembedaan peran via kolom `account_type` (`applicant` / `admin`) + Spatie Permission. Calon siswa login dengan **NIK**, admin login dengan **email**. Calon siswa tidak pernah memiliki role Spatie atau akses `/admin/*`.

---

## Keamanan

### NIK (Data Pribadi Sensitif)

NIK calon siswa tidak pernah disimpan plaintext. Sistem mengimplementasikan **enkripsi reversibel + hash deterministik**:

```
Plaintext NIK (16 digit)
         │
    ┌────┴────┐
    ▼         ▼
 AES-256    HMAC-SHA256
 (CBC)      (NIK_HMAC_KEY)
    │         │
    ▼         ▼
nik_encrypted  nik_lookup_hash
(dekripsi untuk PDF)  (lookup O(1), unique index)
```

- `nik_encrypted` — AES-256-CBC via Laravel Crypt, hanya didekripsi saat generate PDF resmi
- `nik_lookup_hash` — HMAC-SHA256 dengan kunci mandiri `NIK_HMAC_KEY`, indeks unik untuk pencarian
- Masking NIK di UI umum: `3573********0001`

### OTP (Verifikasi WhatsApp)

| Properti | Nilai |
|---|---|
| Format | 6 digit numerik |
| Hash | HMAC-SHA256 dengan `OTP_HMAC_KEY` + context binding (`user_id`, `purpose`, `phone`) |
| Masa berlaku | 5 menit |
| Maksimal percobaan salah | 5 kali |
| Verifikasi | `hash_equals()` + `lockForUpdate()` (anti race condition) |
| Pengiriman | Fonnte API (timeout handling + graceful degradation) |

### Dokumen Pendaftaran

- Disimpan di `storage/app/private/ppdb/documents` (di luar direktori publik)
- Maksimal 5 MB per berkas (global/default)
- Validasi server-side: allowlist ekstensi + MIME Fileinfo + SHA-256 checksum
- Akses preview/unduh/revisi hanya setelah pengecekan kepemilikan (anti IDOR)
- Riwayat revisi dokumen tercatat (`registration_document_revisions`)

### PDF Bukti Pendaftaran

- Status **DRAFT**: ber-watermark "DRAFT"
- Status **SUBMITTED**: menerbitkan bukti resmi ber-QR verifikasi minimalis (tanpa PII)
- Versioning: `registration_pdf_versions` dengan checksum SHA-256
- QR code mengarah ke halaman verifikasi publik dengan data minimal

---

## Alur Pendaftar

```mermaid
flowchart TD
    A([Kunjungi Portal PPDB]) --> B[Registrasi: NIK, Nama, No. WA]
    B --> C[Sistem kirim OTP via WhatsApp]
    C --> D{Verifikasi OTP?}
    D -- Gagal --> E[Maks. 5 percobaan]
    E --> D
    D -- Berhasil --> F[Password dibuat sistem]
    F --> G[Akun AKTIF]
    G --> H[Login: NIK + Password]
    H --> I[Dasbor Pendaftar]
    I --> J1[Langkah 1: Biodata Siswa]
    J1 --> J2[Langkah 2: Data Orang Tua]
    J2 --> J3[Langkah 3: Alamat & TK Asal]
    J3 --> J4[Langkah 4: Pilih Program]
    J4 --> J5[Langkah 5: Unggah Dokumen]
    J5 --> K[Pratinjau & Unduh Draft PDF]
    K --> L{Ajukan Final?}
    L -- Nanti --> M[Simpan DRAFT]
    L -- Ya --> N[Submit: Status SUBMITTED]
    N --> O[Terbitkan PDF Bukti Resmi + QR]
    O --> P([Bawa cetakan + dokumen asli ke PTSP])
```

### Nomor Registrasi

Format resmi: **`YYNNNN`** (contoh: `270001`)

- Sequence global per tahun penerimaan, bersama seluruh program
- Maksimal 9.999 per tahun
- Diterbitkan atomik saat pendaftaran disahkan panitia (setelah dokumen wajib `APPROVED`)
- Unique business identifier — internal PK/FK database tetap dipertahankan
- Digunakan untuk pemetaan batch wawancara

---

## Aktor & Peran

| Aktor | Login Via | Peran |
|---|---|---|
| **Calon Siswa / Wali** | NIK + Password | Registrasi, OTP, isi formulir, upload dokumen, submit, cetak PDF |
| **Panitia PPDB** (`admin_ppdb`) | Email + Password | Verifikasi berkas, pengesahan, rekapitulasi, wawancara |
| **Superadmin** | Email + Password | Konfigurasi periode, program, dokumen, akun staf, branding, audit |
| **Pewawancara** | Email + Password | Input nilai wawancara per kriteria |

---

## Modul Wawancara

Sistem mengelola siklus wawancara PPDB secara terstruktur:

- **Batch** — pemetaan pendaftar ke sesi wawancara berdasarkan nomor registrasi
- **Stage** — tahapan wawancara (multi-tahap)
- **Criteria** — kriteria penilaian per tahap
- **Scoring** — input nilai oleh pewawancara melalui portal khusus
- **Recap** — rekap nilai admin dengan koreksi ber-audit
- **Export** — ekspor CSV streamed dengan sanitasi anti-formula injection

---

## Status Proyek

**Fase aktif: Phase 11 — Launch Readiness & Decisions**

| Fase | Nama | Status |
|---|---|---|
| 0 | Inspeksi Lingkungan & Analisis Awal | ✅ Selesai |
| 1 | Fondasi Proyek, Desain Sistem & Blade Components | ✅ Selesai |
| 2 | Arsitektur Database, Migrasi, Model & Relasi | ✅ Selesai |
| 2.1 | Audit Keamanan Kriptografi & Kompatibilitas MySQL | ✅ Selesai |
| 3 | Autentikasi, Aktivasi Akun (OTP) & Otorisasi | ✅ Selesai |
| 4 | Profil Calon Siswa, Biodata Orang Tua & Pilihan Program | ✅ Selesai |
| 5 | Manajemen Berkas & Dokumen Pendaftaran | ✅ Selesai |
| 6 | Alur Pendaftaran (Draft, Validasi, Submit Final) | ✅ Closed |
| 7 | Pembuatan Dokumen Bukti Pendaftaran (PDF Generator) | ✅ Closed |
| 8 | Dasbor Panitia, Verifikasi Berkas & Rekapitulasi | ✅ Selesai |
| 9 | Pengujian Mutu (QA), Audit Keamanan Final & Rilis | ⏳ Terjadwal |
| 10.4 | Redesign Form Registrasi & Nomor YYNNNN | ✅ Approved |
| 11 | Launch Readiness & Decisions | 🔄 Berjalan |

**Situs uji:** https://ahmaddanyfn.biz.id

> Panel resmi MIN 1 Kota Madiun akan berada di lingkungan terpisah dan belum diluncurkan.

---

## Testing & Quality Gates

### Test Suite

- **383 test passed** (16 skipped), **1.825 assertions**
- 46 Feature test files + 4 Unit test files
- SQLite `:memory:` untuk eksekusi cepat
- Coverage: autentikasi, OTP, NIK encryption, formulir multi-step, upload dokumen, PDF generation, IDOR protection, admin panel, wawancara

### Quality Gates (wajib lulus sebelum merge)

```bash
php artisan test              # 383 passed, 16 skipped
vendor/bin/pint --test        # Laravel Pint code style
npm run build                 # Vite asset compilation
composer audit                # Dependency security audit
npm audit                     # Frontend dependency audit
git diff --check              # Whitespace & merge conflict check
```

---

## Instalasi

### Prasyarat

- PHP 8.3+
- Composer 2.x
- Node.js 18+ & npm
- MySQL/MariaDB (InnoDB, UTF8MB4)
- Git

### Setup

```bash
# Clone repository
git clone git@github.com:AhmadDFN/PPDB_Minsa_2026.git
cd PPDB_Minsa_2026

# Install dependencies
composer install
npm install

# Konfigurasi environment
cp .env.example .env
php artisan key:generate

# Konfigurasi database di .env
# DB_CONNECTION=mysql
# DB_HOST=127.0.0.1
# DB_DATABASE=ppdb_minsatama
# DB_USERNAME=root
# DB_PASSWORD=secret

# Kunci rahasia wajib (WAJIB berbeda masing-masing)
# NIK_HMAC_KEY=...
# OTP_HMAC_KEY=...
# FONNTE_TOKEN=...

# Migrasi & seeder
php artisan migrate --seed

# Build asset frontend
npm run build

# Jalankan development server
php artisan serve
```

### Akun Default (Development)

> ⚠️ **PENTING:** Akun seeder HANYA untuk development/testing. Wajib rotasi password sebelum produksi.

Akun dummy tersedia via `LiveTestSeeder`. Lihat `livetest/02-KREDENSIAL-DAN-AKUN-UJI.md` untuk panduan.

---

## Dokumentasi

Dokumentasi lengkap tersedia di direktori `docs/`:

| Dokumen | Isi |
|---|---|
| `PROJECT_BLUEPRINT.md` | Blueprint lengkap proyek (overview, stakeholder, user journey, database) |
| `BUSINESS_REQUIREMENTS.md` | Aturan bisnis & invariants |
| `PROJECT_STATUS.md` | Sumber kebenaran tunggal status pengembangan |
| `SYSTEM_ARCHITECTURE.md` | Arsitektur sistem detail |
| `TECHNICAL_DECISIONS.md` | Architecture Decision Records (ADR) |
| `DATABASE_DESIGN.md` | Desain database & ERD |
| `SECURITY_AND_TESTING.md` | Model ancaman, strategi keamanan, pengujian |
| `TODO_ROADMAP.md` | Roadmap pengembangan |
| `DEVELOPMENT_GUIDE.md` | Panduan development |

### Aturan Governance

Lihat `AGENTS.md` di root repository untuk pedoman tata kelola, aturan bisnis, keamanan, dan protokol kerja agen AI.

---

## Struktur Repository

```
PPDB_Minsa_2026/
├── app/                    # Application code (MVC + Actions + Services)
├── bootstrap/              # Laravel bootstrap
├── config/                 # Configuration files
├── database/
│   ├── migrations/         # 44 migrations
│   ├── seeders/            # Database seeders
│   └── factories/          # Model factories
├── docs/                   # Project documentation
├── public/                 # Public assets (compiled)
├── resources/
│   ├── css/                # Tailwind CSS v4 source
│   ├── js/                 # Vanilla JS
│   └── views/              # Blade templates
├── routes/
│   └── web.php             # 121 routes
├── storage/
│   └── app/private/        # Private document storage
├── tests/                  # Test suite (50 files)
├── AGENTS.md               # AI agent governance rules
├── CLAUDE.md               # Claude Code instructions
├── composer.json
├── package.json
└── vite.config.js
```

---

## Kontribusi

Proyek ini mengikuti alur kerja terstruktur dengan persetujuan pemilik:

1. Tidak ada `git push` ke remote tanpa persetujuan tertulis pemilik
2. Tidak ada deployment ke staging/produksi tanpa persetujuan
3. Tidak ada migrasi destruktif (`migrate:fresh`) di staging/produksi
4. Commit menggunakan format **Conventional Commits** (`feat:`, `fix:`, `docs:`, dll.)
5. Setiap perubahan behavior wajib memperbarui `docs/PROJECT_STATUS.md`

---

## Lisensi

Proyek ini bersifat internal untuk MIN 1 Kota Madiun. Hak cipta dilindungi.

---

<div align="center">

**MIN 1 Kota Madiun** · Kementerian Agama Republik Indonesia

Dikembangkan dengan Laravel 13 · Tailwind CSS v4 · Bahasa Indonesia

</div>
