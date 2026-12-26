# Akun uji untuk pengujian manual

[Alur sistem dan peran](./00-alur-sistem-dan-peran.md)

Dokumen ini berisi daftar akun dummy untuk pengujian manual aplikasi PPDB di lingkungan lokal. Semua akun dibuat oleh seeder dan tidak boleh dipakai pada panel resmi.

PERINGATAN KEAMANAN

- Kredensial di bawah HANYA untuk pengujian lokal (APP_ENV=local atau testing).
- Jangan gunakan akun, sandi, NIK, atau nomor HP ini pada panel resmi madrasah.
- Setelah seeding, rotasi seluruh sandi bawaan jika pernah dipakai di server publik.
- Lihat catatan AL-004 di adminlivetest/04-LOG-TEMUAN.md: sandi statis seeder staf sudah dihapus; SUPERADMIN_PASSWORD dan DEFAULT_ADMIN_PASSWORD wajib disediakan via environment.

## Persiapan

Sebelum menjalankan seeder, atur tiga variabel environment di file .env:

```
SUPERADMIN_PASSWORD=<sandi-acak-buatan-sendiri>
DEFAULT_ADMIN_PASSWORD=<sandi-acak-buatan-sendiri>
LIVETEST_APPLICANT_PASSWORD=<sandi-acak-buatan-sendiri>
```

Kemudian jalankan migrasi dan seeder:

```
php artisan migrate --force
php artisan db:seed
php artisan db:seed --class=LiveTestSeeder
```

Catatan: DatabaseSeeder memanggil ProgramSeeder, RoleAndPermissionSeeder, SuperAdminSeeder, AdmissionPeriodSeeder, InterviewAccountSeeder, InterviewMasterSeeder, dan AdministrativeRegionSeeder. LiveTestSeeder tidak otomatis dipanggil DatabaseSeeder; jalankan terpisah untuk membuat akun pendaftar dummy.

## URL masuk

| Jenis pengguna | URL masuk | Field login |
|---|---|---|
| Pendaftar / wali | `/login` | NIK anak (16 digit) |
| Admin / panitia | `/admin/login` | Email staf |
| Superadmin | `/admin/login` | Email staf |
| Pewawancara | `/admin/login` | Email staf |

## Akun pendaftar (dummy)

Dibuat oleh `LiveTestSeeder`. Login melalui `/login` menggunakan NIK.

| NIK | Nama anak | Sandi | Status pendaftaran |
|---|---|---|---|
| 3577022003990001 | Budi Santoso | nilai LIVETEST_APPLICANT_PASSWORD | DRAFT (data awal seeder) |
| 3577022003990002 | Siti Rahmawati | nilai LIVETEST_APPLICANT_PASSWORD | DRAFT (data awal seeder) |

Orang tua/wali dummy pada kedua akun:

| Akun | Nama ayah | NIK ayah | Nama ibu | NIK ibu |
|---|---|---|---|---|
| Budi Santoso | Bambang Sudarmanto | 3577021102750001 | Endang Sri Lestari | 3577025508780002 |
| Siti Rahmawati | Sugianto | 3577021506820003 | Dwi Astuti | 3577024509850004 |

Nomor WhatsApp dummy: 081234567890 (ayah Budi), 081234567891 (ibu Siti). Tidak terhubung ke WhatsApp aktif; OTP_DRIVER=null saat testing.

## Akun superadmin

Dibuat oleh `SuperAdminSeeder`. Login melalui `/admin/login` menggunakan email.

| Email | Nama | Sandi | Role |
|---|---|---|---|
| admin@minsatama.sch.id | Super Administrator PPDB | (nilai SUPERADMIN_PASSWORD di .env) | superadmin |

Akses penuh: pengaturan sistem, periode pendaftaran, program, persyaratan dokumen, akun admin, role dan permission, laporan, audit log, gelombang wawancara, communication center.

## Akun admin PPDB (panitia verifikator)

Dibuat oleh `InterviewAccountSeeder`. Login melalui `/admin/login` menggunakan email.

| Email | Nama | Sandi | Role |
|---|---|---|---|
| admin1@minsatama.sch.id | Panitia Verifikator 1 | (nilai DEFAULT_ADMIN_PASSWORD di .env) | admin_ppdb |
| admin2@minsatama.sch.id | Panitia Verifikator 2 | (nilai DEFAULT_ADMIN_PASSWORD di .env) | admin_ppdb |
| admin3@minsatama.sch.id | Panitia Verifikator 3 | (nilai DEFAULT_ADMIN_PASSWORD di .env) | admin_ppdb |

