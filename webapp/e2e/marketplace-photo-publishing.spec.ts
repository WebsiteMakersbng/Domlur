import { createHash, randomUUID } from 'node:crypto';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { expect, test, type Locator, type Page, type TestInfo } from '@playwright/test';

const categoryPath = '/directory/real-estate';

async function signIn(page: Page, email: string) {
  await page.goto('/login');
  await page.getByPlaceholder('Email address').fill(email);
  await page.getByPlaceholder('Password', { exact: true }).fill('E2e@Pass123');
  await page.locator('form').getByRole('button', { name: 'Log in', exact: true }).click();
  await expect(page).toHaveURL(url => url.pathname !== '/login');
}

async function loaded(image: Locator) {
  await expect(image).toBeVisible();
  await expect.poll(() => image.evaluate((el: HTMLImageElement) => el.complete && el.naturalWidth > 0)).toBe(true);
}

/** Read the resource the UI displayed, whether it used a private blob URL or the public photo endpoint. */
async function photoDigest(image: Locator) {
  await loaded(image);
  return image.evaluate(async (el: HTMLImageElement) => {
    const response = await fetch(el.currentSrc);
    if (!response.ok || !response.headers.get('content-type')?.startsWith('image/')) {
      throw new Error(`Expected image bytes but received HTTP ${response.status}`);
    }
    const digest = await crypto.subtle.digest('SHA-256', await response.arrayBuffer());
    return Array.from(new Uint8Array(digest), byte => byte.toString(16).padStart(2, '0')).join('');
  });
}

async function screenshot(page: Page, info: TestInfo, name: string, row?: Locator) {
  if (row) {
    await row.evaluate(element => {
      const headerHeight = document.querySelector('header')?.getBoundingClientRect().height ?? 0;
      window.scrollTo({ top: scrollY + element.getBoundingClientRect().top - headerHeight - 16, behavior: 'instant' });
    });
  } else {
    await page.evaluate(() => window.scrollTo({ top: 0, behavior: 'instant' }));
  }
  const path = info.outputPath(`${name}.png`);
  await page.screenshot({ path, animations: 'disabled' });
  await info.attach(name, { path, contentType: 'image/png' });
}

async function searchRealEstate(page: Page, title: string) {
  await page.goto('/');
  await page.getByRole('navigation', { name: 'Categories' }).getByRole('button', { name: 'More', exact: true }).click();
  await page.getByRole('region', { name: 'More categories' }).getByRole('link', { name: 'Real Estate', exact: true }).click();
  await expect(page).toHaveURL(new RegExp(`${categoryPath}$`));
  const search = page.getByRole('searchbox', { name: 'Search', exact: true });
  await search.fill(title);
  await search.press('Enter');
  await expect(page).toHaveURL(url => url.pathname === categoryPath && url.searchParams.get('q') === title);
}

