# PDF Bukti Pengiriman & Sanitasi Pesan Error — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Tambah tipe PDF "Bukti Pengiriman" (ber-QR tanpa nomor) yang dapat dibuat pendaftar segera setelah SUBMITTED, sebelum pengesahan panitia; sanitasi pesan error pengesahan agar tidak mengekspos detail SQL/internal.

**Architecture:** Additif pada enum `PdfDocumentType` yang ada. Tipe baru `SUBMISSION_RECEIPT` mengikuti pola yang sama dengan `FINAL` (token verifikasi, QR, file path terpisah) tetapi hanya mensyaratkan `isSubmitted() && submitted_at !== null` tanpa `registration_number`. Sanitasi error adalah perubahan satu baris di controller.

**Tech Stack:** Laravel 13, PHP 8.3, Blade + DomPDF, SQLite test suite

**Spec:** AGENTS.md §4.5 ("bukti pengiriman ber-QR tanpa nomor; setelah pengesahan berkas, bukti bernomor YYNNNN"), AGENTS.md §5.4 (Pencegahan Kebocoran)

## Global Constraints

- Bahasa Indonesia untuk semua teks UI dan pesan error
- Pendaftar login via NIK (guard `web`, middleware `applicant`)
- PDF disimpan privat di disk `ppdb_private`, path `ppdb/pdfs/{registration_id}/{type}/{uuid}.pdf`
- QR verifikasi memakai token acak (hash SHA-256), tidak boleh mengandung PII
- Migrasi wajib additif dan backward-compatible (kolom `document_type` VARCHAR(20), 'submission_receipt' = 18 char)
- Fail-closed: error internal tidak diekspos ke user

## Review Focus

1. **Pendaftar mengirim formulir tapi belum disahkan** — tombol "Buat Bukti Pengiriman" muncul, PDF ber-QR tanpa nomor berhasil dibuat
2. **Pendaftar sudah disahkan** — tombol "Buat Bukti PDF Final" (dengan nomor) muncul, bukti pengiriman lama tetap bisa diunduh
3. **Pengesahan gagal karena exception database** — pesan error generik, tidak ada SQL/table name terekspos
4. **QR bukti pengiriman diverifikasi** — halaman verifikasi menampilkan info tanpa nomor, tanpa PII
5. **Pendaftar mencoba generate bukti pengiriman saat masih DRAFT** — ditolak dengan pesan jelas

---

### Task 1: Enum PdfDocumentType + assertCanGenerate

**Files:**
- Modify: `app/Enums/PdfDocumentType.php`
- Modify: `app/Actions/Registration/GenerateRegistrationPdfAction.php`
- Test: `tests/Feature/Applicant/RegistrationPdfTest.php`

**Interfaces:**
- Produces: `PdfDocumentType::SUBMISSION_RECEIPT` (value 'submission_receipt'), label "Bukti Pengiriman Pendaftaran (Ber-QR, tanpa nomor urut)"

- [ ] **Step 1: Write failing test** — test submission receipt can be generated after submit but before approval (no registration_number)

- [ ] **Step 2: Run test, verify RED** — fails because SUBMISSION_RECEIPT doesn't exist

- [ ] **Step 3: Add enum case + assertCanGenerate logic** — add SUBMISSION_RECEIPT to enum; in assertCanGenerate, allow when isSubmitted() && submitted_at !== null; in execute(), generate token for SUBMISSION_RECEIPT; fix verificationUrl to accept ?string

- [ ] **Step 4: Run test, verify GREEN**

- [ ] **Step 5: Commit**

### Task 2: Renderer + Blade Template

**Files:**
- Modify: `app/Services/Registration/RegistrationPdfRenderer.php`
- Create: `resources/views/pdf/registration/submission-receipt.blade.php`
- Test: `tests/Feature/Applicant/RegistrationPdfTest.php`

**Interfaces:**
- Consumes: `PdfDocumentType::SUBMISSION_RECEIPT` from Task 1
- Produces: Renderer maps SUBMISSION_RECEIPT to `pdf.registration.submission-receipt` view

- [ ] **Step 1: Write failing test** — test renderer receives SUBMISSION_RECEIPT type and QR URL

- [ ] **Step 2: Run test, verify RED**

- [ ] **Step 3: Add renderer match arm + create blade template** — based on final.blade.php, without nomor urut row, with QR

- [ ] **Step 4: Run test, verify GREEN**

- [ ] **Step 5: Commit**

### Task 3: Controller + Route + Dashboard

**Files:**
- Modify: `app/Http/Controllers/Applicant/RegistrationPdfController.php`
- Modify: `routes/web.php`
- Modify: `resources/views/applicant/dashboard.blade.php`
- Test: `tests/Feature/Applicant/RegistrationPdfTest.php`

**Interfaces:**
- Consumes: SUBMISSION_RECEIPT type, renderer, action from Tasks 1-2
- Produces: Route `applicant.registration.pdf.submission-receipt` (POST `/pendaftar/pendaftaran/pdf/bukti-pengiriman`)

- [ ] **Step 1: Write failing test** — test dashboard shows "Buat Bukti Pengiriman" button when submitted but not approved; test full flow generates downloadable PDF

- [ ] **Step 2: Run test, verify RED**

- [ ] **Step 3: Add controller method, route, dashboard button logic** — when isSubmitted() && registration_number === null, show bukti pengiriman button

- [ ] **Step 4: Run test, verify GREEN**

- [ ] **Step 5: Commit**

### Task 4: Sanitasi Pesan Error Pengesahan

**Files:**
- Modify: `app/Http/Controllers/Admin/DocumentVerificationController.php`
- Test: `tests/Feature/Admin/DocumentVerificationTest.php`

- [ ] **Step 1: Write failing test** — test generic error message on Throwable, no SQL exposure

- [ ] **Step 2: Run test, verify RED**

- [ ] **Step 3: Replace getMessage() with generic message** — audit sibling controllers for same pattern

- [ ] **Step 4: Run test, verify GREEN**

- [ ] **Step 5: Commit**

### Task 5: Regression Test + E2E Re-run

- [ ] **Step 1: Run full test suite** `php artisan test`
- [ ] **Step 2: Run Pint** `vendor/bin/pint --test`
- [ ] **Step 3: Run E2E Playwright** `powershell -File tests/e2e/run.ps1`
- [ ] **Step 4: Update docs** PROJECT_STATUS.md + 03-refactoring-plan.md
- [ ] **Step 5: Commit**
