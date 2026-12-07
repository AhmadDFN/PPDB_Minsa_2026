# Roadmap implementasi — usulan urutan setelah Q47
Setiap fase berisi satu atau lebih OpenSpec change independen; jangan mengaktifkan seluruh fase sekaligus. P00 menentukan reuse, urutan, estimasi dan dependensi aktual. Setiap WP punya Q/AC, scope, allowed files, excluded files, baseline commit, data contract, tests, rollback, budget, reviewer. Review implementasi tidak menggantikan UAT.

| Fase | Work package dan cakupan | Gate dan dependensi |
|---|---|---|
| P00 | Konsolidasi baseline, audit code, tests, schema, docs, dependency/hosting, live-test root cause, traceability matrix Q/field/seed | Read-only; seluruh gap berstatus evidence-based; rekomendasi P01 dan konflik diajukan owner. |
| P01 | ADR dan POC Inertia/Svelte, satu halaman alamat dengan existing Action/Form Request; design primitives minimum | P00, approval instalasi; coexist Blade, props allowlist, auth/CSRF, RBAC, UI/mobile, tests, bundle, staging build/deploy approval, rollback, biaya per task. GO/NO-GO. |
| P02 | Design system, configuration/year/branding, master data/seeder, region/school local-first | P00/P01 GO; historical config, seeder rerun tanpa overwrite, import/license, config flags valid. |
| P03 | Auth/PTSP: password initial, OTP, recovery, consent, phone change | P00; critical bug boleh didahulukan sebelum P01 jika owner menyetujui; reconcile AUTH v2; feature/security tests, mock WA, real DB concurrency. |
| P04 | Biodata, data pribadi, sekolah, alamat admin, ayah/ibu/wali conditional, kontak | P02/P03 contracts; seluruh source field mapped, NULL handling, Other, phone ownership, draft/scope. |
| P05 | GPS/map/Haversine, dokumen dan upload, autosave/restore | P04; no PII cache, upload cap/format, conflict/retry, stale autosave tidak overwrite submit. |
| P06 | Jalur Prestasi, token batch, recommendation source, private registration | P02/P03; token atomic consume, expiry/revoke, no leak; sekolah/madrasah source; isolated tests. |
| P07 | Review/checklist/consent, submit, Antrean Verifikasi, issue number | P04–P06; concurrency lock and FIFO, idempotency, immutable number, verified-only. |
| P08 | Reopen, program change, schedule capacity/ranges/override, publish and reschedule | P07; preserve number, stage eligibility, no overbooking, invalidation, historical audit. |
| P09 | Check-in/attendance/susulan, scan/manual, assignments and scoring/import | P08; RBAC server-side, final draft/final lock, Admin no grades; score sum; Excel import validation. |
| P10 | Admin/Superadmin/interviewer UI, monitoring/filter/permission | P02 and domain WP; role isolation, status vs grade, accessibility. Can migrate per feature, not duplicate. |
| P11 | Excel Export Center, PDF A4, WhatsApp templates & delivery | P07–P10; text identifiers, raw vs fallback label, no formula injection, PDF print, numeric barcode, consent, dedupe, rate limits. |
| P12 | Additive migration/backfill/rehearsal, security/performance/regression | All active deltas; DB/staging parity, data count/invariants, concurrency, restore, old accounts and docs, no destructive production. |
| P13 | Human UAT, issue remediation, release plan | P12 evidence; all required gates verified, owner approval per deployment; no auto prod deploy. |

## OpenSpec format contoh (P04, bukan perubahan yang sudah dibuat)
`proposal.md`: masalah, ID Q36/Q37/Q40/Q42, in-scope, out-of-scope, risiko.
`design.md`: data contract, reuse existing Actions, state transitions, permission, migration and rollback.
`specs/family-data/spec.md`: ADDED/MODIFIED/REMOVED Requirements dengan skenario Given/When/Then.
`tasks.md`: failing regression test → minimal implementation → green → integration → review → status evidence.

Contoh skenario: Given ayah tidak diketahui dan tidak ada nama yang diketahui, When wali memilih penanda tersebut dan menyimpan nama ibu, Then database nama ayah tetap NULL, status unknown tersimpan, dan template PTSP menampilkan nama ibu di kolom nama ayah dengan provenance; raw export tetap NULL/strip; NIK/TTL tidak disalin. Given ayah meninggal dengan nama sebagian, Then nama tetap tampil dan data tambahan tidak wajib. Given draft tersimpan, When submit berhasil lalu request autosave terlambat, Then server menolak overwrite dan snapshot tetap utuh.

## Routing dan biaya
Main Hermes `hermes-core` (GLM-5.3-Flash sebagai kandidat pertama); Fe Lapis/Hydrogen frontend; `hermes-backend`, `hermes-test` paid Flash; `hermes-senior` bila kompleks; `hermes-independent-reviewer` actual model berbeda. Verifikasi combo dan tool capability di runtime, biaya UNKNOWN jika tidak tersedia. Tidak gunakan OpenAI/GPT sementara; tidak pakai fallback untuk bypass policy. Budget kumulatif, max dua child awal, retry terbatas; model gratis hanya setelah lulus tools benchmark. Pekerjaan kecil langsung main; paralel hanya independen. Main tidak menerima PII/secrets. Catat actual resolved model, tokens, retry, cost per passed WP.
