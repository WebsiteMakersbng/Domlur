import { expect, test, type Page } from '@playwright/test';

// Every heart on the site must end up on the Saved page: directory listings (kept on the device) and
// properties (kept on the account).

async function openSaved(page: Page) {
  await page.getByRole('navigation', { name: 'Account' }).getByRole('link', { name: 'Saved', exact: true }).click();
  await expect(page).toHaveURL('/saved');
  await expect(page.getByRole('heading', { name: 'Saved listings', level: 1 })).toBeVisible();
}

test('a guest sees directory listings saved on the home and category pages, and can remove them', async ({ page }) => {
  await page.goto('/saved');
  await expect(page.getByText("You haven't saved any listings yet.")).toBeVisible();

  await page.goto('/');
  const homeCard = page.getByRole('heading', { name: 'Featured Listings', level: 2 }).locator('xpath=ancestor::section').locator('li').first();
  const first = (await homeCard.getByRole('heading', { level: 3 }).innerText()).trim();
  await homeCard.getByRole('button', { name: /^Save / }).click();

  await page.goto('/directory/pg-rentals');
  const results = page.getByRole('region', { name: 'Results' }).locator('li').filter({ hasNotText: first });
  const result = results.filter({ has: page.getByRole('button', { name: 'Save property' }) }).first();
  const second = (await result.getByRole('heading', { level: 2 }).innerText()).trim();
  await result.getByRole('button', { name: 'Save property' }).click();

  await openSaved(page);
  const cards = page.getByRole('region', { name: /Businesses, services and more/ }).getByRole('listitem');
  await expect(cards.getByRole('heading', { level: 3 })).toHaveText([second, first]); // newest save first

  await cards.filter({ hasText: second }).getByRole('button', { name: /^Remove saved / }).click();
  await expect(cards).toHaveCount(1);
  await page.reload();
  await expect(cards.getByRole('heading', { level: 3 })).toHaveText([first]);

  await cards.getByRole('link', { name: 'View details' }).click();
  await expect(page.getByRole('heading', { name: first, level: 1 })).toBeVisible();
});

test('a saved listing that is no longer available says so and can be cleared', async ({ page }) => {
  await page.goto('/');
  await page.evaluate(() => localStorage.setItem('domlur.pg.saved', JSON.stringify(['e2e-stay-01', 'taken-down-listing'])));
  await page.goto('/saved');
  await expect(page.getByRole('heading', { name: 'E2E Stay 01', level: 3 })).toBeVisible();
  await expect(page.getByText('1 saved listing is no longer available.')).toBeVisible();
  await page.getByRole('button', { name: 'Remove from saved' }).click();
  await expect(page.getByText('no longer available')).toHaveCount(0);
  expect(await page.evaluate(() => localStorage.getItem('domlur.pg.saved'))).toBe('["e2e-stay-01"]');
});

test('a signed-in customer sees a saved property and can remove it from the Saved page', async ({ page }) => {
  await page.goto('/login');
  await page.getByPlaceholder('Email address').fill('double@e2e.test');
  await page.getByPlaceholder('Password', { exact: true }).fill('E2e@Pass123');
  await page.locator('form').getByRole('button', { name: 'Log in', exact: true }).click();
  await expect(page).toHaveURL((url) => url.pathname !== '/login');

  await openSaved(page); // loads (and caches) the empty list first, so a stale cache would show up below
  await expect(page.getByText("You haven't saved any listings yet.")).toBeVisible();

  await page.getByRole('link', { name: 'Browse listings' }).click();
  await page.goto('/browse');
  await page.getByRole('button', { name: 'Save property' }).first().click();
  await expect(page.getByRole('button', { name: 'Remove saved property' })).toHaveCount(1);

  await openSaved(page);
  const properties = page.getByRole('region', { name: /^Properties/ });
  await expect(properties.getByRole('listitem')).toHaveCount(1);
  await properties.getByRole('button', { name: /^Remove saved property/ }).click();
  await expect(page.getByText("You haven't saved any listings yet.")).toBeVisible();
});
