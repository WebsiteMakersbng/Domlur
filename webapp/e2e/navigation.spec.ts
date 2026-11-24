import { readFileSync } from 'node:fs';
import { expect, test } from '@playwright/test';

// Navigation regressions. This build runs with the marketplace ON (see `npm run e2e`); the flag-off destination is a build-time
// constant, so it is checked by building without VITE_MARKETPLACE_ENABLED: then both menus must link to /browse?q=pg.
const TOKENS_FILE = process.env.E2E_TOKENS_FILE ?? '/tmp/domlur-e2e-tokens.json';
const tokens = () => JSON.parse(readFileSync(TOKENS_FILE, 'utf8')) as Record<string, string>;

test.describe('header: Listings → PG / Rentals (marketplace on)', () => {
  test('desktop menu opens the directory category', async ({ page }) => {
    await page.goto('/');
    await page.locator('header').getByRole('button', { name: 'Listings' }).hover();
    await page.locator('header').getByRole('link', { name: 'PG / Rentals' }).click();
    await expect(page).toHaveURL(/\/directory\/pg-rentals$/);
    await expect(page.getByRole('heading', { name: /PG \/ Rentals/ }).first()).toBeVisible();
  });

  test('mobile menu opens the directory category', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto('/');
    await page.getByRole('button', { name: 'Toggle menu' }).click();
    await page.getByRole('navigation', { name: 'Primary' }).getByRole('link', { name: 'PG / Rentals' }).click();
    await expect(page).toHaveURL(/\/directory\/pg-rentals$/);
    await expect(page.getByRole('heading', { name: /PG \/ Rentals/ }).first()).toBeVisible();
  });

  test('the other Listings entries still go to the property browse pages', async ({ page }) => {
    await page.goto('/');
    await page.locator('header').getByRole('button', { name: 'Listings' }).hover();
    await expect(page.locator('header').getByRole('link', { name: 'Flats', exact: true })).toHaveAttribute('href', '/browse?q=flat');
    await expect(page.locator('header').getByRole('link', { name: 'All Listings' })).toHaveAttribute('href', '/browse');
  });
});

test.describe('vendor dashboard: Notifications', () => {
  test('opens inside the dashboard and keeps the sidebar', async ({ page }) => {
    await page.addInitScript((v) => localStorage.setItem('flatxhub_token', v), tokens()['stay.owner@e2e.test']);
    await page.goto('/vendor');
    const sidebar = page.getByRole('link', { name: 'Business Profile' });
    await expect(sidebar).toBeVisible();

    await page.getByRole('link', { name: 'Notifications' }).first().click();
    await expect(page).toHaveURL(/\/vendor\/notifications$/);
    await expect(page.getByRole('heading', { name: 'Notifications' })).toBeVisible();
    await expect(sidebar).toBeVisible();                                            // still inside the vendor dashboard
    await expect(page.getByRole('link', { name: 'Notifications' }).first()).toHaveAttribute('aria-current', 'page');
  });
});

test('direct /listings renders the property browse page, including after refresh', async ({ page }) => {
  await page.goto('/listings');
  await expect(page.getByRole('heading', { name: 'Find Your Next Place' })).toBeVisible();
  await page.reload();
  await expect(page.getByRole('heading', { name: 'Find Your Next Place' })).toBeVisible();
});

for (const width of [1440, 390]) {
  test(`All Listings links and browser history at ${width}px`, async ({ page }) => {
    await page.setViewportSize({ width, height: 900 });
    await page.goto('/');
    if (width < 1024) await page.getByRole('button', { name: 'Toggle menu' }).click();
    else await page.locator('header').getByRole('button', { name: 'Listings', exact: true }).focus();
    await page.locator('header').getByRole('link', { name: 'All Listings', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Find Your Next Place' })).toBeVisible();
    await page.goBack();
    await expect(page).toHaveURL('/');
    await page.goForward();
    await expect(page).toHaveURL('/browse');
    await page.locator('footer').getByRole('link', { name: 'Listings', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Find Your Next Place' })).toBeVisible();
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBeTruthy();
  });
}

test('all eight launch categories open', async ({ page, request }) => {
  const response = await request.get('http://127.0.0.1:8000/api/v1/marketplace/categories');
  const categories = (await response.json()).data;
  expect(categories).toHaveLength(8);
  for (const category of categories) {
    await page.goto(`/directory/${category.slug}`);
    await expect(page.getByRole('heading', { name: category.name, exact: true }).first()).toBeVisible();
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBeTruthy();
  }
});

test('home search combines the query, category and area into the browse URL', async ({ page }) => {
  await page.goto('/');
  // The area select used to be inert markup: it had no value and no handler, so picking a neighbourhood did nothing.
  const area = page.getByLabel('Area');
  await expect(area.locator('option')).not.toHaveCount(1);
  await area.selectOption({ label: 'Domlur' });
  await page.getByLabel('Category').selectOption('PG');
  await page.getByLabel('Search', { exact: true }).fill('Fictional Area Query');
  await page.getByRole('button', { name: 'Search', exact: true }).click();
  await expect(page).toHaveURL(/\/browse\?q=/);
  await expect(page.getByLabel('Search listings')).toHaveValue('Fictional Area Query PG Domlur');
});

test('directory search and filters live in the URL and survive refresh', async ({ page }) => {
  const results = page.getByRole('region', { name: 'Results' });
  const stay = (title: string) => results.locator('li a').filter({ hasText: title });
  await page.goto('/directory/pg-rentals');
  await page.getByLabel('Search', { exact: true }).fill('E2E Stay 01');
  await page.getByLabel('Search', { exact: true }).press('Enter');
  await expect(stay('E2E Stay 01')).toBeVisible();
  await expect(stay('E2E Stay 02')).toHaveCount(0);
  expect(new URL(page.url()).searchParams.get('q')).toBe('E2E Stay 01');
  await page.reload();
  await expect(page.getByLabel('Search', { exact: true })).toHaveValue('E2E Stay 01');
  await expect(stay('E2E Stay 01')).toBeVisible();
  await page.getByLabel('Sharing', { exact: true }).selectOption('2-sharing');
  expect(new URL(page.url()).searchParams.get('a.sharing')).toBe('2-sharing');
  await expect(page.getByText('No listings match these filters')).toBeVisible();
  await page.reload();
  await expect(page.getByLabel('Sharing', { exact: true })).toHaveValue('2-sharing');
  await expect(page.getByText('No listings match these filters')).toBeVisible();
  await page.getByRole('button', { name: 'Clear filters', exact: true }).click();
  await expect(stay('E2E Stay 01')).toBeVisible();
  expect(new URL(page.url()).search).toBe('');
});
