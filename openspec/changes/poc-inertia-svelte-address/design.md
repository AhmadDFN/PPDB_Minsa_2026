# Design: POC Inertia Svelte Address

## Context
Repo: Laravel 13 + Blade 90 views + Vite 8 + Tailwind 4 + spatie/laravel-permission.
Baseline 7df2de0. Node v24.18.0, PHP 8.3.31. P00 menutup audit Q01–Q47; Q47 adalah
requirement utama halaman alamat v2. Q29/Q35/Q41 hanya referensi kontrak alamat existing
(alamat domisili + RT/RW + wilayah administratif + jarak kampus) — bukan implementasi
GPS/map/Haversine baru.

## Goals / Non-Goals
- Goals: buktikan render Inertia+Svelte, validasi backend tampil, simpan via Action
  existing, parity data Blade vs Inertia, props allowlist, mobile OK, build+svelte-check
  PASS, rollback tanpa migrasi.
- Non-Goals: mengganti formulir pendaftaran, map/GPS baru, dataset wilayah baru, SSR,
  perubahan permission, commit/push/deploy.

## Decisions
### D1: Strangler, bukan penggantian
Route `/pendaftaran/alamat-v2` terpisah; Blade `/alamat` tetap default dan tetap
berfungsi penuh. Feature flag `ppdb.features.inertia_poc_address` default `false`
(mengembalikan redirect ke route Blade bila OFF). Rollback = set flag OFF / hapus grup
route; tidak ada perubahan DB.

### D2: Reuse total backend
`AddressPocController::edit()` render Inertia; `store()` type-hint
`UpdateAddressRequest` + inject `SaveApplicantAddressAction`, menyalin pola
`RegistrationFormController::updateAddress()` termasuk `RegistrationEditService::run`
(audit/lock edit) tanpa menyalin aturan bisnis. Tidak ada logic duplikat.

### D3: Props allowlist
Shared props (HandleInertiaRequests): hanya `auth: {id, name}`. Page props
`AddressPageProps`: `address` (9 field non-sensitif: address_line, rt, rw, kelurahan,
kecamatan, city, province, postal_code, distance_to_school_km + kode wilayah), `step`,
`regionOptions` (daftar nama wilayah dari `AdministrativeRegion`, tanpa koordinat),
`campus` (lat/lon kampus 1, data publik konfigurasi), `routes` (2 nama route), `flash`.
Tidak ada serialisasi model User/Applicant penuh; tidak ada NIK/KK/email/telepon.

### D4: Inertia form helper
`@inertiajs/svelte` router + form submit ke `applicant.address_v2.update` dengan
Inertia `preserve-scroll`, error bag backend otomatis via `form.errors` (Laravel
validation redirect 302 → Inertia errors props). Tanpa fetch manual, tanpa duplikasi
validasi frontend di luar atribut HTML native.

### D5: TypeScript
`tsconfig.json` strict untuk `resources/js/**`; `resources/js/app.d.ts` deklarasi
`PageProps`. `svelte-check` dijalankan terpisah dari build.

### D6: Koeksisensi Vite
Plugin svelte ditambahkan ke `vite.config.js` tanpa menghapus entry Blade existing;
input baru `resources/js/inertia-app.ts`. Root Inertia memuat `app.css` Tailwind sama.

## Risks / Trade-offs
- Inertia 3 + Svelte 5 adapter relatif baru → mitigrasi: versi di-pin pada range
  stabil yang terverifikasi peer-deps, svelte-check + build sebagai gate.
- Feature flag OFF memastikan produksi tak terpengaruh meski kode ter-merge.
