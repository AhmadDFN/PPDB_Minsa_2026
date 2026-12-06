# Implementation Plan — Authentication & Security v2.0

> **Status note:** The WP/F01–F07 labels below are plan/checkpoint annotations, not current implementation status. Current status and test evidence live only in `docs/PROJECT_STATUS.md`; see it for remaining gates.

> **Status**: Plan/checklist snapshot; current implementation status and evidence: `docs/PROJECT_STATUS.md`
> **Created**: 2026-12-04
> **Authority**: Owner-approved AUTH-01 through AUTH-19
> **Checklist**: docs/tasks/03-refactoring-plan.md (canonical)

## F01-F07 Correction Status

| Finding | Status | Evidence |
|---------|--------|----------|
| F01 WhatsApp mandatory | FIXED | `ApplicantRegisterRequest`: `['required', 'accepted']`; test assertions updated |
| F02 One-time password display | FIXED | `showPasswordDisplay()` + `acknowledgePassword()` + `password-display.blade.php`; encrypted session, `Cache-Control: no-store`, `Referrer-Policy: no-referrer` |
| F03 Resend password policy | FIXED | NIK lookup path removed; session-only; `password_is_initial => true, must_change_password => false` |
| F04 Password lifecycle | FIXED | All 6 call sites updated with `password_is_initial`; dashboard reminder blade added |
| F05 Canonical birth date | FIXED | `generateInitialPassword($nik, $birthDate)` accepts canonical date from Applicant record; throws if no valid date; no silent fallback |
| F06 Implementation plan | CREATED | This file |
| F07 Documentation | IN PROGRESS | Spec, PROJECT_STATUS, tasks/03 to be updated |

## WP Execution Status

### WP-01 — Baseline Audit: PASS
Full codebase audit completed. Existing auth, OTP, password, PTSP, phone change, consent, permission, audit trail mapped.

### WP-02 — Dependency Security Patch: PASS
Laravel v13.42.0 → v13.45.0. Composer audit: 0 advisories. NPM audit: 0 vulnerabilities.

### WP-03 — Registration & OTP: PASS (F01 corrected)
- WhatsApp consent mandatory (AUTH-01)
- OTP with expiry, attempt limit, resend cooldown, rate limiting, hashing, single-use
- Delivery uncertain handling
- Password generated only after OTP verification (AUTH-02)

### WP-04 — Password Generation & Security: PASS (F02, F03, F05 corrected)
- AUTH-03 format: `xxxxpwd[ddmmyyyy]xxxx`, 19 chars, `random_int()`
- Canonical birth_date from Applicant record (F05)
- One-time display page with encrypted session, no-store cache (F02)
- No plaintext in DB, flash, old input, logs
- `password_is_initial` flag on all call sites (F04)

### WP-05 — Password Lifecycle: PASS (F04 corrected)
- `password_is_initial` column + migration
- Set true only on system-generated password
- Set false on user-chosen or reset password
- Dashboard reminder when true (AUTH-05)
- Reminder disappears after password change
- Change optional (AUTH-04)

### WP-06 — Password Recovery: PASS (existing)
- OTP-based reset on registered number
- Token/session invalidation
- No NIK-based password recovery

### WP-07 — Self-Service Phone Change: PASS
AUTH-08 implemented with TDD. Dual OTP (old + new), reauthentication, atomic update, token invalidation, rate limiting, sibling protection. 8 tests, 21 assertions. Controller: `ApplicantPhoneChangeController`, routes: `/pendaftar/ganti-nomor/*`, enum: `OtpPurpose::PHONE_CHANGE_OLD/NEW`.

### WP-08 — PTSP Phone Change: PASS (reviewed)
`ChangeApplicantPhoneAction` reviewed. Permission `verify_applicant_identity`, identity verification, atomic transaction with `lockForUpdate`, OTP invalidation (now includes PHONE_CHANGE_OLD/NEW), audit trail via `ApplicantPhoneChangeLog`. Sibling protection verified.

### WP-09 — PTSP Activation: PARTIAL (existing)
Token issue/redeem, permission, identity verification exist. Admin OTP resend + PTSP fallback for non-WhatsApp wali needs completion.

### WP-10 — PTSP Token Hardening: PARTIAL
Implemented locally: fragment + POST body (no token path/query), local QR generator, manual code sharing one hash-only authorization, 10-minute TTL, single-use/atomic consumption, reissue invalidation, attempt limiting, CSRF, no-store/no-referrer. Targeted tests `PtspActivationTest.php` + `PtspTokenHardeningTest.php`: 18/18 passed, 66 assertions. Log redaction and real-browser QR/link/manual flow still require direct verification.

### WP-11 — PTSP Password Selection: PARTIAL (existing)
Wali can choose password at PTSP form. AUTH-15 automatic option via one-time display needs integration with WP-10.

### WP-12 — UI/UX: NOT STARTED
Redesign auth pages: registration, OTP, password display, login, forgot password, change password, change phone, PTSP activation, PTSP help, dashboard reminder.

### WP-13 — Hybrid Testing: PARTIAL
- SQLite: 466 tests, 450 passed, 16 skipped, 0 failed, 2075 assertions
- MariaDB: BLOCKED — no isolated instance available

### WP-14 — Load Testing: NOT STARTED

### WP-15 — Security Regression: PARTIAL
9 PTSP tests + 9 password generator tests + auth tests. Additional tests needed for WP-07, WP-10.

### WP-16 — Documentation: IN PROGRESS
Spec v2.0 written. Implementation plan (this file) created. Remaining: PROJECT_STATUS, tasks, TODO_ROADMAP, AGENTS.md reconciliation.

### WP-17 — Independent Review: NOT STARTED
Self-review only. No external reviewer available.

### WP-18 — Final Quality Gates: PARTIAL
- `php artisan test`: PASS (466/450/0/16)
- Pint: PASS
- npm build: PASS
- Composer audit: PASS (0 advisories)
- NPM audit: PASS (0 vulnerabilities)
- git diff --check: CLEAN
- Browser E2E: NOT TESTED
- Responsive: NOT TESTED
- Accessibility: NOT TESTED
- MariaDB: BLOCKED
- Load testing: NOT STARTED

## Remaining Work Priority

1. WP-07: Self-service phone change (AUTH-08)
2. WP-10: PTSP token hardening (AUTH-14)
3. WP-12: UI/UX redesign
4. WP-15: Additional security regression tests
5. WP-14: Load testing
6. WP-16: Documentation reconciliation
7. WP-17: Independent review
