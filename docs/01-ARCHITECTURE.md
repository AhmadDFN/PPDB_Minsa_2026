# Architecture

## Stack
- PHP 8.3+, Laravel 13; Blade; Tailwind CSS v4; Vite; vanilla JS.
- GSAP + ScrollTrigger + Lenis only on landing page; honor reduced-motion preference.
- Eloquent; Spatie Laravel Permission (`web` guard); MariaDB/MySQL InnoDB target; SQLite `:memory:` tests.
- WhatsApp gateway: Fonnte adapter. Keep secrets in environment; external sends mocked in tests.

## Application layers
- HTTP routes/controllers → Form Requests → Actions/Services → Eloquent/models → DB.
- Thin controllers; Actions/Services own business workflows. Validate all external input with Form Requests; Indonesian validation messages.
- Fail closed for security configuration; external integrations require timeouts and graceful degradation.
- Preserve PK/FK, foreign-key and unique-constraint integrity; explicit short index names for MariaDB compatibility.
- Thin controllers; business workflows in Actions/Services. UI in Blade/components/layouts; assets in `resources/css`, `resources/js`.
- Auth routes: `routes/auth.php`; application routes: `routes/web.php`.
- Main layout classes: applicant / admin / superadmin; do not reuse landing UI as portal UI.

## Data groups (migration-backed)
| Group | Principal tables | Purpose |
| --- | --- | --- |
| Framework | `users`, `cache`, `jobs`, `failed_jobs` | Identity, cache and queue. |
| Authorization | `roles`, `permissions`, pivots | Roles and permissions; `web` guard. |
| Admission setup | `admission_periods`, `programs`, `admission_period_programs` | Periods/programs and configuration. |
| Applicant | `applicants`, `applicant_addresses`, `applicant_guardians`, `applicant_educations` | PII and applicant profile. |
| Registration | `registrations`, `registration_sequences`, `yearly_registration_sequences`, `registration_logs`, `registration_reopen_windows` | Status, numbering, history, controlled reopen. |
| Documents | `document_requirements`, `registration_documents`, `registration_document_revisions`, `registration_pdf_versions` | Private uploads, revisions and generated PDFs. |
| Auth/security | `user_otp_tokens`, `communication_consents`, `applicant_phone_change_logs`, `ptsp_activation_tokens` | OTP, consent, audited phone change, PTSP activation. |
| Communication | `communication_channels`, credentials/settings/audit, templates | Provider configuration and audit; do not persist plaintext secrets. |
| Interview | `interview_batches`, stages, criteria, sessions, scores | Batch, interview stages and scoring; no selection decision. |

Schema source: `database/migrations/`; table names above are a map, not a substitute for migration inspection. Do not assume proposal tables exist.

## Roles
| Role | Scope |
| --- | --- |
| `applicant` | Own account and registration only; no staff role or `/admin/*`. |
| `admin_ppdb` | Operational PPDB staff, limited by explicit permission. |
| `superadmin` | Administrative configuration and all seeded permissions. |
| `interviewer_stage_1` | Interview stage 1 permission. |
| `interviewer_stage_2` | Interview stage 2 permission. |
| `interviewer_stage_3` | Interview stage 3 permission. |

Seeder source: `database/seeders/RoleAndPermissionSeeder.php`. Recheck permission mapping before enforcing a role boundary.

## Authentication & security invariants
- One `users` table, `web` guard; applicant login identifier NIK, staff login email. Reject login when account is inactive/pending activation or suspended; check current middleware/status enum before changing enforcement.
- One NIK ↔ one account; NIK encrypted at rest and lookup via HMAC. Mask on ordinary UI.
- OTP: six digits, HMAC storage/compare, five-minute lifetime, five failed attempts, separate purposes; transaction locking where required.
- Never log/render plaintext NIK, OTP, password, gateway token, or PTSP activation secret.
- PTSP token policy: 10 minutes, one-time across QR/link/manual alternatives; URL fragment then POST body. See AUTH v2 spec.
- Migrations additive and backward-compatible; no destructive migration, `migrate:fresh`, or reset on any existing/staging/production DB. AUTH-17 reset requires separate Owner approval.
- Do not disable FK checks or drop/relax unique constraints without explicit approval.
- No SPA/framework (Inertia, Vue, React, Svelte, Angular, etc.) without Owner approval.
- Do not claim MariaDB concurrency behavior from SQLite tests.
