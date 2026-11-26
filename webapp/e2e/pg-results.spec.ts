import { expect, test } from '@playwright/test';

for (const width of [390, 1440]) {
  test(`PG browse, compare and save at ${width}px`, async ({ page }) => {
    await page.setViewportSize({ width, height: 844 });
    await page.goto('/directory/pg-rentals');
    await expect(page.getByRole('heading', { name: 'PGs & Hostels in Bengaluru' })).toBeVisible();
    const results = page.getByRole('region', { name: 'Results' });
    const cards = results.locator('li');
    await expect.poll(() => cards.count()).toBeGreaterThan(2);
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(width);
    await expect.poll(() => cards.first().locator('img').evaluate((image: HTMLImageElement) => image.naturalWidth)).toBeGreaterThan(0);

    if (width < 1024) await page.getByRole('button', { name: 'Filters', exact: true }).click();
    await page.getByRole('checkbox', { name: 'Domlur', exact: true }).click();
    await expect(page.getByRole('checkbox', { name: 'Domlur', exact: true })).toBeChecked();
    if (width < 1024) await page.getByRole('button', { name: 'Show results' }).click();
    await expect(page.getByRole('button', { name: 'Remove Domlur filter' })).toBeVisible();
    // The list keeps showing the previous results while the filtered ones load, so wait for them before saving "the first card".
    await expect(results.getByText('Indiranagar')).toHaveCount(0);

    await cards.first().getByRole('button', { name: 'Save property' }).click();
    await page.reload();
    await expect(cards.first().getByRole('button', { name: 'Remove saved property' })).toBeVisible();
    await cards.first().getByRole('checkbox', { name: 'Compare' }).check();
    await cards.nth(1).getByRole('checkbox', { name: 'Compare' }).check();
    await expect(page.getByText('2 selected', { exact: true })).toBeVisible();
    await page.getByRole('button', { name: /^Compare/ }).click();
    const dialog = page.getByRole('dialog', { name: 'Compare properties' });
    await expect(dialog.getByRole('article')).toHaveCount(2);
    await page.keyboard.press('Escape');
    await expect(dialog).not.toBeVisible();
    await page.getByRole('button', { name: 'List view' }).click();
    await expect(page.getByRole('button', { name: 'List view' })).toHaveAttribute('aria-pressed', 'true');
    await cards.first().getByRole('link', { name: 'View details', exact: true }).click();
    await expect(page).toHaveURL(/\/directory\/pg-rentals\/e2e-stay-/);
  });
}
