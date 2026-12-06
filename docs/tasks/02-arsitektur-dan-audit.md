# 02 — Arsitektur dan audit PPDB

> **Snapshot audit historis:** status temuan dan pilihan mitigasi dalam dokumen ini berasal dari audit kode 29 November 2026. Ketentuan yang bertentangan dengan AUTH v2 (misalnya wajib ganti kata sandi pertama) telah superseded. Lihat `docs/PROJECT_STATUS.md` untuk status teknis terbaru.

**Status:** Rancangan, belum diimplementasikan. Penamaan tabel/route baru di bawah adalah **usulan kontrak**, bukan klaim sudah tersedia. Temuan audit berasal dari pemeriksaan kode 29 November 2026, bukan klaim eksploitasi yang telah dibuktikan. Tetap memakai Laravel 13, PHP 8.3+, MySQL/MariaDB, Blade, Tailwind v4, JavaScript biasa, satu guard `web`, Spatie Permission, dan pola Action/Service. Tidak menambah SPA. Spesifikasi fitur ada di `01-prd-dan-alur-terbaru.md`; status progres aktual tetap di `docs/PROJECT_STATUS.md`.

## 1. Batas sistem dan alur data

```text
Wali (Blade) -> Form Request -> Action/Service -> MySQL
     |                                  |            |
     |                                  |            +-> data pendaftaran, verifikasi,
     |                                  |                nomor, batch, outbox, audit
     |                                  +-> dokumen privat + versi PDF/QR
     +<- status OTP/jadwal aman <- query status <- worker database queue
                                                -> limiter per pengirim
                                                -> adapter Fonnte / kanal resmi kelak

Panitia -> verifikasi -> pengesahan -> nomor YYNNNN
Superadmin -> susun/ubah batch -> petakan rentang
Admin PPDB/superadmin -> tinjau daftar -> Kirim Jadwal -> outbox/tugas telepon
Admin PPDB/superadmin -> tinjau selisih -> Kirim Perubahan Jadwal -> outbox/tugas telepon
Pewawancara -> cek nomor dan kelayakan -> sesi/nilai -> rekap ber-audit
```

Sumber otoritatif status registrasi tetap `registrations.status` (`DRAFT`/`SUBMITTED`); pengesahan dibuktikan `verified_at` dan nomor. Status tahan wawancara dan status pemberitahuan adalah dimensi terpisah. Tidak ada kolom umur. Gunakan transaksi database untuk perubahan bisnis dan pencatatan intent/outbox; panggilan HTTP provider terjadi **setelah commit**, di worker.

## 2. Data model: yang ada dan yang direncanakan

| Kelompok | Skema yang sudah ada (per migration/model yang dibaca) | Rancangan tambahan / audit |
| --- | --- | --- |
| Identitas | `users`, `applicants`, `user_otp_tokens`, `registration_consents`; NIK terenkripsi + lookup HMAC. | Persetujuan WA terpisah dan berversi; periksa penyimpanan nomor WA serta retensi data. Jangan menaruh kode OTP/kata sandi plaintext di job/outbox. |
| Pendaftaran | `registrations` dengan `registration_number`, `queue_sequence`, `verified_at/by`, `interview_batch_id`; `yearly_registration_sequences`; `registration_logs`, `registration_reopen_windows`. | Satu sumber sequence `YYNNNN`; constraint unik nomor dan `(tahun, sequence)`; catatan pemeriksaan berkas fisik sebelum wawancara untuk semua; status tahan wawancara dengan alasan/operator/waktu dan audit; audit data lama tanpa penghapusan otomatis. |
| Dokumen/PDF | `registration_documents`, `registration_document_revisions`, `document_requirements`, `registration_pdf_versions`. | PDF bukti pengiriman setelah submit ber-QR tanpa nomor; versi baru bernomor setelah pengesahan. Penggantian berkas setelah pengesahan membatalkan persetujuan berkas itu dan menahan wawancara; PDF versi lama perlu penanda stale/riwayat yang diuji. |
| Wawancara | `interview_batches`, `interview_stages`, `interview_criteria`, `interview_sessions`, `interview_scores`. Batch punya tahun/periode, rentang sequence, tanggal, jam. | Pemetaan ulang nomor yang sudah terbit; snapshot daftar review dan versi jadwal; constraint antartahap dan rentang tidak tumpang tindih diverifikasi saat write. Tidak menyimpan hasil seleksi. |
| Komunikasi | `communication_channels`, `communication_channel_credentials`, `communication_settings`, `communication_audit_logs`, template, `jobs` dan `failed_jobs`. | Outbox pesan terpisah dengan intent unik, jenis (`otp_activation`, `otp_reset`, `temporary_password`, `schedule`, `schedule_change`, dll.), prioritas, referensi subjek, versi jadwal, status, waktu tersedia/percobaan, hasil provider tersanitasi, metadata audit; tabel/mekanisme limiter atomik per pengirim. Tabel pesan **tidak** menyimpan body rahasia. |

