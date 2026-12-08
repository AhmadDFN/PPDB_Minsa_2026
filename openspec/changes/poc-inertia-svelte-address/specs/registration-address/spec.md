# Registration Address — POC v2 (Inertia) Delta Spec

## ADDED Requirements
### Requirement: Halaman alamat v2 dirender Inertia + Svelte
Sistem SHALL menyediakan route `GET /pendaftaran/alamat-v2` yang merender halaman
alamat domisili via Inertia + Svelte 5 + TypeScript ketika flag
`ppdb.features.inertia_poc_address` aktif, tanpa mengubah route Blade `/alamat`.

#### Scenario: Render dengan flag aktif
- **WHEN** applicant aktif terautentikasi membuka `/pendaftaran/alamat-v2`
- **THEN** respons adalah halaman Inertia komponen `Pages/Applicant/Address`
- **AND** Blade `/alamat` tetap berfungsi tanpa perubahan.

#### Scenario: Flag OFF
- **WHEN** flag `ppdb.features.inertia_poc_address` bernilai false
- **THEN** `/pendaftaran/alamat-v2` me-redirect ke `applicant.address.edit` (Blade)
- **AND** tidak ada respons Inertia yang dihasilkan.

### Requirement: Simpan alamat v2 reuse Action existing
Sistem SHALL menerima `POST /pendaftaran/alamat-v2` melalui `UpdateAddressRequest`
dan `SaveApplicantAddressAction` yang sama dengan route Blade.

#### Scenario: Validasi backend gagal
- **WHEN** payload tidak memenuhi `UpdateAddressRequest`
- **THEN** respons membawa error validasi per-field ke halaman Inertia
- **AND** tidak ada baris `applicant_addresses` yang berubah.

#### Scenario: Validasi backend lolos
- **WHEN** payload valid disubmit
- **THEN** `SaveApplicantAddressAction::execute` dipanggil dengan data tervalidasi
- **AND** baris alamat applicant diperbarui tanpa duplikasi (updateOrCreate).

### Requirement: Props allowlist
Sistem SHALL mengirim hanya field dalam allowlist eksplisit ke client Inertia.

#### Scenario: Tidak ada data sensitif
- **WHEN** halaman alamat v2 dirender
- **THEN** payload props TIDAK memuat NIK, KK, email, nomor telepon, token, atau
  atribut model User/Applicant di luar allowlist (id + nama user saja pada shared props).

### Requirement: Autorisasi identik Blade
Sistem SHALL melindungi kedua route v2 dengan middleware yang sama dengan route
Blade (`auth`, `active`, `applicant`, `ensure.password.not.temporary`) plus flag.

#### Scenario: Guest
- **WHEN** pengunjung tanpa sesi membuka `/pendaftaran/alamat-v2`
- **THEN** dialihkan ke login.

#### Scenario: Non-applicant
- **WHEN** user non-applicant membuka `/pendaftaran/alamat-v2` dengan flag ON
- **THEN** akses ditolak (403) dan tidak ada render Inertia.

### Requirement: Parity data
Sistem SHALL menghasilkan data `applicant_addresses` yang identik untuk input sama
melalui route Blade dan route v2.

#### Scenario: Parity
- **WHEN** payload sama disubmit ke `/alamat` dan `/pendaftaran/alamat-v2`
- **THEN** baris `applicant_addresses` menghasilkan nilai kolom identik.
