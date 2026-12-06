# Spec: Authentication & Security v2.0

**Status:** APPROVED by Owner, 3 Desember 2026. Implementation plan: `docs/superpowers/plans/2026-12-03-auth-security-v2.md`.
**Supersedes:** proposal consent/PTSP terdahulu (diarsipkan; digantikan AUTH v2) (marked HISTORICAL — consent WA is now wajib per AUTH-01, not optional).
**Supersedes:** proposal token PTSP terdahulu (diarsipkan; masuk WP-10) (incorporated into this spec as WP-10).

## Owner decisions (AUTH-01 through AUTH-19)

| ID | Decision |
| --- | --- |
| AUTH-01 | WhatsApp wajib sebagai kanal OTP pendaftaran mandiri. |
| AUTH-02 | Password awal dihasilkan otomatis hanya setelah verifikasi OTP yang sah. |
| AUTH-03 | Format password awal: `xxxxpwd[ddmmyyyy]xxxx` — 4 huruf acak A-Z/a-z + literal `pwd` + tanggal lahir ddmmyyyy + 4 huruf acak. Panjang 19. Case-sensitive. Cryptographically secure random. |
| AUTH-04 | Penggantian password pertama bersifat opsional. |
| AUTH-05 | Pengingat pada dashboard selama masih menggunakan password awal. |
| AUTH-06 | Password awal ditampilkan satu kali setelah aktivasi dan dikirim via WhatsApp. |
| AUTH-07 | Lupa password: OTP pada nomor terdaftar, lalu wali buat password baru. |
| AUTH-08 | Perubahan nomor mandiri: autentikasi ulang + OTP nomor lama + OTP nomor baru. |
| AUTH-09 | Jika nomor lama tidak dapat diakses, perubahan nomor via PTSP dengan verifikasi identitas. |
| AUTH-10 | Petugas dapat bantu kirim ulang OTP dengan rate limiting. Jika gagal, gunakan token PTSP. |
| AUTH-11 | Token PTSP diserahkan via QR Code, tautan, atau kode manual. |
| AUTH-12 | Token PTSP berlaku 10 menit, sekali pakai. |
| AUTH-13 | Ketiga metode penyerahan adalah satu otorisasi. Penggunaan salah satu membatalkan seluruh alternatif. |
| AUTH-14 | Tautan aktivasi PTSP: fragment + POST body, bukan token di URL path/query. |
| AUTH-15 | Wali yang diaktivasi via PTSP dapat memilih password otomatis atau membuat sendiri. |
| AUTH-16 | Wali tanpa WhatsApp dibantu via PTSP. Nomor telepon tetap wajib sebagai kontak. |
| AUTH-17 | Data dummy lama dapat direset terkontrol setelah backup, verifikasi, dan izin reset terpisah. |
| AUTH-18 | Dependency: Stable & Security-First. Security patch + minor update kompatibel diperbolehkan. Major upgrade perlu persetujuan. |
| AUTH-19 | Hybrid Testing + Load Testing. |

## Password generation (AUTH-03)

Format: `xxxxpwd[ddmmyyyy]xxxx`

- 4 huruf acak (A-Z, a-z) di awal, menggunakan `random_bytes()`
- Literal `pwd`
- Tanggal lahir calon siswa format `ddmmyyyy` (dari NIK atau field `birth_date`)
- 4 huruf acak (A-Z, a-z) di akhir
- Panjang total: 19 karakter
- Case-sensitive
- Tidak menggunakan tanda kurung siku literal
- Cryptographically secure random generator (`random_bytes`)

Tanggal lahir diambil dari `Applicant::birth_date` jika tersedia, fallback ke `NikManager::extractBirthDateFromNik()`. Jika tanggal tidak valid, gunakan tanggal default yang aman (tidak menghasilkan password yang dapat ditebak).

## Password lifecycle (AUTH-04, AUTH-05, AUTH-06)

- `User::password_is_initial` (boolean, default true) — membedakan password sistem vs pilihan wali
- `User::password_changed_at` (datetime, nullable) — waktu ganti password
- Password awal tidak otomatis kedaluwarsa pada login pertama
- Dashboard menampilkan pengingat Bahasa Indonesia selama `password_is_initial = true`
- Pengingat hilang setelah password diganti (`password_is_initial = false`)
- Password awal ditampilkan satu kali setelah aktivasi, dikirim via WhatsApp
- Admin tidak dapat mengambil atau melihat kembali password wali

## PTSP token (AUTH-11 through AUTH-15)

Satu otorisasi aktivasi, tiga metode penyerahan:

1. **QR Code**: dibuat lokal (tidak menggunakan API QR generator eksternal yang menerima token)
2. **Activation link**: `https://domain/aktivasi-ptsp#<fragment>` — token di fragment, dibaca oleh JavaScript, dikirim via POST body
3. **Manual code**: secure random, entropi memadai, batas percobaan ketat, TTL sama (10 menit), hash-only storage

Ketiganya terkait pada satu `ptsp_activation_tokens` record. Konsumsi satu metode membatalkan seluruh alternatif. Penerbitan ulang membatalkan otorisasi sebelumnya.

## Self-service phone change (AUTH-08)

Untuk wali yang masih memiliki akses nomor lama:
- Wajib login
- Wajib autentikasi ulang (password)
- OTP verifikasi nomor lama
- OTP verifikasi nomor baru
- Perbarui nomor hanya setelah kedua OTP berhasil
- Transaksi atomik: kedua OTP + perubahan nomor dalam satu transaksi
- Invalidasi OTP dan token recovery lama
- Audit actor, waktu, metode, nomor tersamarkan

## Consent (AUTH-01, AUTH-16)

- WhatsApp wajib untuk OTP pendaftaran mandiri (AUTH-01)
- Consent terpisah berdasarkan tujuan komunikasi (data truth, OTP, jadwal, dll)
- Wali tanpa WhatsApp dibantu via PTSP (AUTH-16)
- Nomor telepon tetap wajib sebagai kontak
- Tidak ada pengiriman WhatsApp ke nomor tanpa consent untuk tujuan terkait

## Residual risks

- Password awal mengandung tanggal lahir — dapat ditebak jika informasi tanggal lahir bocor
- Password dikirim via WhatsApp — risiko jika nomor disalahgunakan
- Fragment URL tidak menghilangkan sepenuhnya paparan via browser history
- MariaDB concurrency belum diverifikasi (SQLite tidak membuktikan behavior MariaDB)
- SOP pemeriksaan identitas PTSP masih membutuhkan pengesahan sekolah
