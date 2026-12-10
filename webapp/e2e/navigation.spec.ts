import { existsSync, readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import AxeBuilder from '@axe-core/playwright';
import { expect, test, type Page } from '@playwright/test';

/** Picks an option in one of the site's styled dropdowns (SelectMenu). */
async function choose(page: Page, name: string, option: string) {
  await page.getByRole('combobox', { name }).click();
  await page.getByRole('listbox', { name }).getByRole('option', { name: option, exact: true }).click();
  await expect(page.getByRole('combobox', { name })).toHaveText(option);
}

// Navigation regressions. This build runs with the marketplace ON (see `npm run e2e`); the flag-off destination is a build-time
// constant, so it is checked by building without VITE_MARKETPLACE_ENABLED: then both menus must link to /browse?q=pg.
const TOKENS_FILE = process.env.E2E_TOKENS_FILE ?? '/tmp/domlur-e2e-tokens.json';
const tokens = () => JSON.parse(readFileSync(TOKENS_FILE, 'utf8')) as Record<string, string>;

test.describe('header: categories (marketplace on)', () => {
  const CHIPS = ['House/Flat', 'PG & Hostels', 'Commercial', 'Services', 'Vehicles', 'Furniture', 'Jobs'];
  const MORE = ['Mobiles & Electronics', 'Fashion & Beauty', 'Pets', 'Agriculture & Farming', 'Real Estate', 'Restaurants', 'Clinics & Hospitals', 'Gyms & Fitness', 'Grocery Stores', 'Salons & Spas'];

  test('desktop: category chips and the More menu open real category pages', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto('/');
    const bar = page.getByRole('navigation', { name: 'Categories' });
    for (const name of CHIPS) await expect(bar.getByRole('link', { name, exact: true })).toBeVisible();
    await bar.getByRole('link', { name: 'PG & Hostels' }).click();
    await expect(page).toHaveURL(/\/directory\/pg-rentals$/);
    await expect(page.getByRole('heading', { name: 'PGs & Hostels in Bengaluru' }).first()).toBeVisible();
    await expect(bar.getByRole('link', { name: 'PG & Hostels' })).toHaveAttribute('aria-current', 'page');

    await bar.getByRole('button', { name: 'More' }).click();
    const menu = page.getByRole('region', { name: 'More categories' });
    for (const name of MORE) await expect(menu.getByRole('link', { name, exact: true })).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(menu).toBeHidden();
    await bar.getByRole('button', { name: 'More' }).click();
    await menu.getByRole('link', { name: 'Pets', exact: true }).click();
    await expect(page).toHaveURL(/\/directory\/pets$/);
    await expect(page.getByRole('heading', { name: 'Pets in Bengaluru', level: 1 })).toBeVisible();
  });

  test('mobile: the Categories tab opens a sheet with every category', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto('/');
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(390);
    await page.getByRole('navigation', { name: 'Primary' }).getByRole('button', { name: 'Categories' }).click();
    const sheet = page.getByRole('dialog', { name: 'All categories' });
    for (const name of [...CHIPS, ...MORE]) await expect(sheet.getByRole('link', { name, exact: true })).toBeVisible();
    await sheet.getByRole('link', { name: 'Jobs', exact: true }).click();
    await expect(page).toHaveURL(/\/directory\/jobs$/);
    await expect(sheet).toBeHidden();
  });

  test('header search sends the keyword and location to the property search', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto('/directory');
    await page.getByRole('combobox', { name: 'Location' }).first().click();
    await page.getByRole('listbox', { name: 'Location' }).getByRole('option', { name: 'Domlur', exact: true }).click();
    await expect(page.getByRole('combobox', { name: 'Location' }).first()).toHaveText('Domlur');
    await page.getByLabel('Search Domlur').first().fill('2 BHK');
    await page.getByRole('button', { name: 'Search site' }).first().click();
    await expect(page).toHaveURL(/\/browse\?q=2%20BHK%20Domlur$/);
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
  await expect(page.getByRole('heading', { name: /in Bengaluru$/, level: 1 })).toBeVisible();
  await page.reload();
  await expect(page.getByRole('heading', { name: /in Bengaluru$/, level: 1 })).toBeVisible();
});

