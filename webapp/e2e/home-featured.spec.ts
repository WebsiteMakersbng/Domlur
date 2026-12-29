import { expect, test, type APIRequestContext, type Page } from '@playwright/test';

// The home page's Popular Categories pictures and its Featured Listings row (the same card as a category's results).
const API = 'http://127.0.0.1:8000/api/v1';

type Featured = { slug: string; title: string; category: { slug: string; name: string } };

async function featuredFromApi(request: APIRequestContext): Promise<Featured[]> {
  const res = await request.get(`${API}/marketplace/featured`);
  expect(res.ok()).toBeTruthy();
  return (await res.json()).data as Featured[];
}

const section = (page: Page, heading: string) => page.getByRole('heading', { name: heading, level: 2 }).locator('xpath=ancestor::section');

test.describe('home Featured Listings', () => {
  test('shows the first five featured listings in the order the API gives them', async ({ page, request }) => {
    const rows = await featuredFromApi(request);
    expect(rows.length).toBeGreaterThan(0);

    await page.goto('/');
    const cards = section(page, 'Featured Listings').locator('li');

    const expected = rows.slice(0, 5).map((r) => r.title);
    await expect(cards).toHaveCount(expected.length);
    await expect(cards.getByRole('heading', { level: 3 })).toHaveText(expected);
  });

  test('each card shows a price, or the category name in its place, plus a working View details link', async ({ page, request }) => {
    const rows = (await featuredFromApi(request)).slice(0, 5);

    await page.goto('/');
    const cards = section(page, 'Featured Listings').locator('li');
    await expect(cards).toHaveCount(rows.length);

    for (const [i, row] of rows.entries()) {
      const card = cards.nth(i);
      const label = row.category.slug === 'pg-rentals' ? 'PG & Hostels' : row.category.name;
      const escaped = label.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
      await expect(card).toContainText(new RegExp(`₹|Free|${escaped}`));
      await expect(card.getByText('Domlur, Bengaluru')).toBeVisible();
      await expect(card.getByRole('link', { name: 'View details', exact: true }))
        .toHaveAttribute('href', `/directory/${row.category.slug}/${row.slug}`);
    }

    // Following the link opens that listing's own page.
    await cards.first().getByRole('link', { name: 'View details', exact: true }).click();
    await expect(page).toHaveURL(`/directory/${rows[0].category.slug}/${rows[0].slug}`);
    await expect(page.getByRole('heading', { name: rows[0].title, level: 1 })).toBeVisible();
  });

  test('names line up across the row, with or without a price', async ({ page }) => {
    await page.setViewportSize({ width: 1280, height: 900 });
    await page.goto('/');
    const names = section(page, 'Featured Listings').locator('li').getByRole('heading', { level: 3 });
    await expect(names.first()).toBeVisible();
    const tops = await names.evaluateAll((all) => all.map((el) => Math.round(el.getBoundingClientRect().top)));
    expect(Math.max(...tops) - Math.min(...tops)).toBeLessThanOrEqual(1);
  });

  test('saving from the home page survives a reload and can be undone', async ({ page, request }) => {
    const [first] = await featuredFromApi(request);
    const noun = first.category.slug === 'pg-rentals' ? 'property' : 'listing';

    await page.goto('/');
    const card = section(page, 'Featured Listings').locator('li').first();
    const save = card.getByRole('button', { name: `Save ${noun}` });
    await expect(save).toHaveAttribute('aria-pressed', 'false');

    await save.click();
    const remove = card.getByRole('button', { name: `Remove saved ${noun}` });
    await expect(remove).toHaveAttribute('aria-pressed', 'true');

    await page.reload();
    await expect(remove).toBeVisible();

    await remove.click();
    await page.reload();
    await expect(card.getByRole('button', { name: `Save ${noun}` })).toBeVisible();
  });

  test('a listing saved on the home page shows as saved on its category page', async ({ page, request }) => {
    const pg = (await featuredFromApi(request)).slice(0, 5).find((r) => r.category.slug === 'pg-rentals');
    test.skip(!pg, 'no PG listing in the featured row of this data set');

    await page.goto('/');
    const homeCard = section(page, 'Featured Listings').locator('li').filter({ has: page.getByRole('heading', { name: pg!.title, level: 3 }) });
    await homeCard.getByRole('button', { name: 'Save property' }).click();

    await page.goto('/directory/pg-rentals');
    const resultCard = page.getByRole('region', { name: 'Results' }).locator('li').filter({ has: page.getByRole('heading', { name: pg!.title }) });
    await expect(resultCard.getByRole('button', { name: 'Remove saved property' })).toBeVisible();

    // Clean up so later specs start with nothing saved.
    await resultCard.getByRole('button', { name: 'Remove saved property' }).click();
  });

  test('on a phone the row scrolls sideways without widening the page', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto('/');
    const list = section(page, 'Featured Listings').getByRole('list');
    await expect(list.locator('li').first()).toBeVisible();

    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(390);
    const cardCount = await list.locator('li').count();
    if (cardCount > 1) {
      // More than one card: the extra ones sit off to the side, reachable by scrolling the row itself.
      expect(await list.evaluate((el) => el.scrollWidth > el.clientWidth)).toBe(true);
    }
  });
});

test.describe('home Popular Categories', () => {
  test('shows a tile for every category, each linking to its directory page', async ({ page, request }) => {
    const res = await request.get(`${API}/marketplace/categories`);
    const categories = (await res.json()).data as { slug: string; name: string }[];
    expect(categories.length).toBeGreaterThan(0);

    await page.goto('/');
    const area = section(page, 'Popular Categories');
    await expect(area.getByRole('link', { name: /View All Categories/ })).toHaveAttribute('href', '/directory');
    const tiles = area.getByRole('link').filter({ hasNotText: 'View All Categories' });
    await expect(tiles).toHaveCount(categories.length);
    for (const c of categories) {
      await expect(tiles.filter({ hasText: c.name })).toHaveAttribute('href', `/directory/${c.slug}`);
    }
  });

  test('every tile shows a coloured icon, its name and its listing count', async ({ page, request }) => {
    const categories = ((await (await request.get(`${API}/marketplace/categories`)).json()).data) as { name: string; listing_count: number }[];
    await page.goto('/');
    const area = section(page, 'Popular Categories');
    const tiles = area.getByRole('link').filter({ hasNotText: 'View All Categories' });
    await expect(tiles).toHaveCount(categories.length);
    for (const c of categories) {
      const tile = tiles.filter({ hasText: c.name }).first();
      await expect(tile.locator('svg').first()).toBeVisible();
      await expect(tile).toContainText(`${c.listing_count} ${c.listing_count === 1 ? 'Listing' : 'Listings'}`);
    }
  });

  test('keyboard users can reach and open a category tile', async ({ page }) => {
    await page.goto('/');
    const tile = section(page, 'Popular Categories').getByRole('link', { name: /^Restaurants/ });
    await tile.focus();
    await expect(tile).toBeFocused();
    await page.keyboard.press('Enter');
    await expect(page).toHaveURL('/directory/restaurants');
  });
});
