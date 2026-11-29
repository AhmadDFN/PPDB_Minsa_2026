# Laporan Pengujian End-to-End (E2E) Playwright
## Sistem Informasi PPDB MIN 1 Kota Madiun (PPDB Minsatama)

**Tanggal eksekusi:** 29 November 2026, 23:36 WIB
**Framework:** @playwright/test 1.65.1 (Chromium)
**Eksekutor:** Hermes Agent (otomatis, sesi E2E berantai)

---

## 1. Ringkasan Eksekutif

Pengujian E2E berantai **User (Dummy) → Admin → Superadmin** dieksekusi menggunakan Playwright pada lingkungan uji terisolasi (SQLite, storage sekunder). Alur pendaftaran lengkap—from biodata hingga pengesahan panitia—berjalan fungsional. Dari 5 step pengujian, **4 lulus penuh** dan **1 gagal soft assertion** yang mengonfirmasi celah desain sudah dikenal (AGENTS.md §4.5).

| # | Skenario | Status | Durasi |
|---|----------|--------|--------|
| 1 | Pendaftar: login → biodata → alamat → ortu → pendidikan → program → dokumen → submit → IDOR check → PDF | **FAIL (soft)** | 33.7 dtk |
| 2 | Admin: login → temukan data → setujui dokumen → sahkan → RBAC check | **PASS** | 12.8 dtk |
| 3 | Superadmin: login → akses penuh → audit log | **PASS** | 4.3 dtk |
| — | Bukti PDF bernomor pasca-pengesahan | **PASS** | 3.0 dtk |
| 4 | Responsif (Desktop + Mobile) & error monitoring | **PASS** | 10.2 dtk |

**Total durasi:** ~64 detik
**Cleanup:** Terverifikasi — database SQLite sekunder dan seluruh file uji dihapus otomatis setelah tes.

---

## 2. Lingkungan & Infrastruktur Pengujian

### 2.1 Isolasi
- **Database:** SQLite sekunder di `tests/e2e/.runtime/e2e.sqlite` (dibuang setelah tes)
- **Storage:** `LARAVEL_STORAGE_PATH` diarahkan ke `tests/e2e/.runtime/storage` (diverifikasi via probe endpoint `/__e2e_storage_probe` → `isolated`)
- **APP_KEY, NIK_HMAC_KEY, OTP_HMAC_KEY:** dibuat acak per-run (RandomNumberGenerator)
- **OTP/WhatsApp:** `OTP_DRIVER=null`, `FONNTE_TOKEN=''` — tidak ada kiriman OTP/WA sungguhan
- **Server:** PHP built-in (`php -S 127.0.0.1:8765`) dengan router kustom `tests/e2e/router.php`

### 2.2 Skill openai/skills
Dua skill Playwright dari katalog resmi `openai/skills` dipasang global:
- `~/.claude/skills/playwright-testing/SKILL.md`
- `~/.claude/skills/playwright-troubleshooting/SKILL.md`

### 2.3 Data Dummy
Seeder kustom `tests/e2e/seed.php` membuat 3 akun uji terisolasi pada SQLite:
- **user_dummy:** Pendaftar `Siti Rahmawati` (NIK dari LiveTestSeeder), password acak, `must_change_password=false`
- **admin_dummy:** `admin_ppdb-e2e@example.test` (role `admin_ppdb`)
- **superadmin_dummy:** `superadmin-e2e@example.test` (role `superadmin`)
- Akun kedua `Ahmad Dany Pratama` dengan dokumen foreign untuk uji IDOR

### 2.4 Catatan infrastruktur
PHP built-in server adalah single-threaded; request paralel untuk aset statis (CSS/JS/font) dapat gagal spuriously. Handler `requestfailed` di spek memfilter ekstensi aset statis (`.css`, `.js`, `.woff2`, `.png`, dll.) karena ini noise server dev, bukan bug aplikasi. Di produksi (nginx/Apache) aset ini diserved dengan benar.

---

## 3. Hasil Detail per Skenario