Usulan status outbox: `PENDING`, `PROCESSING`, `ACCEPTED`, `DELIVERED` (hanya jika ada bukti), `UNKNOWN`, `FAILED`, `CANCELLED`. Jadwal bisa diulang terbatas pada kegagalan yang pasti; respons provider yang tidak pasti masuk `UNKNOWN` untuk rekonsiliasi sebelum kirim ulang. Nomor tujuan pada ledger diminimalkan/masked untuk UI; detail kebutuhan penyimpanan terenkripsi dan indeks HMAC diputuskan pada audit skema. Semua migration berikutnya additive dan kompatibel ke belakang, dengan indeks eksplisit pendek untuk MariaDB 10.4.

**Rincian tabel baru yang diusulkan, untuk dikonfirmasi saat audit:**

| Tabel/rekaman | Kolom inti dan constraint |
| --- | --- |
| `communication_outbox` | PK bigint; `intent_key` unik; jenis, kanal, referensi subjek internal, prioritas, status, `available_at`, `leased_until`, jumlah/batas percobaan, versi template/jadwal, waktu accepted/delivered, kode hasil aman, provider message ID bila ada. Nomor WA dienkripsi jika perlu disimpan; tampilan hanya masked. Tidak menyimpan OTP, sandi, atau body pesan rahasia. |
| `communication_rate_slots` atau lock database setara | PK bigint; FK kanal/pengirim; waktu slot kirim berikutnya dan versi/lock agar beberapa worker tidak melewati batas bersama. Pilih implementasi sesuai MySQL dan SQLite test setelah audit konkurensi. |
| `interview_schedule_versions` | PK bigint; FK batch/periode; nomor versi, snapshot tanggal/jam/rentang, pembuat, waktu tinjau/kirim, hash snapshot unik per aksi untuk mendeteksi perubahan sebelum konfirmasi. |
| `interview_schedule_recipients` | PK bigint; FK versi dan registrasi/outbox; status mapping/eligibilitas saat tinjau, status kirim terakhir; unique `(versi, registrasi, jenis pemberitahuan)` agar klik ganda aman. |
| `registration_interview_holds` | PK bigint; FK registrasi; alasan, sumber selisih/koreksi, pembuat, waktu mulai/selesai, pemeriksa pelepasan; hanya satu hold aktif per registrasi atau mekanisme ekuivalen yang teruji. |
| `registration_physical_checks` | PK bigint; FK registrasi; hasil cocok/perlu koreksi, operator, waktu pemeriksaan, alasan selisih, riwayat/versi. Pemeriksaan baru diperlukan setelah berkas diubah lagi; sesi hanya boleh dimulai setelah hasil terakhir cocok. |
| `communication_consents` | PK bigint; FK akun/registrasi, versi teks, tujuan, keputusan, waktu, bukti minimal, riwayat perubahan. Consent pernyataan kebenaran data tetap terpisah. |

## 3. Kontrak alur aplikasi

