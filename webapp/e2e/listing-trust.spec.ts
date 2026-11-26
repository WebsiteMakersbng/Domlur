import { readFileSync } from 'node:fs';
import { expect, test, type Page } from '@playwright/test';

const TOKENS_FILE = process.env.E2E_TOKENS_FILE ?? '/tmp/domlur-e2e-tokens.json';
const API = 'http://127.0.0.1:8000/api/v1';
async function signIn(page: Page, email: string) {
  const token = (JSON.parse(readFileSync(TOKENS_FILE, 'utf8')) as Record<string, string>)[email];
  await page.addInitScript((v) => localStorage.setItem('flatxhub_token', v), token);
}
async function propertyIds(request: import('@playwright/test').APIRequestContext) {
  const rows = (await (await request.get(`${API}/listings`)).json()).data as Array<{ id: number; title: string }>;
  return rows.filter((l) => l.title.startsWith('E2E Property')).map((l) => l.id);
}

for (const width of [390, 1280]) {
  test(`listing trust details, safety tips and recently viewed at ${width}px`, async ({ page, request }) => {
    await page.setViewportSize({ width, height: 900 });
    const [first, second] = await propertyIds(request);
    await page.goto(`/listings/${first}`);
    await expect(page.getByText(`Ad ID ${first}`)).toBeVisible();
    await expect(page.getByRole('navigation', { name: 'Breadcrumb' })).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Stay safe' })).toBeVisible();
    await page.goto(`/listings/${second}`);
    await expect(page.getByRole('heading', { name: 'Recently viewed' })).toBeVisible();
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(width);

    // A guest who tries to report is sent to sign in instead of seeing the form.
    await page.getByRole('button', { name: 'Report this ad' }).click();
    await expect(page).toHaveURL(/\/login/);
  });
}

test('a signed-in visitor reports an ad once and can send an offer', async ({ page, request }) => {
  await signIn(page, 'reporter@e2e.test');
  const [, , third] = await propertyIds(request);
  await page.goto(`/listings/${third}`);

  await page.getByRole('button', { name: 'Report this ad' }).click();
  const dialog = page.getByRole('dialog', { name: 'Report this ad' });
  await expect(dialog.getByRole('button', { name: 'Send report' })).toBeDisabled();
  await dialog.getByRole('radio', { name: 'Suspected scam or fraud' }).check();
  await dialog.getByRole('button', { name: 'Send report' }).click();
  await expect(page.getByRole('status').filter({ hasText: 'Our team will review this listing' })).toBeVisible();

  await page.getByRole('button', { name: 'Make an offer' }).click();
  await page.getByLabel('Your offer (₹ per month)').fill('8500');
  await page.getByRole('button', { name: 'Send offer' }).click();
  await expect(page).toHaveURL(/\/messages\/\d+/);
  await expect(page.getByText(/Offer for .*₹8,500 per month/).first()).toBeVisible();
});
