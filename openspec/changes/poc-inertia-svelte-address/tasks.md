# Tasks: POC Inertia Svelte Address

## 1. Dependency & Konfigurasi
- [x] 1.1 Preflight metadata: `@inertiajs/svelte@3.11.0` (peer svelte ^5, echo optional),
      `@sveltejs/vite-plugin-svelte@7.3.3` (peer vite ^8), `svelte-check@4.7.9`
      (peer typescript ^5/^6 → pilih ~5.9.3), composer dry-run `inertiajs/inertia-laravel ^3.8`.
- [x] 1.2 `composer require inertiajs/inertia-laravel` (v3.8.x).
- [x] 1.3 `npm i -D @inertiajs/svelte svelte @sveltejs/vite-plugin-svelte typescript@~5.9 svelte-check`.
- [x] 1.4 Flag `ppdb.features.inertia_poc_address` default `false` di `config/ppdb.php`.

## 2. OpenSpec
- [x] 2.1 proposal.md, design.md, spec delta, tasks.md (file ini).

## 3. Backend
- [x] 3.1 `HandleInertiaRequests` middleware (shared props allowlist) + registrasi web group.
- [x] 3.2 `AddressPocController` (edit/store, reuse Action + FormRequest + RegistrationEditService).
- [x] 3.3 Route grup flag-gated `/pendaftaran/alamat-v2`.
- [x] 3.4 Root view `app-inertia.blade.php`.

## 4. Frontend
- [x] 4.1 `vite.config.js`: plugin svelte + input `resources/js/inertia-app.ts`.
- [x] 4.2 `resources/js/inertia-app.ts` (createInertiaApp, resolve Pages).
- [x] 4.3 `resources/js/Pages/Applicant/Address.svelte` (Svelte 5 runes + TS, form Inertia).
- [x] 4.4 `tsconfig.json`, `resources/js/app.d.ts`.
- [x] 4.5 `svelte-check` script di package.json.

## 5. Test & Gates
- [ ] 5.1 Feature test POC: flag OFF redirect, flag ON render, guest redirect,
      non-applicant 403, props allowlist, parity Blade vs v2, validasi error tampil.
- [ ] 5.2 `php artisan test` existing suite tetap PASS.
- [ ] 5.3 `npm run build` PASS; `svelte-check` PASS.
- [ ] 5.4 Verifikasi browser (desktop + mobile viewport) + bukti screenshot.
- [ ] 5.5 Bundle size delta diukur.

## 6. Rollback
- [x] 6.1 Rollback = flag OFF (default) atau hapus grup route; tidak ada DB change.