### Skenario 1 — Pendaftar (User Dummy Flow)

**Alur yang dieksekusi:**
1. Akses landing `/` → verifikasi teks "PPDB" ✓
2. Login via NIK → redirect `/pendaftar/dashboard` ✓
3. Isi biodata (nama, jenis kelamin, tempat/tgl lahir, NISN, dll.) → simpan → `/pendaftar/alamat` ✓
4. Isi alamat + pilih wilayah (provinsi→kota→kecamatan→kelurahan via dropdown bertingkat) → simpan → `/pendaftar/orang-tua` ✓
5. Isi data ayah & ibu (NIK, pekerjaan, penghasilan, dll.) → simpan → `/pendaftar/pendidikan` ✓
6. Pilih jenjang RA + sekolah asal → simpan → `/pendaftar/program` ✓
7. Pilih program periode → submit → kembali ke dashboard ✓
8. Unggah 5+ dokumen (PDF untuk berkas, PNG untuk foto) → verifikasi "Dokumen berhasil" per file ✓
9. Tinjau → centang consent → Kirim → verifikasi status SUBMITTED ✓
10. **IDOR Check:** Akses `/pendaftar/dokumen/{document_id_milik_lain}/preview` → **403/404** ✓
11. **IDOR Check:** Akses `/admin/pendaftar/{registration_id_milik_lain}` → **403/404** ✓
12. **PDF pre-pengesahan:** Klik generate PDF final → **tidak ada link unduh** → **FAIL (soft)** ✗

**Status:** FAIL (soft assertion)
**Penyebab kegagalan:** Lihat §4.1 — celah desain PDF bukti pengiriman.

### Skenario 2 — Admin PPDB

**Alur yang dieksekusi:**
1. Login via email admin → redirect `/admin/dashboard` ✓
2. **RBAC Check:** Akses `/admin/roles` (milik superadmin) → **403/302** ✓
3. Buka `/admin/pendaftar` → verifikasi nama pendaftar dummy tampil di daftar ✓
4. Buka detail `/admin/pendaftar/{registration_id}` → verifikasi nama ✓
5. Buka `/admin/document-verification` → temukan form approval untuk dokumen pendaftar dummy ✓
6. Verifikasi 5+ form approval ada ✓
7. Per dokumen: unduh preview (HTTP 200, body > 0 bytes) → klik Approve → verifikasi "Status dokumen berhasil" ✓
8. Klik Sahkan → verifikasi "Berkas berhasil disahkan" + nomor urut `YYNNNN` (6 digit) ✓

**Status:** PASS

### Skenario 3 — Superadmin

**Alur yang dieksekusi:**
1. Login via email superadmin → redirect `/admin/dashboard` ✓
2. Akses `/admin/pengaturan` → HTTP 200 ✓
3. Akses `/admin/admin-users` → HTTP 200 ✓
4. Akses `/admin/roles` → HTTP 200 ✓ (admin biasa ditolak di Skenario 2)
5. Akses `/admin/reports` → HTTP 200 ✓
6. Akses `/admin/audit-logs` → HTTP 200 ✓
7. Verifikasi aktivitas dari Skenario 1 & 2 tercatat di audit log → teks `registration_document` tampil ✓

**Status:** PASS

### Bukti PDF Bernomor Pasca-Pengesahan

**Alur yang dieksekusi:**
1. Login sebagai pendaftar → dashboard ✓
2. Klik generate PDF final ✓
3. Verifikasi link unduh PDF tampil ✓
4. Unduh PDF → HTTP 200 ✓
5. Verifikasi body > 1000 bytes ✓
6. Verifikasi body diawali `%PDF` ✓

**Status:** PASS

### Skenario 4 — Responsif & Error Monitoring

