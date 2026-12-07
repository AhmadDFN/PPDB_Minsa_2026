# PPDBM v2.0 — Handoff implementasi
Tanggal: 7 Desember 2026 · Status: baseline rancangan; belum diaudit/dikerjakan pada checkout aktual.

## Mulai di sini
1. Baca `MASTER-DESIGN.md`, `OPEN-ITEMS.md` dan `START-HERMES.md`.
2. Simpan paket di folder lokal terpisah dari repo terlebih dahulu. Hermes harus membaca AGENTS.md dan docs/00-INDEX.md existing, memeriksa git status/branch, lalu menentukan lokasi integrasi dokumentasi yang tidak duplikatif. Jangan menimpa aturan existing.
3. Jalankan P00 read-only. Hasilnya adalah baseline commit, gap matrix per Q/AC dan field, audit dependency, hasil tes yang diizinkan, serta usulan rencana P01. Tidak ada instalasi/push/deploy/akses produksi pada P00.
4. Setelah persetujuan rencana P01, buat POC Svelte terisolasi. Tidak boleh mengganti seluruh aplikasi sekaligus.

## Isi
- `MASTER-DESIGN.md`: arsitektur dan batas sistem.
- `DECISION-REGISTER.md`: Q01–Q47 + addendum dan acceptance minimum.
- `data/form-fields.json`: 99 field sumber (termasuk nomor HP siswa yang didepresiasi) dan field tambahan desain; nama bersifat kontrak kebutuhan, bukan nama kolom DB final.
- `data/master-data.json`: daftar pilihan konkret yang siap menjadi referensi seeder.
- `data/document-requirements.json`, `data/export-templates.json`: kontrak awal dokumen dan ekspor.
- `specs/IMPLEMENTATION-ROADMAP.md`: work package, dependensi, quality gate.
- `specs/SECURITY-AND-TESTS.md`: batas akses, keamanan, regresi dan UAT.
- `changes/P00-AUDIT.md`: pekerjaan pertama dan format hasil.
- `OPEN-ITEMS.md`: konflik, keputusan kecil, dan bukti yang belum tersedia.
- `START-HERMES.md`: prompt siap salin.

Sumber: keputusan percakapan Q01–Q47 dan addendum; [PPDB_INPUT_RAPI](https://docs.google.com/spreadsheets/d/1LDc-lgGsCYsxNU8ZKMh6ftLI7OrsTi6iPab3IN2-pNE/edit) (Form PPDB A1:H110, Pilihan A1:P20, dibaca ulang 7 Desember 2026; hanya spesifikasi, bukan data pendaftar). Pemeriksaan sebelumnya atas [repo PPDB_Minsa_2026](https://github.com/AhmadDFN/PPDB_Minsa_2026) mencakup composer.json, package.json, vite.config.js, README.md, AGENTS.md, docs/00-INDEX.md, docs/PROJECT_STATUS.md, routes/web.php dan RegistrationFormController. Belum merupakan audit menyeluruh. Riwayat live test asli perlu ditelusuri pada P00; jangan menciptakan bukti atau menganggap rekonstruksi percakapan sebagai log pengujian.

Paket ini tidak mengandung backup 9Router, token, kredensial, atau data pribadi nyata. Tidak ada perubahan pada repo, spreadsheet, maupun database.
