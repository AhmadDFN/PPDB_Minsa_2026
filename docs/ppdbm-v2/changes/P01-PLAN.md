# P01 — Rencana pilot alamat Inertia/Svelte (Q47)

Tanggal 8 Desember 2026. Status: PROPOSED, bukan izin instalasi/coding/deployment. Baseline aplikasi 7df2de0777a14c0c832984e3ec0be385dc9137c6; dokumen perencanaan pada branch plan/ppdbm-v2-implementation. P00 telah dilaporkan selesai; artefak lengkap perlu direkonsiliasi, bukan mengulang seluruh audit. Rencana ini menindaklanjuti proposal P01 Hermes yang sebelumnya dibaca dari workspace lokal. Gunakan [panduan agen](../AGENT-HANDOFF.md), [roadmap](../specs/IMPLEMENTATION-ROADMAP.md) dan [security spec](../specs/SECURITY-AND-TESTS.md).

## ADR dan keputusan scope
- Target arsitektur v2 sudah disetujui: Laravel monolith + Inertia + Svelte 5 + TypeScript + Tailwind 4. P01 membuktikan kelayakan satu halaman, bukan memutuskan ulang kebutuhan v2. Blade tetap default; auth, landing, PDF, menu, dashboard lain tidak dimigrasikan.
- Pilot hanya halaman alamat existing. Usulan GET/POST /pendaftaran/alamat-v2 dalam grup applicant yang sama, dengan feature flag default OFF dan nama route terisolasi. Verifikasi prefix route aktual sebelum coding; jangan hardcode URL jika route helper tersedia. Route lama /alamat tetap utuh. Navigasi keluar menuju halaman Blade memakai navigasi full-document; jangan memaksakan Inertia visit ke response Blade.
- Reuse UpdateAddressRequest + RegistrationEditService::run + SaveApplicantAddressAction. Jangan menulis langsung ke model dari controller pilot, menerima applicant ID dari client, atau melewati ownership/period/verified/reopen/transaction gates. Jika perlu adapter controller tipis, reuse alur write yang sama; jangan duplikasi aturan bisnis.
- P01 parity terhadap kontrak existing, bukan pemenuhan Q29/Q35/Q41 seluruhnya. Tidak menambah kolom, endpoint geocoding, dataset, Haversine baru, penyimpanan koordinat, master data, GPS provider, autosave, perubahan password/role. Q01/Q02 security review O01 dijadwalkan P03. Q18/Q07 security WP terpisah dengan approval, sebelum release.
- Usulan branch v2/inertia-svelte-poc berbasis branch perencanaan yang sudah disetujui (source identik baseline 7df2de0); worktree/runtime terisolasi dari main, staging, Copilot. Verifikasi HEAD dan dirty state. Tidak commit/push/merge tanpa approval khusus.

## Source reuse dan kontrak
| Existing | Peran |
| --- | --- |
| routes/web.php (applicant /alamat GET/POST) | Middleware dan nama route, route existing tidak dihapus |
| app/Http/Controllers/Applicant/RegistrationFormController.php:80–115 | editAddress/updateAddress; success flash, nav_action next menuju parents |
| app/Http/Requests/Applicant/UpdateAddressRequest.php | Validasi dan prepareForValidation existing |
| app/Services/Registration/RegistrationEditService.php | Ownership, transaksi, lock, reopen, periode |
| app/Actions/Applicant/SaveApplicantAddressAction.php | Simpan alamat, resolve nama wilayah, Haversine existing |
| app/Models/ApplicantAddress.php | Penyimpanan address fields dan region codes, bukan koordinat |
| app/Support/AdministrativeRegionRules.php | Validasi kode wilayah cascading |
| resources/views/applicant/form/address.blade.php | UX dan fitur existing (offline map, GPS, manual coordinates/distance) sebagai parity reference |
| tests/Feature/Applicant/ApplicantAddressTest.php | Baseline scenario, bukan bukti run baru |

15 field kontrak v2 alamat: alamat/jalan sama-sama address_line existing (O04 perlu penyelesaian pada P04); RT/RW string; province/city/kecamatan/kelurahan dan codes; postal_code string 5 digit; distance_to_school_km numeric. Latitude/longitude accepted input untuk hitung jarak tetapi tidak dipersist existing. residence_status, travel_time, transportation disimpan melalui biodata pada Applicant, bukan ApplicantAddress; tidak dipindah pada P01. Jangan salah klaim bahwa semua 15 field merupakan kolom baru atau bahwa Haversine belum ada.

Allowlist props pilot: address object nullable dengan address_line, rt, rw, kelurahan, kecamatan, city, province, postal_code, distance_to_school_km, province_code, city_code, district_code, village_code; hanya metadata region yang dibutuhkan, state form, flash/error yang disanitasi, izin/route minimal untuk page. Existing public offline map asset dan campus config nonsecret dapat digunakan setelah review. Jangan kirim model applicant/user utuh, NIK/KK, OTP/password/token, phone, data keluarga, grade, atau data akun lain. Shared props juga allowlist. Jangan persist draft PII di localStorage/remembered history; evaluasi history encryption dan no-store untuk page/response yang memuat data alamat. Jangan kirim koordinat ke provider eksternal.

