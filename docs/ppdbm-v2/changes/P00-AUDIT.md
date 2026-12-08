# P00 — Audit baseline dan Gap Analysis (read-only)
Goal: menentukan fakta implementasi, reuse, risiko, konflik, dan kelayakan P01. Tidak mengubah kode atau dependency. Tidak membaca secret/DB live/data asli. Tidak menjalankan external WA, destructive migrations, reset, deployment, commit atau push. Tes hanya bila lingkungan isolated dan aman; bila belum tersedia, BLOCKED, jelaskan.

1. Identifikasi repo/branch/HEAD, git status tanpa merusak working tree. Baca AGENTS.md lalu docs/00-INDEX.md, hanya dokumen relevan. Jangan batch-read arsip.
2. Rekonsiliasi Q01–Q47 + addendum dengan PRD/AUTH v2 dan source, rules/schema/routes/validation/permissions/Actions/Services/tests. Jangan menganggap nama file atau status docs sebagai bukti perilaku. Gunakan metadata source, synthetic tests, minimal context. Prioritaskan konflik OPEN-ITEMS.
3. Mapping `data/form-fields.json` setiap source field/derived/addendum ke model/table/column/form validation/export/PDF/seed; tandai absent/duplicate/deprecated. Mapping semua pilihan master data dan dokumen ke seeder existing, check idempotence. Jangan isi dataset manual.
4. Audit frontend: routes/views/layout/JS dependencies, Form Requests and Actions reuse, Vite/Tailwind/Node/PHP lockfile compatibility, Inertia coexistence, Inertia props PII boundary, hosting build assets. Inventaris test assumptions (assertView vs Inertia). Kandidat POC alamat, rollback Blade. Cari library existing before add.
5. Audit bug prioritas: OTP/resume/consent, >5MB upload, PDF/layout/barcode, interview role visibility, form UX, age, queue concurrency. Gunakan log/bukti yang sah; kalau tidak ada, UNVERIFIED. Audit requirements bukan izin menjalankan live tests.
6. Rekomendasikan phase dependency and work packages, budget model/actual combo, test strategy and exact gate. P01 approval separate. Tidak mengulang brainstorming Q1–Q47. Material open item only.

## Output format
- Baseline: commit, branch, dirty state, runtime/lockfile versions, environment, source files, existing tests, constraints.
- Gap matrix: `Q/AC | expected | current evidence file:line | status EXISTING/PARTIAL/BUG/ENHANCEMENT/NEW/CONFLICT/DEPRECATED/UNVERIFIED | risk | WP | required tests`.
- Field mapping: `source id | current DB | current UI/request | export | seed/group | status | action`.
- Seed coverage: `group | expected options | existing | missing/extra | history risk | action`.
- POC plan: scope, dependency/version choices, test evidence, staging asset build plan, data minimization, parity & rollback, cost benchmark, GO/NO-GO criteria.
- Blockers/conflicts; exact next action; no fake PASS. Prefer concise evidence-linked Markdown and JSON/CSV traceability. Store in separate audit artifact or proposed docs location only with authorization; do not silently alter repo.