Akses: dashboard, daftar pendaftar, verifikasi dokumen (setujui/revisi/tolak), pengesahan berkas dan penerbitan nomor urut YYNNNN, pratinjau lampiran. Tidak dapat mengakses pengaturan sistem, role, atau akun admin (RBAC menolak 403/302).

## Akun pewawancara

Dibuat oleh `InterviewAccountSeeder`. Login melalui `/admin/login` menggunakan email.

### Tahap 1 — BTQ / Iqro'

| Email | Nama | Role |
|---|---|---|
| penguji1a@minsatama.sch.id | Pewawancara BTQ 1 | interviewer_stage_1 |
| penguji1b@minsatama.sch.id | Pewawancara BTQ 2 | interviewer_stage_1 |
| penguji1c@minsatama.sch.id | Pewawancara BTQ 3 | interviewer_stage_1 |

### Tahap 2 — Calistung Sederhana

| Email | Nama | Role |
|---|---|---|
| penguji2a@minsatama.sch.id | Pewawancara Calistung 1 | interviewer_stage_2 |
| penguji2b@minsatama.sch.id | Pewawancara Calistung 2 | interviewer_stage_2 |
| penguji2c@minsatama.sch.id | Pewawancara Calistung 3 | interviewer_stage_2 |

### Tahap 3 — Khusus Program Unggulan

| Email | Nama | Role |
|---|---|---|
| penguji3a@minsatama.sch.id | Pewawancara Khusus Unggulan 1 | interviewer_stage_3 |
| penguji3b@minsatama.sch.id | Pewawancara Khusus Unggulan 2 | interviewer_stage_3 |
| penguji3c@minsatama.sch.id | Pewawancara Khusus Unggulan 3 | interviewer_stage_3 |

Sandi seluruh akun pewawancara sama dengan DEFAULT_ADMIN_PASSWORD di .env. Akses terbatas pada modul wawancara sesuai tahap.

## Ringkasan alur uji manual yang disarankan

### 1. Pendaftar — isi dan kirim formulir

1. Buka `/login`, masuk dengan NIK `3577022003990001` dan sandi `nilai LIVETEST_APPLICANT_PASSWORD`.
2. Lengkapi biodata, alamat, orang tua, pendidikan, dan pilih program.
3. Unggah dokumen (KK, akta, foto, rapor, dll).
4. Tinjau, centang persetujuan, dan kirim.
5. Unduh bukti pengiriman PDF ber-QR (tombol "Buat Bukti Pengiriman" muncul setelah SUBMITTED, sebelum pengesahan).
6. Uji IDOR: coba akses `/pendaftar/dokumen/{id_milik_orang_lain}/preview` — harus 403/404.

### 2. Admin PPDB — verifikasi dan sahkan

1. Buka `/admin/login`, masuk dengan `admin1@minsatama.sch.id` dan sandi dari .env.
2. Buka Verifikasi Dokumen, cari nama pendaftar dummy.
3. Pratinjau setiap lampiran, klik Setujui pada setiap dokumen.
4. Klik Sahkan untuk menerbitkan nomor urut YYNNNN.
5. Uji RBAC: coba akses `/admin/roles` — harus 403/302.

### 3. Superadmin — konfigurasi dan audit

1. Buka `/admin/login`, masuk dengan `admin@minsatama.sch.id` dan sandi dari .env.
2. Periksa Pengaturan Sistem, Akun Admin, Role, Laporan, dan Audit Log.
3. Pastikan aktivitas verifikasi dan pengesahan dari langkah 2 tercatat di audit log.

### 4. Pendaftar — unduh bukti final

1. Login kembali sebagai pendaftar yang sudah disahkan.
2. Tombol "Buat Bukti PDF Final" kini muncul (setelah nomor urut diterbitkan).
3. Unduh PDF final bernomor — verifikasi HTTP 200 dan file >1000 byte.

## Reset data uji

Untuk membersihkan dan membuat ulang seluruh data dummy:

```
php artisan migrate:fresh
php artisan db:seed
php artisan db:seed --class=LiveTestSeeder
```

PERINGATAN: `migrate:fresh` menghapus seluruh data database. Hanya jalankan pada lingkungan lokal/testing. Dilarang keras pada staging atau produksi (AGENTS.md §6.5).
