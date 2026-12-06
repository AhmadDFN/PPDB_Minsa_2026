# Proposal Owner — Izin Infrastruktur Testing

**Status:** Menunggu persetujuan Owner untuk instalasi/perubahan dependency berikut. Keputusan AUTH-04, AUTH-10, dan AUTH-15 sudah ditetapkan; tidak diminta ulang.
**Batas:** workspace lokal, data sintetis, komunikasi eksternal mock. Tidak ada akses production, reset DB existing, migrasi bersama, commit/push, atau deployment.

## Persetujuan yang masih diperlukan
1. **MariaDB lokal terisolasi** untuk migration/constraint/concurrency tests. Usulan: MariaDB 10.11 LTS (cek dukungan terkini sebelum install; production version tidak tercatat), direktori terpisah `%LOCALAPPDATA%\PPDBM-TestLab\mariadb`, loopback `127.0.0.1:13316`, datadir disposable dan database khusus `ppdb_minsatama_cc_concurrency_test`; user non-admin hanya pada DB itu, grants minimum yang dibutuhkan migration/tests. Resource awal 1–2 vCPU, 1–2 GB RAM, 2 GB storage. Startup/shutdown via skrip khusus; uninstall setelah stop dan verifikasi PID/port/path. Sebelum tes: verifikasi `@@bind_address`, `@@port`, `@@datadir`, user/grants, nama DB dan koneksi `mysql_test`; pastikan tidak ada host eksternal. Cek ulang port dan resource tepat sebelum instalasi.
2. **k6** user-scope via paket terverifikasi hanya untuk load-test server lokal terisolasi; batas beban, durasi, resource dan prosedur stop disetujui sebelum tes. Tidak menembak endpoint production.
3. **axe-core / `@axe-core/playwright`** sebagai dev dependency pinned; mengubah manifest/lockfile. Integrasi hanya pada runner E2E lokal.
4. **PHP tanpa GD (opsional):** persetujuan hanya jika memang diperlukan untuk menutup satu skipped test PNG. Jangan ubah runtime utama; uji alternatif terisolasi.
5. **Reset data existing (AUTH-17):** persetujuan terpisah, dengan target, backup, prosedur restore, bukti isolasi dan verifikasi tertulis. Tidak tercakup dalam persetujuan instalasi testing.
6. **Keputusan bisnis baru:** minta Owner hanya bila muncul keputusan baru yang belum tercakup spec AUTH v2/PRD.

## Status AUTH yang bukan permintaan keputusan
- AUTH-04: perubahan password pertama opsional — settled.
- AUTH-10: petugas membantu resend OTP dengan rate limit, lalu fallback PTSP — settled.
- AUTH-15: wali memilih password otomatis atau password pribadi pada jalur PTSP — settled.
- Acceptance implementation, kendala dan checkpoint test terkini hanya di [`PROJECT_STATUS.md`](../PROJECT_STATUS.md). Jangan menyalin hitungan suite ke proposal ini.

## Prasyarat keselamatan
- Jangan instal sebelum persetujuan Owner. Rencana database hanya usulan; versi production belum diketahui dan MariaDB 10.4 di dokumen hanya batas indeks, bukan versi production.
- Setelah persetujuan, ulangi pemeriksaan port, versi yang masih didukung, resource host, path disposable, dan metode cleanup; tidak memakai secrets `.env` atau data pribadi.
- Jika prasyarat isolasi atau cleanup belum dapat diverifikasi, tandai **BLOCKED** dan jangan lanjut.
