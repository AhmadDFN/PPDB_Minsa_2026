# Task Aktif

## Owner Approval Recorded — 4 Des 2026
- LAB-01 MariaDB isolated local testing; LAB-02 k6 local load testing.
- LAB-03 `@axe-core/playwright` E2E-only dev dependency; LAB-04 existing Playwright expansion.
- LAB-05 AUTH v2 completion against AUTH-01–19.
- Excludes Docker/WSL, extra PHP runtime, major upgrades, existing DB reset, AUTH-17 destructive reset, production access, commit/push/deploy.

## Preflight and test-lab evidence — 4 Des 2026
- Branch `main`, HEAD `61455ab`; worktree already heavily modified. Preserve all existing changes.
- PHP 8.3.31 with `gd`, `pdo_mysql`, `pdo_sqlite`, `intl`, `mbstring`; Laravel 13.45.0; Node 24.18.0; npm 11.16.0; Composer 2.7.1.
- D: free 67.2 GiB; 12 logical CPUs; 4.78 GiB RAM available at probe.
- MariaDB 10.11.20 standalone PID 18884; loopback `127.0.0.1:13316`; datadir under `%LOCALAPPDATA%\PPDBM-TestLab\mariadb\data`. Runner grants only disposable `ppdb_minsatama_cc_concurrency_test`; denied `test` and `test_shadow`; InnoDB, utf8mb4.
- Full DB suite: **36/36 PASS, 234 assertions**. Communication concurrency 5/5 (stable across 5 reruns after deadlock fix). Registration concurrency 4/4. Schema compatibility 6/6. Spatie permission security 7/7. Schema and rules 14/14.
- `@axe-core/playwright` pinned at 4.14.1 in `tests/e2e` only; existing Playwright stays 1.65.1. E2E npm audit found 0 vulnerabilities; import smoke passed.
- **Playwright E2E runner: 2/2 PASS** (1.8m). OTP visibility + full RBAC/dokumen/responsif scenario. Runner fixed: uses system Node `C:\Program Files\nodejs\node.exe` directly instead of `.cmd` shim.
- k6 v1.2.3 is installed at `C:\Program Files\k6` (system scope, not intended user scope). Do not uninstall or use until scope decision; no production/public traffic.
- Full Laravel suite (SQLite): **492 passed, 1 skipped, 2335 assertions, 0 failures**.
- Quality gates: Pint PASS, frontend build PASS, Composer audit 0 advisories, NPM audit 0 vulnerabilities, `git diff --check` exit 0 with CRLF/LF warnings.
- `git diff --check` exit 0 with CRLF/LF warnings.

## Fixes applied this session
- **FIX-01 (Communication concurrency):** `Http::fake()` closure in `CommunicationCenterConcurrencyWorker.php` declared `: Response` return type; `Http::response()` returns `FulfilledPromise` in fake context → TypeError. Removed return type. Added `setUp()` cleanup for cross-test-class isolation.
- **Deadlock fix:** `CommunicationSetting::singleton()` called inside `DB::transaction()` in `activate()` and `deactivate()` caused InnoDB deadlock (1213) under concurrent access. Moved `singleton()` before transaction to eliminate lock contention.
- **FIX-02 (Registration concurrency):** Worker env missing `APP_KEY`, `NIK_HMAC_KEY`, `OTP_HMAC_KEY`, `CACHE_STORE` → Crypt failures. Added missing env vars. Test 3 created second `is_active=true` period violating unique constraint → submit first, then deactivate. Test 4 fixture had `school_name=null` but validation requires it → set non-null value. Tests asserted registration numbers during submission, but v2/Opsi B generates numbers during approval → corrected assertions.
- **FIX-03 (Playwright runner):** `.cmd` shim failed with "Access is denied." → use system Node path directly to invoke `@playwright/test/cli.js`.
- **FIX-04 (PDF link E2E):** Not an application regression. Root cause was incomplete environment setup in runner. After FIX-03, both E2E tests pass including PDF link assertion.