| Operasi | Titik masuk yang ada / usulan | Prasyarat dan efek | Hasil untuk UI |
| --- | --- | --- | --- |
| Registrasi awal | `POST /daftar` (ada) | Validasi NIK, nama, nomor telepon wajib, persetujuan; satu akun per NIK, reuse nomor boleh. Catat persetujuan WA berversi terpisah; penolakan WA melarang pengiriman ke nomor itu. | Akun menunggu aktivasi atau rujukan PTSP; jangan bocorkan keberadaan NIK pada recovery. |
| Minta OTP aktivasi/reset | `/aktivasi/kirim-ulang`, `/lupa-password` (ada, perlu adaptasi) | Throttle per akun/nomor/IP + kapasitas global; intent unik; belum membentuk OTP jika belum ada slot kirim. | `queued`, perkiraan tunggu, atau `busy/retry_after`; jangan tampilkan OTP/secret. |
| Worker OTP | worker database (usulan) | Saat slot tersedia, kunci intent, buat 6 digit di memori, simpan HMAC + expiry 5 menit, kirim via adapter; hindari invalidasi OTP sebelumnya sebelum pengiriman baru siap. | Status `accepted` hanya berarti provider menerima; verifikasi tetap berdasarkan token HMAC di server. |
| Verifikasi OTP | `POST /aktivasi/verifikasi`, `POST /lupa-password/verifikasi` (ada) | `hash_equals`, `lockForUpdate`, 5 salah, konteks terpisah, single use. | Akses langkah berikutnya. Kata sandi sementara baru dikirim dalam pesan **terpisah** setelah aktivasi berhasil. |
| Submit | `POST /pendaftar/pendaftaran/kirim` (ada) | Kelengkapan, consent, transaksi idempoten; status `SUBMITTED`, belum ada nomor. | Antrean verifikasi dan PDF bukti pengiriman ber-QR tanpa nomor. |
| Verifikasi & pengesahan | Route admin dokumen yang ada | Semua wajib `APPROVED`; transaksi dengan lock sequence per tahun dan idempotensi; nomor `YYNNNN` satu kali, batasi 9.999. | Nomor, PDF versi bernomor dan `jadwal menyusul`; **tidak** mengirim jadwal. |
| Buat/ubah batch | `interview-batches` (ada; superadmin) | Validasi rentang/tanggal/jam; hitung kuota dari panjang rentang; petakan nomor terbit yang relevan termasuk yang disahkan lebih awal; jangan otomatis melepas hold. | Daftar terpetakan, tidak terpetakan, tertahan, dan benturan. |
| Pratinjau & kirim jadwal | Route admin baru, nama final saat implementasi | Permission khusus admin PPDB/superadmin, snapshot batch/penerima dan versi, pemeriksaan eksplisit; transaksi membuat outbox unik per penerima WA berizin serta tugas telepon bila WA ditolak. | Status tiap penerima dan catatan telepon; tidak ada klik ganda/duplikasi. |
| Ubah & kirim ulang jadwal | Route admin baru | Diff versi lama/baru, hanya terdampak, konfirmasi admin PPDB/superadmin, ledger/tugas telepon baru; pesan lama yang pending dibatalkan secara aman. | Status perubahan dan kegagalan parsial. |
| Reopen/koreksi | Route admin reopen yang ada + portal edit | Hanya panitia membuka dengan alasan/masa berlaku; lock setelah pengesahan; berkas baru kembali pending; hold wawancara sampai reverifikasi. | Nomor tetap, alasan dan langkah perbaikan jelas. |
| Periksa berkas fisik | Route admin baru sebelum sesi wawancara | Panitia membandingkan semua asli dengan unggahan terakhir; hasil cocok atau selisih, operator/waktu/alasan. Revisi setelah pemeriksaan membatalkan kelayakan lama. | Pewawancara hanya dapat mulai setelah hasil terakhir cocok dan tak ada hold. |
| PTSP fallback | Alur panitia baru | Hanya ketika WA tidak dapat dipakai atau wali tidak memberi consent; verifikasi wali/dokumen secara langsung, token sekali pakai singkat, audit operator, wali memilih sandi sendiri tanpa terlihat staf. | Aktivasi aman tanpa memaksa kirim WA. |
| Ganti nomor kontak | Alur panitia PTSP baru | Verifikasi identitas fisik, alasan dan operator dicatat; ubah nomor secara atomik dan invalidasi OTP lama; NIK+nama saja tidak cukup. | Wali mengetahui nomor baru terdaftar; riwayat perubahan terlihat staf berwenang. |

