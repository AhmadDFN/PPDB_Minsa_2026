# Domain Rules

> Approved policy summary. Implementation status is tracked only in `PROJECT_STATUS.md`; detail: `tasks/01-prd-dan-alur-terbaru.md` and AUTH v2 spec.

## Global conventions
- UI and user-facing messages: Bahasa Indonesia. Application timezone: `Asia/Jakarta` (WIB). PTSP service: hari kerja, 07.00–15.00 WIB.
- A guardian phone number may serve siblings; one NIK maps to one account.
- Age is calculated at runtime from the active period `age_reference_date`; do not persist age or auto-disqualify based only on age.

## Scope & roles
- Covers registration through interview: document review, numbering and scheduling. Excludes selection/ranking, admission/rejection, re-registration and system-enforced registration quotas.
- States: `DRAFT` → `SUBMITTED`; submit atomic/idempotent. Approval is separate metadata, not a third state.
- Applicant owns their account; staff roles are permission-bound; interviewers limited to assigned stage.

## Registration lifecycle
1. Guardian registers with NIK/name/phone and required data agreement; one account per NIK; guardian phone may be shared by siblings.
2. Self-service registration OTP requires WhatsApp (AUTH-01); guardian without WhatsApp uses PTSP (AUTH-16). Consent for other message purposes remains separate.
3. After valid OTP, create the initial password only on first activation (AUTH-02/03); show once and send through regular WhatsApp (AUTH-06). First password change is optional (AUTH-04); remind while initial password remains active (AUTH-05).
4. Lost password: send a new OTP to the registered number; guardian chooses a new password. Do not rotate the initial password by NIK or old activation session; legacy resend must not change it.
5. Phone change: self-service requires re-authentication plus OTP to old and new numbers (AUTH-08); inaccessible old number → identity-checked PTSP (AUTH-09).
6. PTSP may help resend OTP with rate limit (AUTH-10); fallback activation can use QR, link, or manual code (AUTH-11), one authorization, 10-minute TTL, single use (AUTH-12/13), fragment + POST body (AUTH-14). PTSP activation supports automatic or guardian-chosen password (AUTH-15).
7. AUTH-17 reset of old dummy data is blocked until separate owner approval, backup and verification.

## Form, documents & proof
- Guardian completes biodata, address, guardian, education, program choice, required private uploads; max 5 MB per file, stored privately; replacements retain revision history.
- Submit creates `SUBMITTED` and an unnumbered QR receipt. Required documents must be approved before staff approval and number issuance.
- After approval, issue stable yearly global `YYNNNN` across programs (max 9,999/year; e.g. `270001`) and numbered receipt version. Keep internal PK/FK unchanged. Old QR remains a verifiable historical receipt; neither proves acceptance.
- After approval, edits locked except authorized, reasoned, time-limited reopen; number remains stable; replaced files need reapproval.

## Schedule & interview
- Superadmin configures interview batches/ranges; quota derives from range. No schedule is sent automatically during approval or mapping.
- `admin_ppdb` or `superadmin` reviews recipients then explicitly sends schedule/changes; contact non-consenting guardians by phone and record outcome.
- All originals must be checked by staff before interview. Mismatch/revised document holds interview until correction and recheck.
- Interviewers conduct assigned stages and record scores/corrections with audit. System does not decide admission outcome.

## AUTH security decisions
- AUTH-01–19: approved policy source is `superpowers/specs/2026-12-03-auth-security-v2-design.md`; see it for the numbered criteria. Do not duplicate or paraphrase each acceptance criterion here.
- AUTH-18: stable/security-first dependency policy; major upgrades require approval.
- AUTH-19: hybrid test + load test; passing SQLite/unit tests alone is insufficient.
- Approved policy does not establish implementation. Check `PROJECT_STATUS.md`; open/partial acceptance remains open.
