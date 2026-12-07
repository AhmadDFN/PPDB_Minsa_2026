# Decision Register Q01–Q47
Semua Q disetujui secara prinsip; AC berikut minimum rancangan, bukan bukti. Detail implementasi yang belum eksplisit ada di OPEN-ITEMS. Q37-A, Q39-A dan Q40-other adalah addendum. ID Q adalah referensi traceability; AC-Qxx adalah acceptance minimum. Jangan menganggap semua usulan angka/default telah menjadi kebijakan.

| ID | Keputusan | Acceptance minimum |
|---|---|---|
| Q01 C | Password awal otomatis 2 karakter acak + DDMMYYYY + 2 acak; ditampilkan sekali setelah OTP dan dikirim WA sesuai keputusan; banner perubahan opsional, show/hide pada change. | Aktivasi idempotent; format valid, hash saja, tidak tampil ulang atau masuk log; delivery gagal tidak membatalkan aktivasi; kontrol keamanan dan consent. |
| Q02 B | Admin tidak melihat password asli; hanya dapat regenerate password saat masih initial melalui verifikasi identitas, tanpa OTP tambahan; setelah perubahan pengguna gunakan lupa password. | Password lama invalid, flag initial atomik, audit tanpa nilai rahasia; permission, rate limit, penolakan bila noninitial. |
| Q03 C | Resume registrasi hybrid dan PTSP recovery; anti-duplikasi; valid session tidak perlu OTP ekstra; akun aktif login/lupa password. | Uji partial failure, timeout WA, resend, resume, concurrent activation, PTSP fallback. |
| Q04 C | Branding dinamis nama/singkatan/logo/kop/tema/landing/notifikasi/PDF, per tahun. | Tidak hardcode visible PPDBM; dashboard T.A.; historical snapshot. |
| Q05 B | Configurable existing field: label/help/opsi/noncore required/visible/order, upload; bukan full form builder. | Core NIK/tanggal/auth dilindungi; konfigurasi server enforce, seeded. |
| Q06 B | Hobi dan cita-cita terpisah satu pilihan, PDF satu baris. | Other conditional, validasi dan output benar. |
| Q07 C | NIK/KK masking dan izin granular; admin/PTSP berizin dan superadmin, pendaftar sendiri, interviewer masked/hidden; PDF masked. | Uji direct endpoint/props/export lintas role, audit. |
| Q08 C | Reopen whole/selected sections dengan alasan/deadline, reverify affected, history, izin pascaperiode. | Tidak dapat edit bagian terkunci; approval terdampak batal, PDF lama invalid bila relevan. |
| Q09 C | Perubahan program oleh pendaftar setelah reopen atau admin dengan consent; nomor tetap. | Kapasitas/eligibility dicek, BTA/Calistung dipertahankan bila layak, psikologi diarsipkan/disesuaikan, jadwal/PDF/audit. |
| Q10 C | Penomoran kontinu per tahun default, format/start configurable; jalur, periode, program, sesi dipisah. Prestasi privat sebelum Umum. | Nomor numerik unik, immutable, tidak reuse, parallel approval tidak duplicate; countdown publik Umum; token registrasi sekali. |
| Q11 D | Nomor hanya setelah semua verifikasi berhasil; FIFO berdasarkan submit siap; selesai di belakang daftar. | Draft/abandoned/incomplete tidak bernomor; approve atomik; nomor tidak berubah saat reverify. |
| Q12 B | Antrean Verifikasi; resubmit masuk belakang sesuai waktu terbaru; lock sementara per admin. | Dua admin tidak overwrite; lock expiry, heartbeat, read-only lain, force release audit; sorting stabil. |
| Q13 C | Penjadwalan range nomor + kapasitas/reserved slot + override/swap. BTA+Calistung satu hari; psikologi terpisah Unggulan. | Tidak overbook/conflict, manual override aman, tidak AI. |
| Q14 C | Publikasi jadwal configurable per periode default langsung setelah verifikasi; draft/manual/mass/scheduled. | Nomor terbit walau slot belum tersedia; PDF final hanya semua jadwal wajib terpublikasi. |
| Q15 C | Pendaftar minta ubah jadwal melalui dashboard, admin approve/direct PTSP dengan alasan. | Kapasitas, jadwal lama aktif selama pending, notifikasi dan PDF update, audit. |
| Q16 C | Check-in/monitoring/susulan; cetak PDF, barcode hanya nomor resmi numerik; scan atau ketik manual oleh pewawancara. | Scan/manual lookup authorized; admin status saja tanpa nilai/catatan. |
| Q17 C | Satu role interviewer dengan assignment dinamis BTA/Calistung/Psikologi per periode/sesi dan import permission. | Assignment membatasi server, multi-assignment tersedia. |
| Q18 A | Tiga role staff Superadmin, Admin, Pewawancara; PTSP fungsi Admin. | Admin tidak bisa membaca nilai/catatan dari endpoint atau export; Superadmin berwenang; interviewer assigned saja. |
| Q19 C | Skala penilaian configurable sebelum data pertama tersimpan; historis. BTA Jilid teks+catatan; Calistung membaca/menulis/berhitung total; Psikologi kecerdasan/kesiapan 1–5 total, catatan. | Validasi server skala; total benar; psikologi Unggulan; tidak ranking. |
| Q20 B | Nilai draft manual save/final lock; Superadmin reopen beralasan. | Tidak autosave nilai, tidak mass approve; concurrency protection dan audit. |
| Q21 B | Excel import psikologi berdasarkan nomor resmi, template Unggulan prefilled, preview, valid subset, draft, konfirmasi overwrite draft, final protected. | Reject duplicate/wrong program/unknown/invalid; batch history; Admin dilarang akses. |
| Q22 A | Rekap/export tanpa ranking, keputusan, pengumuman atau seleksi otomatis. | Tidak ada jalur otomatis kelulusan. |
| Q23 C | WA nonessential auto/manual/off, security OTP wajib; templates, dedupe/retry/log, preview biaya; link WA manual. | Consent berdasarkan data nyata, bukan nomor; no secret log; notifikasi hanya target yang sah. |
| Q24 B | PDF satu A4 snapshot; barcode numerik saja; tidak arsip setiap file; versi internal, lama invalid bila terdampak. | Foto kiri merah, nama, masked NIK/KK, gender, TTL, usia acuan, kontak, anak ke/saudara, agama/hobi/cita-cita, program, jadwal wajib, consent ringkas+tanggal aktual, tanda tangan manual wali kanan; tanpa urut ke/periode/version visible. |
| Q25 B | Usia sekarang dan acuan pada admin/superadmin; PDF acuan saja; default 1 Juli tahun awal. | Kalkulasi tanggal tepat (termasuk belum lahir), snapshot PDF. |
| Q26 A | Peringatan usia saja, manual review. | Tidak menolak otomatis hanya karena umur. |
| Q27 C | Batch undangan privat per TK atau madrasah/kegiatan (usulan addendum); kode/QR; satu token per anak, reserve lalu consume saat aktivasi; extra manual/WA link; full reveal terotorisasi dan audit. | Expired/revoked/used tidak dapat reuse; track NIK; no token in logs; encrypted reveal + hash lookup sebagai desain kandidat; PDF batch. |
| Q28 C | Global cap hingga 15 MB/file, per jenis, allowlist extension/MIME, required per jalur/program. | Uji 5MB+ dan batas aktif lintas PHP/server/frontend/backend; private storage; tidak menghapus existing otomatis. |
| Q29 B | Pencarian alamat, draggable pin, GPS, manual koordinat, Google Maps link/opsional. | Simpan koordinat valid, tidak overwrite alamat administratif tanpa konfirmasi; Q35 menambah jarak. |
| Q30 C | Konfigurasi tahunan independen, clone config, satu tahun publik aktif, draft/checklist, arsip. | Tidak clone PII/token/nilai; riwayat terkunci, tanggal ditinjau ulang. |
| Q31 B | Guided mobile-first UI/UX, next action, progress, instruksi jelas, NISN checkbox langsung bawah, no program description, dashboard hero yang disetujui, admin Perubahan Nomor HP. | UAT smartphone dan keyboard; pesan jelas, tidak kehilangan data tersimpan. |
| Q32 C | Migrasi terkontrol, selective reset test atas approval, backup DB+files, staging engine sama. | Real data utuh; rollback/recovery diuji; no destructive operations tanpa izin. |
| Q33 C | Quality gates menyeluruh, independent review, unit/feature/E2E/concurrency/security/WA failure/backup/UAT. | Fresh evidence, no false PASS, synthetic fixture, catat skipped/blocked. |
| Q34 C | Audit-driven adaptive phases, freeze di luar scope, approval high risk/prod. | Gap dan traceability sebelum coding; reuse existing. |
| Q35 A | Haversine jarak garis lurus Kampus 1; koordinat acuan configurable. | Jarak server hitung ulang pin, tidak edit angka manual, label garis lurus, waktu/transport manual. |
| Q36 C | Status orang tua conditional; nama tetap wajib bila diketahui (termasuk sebagian); selain nama/status opsional untuk meninggal/tidak diketahui; wali conditional. | NULL untuk kosong, instruksi jelas, active contact exclude status tersebut; ayah benar-benar unknown fallback nama ibu di Excel dengan status/sumber; DB raw tidak berubah. |
| Q37 C | Smart Assisted Form: copy alamat/kontak setelah konfirmasi, bisa koreksi. | Salin komponen relevan, tidak NIK atau ubah nomor akun; data asal tidak tertimpa. |
| Q37-A C | Hapus nomor HP siswa; kontak utama wajib dan alternatif opsional dari Ayah/Ibu/Wali, nomor login terpisah. | Admin WA link, PDF Kontak Utama+relasi; kontak alternatif tidak otomatis berizin WA; migrasi legacy terkontrol. |
| Q38 C | Direktori sekolah local-first, cari nama/NPSN, autofill dapat diedit, fallback manual; NISN dan dokumen kondisional. | Koreksi data pendaftaran tidak menimpa master; tidak TK/RA ditangani sesuai kebijakan; undangan tetap terkait penerbit asli. |
| Q39 C | Sertifikat opsional default kedua jalur, configurable juara 1–3, 12 bulan, 1 PDF, tingkat/ukuran. | Instruksi dan validasi sesuai config; verifikasi manual; seeded. |
| Q39-A | Surat rekomendasi Prestasi wajib dari TK/RA/PAUD atau MIN (mis. juara lomba). | Wajib sebelum submit Prestasi, terpisah sertifikat, sumber tercatat, seeded. |
| Q40 C | Master data terpusat, pilihan lengkap seeded, configurable, historis. | Seeder idempotent non-destructive; other text wajib saat dipilih; kode + teks terpisah; no auto master pollution. |
| Q41 C | Region Indonesia local-first, cascading, kode pos auto jika tersedia dan editable. | Dataset/import terverifikasi, tidak perlu input satu-satu; update aman, fallback offline terhadap API. |
| Q42 C | Hybrid Guided Registration, bebas berpindah bagian tersedia, progres dan next action. | Langkah kondisional tidak menghambat 100%; status dashboard sesuai tahap; UI mobile. |
| Q43 C | Autosave server + manual, status koneksi, retry, conflict detection. | Draft incomplete diizinkan; tidak persist PII browser; submit lock, no OTP ekstra; upload terpisah. |
| Q44 C | Review/edit/preview/checklist/consent, snapshot dan submit idempotent. | Bedakan warning/blocker; server validation; immutable consent version/time; tidak nomor sebelum verify. |
| Q45 C | Comprehensive traceable development; spec, audit, gap, field/seeder mapping, AC, dependencies, regression. | Setiap Q/field punya gap/evidence; satu status authority. |
| Q46 C | Configurable Excel Export Center, template seeded, filter, select columns/rows, one/multi sheet, saved templates, audit. | NIK/KK/NISN/NPSN/HP sebagai text, no formula injection, raw/fallback mode, role scope; Admin no grades. |
| Q47 C | Laravel/Inertia/Svelte migration gradual POC; OpenSpec + Superpowers + Boost; Hermes orchestration. | POC parity, session/CSRF/RBAC, build/deploy staging, measured cost and regression, rollback; no rewrite. |