**Alur yang dieksekusi:**
1. Desktop (1280×720): load `/`, `/login`, `/admin/login`, dashboard pendaftar, dashboard admin, pengaturan → semua HTTP 200, tidak ada horizontal overflow ✓
2. Mobile (390×844): load halaman yang sama → semua HTTP 200, tidak ada horizontal overflow ✓
3. **Console errors:** tidak ada ✓
4. **Page errors (uncaught):** tidak ada ✓
5. **HTTP 500 responses:** tidak ada ✓
6. **Failed network requests (non-static):** tidak ada ✓

**Status:** PASS

---

## 4. Temuan Bug & Celah Keamanan

### 4.1 [MEDIUM] PDF Bukti Pengiriman Tidak Tersedia Sebelum Pengesahan

**Status:** Celah desain dikenal — AGENTS.md §4.5 ("Kode belum sepenuhnya sesuai")

**Deskripsi:**
Rancangan terbaru (AGENTS.md §4.5, keputusan 29 Nov 2026) meminta: "Setelah `SUBMITTED`, rancangan terbaru meminta bukti pengiriman ber-QR tanpa nomor; setelah pengesahan berkas, bukti bernomor `YYNNNN`."

Namun kode saat ini hanya menyediakan dua tipe PDF:
- `DRAFT` — hanya saat status DRAFT (ber-watermark)
- `FINAL` — hanya saat `registration_number !== null` (pasca-pengesahan)

Tidak ada tipe intermediate "bukti pengiriman" yang dapat dibuat segera setelah submit tanpa nomor urut.

**Lokasi akar masalah:**
`app/Actions/Registration/GenerateRegistrationPdfAction.php:197-214`
```
if ($type === PdfDocumentType::FINAL) {
    if (! $registration->isSubmitted()
        || $registration->registration_number === null
        || $registration->submitted_at === null
    ) {
        throw ValidationException::withMessages([
            'pdf' => 'Bukti PDF final hanya dapat dibuat setelah pendaftaran disahkan panitia dan diterbitkan nomor urut.',
        ]);
    }
```

**Dampak:** Pendaftar tidak dapat mengunduh bukti pendaftaran apapun setelah submit, hingga panitia menyelesaikan verifikasi dan pengesahan. Tidak ada QR verifikasi yang dapat dibagikan pendaftar di periode menunggu.

**Catatan:** PDF FINAL pasca-pengesahan berfungsi sempurna (Skenario "Bukti PDF bernomor" PASS — file valid, >1000 byte, diawali `%PDF`).

### 4.2 [LOW-MEDIUM] Eksposur Detail SQL pada Pesan Error Pengesahan

**Status:** Temuan baru — potensi pelanggaran AGENTS.md §5.4 (Pencegahan Kebocoran)

**Deskripsi:**
Ketika pengesahan berkas gagal karena exception non-validasi (mis. constraint violation database), pesan error yang ditampilkan ke admin mengandung `$e->getMessage()` yang untuk database exception dapat berisi SQLSTATE, nama tabel, kolom, dan detail constraint.

**Lokasi:**
`app/Http/Controllers/Admin/DocumentVerificationController.php:95-98`
```
} catch (Throwable $e) {
    report($e);
    return back()->with('error', 'Gagal mengesahkan berkas: '.$e->getMessage());
}
```

**Dampak:** Information disclosure ke admin terautentikasi. Tidak dieksekusi pada run ini (pengesahan berhasil), namun teramati pada run sebelumnya saat konflik nomor urut dari seeder lama memicu unique constraint violation.

**Rekomendasi:** Ganti `$e->getMessage()` dengan pesan generik. Exception lengkap sudah tercatat via `report($e)`.

### 4.3 [PASS] Proteksi IDOR

- Akses dokumen milik pendaftar lain via `/pendaftar/dokumen/{id}/preview` → **ditolak (403/404)** ✓
- Akses detail pendaftar lain via `/admin/pendaftar/{id}` → **ditolak (403/404)** ✓

### 4.4 [PASS] RBAC Enforcement

- Admin PPDB tidak dapat mengakses `/admin/roles` → **ditolak (403/302)** ✓
- Superadmin memiliki akses penuh ke seluruh route admin → **HTTP 200** ✓