for (const width of [1440, 390]) {
  test(`header help opens contact details and returns focus when closed at ${width}px`, async ({ page }) => {
    await page.setViewportSize({ width, height: 844 });
    await page.goto('/');
    const trigger = page.getByRole('button', { name: 'Need Help?', exact: true });
    const help = page.getByRole('dialog', { name: 'Need help?', exact: true });
    await trigger.focus();
    await page.keyboard.press('Enter');
    await expect(help).toBeVisible();
    await expect(help.getByRole('link', { name: /Call support/ })).toHaveAttribute('href', 'tel:+917386258844');
    await expect(help.getByRole('link', { name: /Email support/ })).toHaveAttribute('href', 'mailto:hello@domlur.com');
    await help.getByText('How do I reset my password?', { exact: true }).click();
    await expect(help.getByText('Forgot password?', { exact: true })).toBeVisible();
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(width);

    await page.keyboard.press('Escape');
    await expect(help).toBeHidden();
    await expect(trigger).toBeFocused();
    await trigger.click();
    await help.getByRole('button', { name: 'Close help' }).click();
    await expect(help).toBeHidden();
    await expect(trigger).toBeFocused();
    await expect(page).toHaveURL('/');
  });
}

for (const width of [1440, 390]) {
  test(`All Listings links and browser history at ${width}px`, async ({ page }) => {
    await page.setViewportSize({ width, height: 900 });
    await page.goto('/');
    // Phones have no footer; the "Rent / Buy" shortcut under the home search leads to the same page.
    const allListings = width < 768
      ? page.getByRole('link', { name: 'Rent / Buy', exact: true })
      : page.locator('footer').getByRole('link', { name: 'Listings', exact: true });
    await allListings.click();
    await expect(page.getByRole('heading', { name: /in Bengaluru$/, level: 1 })).toBeVisible();
    await page.goBack();
    await expect(page).toHaveURL('/');
    await page.goForward();
    await expect(page).toHaveURL('/browse');
    if (width < 768) await page.goto('/');
    await allListings.click();
    await expect(page.getByRole('heading', { name: /in Bengaluru$/, level: 1 })).toBeVisible();
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBeTruthy();
  });
}

// CI's fallback font (DejaVu Sans) is much wider than the fonts most machines use, and once pushed the header off
// screen only there. Widening every glyph here makes that failure show up on any machine.
test('the header fits even with a much wider font', async ({ page }) => {
  for (const width of [360, 390, 1024, 1280]) {
    await page.setViewportSize({ width, height: 900 });
    await page.goto('/');
    await page.addStyleTag({ content: 'body, body * { letter-spacing: 0.06em !important; }' });
    await expect(page.getByRole('navigation', { name: 'Account' })).toBeVisible();
    expect(await page.evaluate(() => document.querySelector('header')!.scrollWidth), `header at ${width}px`).toBeLessThanOrEqual(width);
    const account = (await page.getByRole('navigation', { name: 'Account' }).boundingBox())!;
    expect(account.x + account.width, `account links at ${width}px`).toBeLessThanOrEqual(width);
  }
});

test('the footer is hidden on phones only', async ({ page }) => {
  await page.goto('/');
  for (const [width, shown] of [[390, false], [767, false], [768, true], [1440, true]] as const) {
    await page.setViewportSize({ width, height: 900 });
    await expect(page.locator('footer')).toBeVisible({ visible: shown });
  }
});

test('every directory category opens', async ({ page, request }) => {
  const response = await request.get('http://127.0.0.1:8000/api/v1/marketplace/categories');
  const categories = (await response.json()).data;
  // Sixteen so the home grid (eight columns) fills exactly two rows with no empty cell.
  expect(categories).toHaveLength(16);
  for (const category of categories) {
    await page.goto(`/directory/${category.slug}`);
    await expect(page.getByRole('heading', { name: category.slug === 'pg-rentals' ? 'PGs & Hostels in Bengaluru' : `${category.name} in Bengaluru`, exact: true }).first()).toBeVisible();
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBeTruthy();
  }
});

test('properties: the filters narrow the results, live in the URL and clear', async ({ page }) => {
  await page.goto('/browse');
  const rail = page.getByRole('complementary', { name: 'Filters' });
  const results = page.getByText(/^\d+ propert(y|ies) found$/);

  await expect(rail).toBeVisible();
  // Every filter the page offers is present, so a layout change cannot quietly drop one.
  for (const section of ['Property type', 'Locality', 'Bedrooms', 'Furnishing', 'Suitable for']) {
    await expect(rail.getByText(section, { exact: true })).toBeVisible();
  }
  const before = Number((await results.textContent())!.split(' ')[0]);
  expect(before).toBeGreaterThan(1);

  // A filter must actually filter, not just look selected.
  await rail.getByLabel('Maximum monthly budget').selectOption('10000');
  await expect(page).toHaveURL(/max=10000/);
  await expect.poll(async () => Number((await results.textContent())!.split(' ')[0])).toBeLessThan(before);
  await expect(page.getByRole('button', { name: 'Remove Up to ₹10,000 filter' })).toBeVisible();

  await rail.getByRole('button', { name: 'Clear all' }).click();
  await expect.poll(async () => Number((await results.textContent())!.split(' ')[0])).toBe(before);
  await expect(page.getByRole('heading', { name: 'Properties for rent in Bengaluru', level: 1 })).toBeVisible();
});