Kontrak HTTP final harus memakai Form Request berbahasa Indonesia, CSRF, permission spesifik, respons redirect/Blade sesuai pola aplikasi, dan tes lintas role. Permission batch `interview.manage_master` tetap untuk superadmin; tambahkan permission dispatch terpisah untuk admin PPDB/superadmin. Tidak ada endpoint publik yang mengungkap NIK penuh, token, kredensial, atau isi dokumen privat. Perubahan setelah review daftar harus mendeteksi snapshot usang agar panitia tidak mengirim jadwal yang sudah berubah.

**Kontrak route baru yang diusulkan (nama final menyesuaikan audit route):**

| Metode dan path | Input tervalidasi | Output/efek, termasuk galat penting |
| --- | --- | --- |
| `GET /admin/interview-batches/{batch}/schedule-review` | Filter batch/periode dari URL. | Blade daftar kandidat, yang belum terpetakan/tertahan, snapshot hash dan versi; `403` tanpa permission. |
| `POST /admin/interview-batches/{batch}/send-schedule` | Snapshot/version token anti-stale dan konfirmasi operator. | Buat versi/outbox secara atomik, redirect ke laporan status; `409/422` bila batch/snapshot berubah atau belum siap; pengulangan permintaan tidak menambah pesan. |
| `GET /admin/interview-batches/{batch}/schedule-changes` | Batch/versi. | Blade diff jadwal dan hanya daftar terdampak; `403`/`404` sesuai akses. |
| `POST /admin/interview-batches/{batch}/send-changes` | Snapshot/version token, alasan perubahan, konfirmasi operator. | Outbox unik untuk terdampak; `409/422` bila daftar stale, `403` tanpa permission. |
| `GET /admin/communication/outbox` | Filter jenis/status/waktu, pagination. | Status dan metadata aman per pesan, tanpa isi OTP/sandi atau nomor lengkap; `403` tanpa permission. |
| `POST /admin/communication/outbox/{message}/retry` | Alasan operator. | Hanya `FAILED` yang pasti dan masih eligible; `UNKNOWN` butuh rekonsiliasi; audit dan batas percobaan. |
| `POST /admin/registrations/{registration}/physical-check` | Hasil cocok/selisih dan alasan bila selisih. | Catat pemeriksaan berkas asli dengan audit; `403` tanpa permission, `422` bila belum bernomor/berkas versi terbaru belum disahkan. |
| `POST /admin/applicants/{applicant}/change-phone` | Nomor baru, alasan, hasil verifikasi identitas di PTSP. | Hanya staf PTSP berizin; perubahan dan operator diaudit, OTP lama diinvalidasi; `403` tanpa izin atau `422` bila verifikasi tidak lengkap. |
| `POST /admin/interview-batches/{batch}/phone-results` | Penerima, hasil panggilan, waktu dan catatan tindak lanjut. | Hanya admin PPDB/superadmin; simpan hasil telepon untuk wali yang tidak setuju WA, tanpa menciptakan intent WA. |

Permintaan OTP yang sudah ada mempertahankan route publiknya; hasil sukses bermakna **permintaan diterima antrean**, bukan pesan sudah masuk perangkat. UI perlu menampilkan status tunggu secara aman tanpa endpoint yang memungkinkan enumeration akun. Nama permission spesifik dan bentuk respons akhir dipastikan setelah audit otorisasi yang ada.

## 4. Antrean WhatsApp dan operasi

