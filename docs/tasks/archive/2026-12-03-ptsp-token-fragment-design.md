# Desain token aktivasi PTSP: URL fragment + POST body

**Status:** Proposal untuk persetujuan pemilik. Tidak mengubah kode sampai disahkan.
**Disiapkan:** 3 Desember 2026 (WIB)
**Konteks:** Audit PTSP menemukan token aktivasi saat ini ditempatkan di URL path (`/aktivasi-ptsp/{token}`). Skill ppdb-minsatama-dev dan praktik keamanan merekomendasikan token tidak muncul di path atau query string karena server, proxy, dan browser history dapat merekamnya.

## Masalah saat ini

- Route: `GET/POST /aktivasi-ptsp/{token}` — token 64 karakter hex muncul di URL path.
- Token dapat terekam di: access log server, proxy/CDN log, browser history, Referer header, dan bookmark.
- Implementasi saat ini berfungsi dan lulus tes, tetapi paparan token di URL adalah risiko kebocoran.

## Desain yang diusulkan

### Kontrak route baru

| Metode dan path | Input | Efek |
| --- | --- | --- |
| `GET /aktivasi-ptsp` | Tanpa parameter. | Menampilkan halaman form yang membaca token dari fragment via JavaScript. |
| `POST /aktivasi-ptsp` | `token` (string, 64 hex) di POST body; `password` + `password_confirmation`. | Validasi token dan password; aktivasi atomik atau 404/422. |

### Alur handoff

1. Admin menerbitkan token dan menerima `activation_url` berformat `https://domain/aktivasi-ptsp#<token>`.
2. Wali membuka URL. Browser mengirim path `/aktivasi-ptsp` tanpa fragment ke server.
3. JavaScript di halaman membaca `location.hash`, menghapus fragment dari address bar (`history.replaceState`), dan menampilkan form.
4. Saat submit, token dikirim sebagai field `token` di POST body bersama password.
5. Server memvalidasi token dari body, bukan dari URL.

### Catatan keamanan

- **Fragment bukan jaminan keamanan.** Fragment tidak dikirim ke server dalam HTTP request, tetapi masih dapat terekspos melalui browser history, JavaScript pihak ketiga, atau ekstensi browser.
- **Pembersihan fragment** dari address bar setelah dibaca mengurangi paparan terhadap history dan shoulder-surfing, tetapi tidak menghilang sepenuhnya.
- **Tidak ada third-party scripts** pada halaman yang menangani token.
- **Referrer-Policy: no-referrer** pada halaman aktivasi mencegah bocor via Referer.
- **Cache-Control: no-store** sudah diterapkan pada respons admin yang menerbitkan token.
- **TTL 10 menit dan single-use** tetap berlaku; hash-only storage tetap dipertahankan.
- **CSRF** tetap berlaku pada POST form.
- **Rate limiting** pada route POST untuk mencegah brute-force token.
- **Request body tidak boleh tercatat** melalui logging middleware, APM, atau error reporting.

### Yang berubah

| Komponen | Saat ini | Usulan |
| --- | --- | --- |
| Route | `/aktivasi-ptsp/{token}` | `/aktivasi-ptsp` (token di fragment + body) |
| Admin controller respons | `route('ptsp.activation.form', $plainToken)` | `url('/aktivasi-ptsp') . '#' . $plainToken` |
| Auth controller show | `show(string $token)` baca dari URL | `show()` baca dari form; token dari JS |
| Auth controller store | `store(Request, string $token)` | `store(Request)` baca token dari body |
| Blade view | Form action ke route dengan token | Form action ke route tanpa token; JS baca hash |
| Tes | Ekstraksi token dari path | Ekstraksi token dari fragment atau body |

### Yang tidak berubah

- `IssuePtspActivationTokenAction` — penerbitan token, hash, TTL, invalidasi OTP.
- `RedeemPtspActivationTokenAction` — konsumsi atomik, lock, single-use.
- `PtspActivationToken` model dan migrasi.
- Permission `verify_applicant_identity`.
- Verifikasi identitas wajib.

## Persetujuan yang diperlukan

Perubahan ini mengubah kontrak route dan memerlukan persetujuan pemilik sebelum diimplementasikan. Setelah disetujui, implementasi mengikuti TDD: tulis tes untuk kontrak baru, jalankan hingga gagal, implementasi, verifikasi lulus, jalankan full regression.

## Batas

- Desain ini tidak mengatasi eksposisi fragment sepenuhnya. Jika risiko browser history tidak dapat diterima, alternatif adalah: admin menyerahkan token secara langsung (verbal/tulisan) dan wali mengetik di form, tanpa URL berisi token sama sekali.
- SQLite `:memory:` tidak membuktikan konkurensi MariaDB. Uji terisolasi MariaDB tetap diperlukan untuk transaksi `lockForUpdate`.
