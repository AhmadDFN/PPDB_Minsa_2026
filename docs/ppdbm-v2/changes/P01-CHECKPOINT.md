# P01-CHECKPOINT — PPDBM v2.0 POC Inertia/Svelte Alamat

Status final P01. Lihat juga `P01-REPORT.md` untuk verdict dan evidence AC01–AC09.

## Status

- **Branch/worktree:** `v2/inertia-svelte-poc` di `D:/Min 1 Kota Madiun/Program/ppdbm-v2-inertia-poc`, HEAD `7df2de0` (baseline). Dirty (9 tracked + 13 untracked, semua milik P01 + artefak P00).
- **Dependency:** `inertiajs/inertia-laravel ^3.8` (composer, 0 advisories); `@inertiajs/svelte ^3.11.0`, `svelte ^5.60.0`, `@sveltejs/vite-plugin-svelte ^7.3.0`, `typescript ~5.9.3`, `svelte-check ^4.7.0` (npm, 0 vuln). Tanpa `--force`/`--legacy-peer-deps`.

## Hasil verifikasi aktual (final)

| Gate | Hasil | Bukti |
|---|---|---|
| `npm run build` | PASS | `inertia-app-BXnBPz1O.js` 174.34 kB (gzip 56.42 kB); entri existing `app.js`/`landing.js` tetap; manifest utuh. |
| `svelte-check` | PASS | 0 errors, 15 warnings (kosmetik, non-blokir). |
| `pint --test` (P01 files) | PASS | Setelah auto-fix `ordered_imports` di `routes/web.php` + `AddressPocTest.php`. File pre-existing `StagingUatAccountSeeder.php` di luar scope. |
| `git diff --check` | OK | — |
| `composer.bat audit` | 0 advisories | — |
| `npm audit` | 0 vulnerabilities | — |
| `php artisan route:list` | PASS | GET/POST `pendaftar/alamat-v2` → `AddressPocController@edit/@store`, nama route `applicant.address_v2.edit/update`. |
| `AddressPocTest.php` | **5/5 PASS** (16 assertions) | Root cause 2 kegagalan diperbaiki: assertion diperkuat ke `data-page` component + region chain 4 level via `AdministrativeRegion::create`. Tanpa melemahkan assertion. |
| Regression (Applicant+Auth) | **221/223 PASS**, 1 FAIL pre-existing, 1 skip | FAIL: `ApplicantRegistrationTest::test_gateway_timeout...` — string mismatch OTP message, bukan area P01 (auth/OTP), pre-existing. |
| Security review | **PASS-with-notes** | `GLM-5.3 Flash`: 1 MED + 3 LOW (0 HIGH). Fixed: HTTP `Cache-Control: no-store` (F1), `throttle:60,1` pada `/pendaftar/wilayah` (F3), `Inertia::render('Applicant/Address')` (F4). F2 (prefill address milik sendiri) didokumentasikan. Re-test 5/5 PASS. |

## File yang berubah

**Tracked (9, +466/-8):** `composer.json`, `composer.lock`, `package.json`, `package-lock.json`, `config/ppdb.php`, `routes/web.php`, `vite.config.js`, `public/build/manifest.json`, `public/build/assets/app-49w2uuU0.css` (hapus hash lama).

**Untracked (13):**
- Backend: `app/Http/Controllers/Applicant/AddressPocController.php`, `app/Http/Middleware/{HandleInertiaRequests,EnsureInertiaPocEnabled}.php`
- Frontend: `resources/views/app-inertia.blade.php`, `resources/js/{inertia-app.ts,app.d.ts}`, `resources/js/Pages/Applicant/Address.svelte`, `tsconfig.json`
- Test: `tests/Feature/Applicant/AddressPocTest.php`
- Build: `public/build/assets/{app-Dl213KEC.css,inertia-app-BXnBPz1O.js}`
- OpenSpec: `openspec/changes/poc-inertia-svelte-address/{proposal,design,tasks}.md` + `specs/registration-address/spec.md`
- Docs: `docs/ppdbm-v2/{AGENT-HANDOFF,OPEN-ITEMS}.md`, `docs/ppdbm-v2/changes/{P00-AUDIT,P01-PLAN,P01-CHECKPOINT,P01-REPORT}.md`

## Yang belum diuji

1. **Browser E2E (AC06):** submit normal + CSRF browser nyata + responsif 390px/768px/desktop + navigasi Inertia–Blade. Tidak dijalankan karena memerlukan `.env` + DB persistent + seeded applicant (constraint: jangan tulis `.env`). Feature test sudah cover HTTP-level parity (render, redirect, save, validation, guest, flag on/off).
2. **CSRF browser nyata (AC04):** Laravel feature test mematikan CSRF; butuh browser E2E untuk verifikasi penuh.

## Routing ledger

- Main: `hermes-core` (128K context — tidak diubah).
- Child 1 (tes fix): `fe-lapis2-logic` → 5/5 PASS.
- Child 2 (security review): `glm-specialist` (`GLM-5.3 Flash`) → `PASS-with-notes` (F1/F3/F4 fixed, F2 documented).
- Biaya kumulatif: UNKNOWN.

## Next action

Minta approval Owner untuk commit/push ke `v2/inertia-svelte-poc` (2 commit: P00 docs + P01 implementasi). STOP sebelum P02/merge/deploy.
