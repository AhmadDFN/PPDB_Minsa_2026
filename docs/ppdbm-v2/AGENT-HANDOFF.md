# PPDBM v2.0 — Panduan koordinasi agen

Status: panduan kerja disimpan atas arahan Owner, 8 Desember 2026. Ringkasan pemahaman untuk dicocokkan dengan Owner; bukan perubahan keputusan Q, izin coding, atau bukti lulus tes. **Baca saat menangani v2.**

## 1. Sumber otoritatif dan urutan baca
- Repository private `AhmadDFN/PPDB_Minsa_2026`; branch perencanaan `plan/ppdbm-v2-implementation`. Baseline source audit `7df2de0777a14c0c832984e3ec0be385dc9137c6`; paket desain asli `eb65aaa7a4294a26abcfde3a3a3f42a04913ac07`.
- Baca [AGENTS](../../AGENTS.md), [indeks](../00-INDEX.md), lalu [README v2](README.md) dan panduan ini. Lanjut [MASTER-DESIGN](MASTER-DESIGN.md), [DECISION-REGISTER](DECISION-REGISTER.md), [OPEN-ITEMS](OPEN-ITEMS.md), roadmap dan security spec sesuai tugas. Untuk audit data baca registri JSON relevan. Semua dokumen aktif v2 boleh dibaca; tidak perlu batch-read seluruh repo untuk setiap WP. Pada onboarding pemahaman penuh, baca semua 12 file paket rancangan.
- Keputusan Owner 8 Desember 2026: PPDBM v2.0 adalah kebutuhan produk terbaru, berasal dari temuan bug v1 dan pembahasan setelah rapat publik dengan pelaku PTSP. Bila v1 dan v2 berbeda, prioritaskan v2, kecuali ada risiko material keamanan, privasi, integritas data, atau operasional yang membutuhkan keputusan Owner. Reuse bagian v1 yang sesuai; refactor seperlunya; implementasi baru hanya jika terbukti perlu. Jangan meminta ulang keputusan settled atau menganggap semua gap v2 sebagai bug v1.
- DECISION-REGISTER dan MASTER-DESIGN adalah baseline kebijakan v2. OPEN-ITEMS O01–O14 masih terbuka sampai ada bukti/keputusan. O01 adalah pengecualian keamanan material: pertahankan auth existing sampai closure P03; tidak menghambat P01. Jangan mengulang brainstorming Q yang settled.
- Registri data adalah kontrak kebutuhan, bukan schema final atau bukti seeded. Petakan ID ke model/kolom existing. Roadmap dan acceptance adalah rencana, bukan bukti implementasi.
- [PROJECT_STATUS](../PROJECT_STATUS.md) adalah sumber status evidence; [ACTIVE-TASK](../tasks/ACTIVE-TASK.md) perlu rekonsiliasi karena memuat snapshot pekerjaan existing. Untuk v2, ikuti tugas Owner terbaru dan bagian 7 di bawah; jangan jalankan ulang task historis.
- [START-HERMES](START-HERMES.md) adalah referensi prompt P00 historis, bukan instruksi eksekusi otomatis. Jangan baca, search, rangkum atau kutip arsip terlarang `docs/tasks/archive/`. Jangan baca secret, backup 9Router, DB live atau PII siswa asli.

## 2. Peran, approval, dan efisiensi
Owner memutuskan scope, kebijakan, risiko dan rilis. Arahan terbaru: ChatGPT mengerjakan pemahaman, analisis source, dokumentasi, desain, spesifikasi, test plan, review dan pekerjaan yang feasible melalui tools langsung; Hermes/Codex hanya bila diperlukan dan sesuai izin Owner. Pembatasan GPT/OpenAI pada routing Hermes bukan larangan berkolaborasi dengan ChatGPT. Tidak mengganti model/API config. Saat Hermes digunakan: main hermes-core, adaptive cost-aware routing, maksimal dua child awal, paralel bila independen, reviewer model berbeda aktual untuk risiko tinggi; biaya UNKNOWN bila tidak terukur.

Default read-only. Owner mengizinkan publikasi panduan dan penunjuk dokumentasi ini pada branch perencanaan saja. Tidak mengizinkan coding, instalasi, schema, DB, real WA, production, merge main atau deployment. Commit/push berikutnya tetap memerlukan persetujuan. Deployment Freeze berlaku sampai dibuka Owner. Pisahkan main, staging, worktree Copilot dan POC. Synthetic fixtures saja; jangan kirim secret/PII ke provider AI/log.

Setiap WP: requirement terkait + evidence → reuse/refactor/new → scope dan AC → approval → TDD → targeted/full gates → review → catat evidence → stop. Hindari pengulangan audit/tes tanpa alasan. Satu spesifikasi otoritatif per domain. Jangan membuat ulang fitur existing tanpa bukti gap.