test('home search combines the query, category and area into the browse URL', async ({ page }) => {
  await page.goto('/');
  // The area select used to be inert markup: it had no value and no handler, so picking a neighbourhood did nothing.
  await page.getByRole('combobox', { name: 'Area' }).click();
  const areas = page.getByRole('listbox', { name: 'Area' }).getByRole('option');
  await expect(areas).not.toHaveCount(1);
  await areas.filter({ hasText: 'Domlur' }).click();
  await expect(page.getByRole('combobox', { name: 'Area' })).toHaveText('Domlur');
  await page.getByLabel('Search', { exact: true }).fill('Fictional Area Query');
  await page.getByRole('button', { name: 'Search', exact: true }).click();
  // No category chosen: a property search, with the area folded into the keywords.
  await expect(page).toHaveURL(/\/browse\?q=/);
  await expect(page.getByLabel('Search listings')).toHaveValue('Fictional Area Query Domlur');
});

test('home search with a category opens that category with the keyword and area', async ({ page }) => {
  await page.goto('/');
  await choose(page, 'Area', 'Domlur');
  // Keyboard works too: open with Enter, type to jump, Enter to pick.
  const category = page.getByRole('combobox', { name: 'Category' });
  await category.focus();
  await page.keyboard.press('Enter');
  await expect(category).toHaveAttribute('aria-expanded', 'true');
  // Categories come from the API; wait until they are in the list before typing.
  await expect(page.getByRole('listbox', { name: 'Category' }).getByRole('option', { name: 'PG & Hostels' })).toBeAttached();
  await page.keyboard.type('PG');
  await page.keyboard.press('Enter');
  await expect(category).toHaveText('PG & Hostels');
  await expect(category).toHaveAttribute('aria-expanded', 'false');
  await page.getByLabel('Search', { exact: true }).fill('E2E Stay 01');
  await page.getByRole('button', { name: 'Search', exact: true }).click();
  await expect(page).toHaveURL(/\/directory\/pg-rentals\?q=E2E\+Stay\+01&locality=domlur$/);
  await expect(page.getByRole('heading', { name: 'PGs & Hostels in Bengaluru' })).toBeVisible();
  await expect(page.getByRole('region', { name: 'Results' }).locator('li a').filter({ hasText: 'E2E Stay 01' })).toBeVisible();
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
  await page.getByRole('checkbox', { name: 'Twin', exact: true }).click();
  await expect(page.getByRole('checkbox', { name: 'Twin', exact: true })).toBeChecked();
  expect(new URL(page.url()).searchParams.get('a.sharing')).toBe('2-sharing');
  await expect(page.getByText('No listings match these filters')).toBeVisible();
  await page.reload();
  await expect(page.getByRole('checkbox', { name: 'Twin', exact: true })).toBeChecked();
  await expect(page.getByText('No listings match these filters')).toBeVisible();
  await page.getByRole('button', { name: 'Clear filters', exact: true }).click();
  await expect(stay('E2E Stay 01')).toBeVisible();
  expect(new URL(page.url()).search).toBe('');
});

