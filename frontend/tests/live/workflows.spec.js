import { test, expect } from '@playwright/test';

async function firstSignIn(page, role) {
  await page.goto('/login');
  await page.getByLabel('Email').fill(role + '@example.com');
  await page.getByLabel('Password').fill('password');
  await page.getByRole('button', { name: 'Sign in' }).click();
  await expect(page.getByRole('heading', { name: 'Choose your password' })).toBeVisible();
  await page.getByLabel('Temporary password').fill('password');
  await page.getByLabel('New password (at least 8 characters)').fill('local-only-' + role);
  await page.getByLabel('Repeat new password').fill('local-only-' + role);
  await page.getByRole('button', { name: 'Save new password' }).click();
}

test('admin generates one draft and a retry skips the same lease', async ({ page }) => {
  await firstSignIn(page, 'admin');
  const generate = page.getByRole('button', { name: 'Run invoice generation now' });
  await generate.click();
  await expect(page.getByText(/Invoices created: 1\. Already invoiced: 0\./)).toBeVisible();
  await generate.click();
  await expect(page.getByText(/Invoices created: 0\. Already invoiced: 1\./)).toBeVisible();
  await page.getByRole('link', { name: 'Invoices', exact: true }).click();
  await expect(page.getByRole('row').filter({ hasText: 'Acme Software' })).toContainText('Draft');
});

test('tenant sees their deposit, stays in the portal on staff links and logs out', async ({ page }) => {
  await firstSignIn(page, 'tenant');
  await expect(page).toHaveURL(/\/portal$/);
  await expect(page.getByRole('heading', { name: 'Acme Software Pvt Ltd' })).toBeVisible();
  await expect(page.getByText('No invoices yet.')).toBeVisible();
  await page.getByRole('tab', { name: 'Deposit' }).click();
  await expect(page.getByRole('table')).toContainText('₹5,40,000');
  await page.goto('/expenses');
  await expect(page).toHaveURL(/\/portal$/);
  await page.getByRole('button', { name: 'Log out' }).click();
  await expect(page).toHaveURL(/\/login$/);
  await page.reload();
  await expect(page.getByRole('button', { name: 'Sign in' })).toBeVisible();
});

test('CA can read accounts but cannot generate or create an invoice', async ({ page }) => {
  await firstSignIn(page, 'ca');
  await expect(page.getByText(/You have read-only access as CA/)).toBeVisible();
  await expect(page.getByRole('button', { name: 'Run invoice generation now' })).toHaveCount(0);
  await page.getByRole('link', { name: 'Invoices', exact: true }).click();
  await expect(page.getByRole('heading', { name: 'Invoices' })).toBeVisible();
  await expect(page.getByRole('button', { name: /One-off invoice/ })).toHaveCount(0);
});