## 3. Invariant produk (rujuk Q/AC asli)
- Tidak ada ranking, seleksi otomatis, pengumuman kelulusan, keputusan penerimaan atau daftar ulang. Usia/jarak untuk informasi dan review manual. Kapasitas jadwal bukan kuota seleksi.
- Tahun ajaran, periode, jalur Umum/Prestasi, program Reguler/Unggulan, tahap dan sesi berbeda. Prestasi privat lebih awal; countdown publik Umum. Nomor resmi numerik unik, immutable, tidak reuse, terbit setelah semua verifikasi; draft tidak bernomor. FIFO berdasarkan submit siap; resubmit ke belakang.
- Target tiga role staf: Superadmin, Admin (PTSP fungsi Admin), Pewawancara. Pendaftar akun sendiri. Admin dilarang melihat/mengubah nilai dan catatan lewat UI, endpoint, props, export atau permission alternatif. Pewawancara hanya assignment. Superadmin mengelola nilai/reopen beralasan.
- OTP WA mandatory pada pendaftaran mandiri, PTSP terotorisasi; perubahan password pertama opsional. Q01/Q02 konflik O01 dengan AUTH v2: jangan implementasi pola/regenerasi sebelum closure.
- Form: core terlindungi, draft incomplete, autosave server + manual, version conflict, submit idempotent dan lock, reopen terbatas. Nomor akun terpisah dari kontak utama/alternatif Ayah/Ibu/Wali; HP siswa deprecated. Jangan persist PII di browser.
- Keluarga: nama wajib jika diketahui termasuk sebagian; status meninggal/tidak diketahui membuat detail lain opsional. Jangan fabricate. Fallback Excel PTSP hanya nama ayah dari nama ibu jika benar-benar unknown, dengan status/provenance; raw export dan DB asli tetap; O02/O04 terbuka.
- Jadwal: BTA/Calistung satu hari, psikologi terpisah hanya Unggulan; range, kapasitas, reserved slot, override/reschedule. Nomor boleh terbit sebelum slot; PDF final setelah semua jadwal wajib dipublikasi. Jadwal lama tetap aktif selama reschedule pending.
- Nilai: BTA jilid teks/catatan; Calistung membaca/menulis/berhitung; Psikologi kecerdasan/kesiapan 1–5. Skala configurable sebelum nilai pertama, historis; draft manual, final lock, audit; Excel import valid subset, overwrite draft dengan konfirmasi, final protected.
- PDF satu A4 snapshot, barcode numerik nomor resmi, masked NIK/KK, tanda tangan manual; barcode sama tidak membuktikan versi file lama (O10). FAQ landing existing tetap.
- WA nonessential auto/manual/off, consent berdasar data nyata, preview biaya, dedupe/retry; security OTP wajib. Tidak mengirim WA nyata tanpa approval.
- Excel: identifier sebagai teks (leading zero), NULL strip bukan angka nol, formula injection protection, allowlist baris/kolom, role scope, audit. Rekap nilai hanya Superadmin.

## 4. Registri data (inventaris dari JSON, bukan bukti implementasi)
[form-fields.json](data/form-fields.json): 118 entri = 99 sumber + 19 tambahan/derived. Student 20, documents 8 (7 file + sumber rekomendasi), address 15, education 5, ayah 21, ibu 20, wali 20, family 1, contact 2, auth 1, registration 3, review 1, export 1. ID requirement deprecated `no_handphone`; verifikasi nama kolom legacy, jangan hapus langsung.

[master-data.json](data/master-data.json): 21 grup, 124 opsi: jenis_kelamin 2, agama 1, status_orang_tua 3, status_dalam_keluarga 2, jumlah_saudara 13, anak_ke 12, hobi 6, cita_cita 10, pendidikan_terakhir 11, pekerjaan_utama 14, penghasilan 11, status_tempat_tinggal_siswa 5, status_tempat_tinggal_orang_tua 6, waktu_tempuh 6, transportasi_ke_sekolah 6, program 2, jalur 2, jenis_wawancara 3, sumber_rekomendasi 2, penanggung_jawab 4, hubungan_kontak 3. Seed semua opsi approved, stable code, preserve custom/disabled/history; Other text terpisah dan wajib saat dipilih. Dataset wilayah/sekolah bukan bagian 124 opsi; lisensi dan coverage perlu verifikasi. Jangan hardcode tanggal live.

[document-requirements.json](data/document-requirements.json): foto, KK, akta, surat aktif TK/RA, bukti NISN, sertifikat, surat rekomendasi Prestasi. Cap target 15 MB/file; O03/O06 dan format kandidat belum final. Sertifikat default opsional kedua jalur, rekomendasi wajib Prestasi. Private storage, MIME/extension, no public link.

[export-templates.json](data/export-templates.json): Biodata Lengkap, Biodata Ringkas, Data Orang Tua dan Wali, Kontak Orang Tua, Rekap Jalur Prestasi, Kelengkapan Berkas, Antrean Pendaftaran, Jadwal Wawancara, Kehadiran Wawancara, Statistik Asal Sekolah, Rekap Nilai Wawancara. Sepuluh pertama admin/superadmin sesuai izin; nilai hanya superadmin.

