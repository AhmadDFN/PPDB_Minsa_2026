# PPDBM Docs — Index

> Read this index first. Open only the row needed; never batch-read `docs/`.

## Core (compact)
| File | One-line purpose | Authority / use |
| --- | --- | --- |
| [`01-ARCHITECTURE.md`](01-ARCHITECTURE.md) | Stack, layers, data groups, roles, authentication/security boundaries. | Architecture summary; verify code/migrations for actual behavior. |
| [`02-UI-SYSTEM.md`](02-UI-SYSTEM.md) | Brand tokens, typography, responsive, motion, accessibility rules. | Source: `resources/css/app.css`, landing JS, relevant Blade/layout. |
| [`03-DOMAIN-RULES.md`](03-DOMAIN-RULES.md) | Registration, document, number, PTSP, auth and interview policy map. | Approved policy summary; detailed sources linked inside. |
| [`tasks/ACTIVE-TASK.md`](tasks/ACTIVE-TASK.md) | Only the active work item, blockers, and next verification. | Current work pointer, not proof of completion. |

## PPDBM v2.0 (active planning)
| File | Purpose | Boundary |
| --- | --- | --- |
| [`ppdbm-v2/AGENT-HANDOFF.md`](ppdbm-v2/AGENT-HANDOFF.md) | **Required reading for v2 agents**: coordination, scope, source corrections, next action. | Not permission to code or proof of runtime PASS. |
| [`ppdbm-v2/README.md`](ppdbm-v2/README.md) | Index to all 12 v2 design files. | Read relevant specs/registries; full onboarding permitted. |

## Detailed active references
| File | One-line purpose | Boundary |
| --- | --- | --- |
| [`PROJECT_STATUS.md`](PROJECT_STATUS.md) | Implementation status, test evidence, known gaps and environment limits. | Single status source; historical sections are snapshots, not current truth. |
| [`tasks/01-prd-dan-alur-terbaru.md`](tasks/01-prd-dan-alur-terbaru.md) | Detailed approved business rules and acceptance flows. | Policy; superseded rules are marked in source. |
| [`superpowers/specs/2026-12-03-auth-security-v2-design.md`](superpowers/specs/2026-12-03-auth-security-v2-design.md) | Owner-approved AUTH-01–19 decisions. | Auth policy; implementation remains separately verified. |
| [`tasks/02-arsitektur-dan-audit.md`](tasks/02-arsitektur-dan-audit.md) | Detailed system/data design and audit findings. | Mixed actual/proposed; use status for current implementation. |
| [`tasks/03-refactoring-plan.md`](tasks/03-refactoring-plan.md) | Detailed work-package checklist and acceptance evidence. | Plan/checklist only; checkbox/file existence is not proof. |
| [`OPERATIONS.md`](OPERATIONS.md) | Local/test/hosting operation and release boundaries. | Never infer authorization from procedures. |
| [`README.md`](README.md) (root) | Setup, commands, project overview. | Use only for setup or repository onboarding. |
| [`manual-book/00-alur-sistem-dan-peran.md`](manual-book/00-alur-sistem-dan-peran.md) | User-facing system stages and roles. | Manual, not implementation evidence. |
| [`manual-book/01-panduan-pendaftar.md`](manual-book/01-panduan-pendaftar.md) | Applicant instructions. | Check policy and status before publishing claims. |
| [`manual-book/02-panduan-admin.md`](manual-book/02-panduan-admin.md) | Admin instructions. | Check current UI/status before relying on steps. |
| [`manual-book/03-panduan-superadmin.md`](manual-book/03-panduan-superadmin.md) | Superadmin instructions. | Check current UI/status before relying on steps. |

## Proposals / non-authoritative
| File | One-line purpose | Boundary |
| --- | --- | --- |
| [`drafts/2026-12-04-auth-v2-closure-owner-proposal.md`](drafts/2026-12-04-auth-v2-closure-owner-proposal.md) | Owner proposal for test-infrastructure and closure decisions. | Not installation approval. |
| [`drafts/2026-12-03-konfirmasi-admin-dan-keputusan-terbuka.md`](drafts/2026-12-03-konfirmasi-admin-dan-keputusan-terbuka.md) | Open admin decisions and questions. | Draft; do not treat unanswered items as policy. |
| [`superpowers/plans/2026-12-03-auth-security-v2.md`](superpowers/plans/2026-12-03-auth-security-v2.md) | AUTH v2 implementation plan and matrix. | Plan/evidence pointers; reconcile against status. |
| [`superpowers/plans/2026-11-29-pdf-submission-receipt-and-error-sanitization.md`](superpowers/plans/2026-11-29-pdf-submission-receipt-and-error-sanitization.md) | Old PDF receipt/error-sanitization plan retained for traceability. | Checklist is stale/incomplete; not active task or current evidence. |

## Historical material
- Retired reports and superseded proposals are in `tasks/archive/`; do not read unless owner names a file for recovery.
- Archive inventory metadata: [`ARCHIVE-INDEX.md`](ARCHIVE-INDEX.md); archive contents remain prohibited to AI readers.
- Never use an archived count or recommendation as current status.
