# Design Doc — Perubahan PPDBM, Password NIK, OTP Fix, Rate Limit

**Tanggal:** 30 November 2026
**Status:** Menunggu persetujuan
**Ukuran:** Small change (4 item terpisah, masing-masing sederhana)

## Intent

Pemilik ingin empat perubahan: ganti nama sistem PPDB → PPDBM, password sementara berbasis tanggal lahir dari NIK, perbaikan bug OTP tidak muncul, dan pelonggaran rate limit OTP. Sistem alur tetap sama; perubahan terutama pada tampilan dan konfigurasi.

## Goals

1. Nama sistem "PPDB" diganti "PPDBM" di seluruh tampilan dan config
2. Password sementara = `password{dd}{month_name}{yyyy}` diekstrak dari NIK digit 7-12
3. OTP terkirim dan form input OTP dapat diakses setelah registrasi
4. Global rate limit OTP = 10 pesan per 5 detik

## Non-goals

- Tidak mengubah alur bisnis utama (registrasi → OTP → aktivasi → password → login)
- Tidak mengubah struktur form registrasi (tetap NIK + nama + WA + consent)
- Tidak mengubah enkripsi NIK atau keamanan OTP (HMAC, hash, lockForUpdate tetap)

## Constraints

- AGENTS.md §4.6: "Password dibuat otomatis oleh sistem (random secure password)" — perubahan ini mengubah aturan ini. Pemilik telah menyetujui Opsi A (ekstrak dari NIK) dengan pemahaman bahwa password dapat ditebak jika tanggal lahir diketahui. Risiko dimitigasi oleh: (a) password hanya dikirim setelah OTP sukses, (b) wajib ganti saat login pertama.
- NIK digit 7-12 menyandikan ddmmyy. Untuk perempuan, hari ditambah 40 (day = day - 40 jika > 40).
- Ambigu tahun: yy > 30 → 19yy, yy ≤ 30 → 20yy. Untur PPDB (anak lahir ~2019-2020), yy = 19/20 → 20yy.
- Nama bulan dalam Bahasa Indonesia: Januari, Februari, Maret, April, Mei, Juni, Juli, Agustus, September, Oktober, November, Desember.

## Approaches

1. **PPDB → PPDBM**: Search-and-replace string "PPDB" → "PPDBM" di ~30 file view + config/ppdb.php. Config key `number_prefix` juga diubah. Tidak mengubah nama tabel/kolom/route (hanya tampilan).
2. **Password NIK**: Tambah method `extractBirthDateFromNik(string $nik): ?array` di NikManager atau helper baru. Ganti `generateTemporaryPassword(10)` dengan `generatePasswordFromNik(string $nik): string`. Format: `password` + dd (2 digit) + nama bulan Indonesia + yyyy (4 digit). Contoh: `password20Maret2019`.
3. **OTP Fix**: Periksa apakah session `activation_user_id` ter-set setelah registrasi sukses dengan periode aktif. Fix redirect flow jika putus. Mungkin perlu sesuaikan catch block di RegisterApplicantAction agar warning session tetap redirect ke `/aktivasi` (bukan ke home).
4. **Rate limit**: Ubah `config('ppdb.otp.global_max_per_minute', 60)` → 120 (10 per 5 detik = 120 per menit). Atau ubah decay time ke 5 detik dengan max 10.

## Decisions

- Opsi A dipilih untuk password (ekstrak dari NIK, tidak ubah form)
- Sprint 1 diselesaikan dulu sebelum perubahan ini dimulai
- Nama bulan dalam Bahasa Indonesia

## What's left to the builder

- Implementasi setelah persetujuan + Sprint 1 selesai
- Tes untuk password NIK extraction (male/female, edge case)
- Tes untuk rate limit baru
- Update AGENTS.md §4.6 untuk mencerminkan perubahan password
