import { readFileSync } from 'node:fs';
import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';

// Moving between pages, the shrinking header and the listing card's click area.

test('a new page opens at its top; Back returns to where the visitor was', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 800 });
  await page.goto('/');
  await page.locator('footer').getByRole('link', { name: 'Listings', exact: true }).click();
  await expect(page).toHaveURL('/browse');
  await expect(page.getByRole('heading', { name: /in Bengaluru$/, level: 1 })).toBeVisible();
  await expect.poll(() => page.evaluate(() => scrollY)).toBe(0);
  await page.goBack();
  await expect(page).toHaveURL('/');
  await expect.poll(() => page.evaluate(() => scrollY)).toBeGreaterThan(500);
});

test('footer links to a homepage section go to that section from another page', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 800 });
  await page.goto('/saved');
  await page.locator('footer').getByRole('link', { name: 'Local Updates', exact: true }).click();
  await expect(page).toHaveURL('/#local-updates');
  await expect(page.getByRole('heading', { name: 'Local Updates', level: 2 })).toBeInViewport();
});

for (const width of [1280, 390]) {
  test(`only the useful part of the header stays while scrolling at ${width}px`, async ({ page }) => {
    await page.setViewportSize({ width, height: 844 });
    await page.goto('/');
    await expect(page.getByRole('heading', { name: 'Community', level: 2 })).toBeAttached();
    await page.evaluate(() => window.scrollTo(0, 900));
    await expect(page.getByRole('button', { name: 'Need Help?' })).not.toBeInViewport();
    await expect(page.locator('header').getByRole('link', { name: /^Domlur\.com/ })).toBeInViewport();
    const chips = page.getByRole('navigation', { name: 'Categories' });
    if (width < 1024) {
      await expect(chips).not.toBeInViewport();
    } else {
      // The chips sit directly under the brand row: no gap, no overlap.
      const header = (await page.locator('header').boundingBox())!;
      const row = (await chips.boundingBox())!;
      expect(Math.abs(header.y + header.height - row.y)).toBeLessThanOrEqual(1);
    }
  });
}

test('the photo on a listing card opens the listing, and its heart only saves', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 800 });
  await page.goto('/directory/pg-rentals');
  const card = page.getByRole('region', { name: 'Results' }).locator('li').first();
  const href = await card.getByRole('link', { name: 'View details' }).getAttribute('href');
  await card.getByRole('button', { name: 'Save property' }).click();
  await expect(card.getByRole('button', { name: 'Remove saved property' })).toBeVisible();
  await expect(page).toHaveURL('/directory/pg-rentals');
  await card.getByRole('button', { name: 'Remove saved property' }).click();
  // Just outside the heart still saves; only the rest of the photo opens the listing.
  const heart = (await card.getByRole('button', { name: 'Save property' }).boundingBox())!;
  await page.mouse.click(heart.x + heart.width / 2, heart.y + heart.height + 6);
  await expect(card.getByRole('button', { name: 'Remove saved property' })).toBeVisible();
  await expect(page).toHaveURL('/directory/pg-rentals');
  const box = (await card.boundingBox())!;
  await page.mouse.click(box.x + 40, box.y + 60);
  await expect(page).toHaveURL(href!);
});

test('nothing on the homepage moves for visitors who prefer reduced motion', async ({ page }) => {
  await page.emulateMedia({ reducedMotion: 'reduce' });
  await page.goto('/');
  await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
  await expect.poll(() => page.evaluate(() => document.getAnimations().filter((a) => a.playState === 'running').length)).toBe(0);
});

test('the header menus follow the pointer from chip to chip and back', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 800 });
  await page.goto('/');
  const chips = page.getByRole('navigation', { name: 'Categories' });
  const chip = (name: string) => chips.getByRole('link', { name, exact: true }).first();
  const open = (name: string) => expect(chip(name)).toHaveAttribute('aria-controls', 'category-mega-menu');
  for (const name of ['Services', 'Vehicles', 'Services', 'Vehicles']) {
    await chip(name).hover();
    await open(name);
  }
  await page.mouse.move(5, 790);
  await expect(page.locator('#category-mega-menu')).toBeHidden();
});

test('the top bar message changes, waits under the pointer, and holds still for reduced motion', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 800 });
  await page.goto('/');
  const bar = page.locator('header');
  const first = bar.getByRole('link', { name: 'Find homes, food and services near you' });
  const second = bar.getByRole('link', { name: 'Explore the history and places of Domlur' });
  await expect(first).toBeVisible();
  await expect(second).toBeVisible({ timeout: 8000 });
  await second.hover();
  await page.waitForTimeout(5500);
  await expect(second).toBeVisible();

  await page.emulateMedia({ reducedMotion: 'reduce' });
  await page.reload();
  await expect(first).toBeVisible();
  await page.waitForTimeout(5500);
  await expect(first).toBeVisible();
});

for (const width of [1280, 390]) {
  test(`the help panel shows whether support is open, one answer at a time, and closes on an outside click at ${width}px`, async ({ page }) => {
    await page.setViewportSize({ width, height: 844 });
    await page.clock.setFixedTime(new Date('2026-12-29T18:00:00+05:30')); // a Tuesday evening in Bengaluru
    await page.goto('/');
    const trigger = page.getByRole('button', { name: 'Need Help?', exact: true });
    const help = page.getByRole('dialog', { name: 'Need help?', exact: true });
    await trigger.click();
    await expect(help.getByText('Open now')).toBeVisible();
    await expect(help.getByRole('link', { name: 'WhatsApp us (opens in a new tab)' })).toHaveAttribute('target', '_blank');
    await help.getByText('How do I reset my password?').click();
    await expect(help.getByText('Forgot password?')).toBeVisible();
    await help.getByText('How do I advertise my business?').click();
    await expect(help.getByText('Forgot password?')).toBeHidden();
    // Let the opening movement finish; the "Open now" pulse repeats forever, so it is not waited for.
    await help.evaluate((el) => Promise.all(el.getAnimations({ subtree: true }).filter((a) => a.effect?.getTiming().iterations !== Infinity).map((a) => a.finished)));
    expect((await new AxeBuilder({ page }).include('#header-help').withTags(['wcag2a', 'wcag2aa']).analyze()).violations).toEqual([]);
    await page.mouse.click(5, 5);
    await expect(help).toBeHidden();
    await page.clock.setFixedTime(new Date('2026-12-27T12:00:00+05:30')); // a Sunday
    await trigger.click();
    await expect(help.getByText('Closed now')).toBeVisible();
  });
}