// 768 (tablet) and 1024 (small laptop) once overflowed by the footer grid and the header chips row.
for (const width of [390, 768, 1024, 1440]) {
  test(`home search and local business discovery at ${width}px`, async ({ page }) => {
    await page.setViewportSize({ width, height: 900 });
    await page.goto('/');
    await expect(page.getByRole('heading', { name: 'Everything you need in Domlur', level: 1 })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Search', exact: true })).toBeVisible();
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(width);
    for (const heading of ['Popular Categories', 'Featured Listings', 'Real Estate in Domlur', 'Local Updates', 'Community']) {
      await expect(page.getByRole('heading', { name: heading, level: 2 })).toBeVisible();
    }
    // The quick links under the search bar are real destinations.
    await expect(page.getByRole('link', { name: 'Food', exact: true })).toHaveAttribute('href', '/directory/restaurants');
    await expect(page.getByRole('link', { name: 'Hospitals', exact: true })).toHaveAttribute('href', '/directory/clinics-hospitals');
    const categories = page.getByRole('heading', { name: 'Popular Categories' }).locator('xpath=ancestor::section');
    await categories.getByRole('link', { name: /PG \/ Rentals/ }).click();
    await expect(page).toHaveURL('/directory/pg-rentals');
  });
}

test('directory category search narrows the available destinations', async ({ page }) => {
  await page.goto('/directory');
  const search = page.getByRole('searchbox', { name: 'Find a category' });
  const categories = page.locator('main');
  await expect(categories.getByRole('link', { name: /PG \/ Rentals/ })).toBeVisible();
  await search.fill('fitness');
  await expect(categories.getByRole('link', { name: /PG \/ Rentals/ })).toHaveCount(0);
  await categories.getByRole('link', { name: /Gyms & Fitness/ }).click();
  await expect(page).toHaveURL('/directory/gyms-fitness');
});

test('directory page: filter tabs, searching by type, and type shortcuts', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 900 });
  await page.goto('/directory');
  const main = page.locator('main');
  const names = main.getByRole('listitem').getByRole('heading', { level: 2 });
  await expect(names).toHaveCount(16);

  await main.getByRole('button', { name: 'Property & stays', exact: true }).click();
  await expect(names).toHaveText(['PG / Rentals', 'Real Estate']);
  // A word that only appears among a category's type choices still finds it, across all categories.
  await page.getByRole('searchbox', { name: 'Find a category' }).fill('sofa');
  await expect(names).toHaveText(['Home & Furniture']);
  await page.getByRole('button', { name: 'Clear search' }).click();
  await expect(names).toHaveCount(16);

  await main.getByRole('list', { name: 'PG / Rentals types' }).getByRole('link', { name: 'PG for Women' }).click();
  await expect(page).toHaveURL('/directory/pg-rentals?a.gender=Women');

  await page.setViewportSize({ width: 390, height: 844 });
  await page.goto('/directory');
  await expect(names).toHaveCount(16);
  expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(390);
});

test.describe('header category menus on hover (desktop)', () => {
  test.skip(process.env.VITE_MARKETPLACE_ENABLED === 'false', 'directory categories only exist with the marketplace on');

  test('hovering a chip opens its menu, and a shortcut opens the filtered results', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto('/');
    const nav = page.getByRole('navigation', { name: 'Categories' });
    await nav.getByRole('link', { name: 'Vehicles', exact: true }).hover();
    const menu = page.getByRole('region', { name: 'Vehicles menu' });
    await expect(menu).toBeVisible();
    await expect(menu.getByRole('link', { name: 'Cars', exact: true })).toHaveAttribute('href', '/directory/vehicles?a.vehicle_type=Car');
    await expect(menu.getByRole('link', { name: /Post ad/ })).toHaveAttribute('href', '/post');

    // Moving to another chip switches the menu; the pointer can travel into the menu without it closing.
    await nav.getByRole('link', { name: 'House/Flat', exact: true }).hover();
    const homes = page.getByRole('region', { name: 'House/Flat menu' });
    await expect(homes).toBeVisible();
    await expect(menu).toHaveCount(0);
    await homes.getByRole('link', { name: 'Rent: Apartments & Flats' }).click();
    await expect(page).toHaveURL('/directory/real-estate?a.property_type=Flat&a.listing_for=Rent');
    await expect(homes).toHaveCount(0);
  });

  test('keyboard: Down arrow moves into the menu and Escape closes it back to the chip', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto('/');
    const chip = page.getByRole('navigation', { name: 'Categories' }).getByRole('link', { name: 'Services', exact: true });
    await chip.focus();
    await page.keyboard.press('ArrowDown');
    const menu = page.getByRole('region', { name: 'Services menu' });
    await expect(menu).toBeVisible();
    await expect(menu.getByRole('link').first()).toBeFocused();
    await page.keyboard.press('Escape');
    await expect(menu).toHaveCount(0);
    await expect(chip).toBeFocused();
  });

  test('keyboard: a menu opened before its options arrive still lands on the first option', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.route('**/marketplace/categories/home-services', async (route) => {
      await new Promise((done) => setTimeout(done, 1500));
      await route.continue();
    });
    await page.goto('/');
    await page.getByRole('navigation', { name: 'Categories' }).getByRole('link', { name: 'Services', exact: true }).focus();
    await page.keyboard.press('ArrowDown');
    const menu = page.getByRole('region', { name: 'Services menu' });
    await expect(menu.locator('ul[aria-busy="true"]')).toBeVisible();
    await expect(menu.locator('ul[aria-busy="true"]')).toHaveCount(0);
    await expect(menu.getByRole('link').first()).toBeFocused();
  });

  test('on a phone a chip is a plain link (no hover menu)', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto('/');
    await page.getByRole('navigation', { name: 'Categories' }).getByRole('link', { name: 'PG & Hostels', exact: true }).click();
    await expect(page).toHaveURL('/directory/pg-rentals');
    await expect(page.getByRole('region', { name: /menu$/ })).toHaveCount(0);
  });
});