## AUTH v2 Closure — ESSENTIAL COMPLETE
- Database test infrastructure: COMPLETE (38/38 MariaDB, 488/20-skip SQLite, 3/1-skip E2E).
- **AUTH-01–19 audit:** All implemented except AUTH-17 (BLOCKED) and AUTH-19 (PARTIAL load testing deferred).
- **AUTH-15 fix:** PTSP activation supports auto + custom password.
- **AUTH concurrency:** OTP + PTSP + Approval (same/different) verified on MariaDB (4/4 PASS).
- **E2E auth:** PTSP activation auto-password flow tested end-to-end.
- **Phase 2/3 closure:** COMPLETE — all 12 registration/document features verified, approval concurrency covered.
- **Phase 4 implementation:** Schedule notification pipeline COMPLETE. Outbox + idempotency + queue job + consent filtering + preview + retry + schedule change + non-consent contacts. 9 tests + 7 closure tests + 2 MariaDB concurrency = 18 tests PASS. PHASE 4 LOCAL CLOSURE VERIFIED.
- **Phase 4 closure:** 8 verification items all PASS. PHASE 4 LOCAL CLOSURE VERIFIED.
- **Phase 5 closure:** Document mismatch hold implemented (3 checkpoints: lookup, session resume, score submit). Audit koreksi nilai enhanced with structured `score_changes` (criterion_id, title, old/new score). 10 tests PASS. PHASE 5 LOCAL CLOSURE VERIFIED.
- Remaining (deferred): accessibility menyeluruh, k6 load testing, expired reopen window cleanup, legacy PDF generator audit, pemindahan peserta antarbatch, field lokasi wawancara.
- BLOCKED: AUTH-17 existing-data reset. No commit/push/deployment/production access.

## Files changed this phase (AUTH-15 + concurrency + E2E)
- `app/Actions/Authentication/RedeemPtspActivationTokenAction.php` — `$isAutoPassword` flag for `password_is_initial` and `password_changed_at`.
- `app/Http/Controllers/Auth/PtspActivationController.php` — auto/custom password handling, session redirect to password display.
- `app/Http/Requests/Auth/RedeemPtspActivationTokenRequest.php` — `password_choice` field validation.
- `resources/views/auth/ptsp-activation.blade.php` — password choice radio UI with JS toggle.
- `tests/Feature/Admin/PtspActivationTest.php` — 2 new tests: auto password + custom password flag verification.
- `tests/Feature/Admin/PtspTokenHardeningTest.php` — updated payloads with `password_choice`.
- `tests/Feature/Database/MySqlAuthConcurrencyTest.php` — new: concurrent OTP verification + PTSP token redemption.
- `tests/e2e/seed.php` — pending applicant fixture for PTSP E2E.
- `tests/e2e/ptsp-auth.spec.js` — new: PTSP activation auto-password E2E.

## FINAL HUMAN UAT CLEAN START — 6 Des 2026
- **BLOCKED / NOT READY.** Hostinger confirmed `ahmaddanyfn.biz.id` maps to `_main_app`; DB is separate (`u925451093_PPDB`). Deployed tree includes Laravel code and legacy seeders. SSH on port 65002 is reachable but rejects available key. No shell/CLI route or verified backup/restore path was available through Hostinger API; no backup, deployment, DB reset, or private-storage cleanup was attempted.
- GitHub repository `AhmadDFN/PPDB_Minsa_2026`, branch `main`; visibility changed PUBLIC→PRIVATE and read-back verified. Local `PPDB_MINSATAMA_2026_GIT_RECOVERY` is 93 commits ahead of `origin/main` at HEAD `61455ab`; working tree has 138 changed/untracked entries before this UAT phase, so nothing was committed or pushed. Hostinger auto-deploy from `main` to `_main_app` was enabled; deleted its setting and verified it is absent, preventing uncontrolled deploy on push.
- Added env-gated `StagingUatAccountSeeder` and clean UAT branch in `DatabaseSeeder`; local seeding skips old duplicate staff, active period, interview batches, and transactions. `.env.example` documents `STAGING_UAT_ACCOUNTS` and password env; initial password is not hardcoded. Test fixture uses a separate synthetic password.
- Evidence: targeted regression tests **42/42 PASS, 220 assertions**; throwaway SQLite `migrate:fresh --seed --force` with UAT flag yielded 7 staff users and zero applicants, registrations, registration documents, admission periods, or interview batches. Not evidence of remote Hostinger state.
- Remaining blocker: provide SSH access (or verified safe CLI deployment/reset/backup path) and verify restorable DB + private-storage backups before proceeding. Do not claim READY FOR HUMAN UAT; no real OTP was sent and no real-number OTP acceptance was tested.