1. **Admission control:** semua jenis kiriman (termasuk OTP, sandi sementara, jadwal, kirim uji) melewati satu limiter per pengirim/kanal. Default perencanaan 1 pesan/10 detik, bisa diatur oleh superadmin dengan batas aman dan audit; bukan klaim kebijakan resmi atau jaminan akun tidak diblokir.
2. **Prioritas:** OTP/reset di depan jadwal massal; sisakan kapasitas agar pekerjaan jadwal tetap bergerak. Saat estimasi tunggu OTP mendekati masa layak, tolak permintaan sebelum menerbitkan token dan beri `retry_after`. Token dibuat ketika worker memiliki slot, bukan saat antrean panjang dimulai.
3. **Ketahanan:** worker ber-lease/lock atomik, timeout HTTP, backoff dan batas percobaan, circuit breaker/manual pause saat provider bermasalah; jangan mengirim dua kali hanya karena respons HTTP hilang. Satu tujuan/versi/jenis pesan memiliki idempotency key. Simpan audit metadata dan ID provider secara aman, tanpa pesan berisi OTP/sandi di log.
4. **Operasi hosting:** uji apakah Hostinger mendukung cron/worker yang cukup sering untuk OTP; jika tidak, uji antrean di lingkungan ber-worker persisten. Untuk panel resmi aaPanel, siapkan Supervisor dan health check. Alarm untuk job tertunda, worker mati, saldo/koneksi Fonnte, banyak `UNKNOWN/FAILED`, dan antrean penuh. Backup database dan penyimpanan privat serta uji restore.
5. **Kanal:** adapter provider yang ada menjadi batas integrasi; WhatsApp Business Platform resmi hanya aktif setelah akun, opt-in, dan template disetujui. Jika kanal resmi belum tersedia saat peluncuran, Fonnte yang lulus uji dapat menjadi kanal awal dengan monitoring dan fallback PTSP. Tidak ada WA untuk wali yang menolak persetujuan, meski nomor teleponnya tersimpan sebagai kontak. Perubahan provider tidak boleh mengubah kontrak bisnis/ledger.

## 5. Peta kode dan struktur folder

**Sudah ada:** `routes/web.php`, `routes/auth.php`, `app/Actions/Registration`, `app/Actions/Authentication`, `app/Actions/Interview`, `app/Services/Authentication`, `app/Services/Communication`, `app/Http/Controllers/{Applicant,Admin,Auth,Interview}`, `app/Models`, `resources/views`, `database/migrations`, `tests/{Feature,Unit}`. Form Request dan middleware terkait perlu diaudit per alur sebelum memilih titik perubahan.

**Penempatan yang diusulkan:** Action untuk `MapInterviewBatch`, `ReviewScheduleDispatch`, `ConfirmScheduleDispatch`, `ReopenVerifiedRegistration`; Service/Job untuk outbox, OTP dispatch, limiter, provider delivery; Form Request untuk setiap input; model untuk ledger/jadwal/hold; Blade admin untuk daftar dan status; tes Feature/Unit/Database untuk idempotensi, concurrency, role, dan kegagalan. Nama kelas final diselaraskan dengan pola kode yang sudah ada setelah audit, tanpa fungsi duplikat.

## 6. Keamanan dan batas keputusan

Gunakan `NIK_HMAC_KEY` dan `OTP_HMAC_KEY` sesuai aturan, AES-256-CBC untuk NIK, satu guard `web`, role Spatie hanya untuk staf. Upload privat maksimum 5 MB dan QR publik minimal. Semua data rahasia produksi disiapkan baru di panel resmi. Audit dilakukan sebelum migrasi dan sebelum rilis. Penerbitan jadwal serta kode OTP harus memiliki observabilitas yang tidak membuka PII.

Tidak ada perubahan kode yang disetujui oleh dokumen ini. Seluruh kontrak baru masih rancangan dan memerlukan review pemilik atas tiga dokumen, kemudian perencanaan implementasi terperinci dan izin khusus untuk push/deployment.

## 7. Keputusan rinci hasil klarifikasi pemilik

