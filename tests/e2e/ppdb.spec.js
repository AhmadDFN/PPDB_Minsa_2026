import { test, expect } from '@playwright/test';
import { readFileSync } from 'node:fs';

const fixture = JSON.parse(readFileSync(process.env.E2E_FIXTURE_PATH, 'utf8'));
const pdf = Buffer.from('JVBERi0xLjQKMSAwIG9iago8PCAvVHlwZSAvQ2F0YWxvZyAvUGFnZXMgMiAwIFIgPj4KZW5kb2JqCjIgMCBvYmoKPDwgL1R5cGUgL1BhZ2VzIC9LaWRzIFszIDAgUl0gL0NvdW50IDEgPj4KZW5kb2JqCjMgMCBvYmoKPDwgL1R5cGUgL1BhZ2UgL1BhcmVudCAyIDAgUiAvTWVkaWFCb3ggWzAgMCA0MDAgNTAwXSAvUmVzb3VyY2VzIDw8ID4+ID4+CmVuZG9iagp4cmVmCjAgNAowMDAwMDAwMDAwIDY1NTM1IGYgCjAwMDAwMDAwMDkgMDAwMDAgbiAKMDAwMDAwMDA1OCAwMDAwMCBuIAowMDAwMDAwMTE1IDAwMDAwIG4gCnRyYWlsZXIKPDwgL1NpemUgNCAvUm9vdCAxIDAgUiA+PgpzdGFydHhyZWYKMjAzCiUlRU9GCg==', 'base64');
const png = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/lZkAAAAASUVORK5CYII=', 'base64');

