# Change: POC Inertia + Svelte 5 + TypeScript — Halaman Alamat Domisili

## Why
Roadmap P01 (specs/IMPLEMENTATION-ROADMAP.md) menetapkan POC strangler-fig: satu halaman
alamat pendaftaran dirender Inertia + Svelte 5 + TypeScript, sementara Blade tetap default
untuk seluruh halaman lain. Tujuannya membuktikan koeksisensi, keamanan props, dan parity
data sebelum keputusan migrasi lebih luas (P02).

## What Changes
- Route POC terisolasi: `GET /pendaftaran/alamat-v2` (render) dan
  `POST /pendaftaran/alamat-v2` (simpan), name `applicant.address_v2.*`, di belakang
  middleware identik dengan route Blade (`auth`, `active`, `applicant`,
  `ensure.password.not.temporary`) plus flag `ppdb.features.inertia_poc_address` default OFF.
- Controller POC baru `App\Http\Controllers\Applicant\AddressPocController` yang **reuse**
  `SaveApplicantAddressAction` + `UpdateAddressRequest` (business logic tidak diduplikasi).
- Inertia middleware `App\Http\Middleware\HandleInertiaRequests` dengan **shared props
  allowlist eksplisit** (hanya `auth.user` minimal: id + nama; tanpa NIK/KK/email/telepon).
- Root template Inertia `resources/views/app-inertia.blade.php` (terpisah dari Blade layout).
- Entry Vite baru `resources/js/inertia-app.ts` + halaman `resources/js/Pages/Applicant/Address.svelte`
  (Svelte 5 runes + TypeScript), Tanpa mengubah `resources/js/app.js` Blade existing.
- Dependensi baru (devDeps + 1 prod package): `inertiajs/inertia-laravel`,
  `@inertiajs/svelte`, `svelte`, `@sveltejs/vite-plugin-svelte`, `typescript@~5.9`,
  `svelte-check`. Tanpa Vue/React/shadcn-svelte/SSR.
- OpenSpec change + task breakdown + acceptance criteria + rollback.

## Impact
- Affected specs: `specs/registration-address/spec.md` (baru, scope POC v2)
- Affected code:
  - `app/Http/Middleware/HandleInertiaRequests.php` (baru)
  - `app/Http/Controllers/Applicant/AddressPocController.php` (baru)
  - `resources/views/app-inertia.blade.php` (baru)
  - `resources/js/inertia-app.ts` (baru)
  - `resources/js/Pages/Applicant/Address.svelte` (baru)
  - `resources/js/app.d.ts`, `tsconfig.json`, `resources/js/ssr.d.ts` (baru, konfig)
  - `vite.config.js` (tambah plugin svelte + input inertia)
  - `routes/web.php` (grup kecil flag-gated)
  - `config/ppdb.php` (flag default OFF)
  - `package.json`, `composer.json`, lockfiles
- NOT touched: migration, seeder, landing, FAQ, dashboard, Blade `address.blade.php`,
  route `/alamat` existing, OTP/password/PTSP/permission existing.