## Dependency preflight (belum instal)
Baseline composer.json: PHP ^8.3, Laravel ^13.17; package.json: Vite ^8, Tailwind ^4, laravel-vite-plugin ^3.1. Node 24.18.0 dilaporkan P00, belum diuji ulang. Vite entries existing app.css/app.js/landing.js harus tetap berfungsi.
Kandidat paket minimum: inertiajs/inertia-laravel, @inertiajs/svelte, svelte, @sveltejs/vite-plugin-svelte, typescript, svelte-check. Jangan gunakan vite-plugin-svelte tanpa scope (deprecated). Sumber publik yang diperiksa 8 Desember 2026: [Packagist Laravel adapter](https://packagist.org/packages/inertiajs/inertia-laravel) v3.8.0 mendeklarasikan Laravel ^11.35|^12.0|^13.0 dan PHP ^8.2; [plugin Svelte resmi](https://www.npmjs.com/package/@sveltejs/vite-plugin-svelte). Ini bukan bukti resolver/lockfile lulus. Sebelum instalasi, cocokkan versi server/client Inertia, peer dependencies Svelte/Vite/Node, Composer lock dan PHP extensions, advisory. Jangan force, legacy-peer-deps, downgrade/major upgrade untuk memaksa; bila tidak kompatibel BLOCKED. Pin versi aktual setelah approval; catat dependency diff dan cost. Tidak install shadcn-svelte sampai P02, Vue/React, SSR, VPS atau API baru.
Hosting: build frontend menjadi static assets, PHP Laravel serve; jangan mengasumsikan Node runtime production diperlukan. Verifikasi requirements Hostinger dan matching manifest/assets saat deployment disetujui, bukan selama freeze.

## OpenSpec delta / skenario penerimaan
Satu change P01, proposal/design/spec/tasks ini adalah persiapan, bukan eksekusi OpenSpec CLI. Saat implementasi gunakan struktur OpenSpec repo yang disetujui.
- AC01 isolasi: flag OFF -> Blade default, pilot unavailable; flag ON di local lab -> GET render Svelte; asset existing tetap.
- AC02 parity: pemilik akun isi alamat biasa melalui UI, save, reload; DB hasil setara dengan Blade untuk input yang sama, RT/RW/pos leading zero tetap; nav next kembali ke Blade parents dengan benar.
- AC03 validation: missing required, kode wilayah salah parent, koordinat invalid/partial, error server dekat field, draft tidak hilang pada error; distance existing tetap dihitung seperti Blade.
- AC04 authorization: guest diarahkan login sesuai existing; staff/inactive/akun lain tidak dapat read/write; tampered applicant ID tidak mengubah data akun lain; verified/submitted locked tanpa reopen; reopen valid/expired dan period closed diuji. CSRF missing/invalid ditolak pada browser/runtime nyata; feature test Laravel biasa tidak cukup karena CSRF dapat dimatikan saat test.
- AC05 privacy: HTML initial page dan Inertia JSON (termasuk shared/error/history props) tidak memuat data di luar allowlist; browser back setelah logout tidak memunculkan data rahasia secara tidak semestinya; no local persistent PII.
- AC06 UX: 390px dan 768px, desktop, keyboard/focus, label/instruksi Indonesia, no overflow, normal user interaction tanpa bypass submit; region cascade dan peta existing parity atau gap terdokumentasi (jangan claim parity bila fungsi hilang).
- AC07 build: npm run build dan svelte-check terpisah; compare bundle size/gzip dan jumlah entries sebelum/sesudah; Blade asset manifest utuh. Full suite, Pint, Composer/npm audit, diff check, targeted browser test; record fresh evidence atau BLOCKED.
- AC08 rollback: flag OFF kembali ke Blade; verify route dan data existing; no schema rollback atau reset. Tidak menghapus asset lama yang masih dirujuk. Catat perubahan lockfile dan cara revert lokal secara non-destruktif.
- AC09 review: manfaat dibanding Blade (UX, maintainability, code duplication, bundle, biaya), actual token/cost jika tersedia, independent security review bila boundary baru; verdict GO/CONDITIONAL GO/NO GO sebelum P02.

## Urutan kerja dan batas file (usulan)
1. Read-only dependency metadata + scope check; cocokkan baseline dan evidence P00. ChatGPT menyiapkan spesifikasi, data contract dan review; runtime yang tersedia menentukan apakah perlu delegasi.
2. Setelah approval eksekusi: buat worktree + disposable local DB, session/cache/storage terisolasi, WA mocked, baseline targeted tests dan bundle measurement.
3. Dependency changes terbatas composer.json/lock, package.json/lock, vite.config.js, tsconfig/svelte config; verify diff. Dedicated Inertia root layout, isolated middleware, flag config, pilot routes/controller/component dan minimal shared components; pertahankan existing write service. Allowed files final dicatat sebelum coding, tidak perlu edit existing domain rules.
4. TDD: regression/security acceptance tests dahulu; implement minimum; targeted, browser parity, then full gates dan rollback evidence. Tidak ada external messaging, DB existing, staging/production access, migration schema, source dashboard lain.
5. Report P01 di docs/ppdbm-v2/changes/ setelah izin dokumentasi. Status runtime tetap UNVERIFIED sampai evidence. Jangan mulai P02 otomatis.

Keputusan yang dibutuhkan sebelum eksekusi: persetujuan scope P01/worktree dan instalasi dependency minimum yang lolos compatibility, anggaran/cakupan test, lalu persetujuan terpisah untuk commit/push/deployment. Tidak perlu keputusan baru Q01–Q47 untuk P01. P00 source audit parsial dan artefak lokal yang belum ada di GitHub tetap dicatat.