- **Hak jadwal:** `interview.manage_master` tetap hanya untuk superadmin guna mengatur batch. Admin PPDB dan superadmin berhak meninjau daftar dan mengirim jadwal/perubahan melalui izin terpisah. Cek izin di route, Form Request/controller, dan action; cegah pemanggilan action tanpa otorisasi.
- **Rentang/kuota:** peserta batch ditentukan rentang nomor `YYNNNN`; `quota = sequence_end - sequence_start + 1`, dihitung server dan ditampilkan read-only. Tidak ada input kuota independen. Rentang tidak boleh bertabrakan dalam periode yang sama.
- **Tanpa WA:** nomor telepon tetap wajib sebagai kontak. Saat wali menolak WA, sistem tidak membuat intent WA; portal tetap menampilkan jadwal. Panitia mendapat daftar tugas telepon dan mencatat tanggal, operator, hasil (tersambung/tidak), serta tindak lanjut. Perubahan jadwal membuat tugas baru hanya untuk wali terdampak.
- **Pemulihan nomor:** pemulihan mandiri tetap mengirim ke nomor lama tersimpan. NIK+nama tidak cukup untuk mengganti nomor. Panitia PTSP memeriksa identitas sebelum pembaruan nomor, mencatat alasan/operator/waktu dan invalidasi OTP terkait. Form publik tidak menerima nomor tujuan baru untuk akun tertunda.
- **QR versi lama:** token pada bukti pengiriman sebelum pengesahan tetap dikenali setelah bukti bernomor terbit; respons publik menyebut jenis dan versi tanpa PII serta mengarahkan wali ke portal untuk bukti terbaru. Token tetap opaque dan penelusuran versi diaudit.
- **Animasi:** GSAP/Lenis hanya di landing page bila hasil ukur kinerja dan aksesibilitas baik. Portal pendaftar serta panel staf memakai Blade/Tailwind/JavaScript biasa.

## 8. Matriks audit balik kode, 29 November 2026

Prioritas P0 = risiko identitas, data, atau alur utama; P1 = menghambat operasi/aksesibilitas; P2 = perapian setelah risiko utama. Baris `belum terbukti` memerlukan pengujian, bukan klaim aman atau rentan.