test('vendor photo follows property from pending review to the public listing', async ({ page: vendor, browser, baseURL }, info) => {
  test.setTimeout(120_000);
  const title = `E2E Domlur Photo Flat ${randomUUID().slice(0, 8)}`;
  const photoFile = resolve(process.cwd(), 'public/demo/pg-room.webp');
  const secondFile = resolve(process.cwd(), 'public/demo/pg-room-blue.webp');
  const uploadedDigest = createHash('sha256').update(readFileSync(photoFile)).digest('hex');
  const secondDigest = createHash('sha256').update(readFileSync(secondFile)).digest('hex');
  const staffContext = await browser.newContext({ baseURL });
  const guestContext = await browser.newContext({ baseURL });
  const staff = await staffContext.newPage();
  const guest = await guestContext.newPage();
  const vendorRow = vendor.getByRole('main').getByRole('listitem').filter({ hasText: title });
  const reviewRow = staff.getByRole('main').getByRole('listitem').filter({ hasText: title });
  let listingId: number;
  let publicPath: string;
  let pendingPhoto: string;

  try {
    await signIn(vendor, 'stay.owner@e2e.test');
    await signIn(staff, 'photo.moderator@e2e.test');

    await test.step('Vendor uploads a property photo and submits the listing', async () => {
      await vendor.goto('/vendor/services');
      await vendor.getByRole('button', { name: '+ New service', exact: true }).click();
      await vendor.getByLabel('Category', { exact: true }).selectOption({ label: 'Real Estate' });
      await vendor.getByLabel('Title', { exact: true }).fill(title);
      await vendor.getByLabel('Short summary', { exact: true }).fill('Fictional two-bedroom flat for publishing verification.');
      await vendor.getByLabel('Description', { exact: true }).fill('A demo property used to verify photo review and publication.');
      await vendor.getByLabel('Locality', { exact: true }).selectOption({ label: 'Domlur' });
      await vendor.getByLabel('Property type', { exact: true }).selectOption('Flat');
      await vendor.getByLabel('BHK', { exact: true }).selectOption('2');
      await vendor.getByLabel('Listing for', { exact: true }).selectOption('Rent');
      await vendor.getByLabel('Price (₹)', { exact: true }).fill('27500');
      // Two photos picked at once: the first becomes the cover.
      await vendor.getByLabel(/Add photos/).setInputFiles([photoFile, secondFile]);
      await loaded(vendor.getByRole('img', { name: 'Photo 1 (cover)', exact: true }));
      await loaded(vendor.getByRole('img', { name: 'Photo 2', exact: true }));
      await expect(vendor.getByText('2 of 8', { exact: true })).toBeVisible();
      await vendor.getByLabel(/Add a video/).setInputFiles(resolve(process.cwd(), 'e2e/fixtures/sample-tour.mp4'));
      await expect(vendor.getByLabel('Selected video')).toBeVisible();

      // Observe the result of the UI save to get the generated detail URL while it is still private.
      const [created] = await Promise.all([
        vendor.waitForResponse(response => response.request().method() === 'POST'
          && /\/vendor\/businesses\/\d+\/listings$/.test(new URL(response.url()).pathname)),
        vendor.getByRole('button', { name: 'Save', exact: true }).click(),
      ]);
      expect(created.status()).toBe(201);
      const { data } = await created.json() as { data: { id: number; slug: string } };
      expect(data.slug).toBeTruthy();
      listingId = data.id;
      publicPath = `${categoryPath}/${data.slug}`;
      await vendorRow.getByRole('button', { name: 'Submit for review', exact: true }).click();
      await expect(vendorRow.getByText('Pending review', { exact: true })).toBeVisible();
      pendingPhoto = await photoDigest(vendorRow.getByRole('img', { name: title, exact: true }));
      expect(pendingPhoto).toBe(uploadedDigest);
      await expect(vendorRow.getByText('2 photos', { exact: true })).toBeVisible();
      await screenshot(vendor, info, 'vendor-pending', vendorRow);
    });

    await test.step('A signed-out visitor cannot see the pending property', async () => {
      await searchRealEstate(guest, title);
      await expect(guest.getByText('No listings match these filters', { exact: true })).toBeVisible();
      await expect(guest.getByRole('region', { name: 'Results' }).getByText(title, { exact: true })).toHaveCount(0);
      await guest.goto(publicPath);
      await expect(guest.getByRole('heading', { name: '404', exact: true })).toBeVisible();
    });

    await test.step('Moderator sees the original photo, approves and confirms persistence', async () => {
      await staff.goto('/admin/listing-review');
      await expect(reviewRow).toContainText('Real Estate');
      await expect(reviewRow).toContainText('Domlur');
      await expect(reviewRow).toContainText('Flat');
      await expect(reviewRow).toContainText(/27,?500/);
      expect(await photoDigest(reviewRow.getByRole('img', { name: `${title}, photo 1`, exact: true }))).toBe(pendingPhoto);
      expect(await photoDigest(reviewRow.getByRole('img', { name: `${title}, photo 2`, exact: true }))).toBe(secondDigest);
      await reviewRow.getByRole('button', { name: 'Play video' }).click();
      await expect(reviewRow.getByLabel('Video', { exact: true })).toBeVisible();
      await screenshot(staff, info, 'admin-photo-review', reviewRow);
      await reviewRow.getByRole('button', { name: 'Approve', exact: true }).click();
      await expect(staff.getByText('Approved.', { exact: true })).toBeVisible();
      await screenshot(staff, info, 'admin-approved');

      const [reloadedQueue] = await Promise.all([
        staff.waitForResponse(response => /\/admin\/marketplace\/listings\/queue$/.test(new URL(response.url()).pathname)),
        staff.reload(),
      ]);
      expect(reloadedQueue.ok()).toBe(true);
      await expect(reviewRow).toHaveCount(0);
      await vendor.reload();
      await expect(vendorRow.getByText('Live', { exact: true })).toBeVisible();
      await screenshot(vendor, info, 'vendor-published', vendorRow);
    });

    await test.step('Signed-out search and detail show the approved photo and metadata after reload', async () => {
      await searchRealEstate(guest, title);
      const result = guest.getByRole('region', { name: 'Results' }).getByRole('listitem').filter({ hasText: title });
      await expect(result).toContainText('₹27,500');
      await expect(result).toContainText('Domlur');
      await loaded(result.getByRole('img', { name: title, exact: true }));
      await result.getByRole('link', { name: 'View details', exact: true }).click();
      await expect(guest).toHaveURL(url => url.pathname === publicPath);
      await guest.reload();
      await expect(guest.getByRole('heading', { name: title, exact: true })).toBeVisible();
      const summary = guest.getByRole('complementary', { name: 'Price and contact' });
      await expect(summary).toContainText('₹27,500 / month');
      await expect(summary).toContainText('Domlur, Bengaluru');
      await expect(summary).toContainText(`Ad ID ${listingId}`);
      const details = guest.getByRole('region', { name: 'Details' });
      const propertyType = details.locator('dl > div').filter({ has: guest.getByText('Property type', { exact: true }) });
      await expect(propertyType.getByRole('definition')).toHaveText('Flat');
      const photos = guest.getByRole('region', { name: 'Photos' });
      expect(await photoDigest(photos.getByRole('img', { name: `${title}, photo 1 of 2`, exact: true }))).toBe(pendingPhoto);
      await expect(photos.getByText('1/2', { exact: true })).toBeVisible();
      await photos.getByRole('button', { name: 'Next photo' }).click();
      expect(await photoDigest(photos.getByRole('img', { name: `${title}, photo 2 of 2`, exact: true }))).toBe(secondDigest);
      await photos.getByRole('button', { name: 'Show photo 1 of 2' }).click();
      await expect(photos.getByText('1/2', { exact: true })).toBeVisible();
      // The approved video plays for signed-out visitors (metadata loads, so the browser could seek through it).
      const publicVideo = photos.getByLabel(`Video of ${title}`);
      await expect(publicVideo).toBeVisible();
      await expect.poll(() => publicVideo.evaluate((el: HTMLVideoElement) => el.readyState >= 1 ? Math.round(el.duration) : 0)).toBe(2);
      await screenshot(guest, info, 'public-published-photo');
    });
  } finally {
    await staffContext.close();
    await guestContext.close();
  }
});