### 4.5 [PASS] Audit Logging

- Aktivitas verifikasi dokumen (`registration_document`) tercatat dan terlihat di `/admin/audit-logs` ✓

### 4.6 [PASS] Responsif & Tidak Ada Error Aplikasi

- Desktop 1280×720 & Mobile 390×844: tidak ada horizontal overflow ✓
- Tidak ada console error, page error, atau HTTP 500 ✓

---

## 5. Artefak Pengujian

### 5.1 File Tes (untracked, di `tests/e2e/`)

| File | Fungsi |
|------|--------|
| `ppdb.spec.js` | Spesifikasi Playwright utama (209 baris, 5 step berurutan) |
| `playwright.config.js` | Konfigurasi: timeout 120s, 1 worker, screenshot on-failure, trace on-failure |
| `run.ps1` | Orkestrasi: setup env → migrate → seed → start server → run Playwright → cleanup |
| `seed.php` | Seeder E2E: role/permission, program, periode, region, akun uji, fixture JSON |
| `router.php` | Router PHP built-in server + probe isolasi storage |
| `package.json` | Dependency: `@playwright/test` 1.65.1 |
| `.gitignore` | Mengecualikan `node_modules/`, `.runtime/`, `test-results/` |

### 5.2 Hasil & Artefak (di `tests/e2e/test-results/`, gitignored)

| File | Isi |
|------|-----|
| `results.json` | Hasil terstruktur Playwright (status per step, durasi, error) |
| `last-run.txt` | Output console lengkap run terakhir |
| `artifacts/` | Screenshot (6 file PNG) dan trace.zip dari step yang gagal |

### 5.3 Screenshot Kegagalan
Lokasi: `tests/e2e/test-results/artifacts/ppdb-User-→-Admin-→-Superadmin-RBAC-dokumen-responsif/`
- `test-failed-1.png` s.d. `test-failed-6.png` — tangkapan dashboard pendaftar saat link PDF tidak muncul
- `trace.zip` — Playwright trace lengkap (dapat dilihat via `npx playwright show-trace trace.zip`)

---

## 6. Cleanup & Verifikasi

- **Database SQLite sekunder:** dihapus otomatis (`.runtime/` tidak ada setelah tes) ✓
- **File unggahan uji:** tersimpan di `.runtime/storage/`, terhapus bersama `.runtime/` ✓
- **Storage utama proyek:** tidak ada file uji bocor (diverifikasi via `find`) ✓
- **Tidak ada `migrate:fresh`** pada database produksi/staging ✓
- **Tidak ada akun dummy** dibuat pada situs live ✓

---

## 7. Rekomendasi & Tindakan Lanjutan

### Perlu persetujuan pemilik sebelum perbaikan kode:

1. **Implementasi tipe PDF "bukti pengiriman"** (§4.1)
   - Tambah enum `PdfDocumentType::SUBMISSION_RECEIPT` (atau sejenis)
   - Bypass syarat `registration_number` untuk tipe ini; cukup `isSubmitted() && submitted_at !== null`
   - Sertakan QR verifikasi tanpa nomor urut
   - Sesuaikan controller, view dashboard, dan rute

2. **Sanitasi pesan error pengesahan** (§4.2)
   - Ganti `$e->getMessage()` dengan pesan generik di `DocumentVerificationController.php:98`
   - Audit controller lain untuk pola serupa (`catch (Throwable) → ->getMessage()`)

3. **Re-run E2E setelah perbaikan** untuk verifikasi semua step lulus penuh

---

## 8. Cara Menjalankan Ulang

```powershell
cd "D:\Min 1 Kota Madiun\Program\PPDB_MINSATAMA_2026_GIT_RECOVERY"
powershell -NoProfile -ExecutionPolicy Bypass -File tests/e2e/run.ps1
```

Prasyarat: PHP 8.3+, Composer dependencies terpasang, `public/build/` berisi aset Vite (`npm run build`), Chromium Playwright terpasang.
