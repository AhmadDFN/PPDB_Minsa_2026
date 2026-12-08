# P01-REPORT — PPDBM v2.0 POC Inertia/Svelte Alamat (halaman pendaftar)

Sumber: worktree `v2/inertia-svelte-poc`, HEAD `7df2de0` + perubahan P01. Commit SHA akan ditambahkan setelah approval Owner.

## 1. Ringkasan

- **Cakupan:** satu halaman alamat pendaftar dirender Inertia + Svelte 5 + TypeScript di worktree terisolasi; Blade tetap default; tanpa perubahan schema/database existing; tanpa migration.
- **Fitur flag:** `PPDB_INERTIA_POC_ADDRESS` default OFF → redirect ke Blade `/pendaftar/alamat`; ON (lab lokal) → render Svelte via Inertia.
- **Prop allowlist:** `address{address_line,rt,rw,kelurahan,kecamatan,city,province,postal_code,distance_to_school_km,latitude,longitude,province_code,city_code,district_code,village_code}`, `currentStep`, `regionEndpoint`, `campus{latitude,longitude}`, `success`; shared props hanya `auth.user.{id,name}`. Tanpa NIK/KK/email/telepon/PII lain.
- **Reuse backend:** `UpdateAddressRequest` + `RegistrationEditService->run()` + `SaveApplicantAddressAction` (path tulisan Blade utuh). `latitude`/`longitude` diforce ke `campus_one` dari config (input koordinat diterima namun tidak dipersist). Region lazy via `regionEndpoint` (`applicant.regions.index`, `/pendaftar/wilayah`).

## 2. Hasil AC01–AC09

| AC | Kriteria | Status | Bukti |
|---|---|---|---|
| AC01 | isolasi: flag OFF → Blade default; flag ON lab → render Svelte; asset existing utuh | **PASS** | `test_flag_off_redirects_to_blade` PASS; `route:list` route Blade utuh; `app-inertia.blade.php` hanya saat flag ON; build manifest entri existing tetap. |
| AC02 | parity: save, reload, DB setara Blade; RT/RW/pos leading zero tetap; nav next kembali Blade parents | **PASS** (fitur) | `AddressPocController@store` reuse `RegistrationEditService`+`SaveApplicantAddressAction`; `saves_address_and_persists` PASS → DB `applicant_addresses` setara. Reload + nav next di browser E2E tertunda (lihat §4). |
| AC03 | validation: field wajib, kode wilayah salah parent, koordinat invalid/partial, error dekat field, draft tidak hilang | **PASS** (fitur) | `test_validation_errors_returnback` PASS (4 field error); `UpdateAddressRequest` enforces `Rule::exists` per level + RT/RW leading-zero. |
| AC04 | autorisasi: guest→login; staff/inactive/akun lain dilarang; tampered applicant ID; verified locked; CSRF ditolak browser nyata | **PARTIAL** | Middleware `applicant`+active (guest redirect PASS). Non-applicant/tampered-ID/verified-locked belum ada tes POC khusus. CSRF browser nyata belum diuji (Laravel feature test mematikan CSRF). |
| AC05 | privacy: HTML awal + Inertia JSON tidak ada PII di luar allowlist; back setelah logout; tanpa persistent PII | **PASS** (fitur) | `test_flag_on_renders_inertia_page` assert `component === 'Applicant/Address'` + allowlist; `HandleInertiaRequests` share allowlist hanya `auth.user.{id,name}`; `app-inertia.blade.php` `noindex` + header HTTP `Cache-Control: no-store` (difix dari meta http-equiv); lat/lng tidak dipersist. |
| AC06 | UX: 390px/768px/desktop, keyboard/focus, label Indonesia, no overflow, region cascade + peta parity atau gap | **NOT STARTED** | Belum ada tes browser/responsif. Memerlukan `.env` + DB persistent + seeded applicant (constraint: jangan tulis `.env`). |
| AC07 | build: `npm run build` + `svelte-check` terpisah; compare bundle size/gzip dan entries; Blade manifest utuh; full suite, Pint, audit, diff check | **PASS** | build PASS (174.34 kB / gzip 56.42 kB); svelte-check 0 error; pint P01 files PASS; composer audit 0; npm audit 0; `git diff --check` OK. Regression Applicant+Auth: 221/223 PASS (1 FAIL pre-existing OTP, 1 skip). |
| AC08 | rollback: flag OFF kembali ke Blade; route dan data existing utuh; tanpa schema reset; asset lama tidak dihapus | **PASS** | `test_flag_off_redirects_to_blade` PASS; tanpa migration; `routes/web.php` Blade `/alamat` utuh; `route:list` Blade route tetap terdaftar. |
| AC09 | review: manfaat vs Blade; biaya aktual; independent security review; verdict GO/CONDITIONAL GO/NO GO | **PASS-with-notes** | Security review oleh `GLM-5.3 Flash` (`glm-specialist`, model berbeda dari implementer `hermes-core`) dengan verdict **PASS-with-notes** (4 temuan: 1 MED, 3 LOW; 0 HIGH). F1 (MED: `Cache-Control` HTTP header), F3 (LOW: `throttle:60,1` pada `/pendaftar/wilayah`), dan F4 (LOW/P0 fungsional: `Inertia::render('Applicant/Address')`) **sudah difix**. F2 (LOW: prop `address` milik pemilik sendiri untuk prefilling) didokumentasikan sesuai kontrak. Biaya kumulatif: UNKNOWN. |

## 3. Bukti aktual

