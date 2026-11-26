import { randomUUID } from 'node:crypto';
import { resolve } from 'node:path';
import { expect, test, type Page } from '@playwright/test';

// The step-by-step "Post your ad" page (/post): category, details, price, photos, location, business, review.
const API = 'http://127.0.0.1:8000/api/v1';
const photo = (name: string) => resolve(process.cwd(), `public/demo/${name}`);

async function signIn(page: Page, email: string) {
  await page.goto('/login');
  await page.getByPlaceholder('Email address').fill(email);
  await page.getByPlaceholder('Password', { exact: true }).fill('E2e@Pass123');
  await page.locator('form').getByRole('button', { name: 'Log in', exact: true }).click();
  await expect(page).toHaveURL((url) => url.pathname !== '/login');
}

async function openPostPage(page: Page) {
  await page.goto('/');
  await page.getByRole('banner').getByRole('link', { name: /Post (Property|Ad)/ }).click();
  await expect(page).toHaveURL(/\/post$/);
  // Start clean: progress from an earlier run lives in this browser.
  await page.evaluate(() => localStorage.removeItem('domlur.post.draft'));
  await page.reload();
  await expect(page.getByRole('heading', { name: 'Post your ad', level: 1 })).toBeVisible();
}

const chip = (page: Page, group: string, option: string) => page.getByRole('radiogroup', { name: group }).getByRole('radio', { name: option, exact: true });
const next = (page: Page) => page.getByRole('button', { name: 'Next', exact: true }).click();
const step = (page: Page, title: string) => expect(page.getByRole('heading', { name: title, level: 2 })).toBeVisible();

test('a verified business posts a flat for rent through all seven steps', async ({ page, request }) => {
  test.setTimeout(120_000);
  const title = `E2E wizard 2 BHK ${randomUUID().slice(0, 6)}`;
  await signIn(page, 'stay.owner@e2e.test');
  await openPostPage(page);

  // 1. Category: the fields asked later follow the chosen type.
  await step(page, 'What are you posting?');
  await page.getByRole('list', { name: 'Categories' }).getByRole('button', { name: 'Real Estate' }).click();
  await chip(page, 'Property type', 'Plot').click();
  await chip(page, 'I want to', 'Sale').click();
  await next(page);
  await step(page, 'Include some details');
  await expect(page.getByLabel(/^Plot area/)).toBeVisible();
  await expect(page.getByRole('radiogroup', { name: 'BHK' })).toHaveCount(0);
  await page.getByRole('button', { name: 'Back' }).click();
  await chip(page, 'Property type', 'Flat').click();
  await chip(page, 'I want to', 'Rent').click();
  await next(page);
  await expect(page.getByRole('radiogroup', { name: 'BHK' })).toBeVisible();
  await expect(page.getByLabel(/^Plot area/)).toHaveCount(0);

  // 2. Details: Next explains what is missing instead of silently refusing.
  await next(page);
  const alert = page.getByRole('alert');
  await expect(alert).toContainText('BHK is required');
  await expect(alert).toContainText('Ad title needs at least 10 characters');
  await step(page, 'Include some details');
  await chip(page, 'BHK', '2').click();
  await chip(page, 'Bathrooms', '2').click();
  await chip(page, 'Furnishing', 'Semi-furnished').click();
  await chip(page, 'Construction status', 'Ready to move').click();
  await chip(page, 'Listed by', 'Owner').click();
  await page.getByLabel(/^Super built-up area/).fill('1150');
  await page.getByRole('group', { name: 'Amenities' }).getByRole('checkbox', { name: 'Lift' }).click();
  await page.getByLabel(/^Ad title/).fill(title);
  await page.getByLabel(/^Description/).fill('Fictional flat posted by the wizard browser test.');
  await next(page);

  // 3. Price: "Price" reads as monthly rent for a rental. Progress survives a reload.
  await step(page, 'Set a price');
  await page.reload();
  await step(page, 'Set a price');
  await page.getByLabel(/^Monthly rent/).fill('32000');
  await page.getByLabel(/^Security deposit/).fill('100000');
  await next(page);

  // 4. Photos: at least one, several at once.
  await step(page, 'Add photos and video');
  await next(page);
  await expect(page.getByRole('alert')).toContainText('Add at least one photo');
  await page.getByLabel(/Add photos/).setInputFiles([photo('pg-room.webp'), photo('pg-room-blue.webp')]);
  await expect(page.getByText('2 of 8', { exact: true })).toBeVisible();
  // An optional short video, previewed before posting.
  await page.getByLabel(/Add a video/).setInputFiles(resolve(process.cwd(), 'e2e/fixtures/sample-tour.mp4'));
  await expect(page.getByLabel('Selected video')).toBeVisible();
  await next(page);

  // 5. Location defaults to the business's area. 6. Business shows who posts and the private contact.
  await step(page, 'Where is it?');
  await expect(page.getByLabel(/^Area/)).toHaveValue(/\d+/);
  await next(page);
  await step(page, 'Your business and contact');
  await expect(page.getByText('E2E Stay Co', { exact: true })).toBeVisible();
  await next(page);

  // 7. Review, then post.
  await step(page, 'Review your ad');
  const main = page.getByRole('main');
  await expect(main).toContainText(title);
  await expect(main).toContainText('1150 sq ft');
  await expect(main).toContainText('₹32,000');
  await expect(main.getByRole('img', { name: 'Photo 1' })).toBeVisible();
  await expect.poll(() => main.getByRole('img', { name: 'Photo 1' }).evaluate((el: HTMLImageElement) => el.naturalWidth)).toBeGreaterThan(0);
  await expect(main.getByLabel('Your video')).toBeVisible();
  await page.getByRole('button', { name: 'Post ad for review' }).click();
  await expect(page.getByRole('status')).toContainText('Your ad is sent for review');

  // The server has it, waiting for review, with only the fields that apply to a flat.
  const token = await page.evaluate(() => localStorage.getItem('flatxhub_token'));
  const headers = { Authorization: `Bearer ${token}`, Accept: 'application/json' };
  const businesses = (await (await request.get(`${API}/vendor/businesses`, { headers })).json()).data as { id: number }[];
  const listings = (await (await request.get(`${API}/vendor/businesses/${businesses[0].id}/listings`, { headers })).json()).data as
    { title: string; status: string; attributes: Record<string, unknown>; photo_urls: string[]; video_url: string | null }[];
  const posted = listings.find((l) => l.title === title)!;
  expect(posted.status).toBe('pending');
  expect(posted.attributes).toMatchObject({ property_type: 'Flat', listing_for: 'Rent', bhk: '2', super_area: 1150, price: 32000, security_deposit: 100000, amenities: ['Lift'] });
  expect(posted.attributes).not.toHaveProperty('plot_area');
  expect(posted.photo_urls).toHaveLength(2);
  expect(posted.video_url).toBeTruthy();
  const video = await request.get(`${API}${posted.video_url}`, { headers });
  expect(video.status()).toBe(200);
  expect(video.headers()['content-type']).toContain('video/mp4');
});