test('the header shows how many listings are saved, and its hint gives way to typing', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 800 });
  await page.goto('/directory/pg-rentals');
  const account = page.getByRole('navigation', { name: 'Account' });
  const saved = account.getByRole('link', { name: 'Saved', exact: true });
  await expect(saved).toHaveText('Saved');
  const cards = page.getByRole('region', { name: 'Results' }).locator('li');
  await cards.nth(0).getByRole('button', { name: 'Save property' }).click();
  await expect(saved).toHaveText('1Saved');
  await cards.nth(1).getByRole('button', { name: 'Save property' }).click();
  await expect(saved).toHaveText('2Saved');
  await page.reload();
  await expect(saved).toHaveText('2Saved');
  for (const i of [0, 1]) await cards.nth(i).getByRole('button', { name: 'Remove saved property' }).click();
  await expect(saved).toHaveText('Saved');

  const box = page.getByLabel('Search Domlur').first();
  const hint = page.locator('header').getByText(/^Search (flats|PG|2 BHK|by area)/).first();
  await expect(hint).toBeVisible();
  await box.fill('studio');
  await expect(hint).toBeHidden();
});

test('the bell shows unread alerts and the number drops as they are read', async ({ page }) => {
  await page.setViewportSize({ width: 1280, height: 800 });
  const token = JSON.parse(readFileSync(process.env.E2E_TOKENS_FILE ?? '/tmp/domlur-e2e-tokens.json', 'utf8'))['stay.owner@e2e.test'] as string;
  await page.addInitScript((v) => localStorage.setItem('flatxhub_token', v), token);
  const alerts = [1, 2].map((id) => ({ id, title: `Alert ${id}`, message: 'Test', type: 'info', is_read: false, created_at: '2026-12-01T10:00:00Z' }));
  await page.route('**/api/v1/notifications', async (route) => {
    const response = await route.fetch();
    await route.fulfill({ response, json: { ...(await response.json()), data: alerts } });
  });
  await page.route('**/api/v1/notifications/*/read', async (route) => {
    // The browser asks permission first (OPTIONS), so allow exactly the headers it asks for.
    const asked = await route.request().headerValue('access-control-request-headers');
    const headers = { 'access-control-allow-origin': '*', 'access-control-allow-headers': asked ?? '' };
    if (route.request().method() === 'POST') alerts[0].is_read = true;
    await route.fulfill({ json: { ok: true, data: { is_read: true } }, headers });
  });
  await page.goto('/notifications');
  const bell = page.getByRole('navigation', { name: 'Account' }).getByRole('link', { name: 'Alerts', exact: true });
  await expect(bell).toHaveText('2Alerts');
  await page.getByRole('button', { name: /Alert 1/ }).click();
  await expect(bell).toHaveText('1Alerts');
});

for (const width of [1280, 390]) {
  test(`the account menu names the visitor and opens their pages at ${width}px`, async ({ page }) => {
    await page.setViewportSize({ width, height: 700 });
    const token = JSON.parse(readFileSync(process.env.E2E_TOKENS_FILE ?? '/tmp/domlur-e2e-tokens.json', 'utf8'))['stay.owner@e2e.test'] as string;
    await page.addInitScript((v) => localStorage.setItem('flatxhub_token', v), token);
    await page.goto('/');
    const phone = width < 1024;
    if (phone) await page.getByRole('navigation', { name: 'Primary' }).getByRole('button', { name: 'Profile' }).click();
    else await page.getByRole('navigation', { name: 'Account' }).getByRole('button').hover();
    const menu = phone ? page.getByRole('dialog', { name: 'My account' }) : page.getByRole('navigation', { name: 'Account' });
    await expect(menu.getByText('stay.owner@e2e.test')).toBeVisible();
    for (const name of ['Interested', 'Applications', 'Messages', 'Notifications', 'Contact pass', 'My business', 'My Profile']) await expect(menu.getByRole('link', { name, exact: true })).toBeVisible();
    await menu.getByRole('link', { name: 'My Profile', exact: true }).click();
    await expect(page).toHaveURL('/profile');
  });
}

test('the area list puts Domlur first and can be searched', async ({ page }) => {
  await page.goto('/');
  const area = page.getByRole('combobox', { name: 'Area', exact: true });
  await area.click();
  const options = page.getByRole('listbox', { name: 'Area' }).getByRole('option');
  await expect(options.nth(1)).toHaveAccessibleName('Domlur');
  const find = page.getByRole('combobox', { name: 'Find an area' });
  await expect(find).toBeFocused();
  await find.fill('zzzz');
  await expect(options).toHaveCount(0);
  await expect(page.getByText('Nothing matches “zzzz”')).toBeVisible();
  await page.keyboard.press('Enter');
  await expect(find).toBeVisible();
  await find.fill('doml');
  await expect(options).toHaveCount(1);
  await page.keyboard.press('Enter');
  await expect(area).toHaveText('Domlur');
  await expect(area).toBeFocused();
});