## 5. Roadmap (navigasi, bukan pengganti spec)
Ikuti [IMPLEMENTATION-ROADMAP](specs/IMPLEMENTATION-ROADMAP.md) dan [SECURITY-AND-TESTS](specs/SECURITY-AND-TESTS.md).
P00 audit; P01 ADR/POC satu halaman alamat (Blade coexist, parity, security, rollback); P02 design system/konfigurasi/master data; P03 auth/PTSP; P04 biodata/keluarga; P05 GPS/dokumen/autosave; P06 Prestasi/undangan; P07 submit/FIFO/nomor; P08 reopen/program/jadwal; P09 assignment/check-in/nilai/import; P10 dashboard; P11 Excel/PDF/WA; P12 migrasi/restore/security/regression; P13 Human UAT/release.
Critical security WP terpisah boleh didahulukan dengan approval. Jangan mulai P02 otomatis setelah POC.

## 6. Koreksi audit berdasarkan source (baseline 7df2de0, belum runtime tested)
| Q | Evidence | Implikasi |
|---|---|---|
| Q29/Q35 | `app/Actions/Applicant/SaveApplicantAddressAction.php` execute/distanceToCampusOne sudah menghitung Haversine; `resources/views/applicant/form/address.blade.php:68–168` region, offline map, koordinat, jarak; `UpdateAddressRequest` validasi koordinat. | PARTIAL, bukan NEW seluruh fitur. Koordinat tidak dipersist oleh action/model; jarak manual masih diterima. Reuse; jangan ubah perilaku pada P01 parity. |
| Q46 | `app/Http/Controllers/Admin/AdminReportController.php:52,93–104` streamDownload/fputcsv; `InterviewRecapController.php:101` ExportInterviewRecapCsvAction. | CSV existing; XLSX Export Center tetap NEW; runtime belum diuji. |
| Q18/Q21 | `database/seeders/RoleAndPermissionSeeder.php:57–68` memberikan view_interview_recaps dan override_interview_scores ke admin_ppdb. | Konflik target v2; revoke efektif pada existing grants/cache + endpoint/export tests; jangan ubah staging saat freeze. |
| Q40 | Seeder RBAC memakai syncPermissions. | Idempotent tidak otomatis non-destructive bagi customization. Uji preservation dan security revocation terpisah; jangan rerun semua seeders pada DB existing. |
| Q01/Q02 | `app/Support/NikManager.php:146–164` format 4 acak + pwd + tanggal + 4 acak. | O01 unresolved, jangan mengubah lifecycle/password. |
| Q28 | `UploadDocumentRequest.php:22`, `DocumentUploadService.php:17` cap 5120 KB. | Delta target 15 MB, bukan otomatis bug kebijakan lama; periksa semua layer cap. |
| Q47 | `RegistrationFormController.php:80–105` memakai UpdateAddressRequest, SaveApplicantAddressAction, RegistrationEditService::run; service menegakkan ownership/period/reopen/lock dalam transaction. `tests/Feature/Applicant/ApplicantAddressTest.php` existing. | Reuse ketiganya; jangan bypass edit gate. POC test guest/owner/nonowner/staff/inactive/submitted/verified/reopen, validation/parity. |

## 7. Tugas aktif dan next action
P00 audit/closure dan P01 proposal sudah dilaporkan Hermes; sebagian artefak pernah dibaca dari workspace lokal tetapi belum seluruhnya ada pada branch ini. Jangan ulang P00 otomatis. ChatGPT sudah membaca 12 file desain dan source prioritas; belum memverifikasi setiap mapping dan tidak menjalankan test. Owner telah menegaskan prioritas v2 terhadap v1 pada 8 Desember 2026. Rencana [P01-PLAN](changes/P01-PLAN.md) tersedia untuk review; rekonsiliasi artefak P00 dan koreksi source bagian 6 tetap berjalan. Taruh artefak audit yang disetujui dalam repo dengan referensi evidence; jangan menimpa keputusan. P01 belum diotorisasi eksekusinya dalam alur kolaborasi ini. Rencana POC: existing route/service, satu halaman, allowlist shared/page props, no schema change, Blade default, official adapter compatibility, CSRF/RBAC/parity, rollback. Tidak install/coding sebelum approval.

## 8. Format handoff dan gate
WP | Q/AC | baseline SHA | branch/worktree | scope/allowed files | excluded | reusable code | delta | data/security contract | exact tests | rollback | budget | approval | evidence | verdict | next action.

Evidence: commit, environment, exact command/test, counts/skip, artifact, reviewer, verdict. AGENTS mengatur full suite, Pint, build, Composer/npm audits, diff check setelah behavior change; tambah typecheck/Playwright/DB concurrency sesuai WP. Docs-only: referensi, konsistensi, line limits, diff. BLOCKED jika runtime tidak tersedia; jangan klaim PASS. Release perlu restore evidence, DB parity, Human UAT dan approval.

Batas: panduan ini merekam pemahaman dan temuan source terpilih, bukan audit ulang seluruh Q/118 field, bukan runtime PASS, bukan izin perubahan app. Keputusan Owner terbaru yang eksplisit mengatasi konflik panduan; jangan ubah spec diam-diam.