| Prioritas | Status | Bukti kode/tes | Gap dan tindakan |
| --- | --- | --- | --- |
| P0 | Menyimpang | `app/Actions/Authentication/RegisterApplicantAction.php:100-151` | Akun pending dapat memperbarui nomor tujuan berdasarkan NIK dan nama lalu mendapat OTP. Batasi recovery ke nomor tersimpan; pindahkan penggantian nomor ke PTSP berverifikasi dan catat audit. |
| P0 | Menyimpang | `app/Actions/Authentication/RegisterApplicantAction.php:46-75` | Bila periode aktif tidak ada, kode memakai periode terbaru lalu membuat periode 2026/2027. Hilangkan fallback yang membuat data konfigurasi produksi; tampilkan keadaan belum dibuka. |
| P0 | Menyimpang | `app/Actions/Registration/ApproveAndAssignQueueNumberAction.php:34-123,135-181` | Pengesahan memetakan batch dan mengirim WA di dalam transaksi; saat batch belum ada, pesan memakai `07:30 WIB`/`Gelombang 1`. Pisahkan pengesahan, pemetaan, review, dan konfirmasi kirim; hapus jadwal rekaan. |
| P0 | Menyimpang | `app/Services/Registration/RegistrationEditService.php:66-85` | `canEdit()` mengizinkan edit saat periode terbuka walau registrasi sudah disahkan. Kunci data pascapengesahan kecuali jendela reopen berizin; tahan wawancara saat revisi. |
| P0 | Sebagian ada | `app/Actions/Registration/GenerateRegistrationPdfAction.php`; `app/Services/Registration/RegistrationPdfVerificationService.php:23-52` | PDF bukti pengiriman `SUBMISSION_RECEIPT` tanpa nomor sudah dapat dibuat setelah submit dan lolos E2E lokal. Verifikator publik masih hanya mencari tipe `FINAL` serta mewajibkan nomor; lengkapi verifikasi QR versi lama tanpa PII dan uji setelah PDF bernomor terbit. |
| P0 | Ditutup pada tes SQLite; MariaDB belum terbukti | `database/seeders/LiveTestSeeder.php`; `app/Services/Registration/RegistrationNumberGeneratorService.php` | Seeder lama menaruh `270001` tanpa menaikkan penghitung. Generator sekarang memilih nilai berikutnya dari maksimum penghitung, nomor resmi yang sudah terbit, dan urutan antrean pada tahun yang sama. Tes penghitung kosong dan tertinggal lulus; uji MariaDB/concurrency pada database tes terisolasi masih diperlukan. |
| P0 | Menyimpang | `app/Http/Controllers/Auth/ApplicantActivationController.php:188-245` | Pengiriman ulang sandi sementara mengganti hash sebelum keberhasilan kirim WA dipastikan. Pastikan kegagalan kanal tidak menghilangkan akses; uji idempotensi dan pembatasan penyalahgunaan. |
| P0 | Belum ada | `app/Actions/Interview/LookupApplicantForInterviewAction.php:65-132` | Gate wawancara memeriksa pengesahan/tahap, belum ada kewajiban catatan pemeriksaan berkas fisik asli terbaru dan hold. Tambah gate server serta riwayat pemeriksaan. |
| P0 | Menyimpang | `app/Services/Authentication/OtpService.php`; `app/Actions/Authentication/RegisterApplicantAction.php:144-151,215-220` | OTP dibuat/dinilai berlaku sebelum kirim sinkron, pengiriman dilakukan dalam transaksi registrasi, tanpa limiter global lintas pengirim. Desain antrean terukur dan masa berlaku sejak kirim diproses; jangan simpan OTP plaintext di job/outbox/log. |
| P1 | Menyimpang | `app/Actions/Interview/SaveInterviewBatchAction.php:26-80`; `app/Http/Requests/Admin/StoreInterviewBatchRequest.php:20-32` | Batch menyimpan quota terpisah dari rentang dan tidak memetakan ulang nomor yang terbit sebelum batch. Hitung kuota dari rentang dan sinkronkan mapping dengan transaksi. |
| P1 | Belum ada | `routes/web.php:245`; `app/Http/Requests/Admin/StoreInterviewBatchRequest.php:13-15` | Izin batch `interview.manage_master` hanya superadmin; belum ada review/kirim jadwal untuk admin PPDB dan superadmin. Izin terpisah untuk dispatch dan tes 403 lintas role. |
| P1 | Belum ada | `resources/views/auth/applicant-register.blade.php`; `app/Actions/Authentication/RegisterApplicantAction.php` | Tidak ada opt-in WA terpisah, tugas telepon bagi yang menolak, atau prosedur PTSP saat aktivasi tak bisa via WA. Catat consent dan kanal pilihan tanpa memaksa WA. |
| P0 | Menyimpang | `app/Http/Controllers/Admin/PtspActivationController.php`; `app/Http/Controllers/Auth/PtspActivationController.php` | Token aktivasi PTSP ditempatkan di URL path (`/aktivasi-ptsp/{token}`). Server, proxy, dan browser history dapat merekamnya. Pindahkan ke fragment + POST body; lihat spec AUTH v2 WP-10. **Sebagian diperbaiki 3 Des 2026:** Form Request untuk kedua controller, `expires_at` dari record aktual. Token path-vs-fragment menunggu persetujuan. |
| P0 | Diperbaiki pada tes SQLite; MariaDB belum terbukti | `app/Actions/Authentication/IssuePtspActivationTokenAction.php`; `app/Actions/Authentication/RedeemPtspActivationTokenAction.php`; `tests/Feature/Admin/PtspActivationTest.php` | Token PTSP: hash-only, 10 menit, single-use, lockForUpdate, terikat akun, invalidasi OTP lama. 9 tes lulus pada SQLite `:memory:` 3 Des 2026. Konkurensi MariaDB belum diuji. |
| P1 | Terbukti sebagian | `app/Http/Controllers/Auth/ApplicantActivationController.php`, `app/Support/NikManager.php`, `app/Http/Middleware/EnsurePasswordNotTemporary.php` | Cabang utama mengirim password awal terpisah setelah OTP; password berasal dari tanggal lahir pada NIK dan ganti pertama opsional menurut keputusan pemilik 1 Desember. Pola yang dapat ditebak adalah risiko keamanan P0 sebelum panel resmi; audit proteksi login, pemulihan, dan jalur lama. Mitigasi: (a) wajibkan ganti password pada login pertama, (b) gunakan password acak alih-alih tanggal lahir NIK, (c) tambah rate limit login berdasarkan NIK/IP. Pemilik belum menetapkan pilihan mitigasi. |
| P1 | Belum terbukti | `app/Services/Registration/RegistrationNumberGeneratorService.php` | Jalur `YYNNNN` canonical ada, metode generator `YYNNN` legacy masih ada. Audit seluruh pemanggil, constraint, data lama, dan tes MariaDB sebelum menghapus. |
| P1 | Terbukti sebagian | `app/Services/Communication/Providers/FonnteProvider.php`; `app/Http/Controllers/Admin/CommunicationChannelController.php` | Timeout dan kontrol akses superadmin di controller sudah ada; route komunikasi tidak menaruh izin langsung. Pertahankan proteksi controller, tambah pertahanan berlapis bila diperlukan. Status `accepted` belum membuktikan delivered. |
| P1 | Menyimpang | `resources/views/admin/interview-batches/index.blade.php`; `resources/views/components/ui/modal.blade.php` | Dialog batch memiliki kontrol tanpa label eksplisit dan pengelolaan fokus belum terbukti. Uji keyboard, Escape, fokus, semantik label; benahi modal yang dipakai ulang. |
| P1 | Ditutup pada tes lokal | `tests/Feature/LandingPeriodCardTest.php`; `resources/views/welcome.blade.php` | Kartu landing kini menampilkan periode aktif dari database atau keadaan kosong yang jujur. Dua tes yang sebelumnya gagal sekarang lulus; pemeriksaan visual browser pada perubahan ini dicatat di laporan E2E. |
| P1 | Gagal a11y otomatis | Halaman publik `/`, `/daftar`, `/login`, `/admin/login` pada browser lokal melalui pa11y WCAG2AA | Temuan kontras: masing-masing 2, 7, 5, 6; ini jumlah issue alat, bukan jumlah pengguna terdampak. Audit panel login dan semua role secara manual serta uji ulang. |
| P2 | Belum terbukti | `app/Actions/Registration/GenerateRegistrationPdfAction.php:233-260` | Data PDF merujuk nama/deskripsi batch yang tampaknya tidak ada pada model `InterviewBatch`; cocokkan field aktual dan tes PDF berjadwal. |
| P2 | Menyimpang | Beberapa controller memakai `$request->validate()`; `app/Actions/Authentication/CompleteApplicantActivationAction.php` | Standar repo meminta Form Request. Audit call sites dan pemanggil action lama, hapus dead code yang benar-benar tidak dipakai tanpa refactor massal. |

