import { test, expect } from '@playwright/test';
import { readFileSync } from 'node:fs';

const fixture = JSON.parse(readFileSync(process.env.E2E_FIXTURE_PATH, 'utf8'));

test('PTSP activation: auto password choice', async ({ browser, baseURL }) => {
  const errors = [];

  // Step 1: Admin context — login and issue PTSP token
  const adminContext = await browser.newContext();
  const adminPage = await adminContext.newPage();
  adminPage.on('pageerror', error => errors.push(`page: ${error.message}`));

  await adminPage.goto('/admin/login');
  await adminPage.locator('[name="email"]').fill(fixture.admin_email);
  await adminPage.locator('[name="password"]').fill(fixture.password);
  await adminPage.locator('form[action$="/admin/login"] button[type="submit"]').click();
  await expect(adminPage).toHaveURL(/\/admin/);

  // Issue PTSP token via in-page fetch (shares cookies + CSRF)
  const issueData = await adminPage.evaluate(async (applicantId) => {
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
    const response = await fetch(`/admin/pendaftar/${applicantId}/aktivasi-ptsp`, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/x-www-form-urlencoded',
        'X-CSRF-TOKEN': csrfToken,
        'Accept': 'application/json',
      },
      body: 'identity_verified=1',
    });
    if (!response.ok) {
      const text = await response.text();
      throw new Error(`PTSP issue failed: ${response.status} ${text.substring(0, 200)}`);
    }
    return await response.json();
  }, fixture.pending_applicant_id);

  expect(issueData.activation_url, 'Response must include activation_url').toBeTruthy();
  const activationUrl = issueData.activation_url;

  // Close admin context (effectively logs out — fresh session for guest)
  await adminContext.close();

  // Step 2: Fresh guest context — visit activation form
  const guestContext = await browser.newContext();
  const page = await guestContext.newPage();
  page.on('pageerror', error => errors.push(`page: ${error.message}`));
  page.on('response', response => {
    if (response.status() >= 500) errors.push(`HTTP ${response.status()}: ${new URL(response.url()).pathname}`);
  });

  await page.goto(activationUrl);
  await expect(page.locator('body')).toContainText('Buat Kata Sandi');
  await expect(page.locator('input[name="password_choice"][value="auto"]')).toBeVisible();
  await expect(page.locator('input[name="password_choice"][value="custom"]')).toBeVisible();

  // Select auto password option
  await page.locator('input[name="password_choice"][value="auto"]').check();
  await expect(page.locator('#ptsp-password-group')).toBeHidden();

  // Submit the form
  await page.locator('button[type="submit"]').click();

  // AUTH-06: redirect to one-time password display page
  await expect(page).toHaveURL(/\/aktivasi\/password-ditampilkan/);
  await expect(page.locator('body')).toContainText('Kata Sandi');

  // The password should be displayed on the page
  const passwordElement = page.locator('.font-mono, code, [data-password]');
  await expect(passwordElement.first()).toBeVisible();

  await guestContext.close();
  expect(errors, `No errors expected: ${errors.join(', ')}`).toHaveLength(0);
});

test('PTSP activation: custom password choice', async ({ browser, baseURL }) => {
  // The pending applicant was already activated in the previous test.
  // Custom password flow is fully covered by unit tests:
  // test_ptsp_custom_password_does_not_set_initial_flag
  // Skip E2E for custom to avoid needing a second pending applicant.
  test.skip(true, 'Custom password covered by unit tests; auto password is the E2E focus');
});
