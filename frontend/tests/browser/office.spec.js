import { test, expect } from '@playwright/test';

const building = { id: 1, name: 'Test Tower', address: 'Noida' };
const inventory = {
  buildings: [building], show_rent: false,
  offices: [10, 11, 30, 31, null].map((seats, i) => ({
    id: i + 1, unit_no: 'A' + (i + 1), building, seats, status: 'available',
    space_type: 'private_office', floor: '1', carpet_area: seats ? seats * 60 : 1200,
    amenities: [], photos: [], rent: null,
  })),
};

test('seat boundaries, estimated capacity, sorting and hidden rent work together', async ({ page }) => {
  await page.route('**/api/public/offices', route => route.fulfill({ json: inventory }));
  await page.goto('/offices');
  const cards = page.getByRole('article');
  await expect(cards).toHaveCount(5);
  await expect(cards.first()).toContainText('Price on request');
  await expect(page.getByText('Lowest rent first')).toHaveCount(0);
  const size = page.getByLabel('Team size');
  await size.selectOption('small');
  await expect(cards).toHaveCount(1);
  await expect(cards.first()).toContainText('Office A1');
  await size.selectOption('medium');
  await page.getByLabel('Sort').selectOption('area-desc');
  await expect(cards.getByRole('heading')).toHaveText([/Office A3/, /Office A5/, /Office A2/]);
  await size.selectOption('large');
  await expect(cards).toHaveCount(1);
  await expect(cards.first()).toContainText('Office A4');
});

test('a listing withdrawn between browsing and opening has a recovery link', async ({ page }) => {
  await page.route('**/api/public/offices', route => route.fulfill({ json: inventory }));
  await page.route('**/api/public/offices/1', route => route.fulfill({ status: 404, json: {} }));
  await page.goto('/offices');
  await page.getByRole('link', { name: /Office A1/ }).click();
  await expect(page.getByText('This office has just been let.')).toBeVisible();
  await page.getByRole('link', { name: 'See available offices' }).click();
  await expect(page.getByRole('article')).toHaveCount(5);
});

test('an outage is distinguished from a successful empty listing', async ({ page }) => {
  await page.route('**/api/public/offices', route => route.fulfill({ status: 503, json: { message: 'Unavailable' } }));
  await page.goto('/offices');
  await expect(page.getByText(/couldn't load the offices/)).toBeVisible();
  await expect(page.getByText(/All our offices are taken/)).toHaveCount(0);
  await page.route('**/api/public/offices', route => route.fulfill({ json: { offices: [], buildings: [] } }));
  await page.reload();
  await expect(page.getByText(/All our offices are taken/)).toBeVisible();
});