### Keamanan yang sudah terlihat dan batas verifikasi

Dokumen unggahan memakai penyimpanan privat dan validasi MIME `finfo`; lookup berkas pendaftar memeriksa kepemilikan. NIK menggunakan enkripsi/HMAC dan OTP memakai hash/lock yang perlu diuji ulang pada cabang baru. Ini bukti dari jalur yang dibaca, **bukan sertifikasi keamanan seluruh aplikasi**. Audit lanjut harus menguji IDOR lintas role, CSRF seluruh mutasi, escaping Blade/XSS, formula injection pada CSV, rate limit per NIK/nomor/IP, enumerasi status akun, session fixation, PII pada log/PDF/QR, dan otorisasi action server. Tes SQLite tidak menggantikan uji constraint dan race di MariaDB.

### Batas kinerja dan operasi

Target volume kurang dari 7.000 pendaftar per tahun. Ukur query pagination, N+1 daftar admin, ukuran PDF/upload, lonjakan OTP, throughput worker, laju per pengirim, p95 waktu tunggu OTP, dan waktu habis untuk satu gelombang jadwal. Batas internal awal 1 pesan/10 detik adalah hipotesis uji, bukan aturan WhatsApp/Fonnte atau jaminan tidak diblokir. Siapkan fallback PTSP, observabilitas queue, dan uji backup/restore sebelum panel resmi.

