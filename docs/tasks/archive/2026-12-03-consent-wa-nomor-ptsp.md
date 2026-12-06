# Consent WhatsApp dan Jalur PTSP — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Terapkan consent WhatsApp terpisah dan opsional, cegah pengiriman tanpa consent, sediakan perubahan nomor PTSP terverifikasi, dan siapkan jalur aktivasi PTSP sesuai PRD.

**Architecture:** Pertahankan Laravel/Blade, Form Request, Action/Service, Spatie Permission, serta database yang ada. Gunakan migrasi additive minimum untuk riwayat consent dan audit perubahan nomor, menginvalidasi OTP terkait secara atomik, dan jangan simpan salinan atau nomor identitas wali. Jalur fallback PTSP menggunakan token sekali pakai singkat yang diaudit; rahasia token tidak boleh tampil di log atau audit.

**Tech Stack:** Laravel 13, PHP 8.3+, MariaDB/MySQL InnoDB, SQLite `:memory:` tests, Blade, Tailwind v4, Spatie Permission (`web`), Fonnte adapter yang ada.

**Spec:** `docs/superpowers/specs/2026-12-03-consent-wa-dan-perubahan-nomor-ptsp-design.md`; kebijakan kanonis `docs/tasks/01-prd-dan-alur-terbaru.md` §§2, 3; kontrak `docs/tasks/02-arsitektur-dan-audit.md` §§2, 3; checklist `docs/tasks/03-refactoring-plan.md` Tasks 2–3.

## Global Constraints

- Bahasa UI Indonesia; waktu `Asia/Jakarta`; PTSP hari kerja pukul 07.00–15.00 WIB.
- Nomor telepon wali wajib sebagai kontak; consent komunikasi WA terpisah dan opsional.
- Tanpa consent WA, jangan kirim pesan WhatsApp; aktivasi dibantu di PTSP.
- Pemulihan mandiri hanya ke nomor tersimpan; perubahan nomor hanya setelah verifikasi identitas oleh panitia berwenang di PTSP.
- Audit perubahan nomor mencatat nomor baru, alasan, petugas, waktu, dan checklist verifikasi; jangan simpan foto/salinan/nomor identitas wali atau NIK lengkap.
- Invalidasi OTP lama dan perubahan nomor harus atomik; pertahankan akun dan nomor registrasi.
- Hindari enumeration NIK/status akun; jangan tulis OTP, token, password, atau nomor sensitif penuh ke log/audit.
- Migrasi additive/backward-compatible. Jangan jalankan operasi live/migrasi situs uji tanpa izin eksplisit.
- Fallback PTSP memakai token sekali pakai berumur pendek yang diverifikasi tanpa mengekspos token di log; pemilik memilih password sendiri tanpa terlihat petugas, sesuai PRD.

## Review Focus

- Wali tidak mencentang consent WA: registrasi tetap dibuat jika periode aktif, tidak ada kiriman WA dan tidak ada OTP valid; UI memberi petunjuk PTSP. (Task 1)
- Checkbox consent hilang atau nilai request dipalsukan: server fail-closed untuk kiriman WA, tetapi tidak menolak registrasi hanya karena consent tidak diberikan. (Task 1)
- Pengguna pending mencoba nomor lain: pemulihan mandiri menolak dan tidak mengubah nomor atau token. (Task 2)
- Petugas tidak berizin atau checklist verifikasi tidak lengkap: perubahan nomor ditolak, tanpa efek parsial. (Task 3)
- Dua permintaan bersamaan mengubah nomor / menggunakan token PTSP yang sama: hanya satu hasil sah; token satu kali, OTP lama invalid, audit tidak berisi rahasia. (Tasks 3–4)

---

## File map

- Modify `resources/views/auth/applicant-register.blade.php`: pilihan consent WA terpisah; petunjuk PTSP.
- Modify `app/Http/Requests/Auth/ApplicantRegisterRequest.php`: validasi opsional `whatsapp_consent`.
- Modify `app/Actions/Authentication/RegisterApplicantAction.php`: rekam consent dan hanya dispatch OTP saat consent diberikan; pulihkan akun pending tanpa menginvalidasi token atau mengirim WA ketika tidak ada consent.
- Create additive migration/model/service untuk riwayat consent WA jika tidak ada skema reusable; audit persetujuan dan pencabutan berversi.
- Create `app/Http/Requests/Admin/ChangeApplicantPhoneRequest.php`, action/service dan route admin PTSP; permission `verify_applicant_identity` diberikan eksplisit hanya kepada `admin_ppdb` dan `superadmin`, sesuai keputusan pemilik.
- Create migration/model untuk audit perubahan nomor bila `admin_configuration_audit_logs` tidak dapat mencukupi tanpa menyimpan nomor lengkap di kolom JSON umum; simpan nomor baru dengan proteksi yang sesuai dan tampilkan masked.
- Extend OTP/activation service only at its boundary, and add a PTSP one-time activation record/flow only after its data contract is reviewed against existing activation routes and password policy.
- Tests: `tests/Feature/Auth/RegistrationSimplificationAndGeneratedPasswordTest.php`, `tests/Feature/Auth/PendingRegistrationRecoveryTest.php`, `tests/Feature/Auth/OtpActivationTest.php`, plus focused new PTSP/consent feature tests.
- Update `docs/PROJECT_STATUS.md`, `docs/tasks/03-refactoring-plan.md`, and `docs/TODO_ROADMAP.md` after implementation evidence exists.

