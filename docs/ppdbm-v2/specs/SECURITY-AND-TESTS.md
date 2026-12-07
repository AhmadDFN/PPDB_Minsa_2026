# Security, test strategy dan UAT

## Invariants
- Seluruh akses per record/per role di server; no raw model props, no hidden-field security, no trust in client calculations. Explicit allowlist export and API. Prevent mass assignment, IDOR, CSRF, injection, XSS, unsafe file upload, formula injection.
- NIK/KK/phone/identitas anak: minimisasi, masking, enkripsi sesuai existing, private storage; no PII in logs, Git, prompts, screenshots, fixtures. Audit actor/action/time/record surrogate/status; jangan mencatat password, OTP, token atau data sensitif mentah. Retention/access review. Data asli hanya melalui lingkungan berizin; tidak diteruskan ke provider AI.
- OTP rate limit, expiry, single use, abuse controls; activation/recovery transaction and idempotency. Password awal hash only; one-time display with no-store; WA delivery only sesuai consent dan approval policy. Q01 password DOB pattern adalah risiko yang harus direview, bukan otomatis dianggap aman. No reveal existing password. Reconcile Q02 dengan AUTH v2 sebelum coding. Tokens undangan hashed lookup, encrypted reveal only jika disetujui dan authorized, log masked. No technical fallback on policy refusal.
- All writes after submit gated by reopen scope and version; approval/number atomic. Schedule locking/unique constraints with DB engine parity. Audit sensitive actions, reopens, exports, grading final and role change. No actual message to test numbers without approval.
- File type/size server validation, upload path random/private, authorized preview/download, safe filenames, cache-control. Reject executable or spoofed MIME; preserve old docs unless retention approved.

## Test matrix
| Area | Minimum scenarios |
|---|---|
| Auth/PTSP | OTP success/fail/timeout/replay, partial activation resume, duplicate NIK race, recovery, initial rotation and flag, WA consent, PTSP access, phone-change old/new OTP, rate limit |
| Year/master data | Fresh seed complete, rerun twice, preserves custom/disabled, clone config not actual records, old label snapshot, missing region/school dataset, no automatic corruption |
| Family/form | alive/deceased/unknown, partial name, truly unknown father, optional other fields, guardian conditional, copy address confirm, no personal child phone, primary/alternative validity, contact vs login distinction |
| NISN/school/location | checkbox no NISN and proof sync, known school autofill/correction, missing school manual, NPSN unknown, no TK/RA, cascade, invalid coords, Haversine known points, editable postcode |
| Docs/autosave | upload 5MB+ up to cap, MIME mismatch, unauthorized download, conditional recommendation, autosave offline retry, version conflict, stale save after lock |
| Review/queue | warnings vs blockers, consent snapshot/time, double click, queue timestamp after resubmit, two admins lock conflict/expiry, parallel number issuance, reverify retains number |
| Schedule | range/capacity, reserved slot, conflict/override, request pending, publication, no-slot waiting, PDF blocked until ready, program switch and psych eligibility |
| Interview | numeric barcode and manual lookup, assigned stages only, admin no grade/note, draft/final/reopen, totals, Excel import valid subset and final protected |
| Excel/PDF/WA | leading zero/text NIK, formula injection strings, filtered authorized rows/columns, mother fallback with provenance, raw export, one A4 print, QR replaced only as approved, PDF invalidation, WhatsApp dedupe and consent |
| UI/browser | responsive small mobile/desktop, keyboard and focus, clear instruction/state, no overscroll/overflow, upload progress, no hidden errors, session expiry |
| Operations | staged database parity, concurrency under real DB, additive migration/backfill, backup restore, asset build, rollback, CI, user acceptance |

## Evidence per WP
`ID | commit | environment | exact command/test | result/count/skip | artifact path | reviewer | verdict`. Run targeted tests on changes; full `php artisan test`, `vendor/bin/pint --test`, `npm run build`, `composer audit`, `npm audit`, `git diff --check` as existing AGENTS requires; add typecheck, Svelte/Vitest and Playwright where relevant. Record BLOCKED if environment missing. Do not claim PASS for unrun tests. Critical changes require independent actual model review. Human UAT using synthetic users; live OTP/production changes require explicit approval. UAT includes pendaftar, PTSP, superadmin, interviewer scenarios with one test family synthetic per branch. No release without restore evidence and owner signoff.