test('User → Admin → Superadmin, RBAC, dokumen, responsif', async ({ browser, baseURL }) => {
  const errors = [];
  const makePage = async (viewport = { width: 1280, height: 720 }) => {
    const context = await browser.newContext({ viewport });
    const page = await context.newPage();
    page.on('console', message => { if (message.type() === 'error') errors.push(`console: ${message.text()}`); });
    page.on('pageerror', error => errors.push(`page: ${error.message}`));
    page.on('response', response => { if (response.status() >= 500) errors.push(`HTTP ${response.status()}: ${new URL(response.url()).pathname}`); });
    page.on('requestfailed', request => {
      if (new URL(request.url()).origin !== baseURL) return;
      const pathname = new URL(request.url()).pathname;
      // PHP built-in server is single-threaded; parallel static-asset requests can fail spuriously.
      // These are served correctly by nginx/Apache in production — filter as infrastructure noise.
      if (/\.(css|js|mjs|woff2?|ttf|otf|png|jpe?g|svg|ico|gif|webp|avif|map)$/i.test(pathname)) return;
      errors.push(`request failed: ${pathname}`);
    });
    return { context, page };
  };
  const fill = async (page, name, value) => {
    const field = page.locator(`[name="${name}"]`).first();
    if (await field.getAttribute('type') === 'hidden') return;
    await expect(field, `Kolom ${name}`).toBeVisible();
    const tag = await field.evaluate(element => element.tagName);
    if (tag === 'SELECT') await field.selectOption(String(value));
    else if (await field.getAttribute('type') === 'radio') await page.locator(`[name="${name}"][value="${value}"]`).check();
    else await field.fill(String(value));
  };
  const chooseRegion = async (page, prefix = '') => {
    for (const [suffix, code] of [['province_code', '35'], ['city_code', '3577'], ['district_code', '357701'], ['village_code', '3577010001']]) {
      const select = page.locator(`select[name="${prefix}${suffix}"]`);
      await expect(select.locator(`option[value="${code}"]`)).toBeAttached();
      await select.selectOption(code);
    }
  };
  const save = async (page, nextPath) => {
    await page.locator('button[name="nav_action"][value="next"]').click();
    await expect(page).toHaveURL(new RegExp(nextPath));
  };

  let submitted = false;
  await test.step('Skenario 1 — pendaftar', async () => {
    const { context, page } = await makePage();
    try {
      await page.goto('/');
      await expect(page.locator('body')).toContainText('PPDB');
      await expect(page.getByRole('heading', { name: 'PPDB MIN 1 Kota Madiun TP 2026/2027' })).toBeVisible();
      await page.goto('/login');
      await fill(page, 'nik', fixture.applicant_nik);
      await fill(page, 'password', fixture.password);
      await page.locator('form[action$="/login"] button[type="submit"]').click();
      await expect(page).toHaveURL(/\/pendaftar\/dashboard/);

      await page.goto('/pendaftar/biodata');
      for (const [name, value] of Object.entries({ full_name: fixture.applicant_name, gender: 'P', birth_place: 'Madiun', birth_date: '2019-05-10', student_phone: '080000000001', nisn: '1234567890', family_card_number: '1111111111111111', religion: 'Islam', child_order: '2', siblings_count: '1', hobby: 'Membaca', aspiration: 'Guru/Dosen', residence_status: 'Rumah orang tua', travel_time: '10 - 19 menit', transportation: 'Jalan Kaki', social_assistance_number: 'Tidak Ada' })) await fill(page, name, value);
      await save(page, '/pendaftar/alamat');

      for (const [name, value] of Object.entries({ address_line: 'Jalan Uji Nomor 1', rt: '01', rw: '02', kelurahan: 'Kartoharjo', kecamatan: 'Kartoharjo', city: 'Kota Madiun', province: 'Jawa Timur', postal_code: '63117', distance_to_school_km: '1.5' })) await fill(page, name, value);
      await chooseRegion(page);
      await save(page, '/pendaftar/orang-tua');

      for (const [prefix, index] of [['father', '2'], ['mother', '3']]) {
        const data = { name: `Orang Tua Uji ${index}`, nik: `${index.repeat(16)}`, birth_place: 'Madiun', birth_date: '1985-01-01', status_label: 'Masih Hidup', education: 'SMA/Sederajat', occupation: 'Wiraswasta', monthly_income: '2.500.001 - 3.500.000', phone: '080000000002', residence: 'Madiun', address_line: 'Jalan Uji Nomor 1', rt: '01', rw: '02', province: 'Jawa Timur', city: 'Kota Madiun', kecamatan: 'Kartoharjo', kelurahan: 'Kartoharjo', postal_code: '63117', residence_status: 'Rumah Orangtua' };
        for (const [name, value] of Object.entries(data)) await fill(page, `${prefix}_${name}`, value);
        await chooseRegion(page, `${prefix}_`);
      }
      await save(page, '/pendaftar/pendidikan');
      await page.locator('[name="education_level"][value="ra"]').check();
      for (const [name, value] of Object.entries({ school_name: 'RA Uji', npsn: '12345678', city: 'Kota Madiun' })) await fill(page, name, value);
      await save(page, '/pendaftar/program');
      await page.locator('[name="admission_period_program_id"]').first().check();
      await page.locator('form[action$="/program"] button[type="submit"]').click();
      await expect(page).toHaveURL(/\/pendaftar\/dashboard/);

      await page.goto('/pendaftar/dokumen');
      const uploads = page.locator('form[enctype="multipart/form-data"]');
      const count = await uploads.count();
      expect(count).toBeGreaterThanOrEqual(5);
      for (let index = 0; index < count; index++) {
        const form = uploads.nth(index);
        const isPhoto = index === 2;
        await form.locator('input[type="file"]').setInputFiles({ name: isPhoto ? 'foto-uji.png' : 'berkas-uji.pdf', mimeType: isPhoto ? 'image/png' : 'application/pdf', buffer: isPhoto ? png : pdf });
        await form.locator('button[type="submit"]').click();
        await expect(page.locator('body')).toContainText('Dokumen berhasil');
      }
      await page.goto('/pendaftar/pendaftaran/tinjau');
      await expect(page.locator('body')).toContainText('Kirim');
      await page.locator('input[name="consent"]').check();
      await fill(page, 'consent_name', 'Wali Uji E2E');
      await page.locator('form[action$="/pendaftaran/kirim"] button[type="submit"]').click();
      await expect(page).toHaveURL(/\/pendaftar\/pendaftaran\/tinjau/);
      submitted = await page.getByText('Pendaftaran Anda telah dikirim', { exact: false }).count() > 0;
      expect.soft(submitted, 'Status SUBMITTED setelah kirim').toBeTruthy();

      const other = await page.request.get(`/pendaftar/dokumen/${fixture.other_document_id}/preview`, { maxRedirects: 0 });
      expect([403, 404]).toContain(other.status());
      const foreignAdmin = await page.request.get(`/admin/pendaftar/${fixture.other_registration_id}`, { maxRedirects: 0 });
      expect([403, 404]).toContain(foreignAdmin.status());

      await page.goto('/pendaftar/dashboard');
      await page.locator('form[action$="/pendaftaran/pdf/bukti-pengiriman"] button[type="submit"]').click();
      const pdfLink = page.locator('a[href*="/pendaftaran/pdf/"][href$="/unduh"]').first();
      expect(await pdfLink.count(), 'Bukti pengiriman PDF ber-QR setelah submit, sebelum pengesahan').toBeGreaterThan(0);
      if (await pdfLink.count()) {
        const response = await page.request.get(await pdfLink.getAttribute('href'));
        expect(response.status()).toBe(200);
        expect((await response.body()).length).toBeGreaterThan(0);
      }
    } finally { await context.close(); }
  });

  await test.step('Skenario 2 — admin PPDB', async () => {
    const { context, page } = await makePage();
    try {
      await page.goto('/admin/login');
      await fill(page, 'email', fixture.admin_email);
      await fill(page, 'password', fixture.password);
      await page.locator('form[action$="/admin/login"] button[type="submit"]').click();
      await expect(page).toHaveURL(/\/admin\/dashboard/);
      const forbidden = await page.request.get('/admin/roles', { maxRedirects: 0 });
      expect([403, 302]).toContain(forbidden.status());
      if (submitted) {
        await page.goto('/admin/pendaftar');
        await expect(page.locator('body')).toContainText(fixture.applicant_name);
        await page.goto(`/admin/pendaftar/${fixture.registration_id}`);
        await expect(page.locator('body')).toContainText(fixture.applicant_name);
        await page.goto('/admin/document-verification');
        const approvalForms = page.locator(`form[action*="/${fixture.registration_id}/documents/"][action$="/approve"]`);
        const approvalCount = await approvalForms.count();
        expect(approvalCount).toBeGreaterThanOrEqual(5);
        for (let i = 0; i < approvalCount; i++) {
          const form = approvalForms.nth(i);
          await expect(form).toBeVisible();
          const preview = page.locator(`a[href*="/${fixture.registration_id}/documents/"][href$="/preview"]`).nth(i);
          const response = await page.request.get(await preview.getAttribute('href'));
          expect(response.status()).toBe(200);
          expect((await response.body()).length).toBeGreaterThan(0);
          await form.locator('button').click();
          await expect(page.locator('main')).toContainText('Status dokumen berhasil');
        }
        page.once('dialog', dialog => dialog.accept());
        await page.locator(`form[action$="/document-verification/${fixture.registration_id}/sahkan"] button`).click();
        await expect(page.locator('body')).toContainText('Berkas berhasil disahkan');
        await expect(page.locator('body')).toContainText(/\b\d{6}\b/);
      }
    } finally { await context.close(); }
  });

  await test.step('Skenario 3 — superadmin', async () => {
    const { context, page } = await makePage();
    try {
      await page.goto('/admin/login');
      await fill(page, 'email', fixture.superadmin_email);
      await fill(page, 'password', fixture.password);
      await page.locator('form[action$="/admin/login"] button[type="submit"]').click();
      await expect(page).toHaveURL(/\/admin\/dashboard/);
      for (const path of ['/admin/pengaturan', '/admin/admin-users', '/admin/roles', '/admin/reports', '/admin/audit-logs']) {
        const response = await page.goto(path);
        expect(response.status(), path).toBe(200);
      }
      if (submitted) await expect(page.locator('body')).toContainText('registration_document');
    } finally { await context.close(); }
  });

  await test.step('Bukti PDF bernomor sesudah pengesahan', async () => {
    const { context, page } = await makePage();
    try {
      await page.goto('/login');
      await fill(page, 'nik', fixture.applicant_nik);
      await fill(page, 'password', fixture.password);
      await page.locator('form[action$="/login"] button[type="submit"]').click();
      await expect(page).toHaveURL(/\/pendaftar\/dashboard/);
      await page.locator('form[action$="/pendaftaran/pdf/final"] button[type="submit"]').click();
      const pdfLink = page.locator('a[href*="/pendaftaran/pdf/"][href$="/unduh"]').first();
      await expect(pdfLink).toBeVisible();
      const response = await page.request.get(await pdfLink.getAttribute('href'));
      expect(response.status()).toBe(200);
      const body = await response.body();
      expect(body.length).toBeGreaterThan(1000);
      expect(body.subarray(0, 4).toString()).toBe('%PDF');
    } finally { await context.close(); }
  });

  await test.step('Skenario 4 — responsif dan error monitoring', async () => {
    for (const viewport of [
      { width: 320, height: 800 },
      { width: 360, height: 800 },
      { width: 390, height: 844 },
      { width: 430, height: 900 },
      { width: 768, height: 1024 },
      { width: 1024, height: 768 },
      { width: 1440, height: 900 },
    ]) {
      const { context, page } = await makePage(viewport);
      try {
        const checkPage = async path => {
          const response = await page.goto(path);
          expect(response.status()).toBe(200);
          const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
          expect.soft(overflow, `${path} ${viewport.width}px horizontal overflow`).toBeLessThanOrEqual(1);
        };
        for (const path of ['/', '/login', '/admin/login']) await checkPage(path);
        await checkPage('/login');
        await fill(page, 'nik', fixture.applicant_nik);
        await fill(page, 'password', fixture.password);
        await page.locator('form[action$="/login"] button[type="submit"]').click();
        await checkPage('/pendaftar/dashboard');
        await context.clearCookies();
        await checkPage('/admin/login');
        await fill(page, 'email', fixture.superadmin_email);
        await fill(page, 'password', fixture.password);
        await page.locator('form[action$="/admin/login"] button[type="submit"]').click();
        await checkPage('/admin/dashboard');
        await checkPage('/admin/pengaturan');
      } finally { await context.close(); }
    }
    expect.soft(errors, 'Console/page/network/HTTP 500 errors').toEqual([]);
  });
});
