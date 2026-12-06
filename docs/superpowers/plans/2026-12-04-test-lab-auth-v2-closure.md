# PPDBM Test Lab & AUTH v2 Closure Plan

> Owner approved LAB-01..05. Execution is local-only; no commit/push/deploy, existing DB reset, production, Docker/WSL, PHP runtime install, or major dependency upgrade.

## Goal
Provision isolated MariaDB test DB, run existing MySQL tests, add only evidence-backed AUTH coverage, then complete local Playwright/axe/k6 verification and reconcile status.

## Plan
1. **Preflight:** verify branch/HEAD/worktree, PHP/Node/Composer/Laravel/extensions, CPU/RAM/disk, ports, test DB config and existing MySQL tests. Preserve all dirty files.
2. **Lab:** use official MariaDB 10.11 LTS ZIP outside repo; verify SHA-256; standalone datadir/config on loopback only; no Windows service. Create disposable allowlisted test DB(s) and least-privilege user. Verify server identity, bind, port, path, grants, engine, charset and effective Laravel connection before migrations.
3. **DB tests:** run all existing MySQL schema/registration/communication tests; capture actual method names and results. Diagnose failures without weakening assertions. Add AUTH concurrency tests only when source audit identifies a gap and separate transactions can prove concurrency.
4. **Browser dependencies:** add pinned `@axe-core/playwright` only to `tests/e2e`; preserve existing Playwright installation. Extend existing isolated runner, mocked messaging and synthetic fixtures. Audit only scoped pages; preserve FAQ/landing.
5. **Load:** use k6 only against verified local test server. Set thresholds and stop conditions before progressive smoke→baseline load. No public/production requests.
6. **AUTH audit:** compare AUTH-01..19 against source/tests and existing work packages; implement remaining authorized gaps with approved plan + TDD. AUTH-17 existing-data reset stays blocked.
7. **Closure:** run available quality gates, review the full diff, conduct independent review if tool permits, reconcile one status source, stop local processes and verify cleanup. No commit/push/deploy.

## Safety gates
- Abort any test if actual DB name is not explicitly allowlisted or host/port/datadir/bind/user/grants differ.
- Do not use app `.env` credentials; never print credentials or real applicant data.
- Keep database/runtime/logs/screenshots/reports under `%LOCALAPPDATA%\PPDBM-TestLab`; add generated repo outputs to ignore rules.
- k6 installer unexpectedly placed v1.2.3 under `C:\Program Files\k6` despite `--scope user`. Do not use or uninstall until Owner clarifies scope; continue independent tasks.
- `docs/PROJECT_STATUS.md` is the sole implementation-status source; `tasks/03-refactoring-plan.md` remains the canonical work-package checklist.
