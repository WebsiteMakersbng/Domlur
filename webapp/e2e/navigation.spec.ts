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
