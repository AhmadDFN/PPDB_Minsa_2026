# AI Rules — PPDBM

## Read order and scope
- Read this file, then `docs/00-INDEX.md`; open the smallest relevant source afterward. Never batch-read all of `docs/`.
- For PPDBM v2 work, **read `docs/ppdbm-v2/AGENT-HANDOFF.md` and `docs/ppdbm-v2/README.md` before planning or coding**. Follow their links to active Q/AC, OPEN-ITEMS, roadmap and data contracts; full v2 onboarding may read all 12 design files. This is an explicit exception to the narrow-read rule for active v2 documents only; archive and sensitive-data restrictions still apply.
- Do not run historical P00 prompts or legacy active-task snapshots automatically. Follow latest Owner scope; ChatGPT handles feasible work directly, delegate only when necessary. Approval gates remain unchanged.
- **Never read, search, summarize, or cite `docs/tasks/archive/`.**
- Keep five core docs ≤150 lines; this file <80 lines. Work only within explicitly approved scope; stop when that scope is complete.
- `docs/PROJECT_STATUS.md` is the single source of implementation status/evidence. Specs and plans describe policy/intent, not proof.

## Work method
- Use relevant, available skills; do not install skills/tools without approval. For new behavior: brainstorm/confirm scope, then write and approve an implementation plan before coding.
- Before implementation, inspect current code, tests, git status/diff, affected routes/data flow; reuse existing components and patterns; avoid duplicate abstractions or logic.
- Verify schema, constraints, route names, request parameters, model relations, permissions, and call sites in source before relying on them.
- Behavior changes: TDD (specific failing regression test → minimal fix → green test). Failures: systematic-debugging; reproduce and find root cause before fixing.
- Before completion, verify every acceptance item using fresh output. Report exact scope, counts, skipped tests, blocked gates, and limits; never claim PASS without evidence.

## Architecture/security invariants
- Laravel/Blade + Tailwind v4 + Vanilla JS/Vite. No SPA/framework or new dependency without Owner approval. Thin controllers; Actions/Services for business logic; Form Requests for validation with Indonesian messages.
- Security configuration fails closed. External providers need timeout handling and graceful degradation; tests mock external messaging and use synthetic data.
- Preserve NIK/OTP/password/token secrecy; never expose credentials or real applicant PII in chat, docs, logs, tests, or responses.
- Keep FK/unique integrity. Migrations additive/backward-compatible; never run destructive migration/reset on existing/staging/production DB. AUTH-17 reset needs separate approval.

## Product/UI boundaries
- AUTH v2 spec is authority for AUTH-01–19; do not reinstate superseded password-first-change or optional-WA-OTP rules. Preserve unresolved decisions as open.
- Preserve the landing FAQ verbatim unless explicitly requested. Keep landing, applicant, admin, superadmin layouts separate; do not remove legacy code until PTSP/valid paths are audited.

## Approvals and delivery
- No commit, push, deployment, production access, shared/existing DB reset, secret change, real external message, installation, or new business rule without explicit Owner approval.
- After code changes, run: `php artisan test` (full), `vendor/bin/pint --test`, `npm run build`, `composer audit`, `npm audit`, `git diff --check`, plus relevant targeted/E2E/security/accessibility/database tests. If unavailable, record **BLOCKED** and evidence.
- Docs-only changes that do not affect app behavior do not require the full application suite; verify line limits, links, policy consistency, FAQ integrity when relevant, and `git diff --check`.
- Update relevant active docs after approved code phases; keep bullets/tables compact. Do not duplicate status counts outside `PROJECT_STATUS.md`.