## Task 1 — Optional WhatsApp consent

**Interfaces:** Existing `RegisterApplicantAction::execute(array $data)` remains entry point. Add a consent record contract with decision, text version, timestamp, actor/registration relation as justified by current schema. Only a positive recorded consent permits WhatsApp dispatch.

- [ ] Add a test proving `POST /daftar` without WhatsApp consent still creates pending account/registration, does not call delivery, and creates no valid activation OTP.
- [ ] Run the focused test and confirm it fails because OTP currently dispatches without a separate consent.
- [ ] Add separate, unchecked checkbox/copy for WhatsApp purposes; do not alter required data-truth consent.
- [ ] Add optional boolean validation and Indonesian errors for malformed consent input.
- [ ] Persist consent decision/version/time; retain changes as history rather than overwrite audit history.
- [ ] Gate OTP dispatch on positive consent; show PTSP activation guidance when omitted, without revealing whether an existing NIK was found.
- [ ] Add tests proving consented registration preserves the OTP flow and pending recovery without consent does not send a new WA or invalidate a still-useful token.
- [ ] Run related registration, recovery, and OTP tests.

## Task 2 — Recovery remains bound to stored phone

**Interfaces:** Keep current `RegisterApplicantAction` behavior for phone mismatch; this task verifies and closes regressions, not redesigns public recovery response.

- [ ] Add/confirm tests for mismatch recovery: unchanged phone, no token delivered to a submitted alternate number, no leaked account-state response.
- [ ] Run the tests and record concrete results; preserve existing rejection behavior if already green.
- [ ] Verify recovery to stored phone only proceeds when the account has recorded WhatsApp consent; otherwise respond with generic PTSP guidance and do not expose account existence.

## Task 3 — Authorized PTSP phone change

**Interfaces:** New Form Request requires normalized `phone`, mandatory `reason`, and explicit `identity_verified=true` checklist acknowledgement. New Action receives applicant, new phone, actor, reason, verification flag, timestamp/context and returns updated applicant/user; never accept arbitrary actor IDs from payload.

- [ ] Add failing feature tests for unauthorized role, missing reason/checklist, duplicate/invalid phone, and success preserving user/applicant/registration IDs and registration number.
- [ ] Confirm failure against current missing route.
- [ ] Add a dedicated `verify_applicant_identity` permission and assign only to the confirmed operational PTSP roles; default recommendation `admin_ppdb` and `superadmin`. Enforce at route and Form Request/action boundary.
- [ ] Implement normalization, transaction + row locks, update phone, clear `phone_verified_at`, invalidate all outstanding activation/reset tokens bound to old phone, and record audit metadata atomically.
- [ ] Store only new phone (masked in routine views), reason, actor, timestamp and verification checklist; do not persist identity document image/number or full NIK.
- [ ] Add tests that old OTP cannot verify after change, same-phone/no-op handling is deterministic, and concurrent retry is safe.
- [ ] Run targeted tests and migration checks on isolated SQLite.

## Task 4 — PTSP fallback activation with one-time token

**Interfaces:** Preserve applicant-facing activation routes; PTSP authorization is separate. Token is random high entropy, stored only as hash, single use, expires within the short duration fixed by the implementation review (recommend 10 minutes), scoped to pending applicant + verified contact, and never logged. Applicant sets their own password in a page; staff cannot read it.

- [ ] Review existing activation/password-setting routes and confirm the token handoff does not expose the account or password to staff.
- [ ] Add failing tests for unauthorized PTSP staff, expired/reused token, wrong applicant/contact, token replay/race, password selection, and success without any WhatsApp delivery.
- [ ] Confirm the tests fail before implementation.
- [ ] Add additive token record with hash, user/actor references, expiry, consumed timestamp, and minimal audit metadata; ensure no plaintext token is persisted.
- [ ] Implement PTSP issue flow only after identity checklist, and applicant redeem flow that consumes token atomically and sets a password chosen privately by the wali.
- [ ] Invalidate prior activation/reset OTPs/tokens; ensure account activation state and registration identity remain consistent.
- [ ] Run focused tests and review responses/logs for NIK, OTP, token, and password leakage.

## Task 5 — Verification and documentation

- [ ] Run `php artisan test`, `vendor/bin/pint --test`, frontend build if Blade styles changed, `composer audit`, `npm.cmd audit`, and `git diff --check`; report actual outputs/skips.
- [ ] Run MariaDB tests only on an isolated test database for migrations, transactions, and concurrency; no site/staging/prod operations.
- [ ] Update project status and plan checkboxes only for verified results; record unresolved operational/manual UAT requirements as open.
- [ ] Review diff and status before proposing commit/push; do not push/deploy or touch shared environments without explicit permission required by `AGENTS.md`.

## Self-review: coverage and decisions

- Covers PRD separate opt-in, no-WA behavior, PTSP fallback, number change verification, audit, OTP invalidation and role boundary.
- Keeps password-resend delivery behavior out of scope as a separate Task 3 checkbox in the existing master plan; no unrelated resend refactor here.
- Owner decisions recorded: only `admin_ppdb` and `superadmin` may receive the dedicated `verify_applicant_identity` permission; PTSP activation token lifetime is **10 minutes**, single-use.
- Open data-design detail: inspect current migrations and admin audit usage before choosing additive consent/token tables; the plan does not mandate a table when a safe existing model can support the contract.
- Execution remains gated on owner review of this plan. Do not implement, commit, push, migrate, or deploy until the plan is approved and the execution approach is selected.