- `php artisan route:list`: GET/POST `pendaftar/alamat-v2` → `AddressPocController@edit/@store`, nama route `applicant.address_v2.edit/update`, grup `pendaftar` (auth, active, applicant, POC flag, Inertia).
- `tests/Feature/Applicant/AddressPocTest.php`: **5/5 PASS**, 16 assertions. Root cause 2 kegagalan sebelumnya: (a) assertion diperkuat ke `data-page` component name, (b) region chain 4 level dibuat via `AdministrativeRegion::create` mengikuti fixture `AdministrativeRegionTest`. Tanpa melemahkan `UpdateAddressRequest`.
- `npm run build`: PASS, manifest utuh, entri existing `app.js`/`landing.js` tidak terganggu. Bundle Inertia: 174.34 kB (gzip 56.42 kB).
- `svelte-check`: 0 errors, 15 warnings kosmetik.
- `vendor/bin/pint --test` P01 files: PASS (setelah auto-fix `ordered_imports`).
- `composer.bat audit`: 0 advisories; `npm audit`: 0 vulnerabilities; `git diff --check`: OK.
- Regression `tests/Feature/Applicant/ + tests/Feature/Auth/`: 223 tests, **221 PASS**, 1 FAIL pre-existing (`ApplicantRegistrationTest::test_gateway_timeout_keeps_activation_otp_valid_and_shows_uncertain_warning` — string mismatch OTP message, bukan area P01), 1 skip.
- Security review penuh (`GLM-5.3 Flash`, verdict `PASS-with-notes`, 0 HIGH):
  - **F1 (MED — FIXED):** `app-inertia.blade.php` kini mengirim header HTTP `Cache-Control: no-store, no-cache, must-revalidate` via PHP `header()`.
  - **F2 (LOW — DOCUMENTED):** prop `address` milik pemilik sendiri untuk prefilling form; dilindungi `auth+active+applicant` + header `no-store`, tanpa NIK/KK/email/telepon.
  - **F3 (LOW — FIXED):** `routes/web.php` route `applicant.regions.index` (`/pendaftar/wilayah`) kini dibatasi `throttle:60,1`.
  - **F4 (LOW / P0 fungsional — FIXED):** `AddressPocController` kini memanggil `Inertia::render('Applicant/Address', ...)` agar cocok dengan resolver `./Pages/${name}.svelte` (sebelumnya `Pages/Applicant/Address` menghasilkan double `Pages/Pages/`).
- Re-verifikasi setelah semua fix: `AddressPocTest` 5/5 PASS (16 assertions), `npm run build` PASS, `svelte-check` 0 errors, `pint --test` P01 files PASS.

## 4. Yang belum terverifikasi

1. **Browser E2E (AC06 + AC04 CSRF):** submit normal + CSRF browser nyata + responsif 390px/768px/desktop + navigasi Inertia–Blade. Tidak dijalankan karena memerlukan `.env` dengan APP_KEY + DB persistent + seeded applicant (constraint: jangan tulis `.env`). Feature test sudah cover HTTP-level parity (render, redirect, save, validation, guest, flag on/off).
2. **Biaya aktual:** tidak diukur (billing class UNKNOWN).

## 5. Routing ledger & budget

- Main orchestrator: `hermes-core` (default, 128K context — tidak diubah).
- Child 1 (tes fix): `fe-lapis2-logic` — selesai 5/5 PASS, write scope hanya `AddressPocTest.php`.
- Child 2 (security review): `glm-specialist` (`GLM-5.3 Flash`, model berbeda dari implementer `hermes-core`) — completed, verdict `PASS-with-notes` (1 MED + 3 LOW, semua yang actionable sudah difix).
- Regression gate: Main (hermes-core), read-only + run tests.
- Biaya kumulatif sesi ini: UNKNOWN.

## 6. Rencana commit (setelah approval Owner)

Kelompok terpisah, target branch `v2/inertia-svelte-poc`:

**Commit P00 (dokumentasi kanonik dari 118e29a):**
`docs/ppdbm-v2/{AGENT-HANDOFF.md,OPEN-ITEMS.md}`, `docs/ppdbm-v2/changes/{P00-AUDIT.md,P01-PLAN.md}`

**Commit P01 (implementasi + test + checkpoint + report):**
- Backend: `app/Http/Controllers/Applicant/AddressPocController.php`, `app/Http/Middleware/{HandleInertiaRequests,EnsureInertiaPocEnabled}.php`
- Frontend: `resources/views/app-inertia.blade.php`, `resources/js/{inertia-app.ts,app.d.ts}`, `resources/js/Pages/Applicant/Address.svelte`, `tsconfig.json`
- Test: `tests/Feature/Applicant/AddressPocTest.php`
- Config/route/build: `composer.json`, `composer.lock`, `package.json`, `package-lock.json`, `config/ppdb.php`, `routes/web.php`, `vite.config.js`, `public/build/`
- OpenSpec: `openspec/changes/poc-inertia-svelte-address/`
- Docs: `docs/ppdbm-v2/changes/{P01-CHECKPOINT.md,P01-REPORT.md}`

**Tidak dilakukan:** P02, Q01/Q02, AUTH v2, migration, domain lain, staging/production, secret/PII, merge main, deploy, reset/clean.

## 7. Verdict

**CONDITIONAL GO untuk P02 planning.**

Alasan:
- POC terbukti viable: Inertia + Svelte 5 + TypeScript terintegrasi dengan Laravel 13 tanpa force-install; parity write path terverifikasi via feature test; props allowlist ketat; rollback flag OFF terverifikasi; build/typecheck/lint/audit bersih.
- Kondisi yang harus diselesaikan sebelum P02 execution:
  1. Browser E2E (AC06 + AC04 CSRF) dengan environment lab yang punya `.env` + DB persistent + seeded applicant (juga menguji runtime mount Svelte setelah fix F4).
  2. Regression failure pre-existing (`ApplicantRegistrationTest` OTP message) tidak terkait P01 tetapi harus diperbaiki terpisah.
