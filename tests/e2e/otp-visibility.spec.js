import { test, expect } from '@playwright/test';

test('form OTP terlihat setelah pendaftaran awal pada desktop dan mobile', async ({ page }) => {
  await page.goto('/daftar');
  await page.locator('[name="nik"]').fill('3573010101199090');
  await page.locator('[name="full_name"]').fill('Pendaftar Uji Tampilan OTP');
  await page.locator('[name="phone"]').fill('081234567890');
  await page.locator('[name="whatsapp_consent"]').check();
  await page.locator('[name="consent"]').check();
  await page.getByRole('button', { name: 'Daftar & Kirim Kode OTP' }).click();

  await expect(page).toHaveURL(/\/aktivasi$/);
  const input = page.getByLabel('Kode Verifikasi (OTP)');
  const card = input.locator('xpath=ancestor::*[contains(concat(" ", normalize-space(@class), " "), " card ")][1]');

  for (const viewport of [{ width: 1280, height: 800 }, { width: 390, height: 844 }]) {
    await page.setViewportSize(viewport);
    await expect(card).toHaveCSS('opacity', '1');
    await input.scrollIntoViewIfNeeded();
    await expect(input).toBeInViewport();
  }
});