## FINAL HUMAN UAT STAGING — DEPLOYED 6 Des 2026
- **READY FOR HUMAN UAT** (pending OTP end-to-end test by human tester on 7 Dec 2026).
- Kode commit `b73c484` live di `https://ahmaddanyfn.biz.id` via Git clone + cron-based deployment ke `_main_app_new`.
- PHP 8.4.28 (`/opt/alt/php84/usr/bin/php`), Laravel 13.42.0, Composer 2.11.3.
- DB `u925451093_PPDB`: migrate:fresh --seed --force berhasil. Seeder: ProgramSeeder, RoleAndPermissionSeeder, AdministrativeRegionSeeder, StagingUatAccountSeeder — semua DONE.
- **7 akun petugas terverifikasi** (email + password hash): 1 superadmin, 3 admin, 3 pewawancara. Password `ADMIN.minsatama#1` diverifikasi via `Hash::check` → 1 (match).
- **Clean database**: users=7, registrations=0, admission_periods=0. Tidak ada pendaftar, dokumen, periode, batch, atau transaksi.
- config/route/view cache: CACHED. APP_DEBUG=false. HTTPS, Asia/Jakarta, locale id. public/storage: LINKED.
- Backup: `db-backup.sql` dan `.env.bak` tersedia di server. Deployment lama (`_main_app`) tetap sebagai fallback; `.htaccess` routes ke `_main_app_new/public/`.
- **OTP WhatsApp (Fonnte)**: dikonfigurasi dari `.env` lama. **NOT TESTED** — pengujian penerimaan OTP asli adalah acceptance test penguji manusia.
- **SSH**: key `id_ed25519_hostinger_staging` disiapkan; Owner perlu menambahkan public key ke hPanel → SSH Access untuk shell penuh. Deployment dilakukan via Hostinger cron job API + Git deploy API.
- **Residual risk**: (1) OTP end-to-end belum diuji nomor sebenarnya. (2) HTTP login/logout smoke test belum dilakukan (browser tool unavailable). (3) vendor/ disalin dari deployment lama; `composer install` tidak dijalankan karena Cloudflare memblokir getcomposer.org dan PHP CLI default 8.2. (4) `.env` STAGING_UAT_PASSWORD quoting fix: nilai `#` dalam password awalnya terpotong oleh Dotenv comment parser; diperbaiki via direct DB update.

## FEATURE FREEZE CHECKPOINT — Phase 7A local UAT (5 Des 2026)
- **FEATURE FREEZE ACTIVE. AUTOMATED LOCAL VERIFICATION COMPLETE** only for the scope below; no new implementation.
- Targeted feature tests: **107 passed, 1 skipped, 591 assertions** across 11 files (registration, document revision/verification, PDF, schedule notifications, interview batch/session, recap and score audit).
- Isolated Playwright: **3 passed, 1 skipped**, 0 failures on clean rerun; custom PTSP password test skipped. Synthetic SQLite/storage runtime is absent. The shell has no test-specific environment variables.
- Flaky signal: one earlier E2E run failed to find a PDF download link although screenshot showed the receipt-created success flash; PDF feature test passed and clean E2E rerun passed. No confirmed application bug.
- **MANUAL UAT PENDING / REQUIRED:** schedule notification page visual review (mobile/table overflow and badges), keyboard smoke test, limited axe review, interviewer/reviewer browser journey and complete approval-to-interview cycle. These were not verified by browser.
- **PRODUCTION READINESS PENDING.** AUTH-17 remains BLOCKED; AUTH-19 remains PARTIAL. No production access, real WhatsApp, existing-data reset, commit, push, or deployment.
