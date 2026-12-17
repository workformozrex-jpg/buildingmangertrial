import { test, expect } from '@playwright/test';

test('stale session redirects to login, clears token and shows field feedback on retry', async ({ page }) => {
  await page.addInitScript(() => localStorage.setItem('bm_token', 'expired-test-token'));
  await page.route('**/api/me', route => route.fulfill({ status: 401, json: {} }));
  await page.route('**/api/login', route => route.fulfill({
    status: 422, json: { errors: { email: ['These credentials do not match our records.'] } },
  }));
  await page.goto('/dashboard');
  await expect(page).toHaveURL(/\/login$/);
  expect(await page.evaluate(() => localStorage.getItem('bm_token'))).toBeNull();
  await page.getByLabel('Email').fill('test@example.test');
  await page.getByLabel('Password').fill('invalid-password');
  const submit = page.getByRole('button', { name: 'Sign in' });
  await submit.click();
  await expect(page.getByText('These credentials do not match our records.')).toBeVisible();
  await expect(submit).toBeEnabled();
  await expect(page).toHaveURL(/\/login$/);
});

test('first login cannot continue with mismatched new passwords', async ({ page }) => {
  let saves = 0;
  await page.addInitScript(() => localStorage.setItem('bm_token', 'temporary-test-token'));
  await page.route('**/api/me', route => route.fulfill({ json: { role: 'admin', must_change_password: true } }));
  await page.route('**/api/me/password', route => { saves++; return route.abort(); });
  await page.goto('/settings');
  await page.getByLabel('Temporary password').fill('temporary');
  await page.getByLabel('New password (at least 8 characters)').fill('new-password');
  await page.getByLabel('Repeat new password').fill('wrong-password');
  await page.getByRole('button', { name: 'Save new password' }).click();
  await expect(page.getByText('The two new passwords do not match.')).toBeVisible();
  expect(saves).toBe(0);
  await expect(page.getByRole('navigation')).toHaveCount(0);
});
