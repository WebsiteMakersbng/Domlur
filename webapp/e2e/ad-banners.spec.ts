import { expect, test } from '@playwright/test';

// Sample ad banners are demo data (api/database/seeders/BannerShowcaseSeeder.php); the E2E seeder does not create them, so
// these tests stub the public banners endpoint and check what the page does with up to three of them.
const banner = (id: number, title: string) => ({
  id, title, alt_text: `${title} banner`, target_url: 'https://example.com/offer', image_url: `/marketplace/banners/${id}/image`, sponsored: true, advertiser: `Sponsor ${id}`,
});

test.describe('sponsored banners on a category page', () => {
  test.beforeEach(async ({ page }) => {
    // 1x1 transparent PNG, so the strip has an image to lay out.
    const png = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=', 'base64');
    await page.route('**/marketplace/banners/*/image', (route) => route.fulfill({ contentType: 'image/png', body: png }));
  });

  test('three banners rotate on request, labelled as ads, with the right placement requested', async ({ page }) => {
    const placements: string[] = [];
    await page.route('**/api/v1/marketplace/banners?*', (route) => {
      placements.push(new URL(route.request().url()).searchParams.get('placement') ?? '');
      return route.fulfill({ contentType: 'application/json', body: JSON.stringify({ ok: true, data: [banner(1, 'One'), banner(2, 'Two'), banner(3, 'Three')] }) });
    });
    await page.goto('/directory/vehicles');
    const strip = page.getByRole('region', { name: 'Sponsored' });
    await expect(strip).toBeVisible();
    expect(placements).toContain('cat:vehicles');
    await expect(strip.getByRole('link', { name: /1 of 3/ })).toBeVisible();
    await expect(strip.getByRole('link', { name: /2 of 3/ })).toBeHidden();
    await expect(strip.getByRole('link', { name: /1 of 3/ }).getByText('Ad', { exact: true })).toBeVisible();

    await strip.getByRole('button', { name: 'Show ad 2 of 3' }).click();
    await expect(strip.getByRole('link', { name: /2 of 3/ })).toBeVisible();
    await expect(strip.getByRole('link', { name: /1 of 3/ })).toBeHidden();
    await expect(strip.getByRole('button', { name: 'Show ad 2 of 3' })).toHaveAttribute('aria-current', 'true');
  });

  test('a single banner shows without carousel controls, and no banner leaves no empty slot', async ({ page }) => {
    await page.route('**/api/v1/marketplace/banners?*', (route) => route.fulfill({ contentType: 'application/json', body: JSON.stringify({ ok: true, data: [banner(7, 'Solo')] }) }));
    await page.goto('/directory/jobs');
    const strip = page.getByRole('region', { name: 'Sponsored' });
    await expect(strip).toBeVisible();
    await expect(strip.getByRole('button')).toHaveCount(0);
    // Same 5:1 shape as the home page sponsor card, whatever the image's own shape (here a 1x1 pixel).
    const box = await strip.getByRole('link', { name: /Solo banner/ }).boundingBox();
    expect(box).not.toBeNull();
    expect(box!.width / box!.height).toBeCloseTo(5, 0);

    await page.unroute('**/api/v1/marketplace/banners?*');
    await page.route('**/api/v1/marketplace/banners?*', (route) => route.fulfill({ contentType: 'application/json', body: JSON.stringify({ ok: true, data: [] }) }));
    await page.goto('/directory/pets');
    await expect(page.getByRole('heading', { name: 'Pets in Bengaluru', level: 1 })).toBeVisible();
    await expect(page.getByRole('region', { name: 'Sponsored' })).toHaveCount(0);
  });
});

test('the home page sponsor card rotates up to three banners and can be paused', async ({ page }) => {
  const png = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=', 'base64');
  await page.route('**/marketplace/banners/*/image', (route) => route.fulfill({ contentType: 'image/png', body: png }));
  const requested: string[] = [];
  await page.route('**/api/v1/marketplace/banners?*', (route) => {
    const placement = new URL(route.request().url()).searchParams.get('placement') ?? '';
    requested.push(placement);
    const data = placement === 'home_hero' ? [banner(11, 'Hero one'), banner(12, 'Hero two'), banner(13, 'Hero three')] : [];
    return route.fulfill({ contentType: 'application/json', body: JSON.stringify({ ok: true, data }) });
  });
  await page.goto('/');
  const card = page.getByRole('region', { name: 'Sponsored' });
  await expect(card).toBeVisible();
  expect(requested).toContain('home_hero');
  await expect(card.getByText('Sponsored', { exact: true })).toBeVisible();
  await expect(card.getByRole('link', { name: /1 of 3/ })).toBeVisible();
  await card.getByRole('button', { name: 'Next ad' }).click();
  await expect(card.getByRole('link', { name: /2 of 3/ })).toBeVisible();
  await card.getByRole('button', { name: 'Show ad 3 of 3' }).click();
  await expect(card.getByRole('link', { name: /3 of 3/ })).toBeVisible();
  const pause = card.getByRole('button', { name: 'Pause rotation' });
  await pause.click();
  await expect(pause).toHaveAttribute('aria-pressed', 'true');
});

test('the home page sponsor card moves on by itself, waits under the pointer, swipes, and keeps its controls off the artwork', async ({ page }) => {
  // A 5:1 picture, like a real banner.
  const svg = '<svg xmlns="http://www.w3.org/2000/svg" width="1900" height="380"><rect width="1900" height="380" fill="#0b3d91"/></svg>';
  await page.route('**/marketplace/banners/*/image', (route) => route.fulfill({ contentType: 'image/svg+xml', body: svg }));
  await page.route('**/api/v1/marketplace/banners?*', (route) => {
    const data = route.request().url().includes('home_hero') ? [banner(21, 'First'), banner(22, 'Second'), banner(23, 'Third')] : [];
    return route.fulfill({ contentType: 'application/json', body: JSON.stringify({ ok: true, data }) });
  });
  await page.setViewportSize({ width: 390, height: 844 });
  await page.goto('/');
  const card = page.getByRole('region', { name: 'Sponsored' });
  const slide = (n: number) => card.getByRole('link', { name: new RegExp(`${n} of 3`) });
  await expect(slide(1)).toBeVisible();
  await expect(slide(2)).toBeVisible({ timeout: 9000 });

  await card.hover();
  await page.waitForTimeout(6800);
  await expect(slide(2)).toBeVisible();

  const swipe = (from: number, to: number) => slide(2).evaluate((el, [a, b]) => {
    const touch = (x: number) => [new Touch({ identifier: 1, target: el, clientX: x, clientY: 0 })];
    el.dispatchEvent(new TouchEvent('touchstart', { bubbles: true, touches: touch(a), changedTouches: touch(a) }));
    el.dispatchEvent(new TouchEvent('touchend', { bubbles: true, touches: [], changedTouches: touch(b) }));
  }, [from, to]);
  await swipe(200, 185);
  await expect(slide(2)).toBeVisible();
  await swipe(300, 100);
  await expect(slide(3)).toBeVisible();
  await expect(slide(2)).toBeHidden();

  const art = (await slide(3).boundingBox())!;
  for (const control of [card.getByText('Sponsored', { exact: true }), card.getByRole('button', { name: 'Pause rotation' })]) {
    expect((await control.boundingBox())!.y).toBeGreaterThanOrEqual(art.y + art.height);
  }
});