test.describe('category menu content: pictures, links and accessibility', () => {
  const MENU_CHIPS = ['House/Flat', 'PG & Hostels', 'Commercial', 'Services', 'Vehicles', 'Furniture', 'Jobs'];

  test.describe('in the browser (desktop)', () => {
    test.skip(process.env.VITE_MARKETPLACE_ENABLED === 'false', 'directory categories only exist with the marketplace on');

    for (const chip of MENU_CHIPS) {
      test(`${chip}: every picture loads and every link has a name and a site-relative href`, async ({ page }) => {
        await page.setViewportSize({ width: 1440, height: 900 });
        await page.goto('/');
        await page.getByRole('navigation', { name: 'Categories' }).getByRole('link', { name: chip, exact: true }).hover();
        const menu = page.getByRole('region', { name: `${chip} menu` });
        await expect(menu).toBeVisible();
        const links = menu.getByRole('link');
        await expect(links.first()).toBeVisible();
        await expect.poll(() => links.count()).toBeGreaterThan(2);

        // Pictures are lazy and decorative: wait until every one has decoded rather than sleeping.
        await expect
          .poll(() => menu.locator('img').evaluateAll((imgs) => imgs.filter((i) => !(i as HTMLImageElement).complete || (i as HTMLImageElement).naturalWidth === 0).map((i) => (i as HTMLImageElement).src)))
          .toEqual([]);
        expect(await menu.locator('img').count()).toBeGreaterThan(0);
        for (const alt of await menu.locator('img').evaluateAll((imgs) => imgs.map((i) => i.getAttribute('alt')))) expect(alt).toBe('');

        const found = await links.evaluateAll((els) =>
          els.map((a) => ({ name: (a.getAttribute('aria-label') ?? a.textContent ?? '').trim(), href: a.getAttribute('href') ?? '' })),
        );
        for (const { name, href } of found) {
          expect(name, `link to ${href} needs a name`).not.toBe('');
          expect(href.startsWith('/'), `${name}: href ${href}`).toBe(true);
          expect(/^\/(directory\/|post$|browse)/.test(href), `${name}: unexpected destination ${href}`).toBe(true);
        }
        expect(found.some((l) => l.href.startsWith('/directory/'))).toBe(true);
      });
    }

    test('no serious or critical axe violations with the Vehicles menu open', async ({ page }) => {
      await page.setViewportSize({ width: 1440, height: 900 });
      await page.goto('/');
      await page.getByRole('navigation', { name: 'Categories' }).getByRole('link', { name: 'Vehicles', exact: true }).hover();
      const menu = page.getByRole('region', { name: 'Vehicles menu' });
      await expect(menu.getByRole('link', { name: 'Cars', exact: true })).toBeVisible();
      await expect.poll(() => menu.locator('img').evaluateAll((imgs) => imgs.every((i) => (i as HTMLImageElement).complete))).toBe(true);
      const results = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']).analyze();
      await expect(menu).toBeVisible();
      const bad = results.violations.filter((v) => v.impact === 'serious' || v.impact === 'critical');
      expect(bad.map((v) => ({ rule: v.id, nodes: v.nodes.map((node) => ({ target: node.target, detail: node.failureSummary })) }))).toEqual([]);
    });
  });

  test('every picture named in megaMenus.ts exists under public/', () => {
    const source = readFileSync(resolve(process.cwd(), 'src/lib/megaMenus.ts'), 'utf8');
    const block = /const MENU_PHOTOS = new Set\(\[([\s\S]*?)\]\)/.exec(source)?.[1] ?? '';
    const names = [...block.matchAll(/'([a-z0-9-]+)'/g)].map((m) => m[1]);
    expect(names.length).toBeGreaterThan(20);
    const missing = names.filter((n) => !existsSync(resolve(process.cwd(), `public/menu/${n}.webp`)));
    expect(missing).toEqual([]);

    const promos = [...source.matchAll(/photo: '(\/[^']+)'/g)].map((m) => m[1]);
    expect(promos.length).toBe(MENU_CHIPS.length);
    expect(promos.filter((p) => !existsSync(resolve(process.cwd(), `public${p}`)))).toEqual([]);
  });
});
