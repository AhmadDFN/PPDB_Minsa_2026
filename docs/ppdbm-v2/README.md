# PPDBM v2.0 — Handoff implementasi
Tanggal: 7 Desember 2026 · Paket baseline rancangan. Pembaruan navigasi 8 Desember 2026: panduan koordinasi tersedia; status evidence dan approval terpisah.

## Mulai di sini
1. Baca [AGENTS.md](../../AGENTS.md), [indeks](../00-INDEX.md), dan **[AGENT-HANDOFF.md](AGENT-HANDOFF.md)**. Dokumen aktif v2 boleh dibaca, arsip/secret/PII tetap dilarang.
2. Baca MASTER-DESIGN, DECISION-REGISTER, OPEN-ITEMS, roadmap, security spec dan registri data sesuai scope. Untuk onboarding penuh, baca semua 12 file rancangan. Gunakan baseline commit; jangan menganggap rancangan sebagai bukti implementasi.
3. P00 telah dilaporkan selesai oleh Hermes; jangan jalankan ulang otomatis. Rekonsiliasi artefak audit dan koreksi source melalui AGENT-HANDOFF sebelum meminta keputusan P01.
4. Ikuti arahan Owner terbaru: ChatGPT mengerjakan pekerjaan yang feasible langsung; Hermes/Codex hanya bila perlu. Tidak ada instalasi, coding, push lain, merge atau deploy tanpa approval.

## Isi
- `AGENT-HANDOFF.md`: wajib baca untuk agen v2; prioritas kebijakan v2 atas v1, panduan koordinasi dan evidence koreksi awal.
- [`changes/P01-PLAN.md`](changes/P01-PLAN.md): rencana POC alamat, kontrak reuse, security dan acceptance; menunggu approval eksekusi.
- `MASTER-DESIGN.md`: arsitektur dan batas sistem.
- `DECISION-REGISTER.md`: Q01–Q47 + addendum dan acceptance minimum.
- `data/form-fields.json`: 99 field sumber (termasuk nomor HP siswa yang didepresiasi) dan field tambahan desain; nama bersifat kontrak kebutuhan, bukan nama kolom DB final.
- `data/master-data.json`: daftar pilihan konkret yang siap menjadi referensi seeder.
- `data/document-requirements.json`, `data/export-templates.json`: kontrak awal dokumen dan ekspor.
- `specs/IMPLEMENTATION-ROADMAP.md`: work package, dependensi, quality gate.
- `specs/SECURITY-AND-TESTS.md`: batas akses, keamanan, regresi dan UAT.
- `changes/P00-AUDIT.md`: pekerjaan pertama dan format hasil.
- `OPEN-ITEMS.md`: konflik, keputusan kecil, dan bukti yang belum tersedia.
- `START-HERMES.md`: prompt P00 historis; tidak dijalankan otomatis.

Sumber: keputusan percakapan Q01–Q47 dan addendum; [PPDB_INPUT_RAPI](https://docs.google.com/spreadsheets/d/1LDc-lgGsCYsxNU8ZKMh6ftLI7OrsTi6iPab3IN2-pNE/edit) (Form PPDB A1:H110, Pilihan A1:P20, dibaca ulang 7 Desember 2026; hanya spesifikasi, bukan data pendaftar). Pemeriksaan sebelumnya atas [repo PPDB_Minsa_2026](https://github.com/AhmadDFN/PPDB_Minsa_2026) mencakup composer.json, package.json, vite.config.js, README.md, AGENTS.md, docs/00-INDEX.md, docs/PROJECT_STATUS.md, routes/web.php dan RegistrationFormController. Belum merupakan audit menyeluruh. Riwayat live test asli perlu ditelusuri pada P00; jangan menciptakan bukti atau menganggap rekonstruksi percakapan sebagai log pengujian.

Paket ini tidak mengandung backup 9Router, token, kredensial, atau data pribadi nyata. Paket desain asli tidak mengubah aplikasi, spreadsheet atau database. Pembaruan panduan ini hanya dokumentasi branch perencanaan.