test('someone without a business is asked to add one first', async ({ page }) => {
  await signIn(page, 'unpaid@e2e.test');
  await page.goto('/post');
  await expect(page.getByRole('heading', { name: 'First, add your business' })).toBeVisible();
  await expect(page.getByRole('link', { name: 'Add my business' })).toHaveAttribute('href', '/vendor/onboard');
});

test('a business without an active plan can save a draft but not publish', async ({ page }) => {
  test.setTimeout(90_000);
  const title = `E2E wizard sofa ${randomUUID().slice(0, 6)}`;
  await signIn(page, 'draft.vendor@e2e.test');
  await openPostPage(page);
  await page.getByRole('list', { name: 'Categories' }).getByRole('button', { name: 'Home & Furniture' }).click();
  await chip(page, 'Item', 'Sofa').click();
  await chip(page, 'I want to', 'Sale').click();
  await next(page);
  await chip(page, 'Condition', 'Used').click();
  await page.getByLabel(/^Ad title/).fill(title);
  await page.getByLabel(/^Description/).fill('Fictional sofa posted by the wizard browser test.');
  await next(page);
  await page.getByLabel(/^Price/).fill('5000');
  await next(page);
  await page.getByLabel(/Add photos/).setInputFiles([photo('pg-room-ochre.webp')]);
  await next(page);
  await next(page);
  await expect(page.getByRole('main')).toContainText('An active plan is needed to publish');
  await next(page);
  await expect(page.getByRole('button', { name: 'Post ad for review' })).toBeDisabled();
  await page.getByRole('button', { name: 'Save as draft' }).click();
  await expect(page.getByRole('status')).toContainText('Your ad is saved as a draft');
  await page.getByRole('link', { name: 'Go to My services' }).click();
  await expect(page.getByRole('main').getByRole('listitem').filter({ hasText: title })).toBeVisible();
});

test('on a phone the step bar keeps the current step in view and the page never scrolls sideways', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await signIn(page, 'stay.owner@e2e.test');
  await openPostPage(page);
  expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(390);
  const current = page.getByRole('list', { name: 'Steps' }).locator('[aria-current="step"]');
  await expect(current).toContainText('Category');
  await expect(current).toBeInViewport();
});
