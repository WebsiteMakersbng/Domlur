import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { readdirSync, readFileSync } from 'node:fs';

const TABS: [tab: string, path: string, heading: RegExp][] = [
  ['Overview', '/about', /A Historic Neighbourhood/],
  ['History', '/about/history', /The History of Domlur/],
  ['Inscriptions', '/about/inscriptions', /Hero Stones/],
  ['Domlur Today', '/about/domlur-today', /Domlur Today/],
  ['IT & Corporate', '/about/it-and-corporate', /IT and Corporate/],
  ['Defence', '/about/defence', /Defence Establishments/],
  ['Roads', '/about/road-connectivity', /Road Connectivity/],
  ['Public Transport', '/about/public-transport', /Domlur TTMC/],
  ['Places to Visit', '/about/places-to-visit', /Top Places to Visit/],
  ['Why Domlur', '/about/why-domlur', /Important Part of East Bengaluru/],
];

for (const width of [1440, 390]) {
  test(`every About Domlur tab opens its own section, fits and is accessible at ${width}px`, async ({ page }) => {
    await page.setViewportSize({ width, height: 900 });
    await page.goto('/about');
    const tabs = page.getByRole('navigation', { name: 'About Domlur sections' });
    await expect(tabs.getByRole('link')).toHaveCount(TABS.length);
    for (const [tab, path, heading] of TABS) {
      await tabs.getByRole('link', { name: tab, exact: true }).click();
      await expect(page).toHaveURL(new RegExp(`${path}$`));
      await expect(page.getByRole('article').getByRole('heading', { level: 2 })).toHaveText(heading);
      await expect(tabs.locator('[aria-current="page"]')).toHaveText(tab);
      await expect(tabs.locator('[aria-current="page"]')).toBeInViewport({ ratio: 1 });
      expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(width);
      const { violations } = await new AxeBuilder({ page }).include('main').withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']).analyze();
      expect(violations.map((v) => `${tab}: ${v.id} ${v.nodes[0].target}`)).toEqual([]);
    }
  });
}

test('About Domlur: direct links, Next, Back and unknown sections', async ({ page }) => {
  await page.goto('/about/history');
  await expect(page).toHaveTitle('History | About Domlur | Domlur.com');
  await page.getByRole('link', { name: 'Next: Inscriptions' }).click();
  await expect(page).toHaveURL(/\/about\/inscriptions$/);
  await expect(page.getByRole('article').getByRole('heading', { level: 2 })).toBeInViewport();
  await page.goBack();
  await expect(page).toHaveURL(/\/about\/history$/);
  await page.goto('/about/no-such-section');
  await expect(page).toHaveURL(/\/about$/);
});

test('About Domlur is linked from the header, the footer and the phone Categories sheet', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 900 });
  await page.goto('/');
  await page.getByRole('banner').getByRole('link', { name: 'About Domlur' }).click();
  await expect(page).toHaveURL(/\/about$/);
  await page.goto('/');
  await page.getByRole('contentinfo').getByRole('link', { name: 'About Domlur' }).click();
  await expect(page).toHaveURL(/\/about$/);
  await expect(page.getByRole('heading', { level: 1, name: 'About Domlur' })).toBeInViewport();

  await page.setViewportSize({ width: 390, height: 844 });
  await page.goto('/');
  await page.getByRole('navigation', { name: 'Primary' }).getByRole('button', { name: 'Categories' }).click();
  await page.getByRole('dialog', { name: 'All categories' }).getByRole('link', { name: 'About Domlur' }).click();
  await expect(page).toHaveURL(/\/about$/);
});

// The live web server opens a real folder before it tries the app, so a public folder named like a page answers 403 there.
test('no public folder has the same name as a page', () => {
  const pages = [...readFileSync('src/App.tsx', 'utf8').matchAll(/<Route path="([^/":*]+)/g)].map((m) => m[1]);
  expect(pages).toContain('about');
  const folders = readdirSync('public', { withFileTypes: true }).filter((f) => f.isDirectory()).map((f) => f.name);
  expect(folders.filter((f) => pages.includes(f))).toEqual([]);
});
