import { expect, test, type Page } from '@playwright/test';

// Directory listing page: exact location and owner details locked until a contact pass, Call, and the
// "Book site visit" / "Make an offer" requests that land in the business's Enquiries inbox.
const LISTING = '/directory/pg-rentals/e2e-stay-03';
const API = 'http://127.0.0.1:8000/api/v1';

async function signIn(page: Page, email: string) {
  await page.goto('/login');
  await page.getByPlaceholder('Email address').fill(email);
  await page.getByPlaceholder('Password', { exact: true }).fill('E2e@Pass123');
  await page.locator('form').getByRole('button', { name: 'Log in', exact: true }).click();
  await expect(page).toHaveURL((url) => url.pathname !== '/login');
}

const location = (page: Page) => page.getByRole('heading', { name: 'Location', level: 2 }).locator('xpath=ancestor::section[1]');
const contact = (page: Page) => page.getByRole('region', { name: 'Business contact' });

test('a guest sees only the approximate area and a locked owner card, with nothing real in the page', async ({ page, request }) => {
  const api = (await (await request.get(`${API}/marketplace/listings/e2e-stay-03`)).json()).data;
  expect(api.location.locked).toBe(true);
  expect(api.location.exact).toBeNull();
  expect(api.location.approx.radius_m).toBeGreaterThan(0);

  await page.goto(LISTING);
  await expect(location(page).getByRole('heading', { name: 'Exact location is a Premium feature' })).toBeVisible();
  await expect(location(page).getByText('The circle shows the approximate area.')).toBeVisible();
  await expect(location(page).getByRole('link', { name: 'Unlock with Premium' })).toBeVisible();
  await expect(location(page).getByRole('link', { name: /Open in Google Maps/ })).toHaveCount(0);

  await expect(contact(page).getByText('Name and number are locked')).toBeAttached();
  await expect(contact(page).getByText('Premium')).toBeVisible();
  // The page holds none of the business's real contact before an unlock (the blurred text is placeholder only).
  const html = await page.content();
  for (const secret of ['9000011111', 'e2e-stay@biz.example', 'E2E Stay Co']) expect(html).not.toContain(secret);

  // The lock card sits above the blurred map but scrolls under the sticky header, never over it.
  const lock = location(page).getByRole('heading', { name: 'Exact location is a Premium feature' });
  const lockBox = (await lock.boundingBox())!;
  await page.evaluate((y) => window.scrollTo(0, y), lockBox.y - 70);
  await expect.poll(() => page.evaluate(() => !!document.elementFromPoint(400, 70)?.closest('header'))).toBe(true);
  await page.evaluate(() => window.scrollTo(0, 0));
  await lock.scrollIntoViewIfNeeded();
  const mid = await lock.boundingBox();
  expect(await page.evaluate(([x, y]) => !!document.elementFromPoint(x, y)?.closest('[aria-labelledby="loc-lock-h"]'), [mid!.x + mid!.width / 2, mid!.y + mid!.height / 2])).toBe(true);

  // Every locked action asks a guest to sign in first.
  await page.getByRole('button', { name: 'Call', exact: true }).click();
  await expect(page).toHaveURL(/\/login$/);
});

test('a contact pass shows the exact pin without using an unlock', async ({ page, request }) => {
  await signIn(page, 'repeat@e2e.test');
  const token = await page.evaluate(() => localStorage.getItem('flatxhub_token'));
  const before = (await (await request.get(`${API}/marketplace/billing/customer`, { headers: { Authorization: `Bearer ${token}` } })).json()).data.access.reveals.used;

  await page.goto(LISTING);
  const loc = location(page);
  await expect(loc.getByRole('region', { name: /exact location/ })).toBeVisible();
  await expect(loc.getByRole('link', { name: /Open in Google Maps/ })).toHaveAttribute('href', /google\.com\/maps.*12\.9/);
  await expect(loc.getByText('Exact location is a Premium feature')).toHaveCount(0);

  const after = (await (await request.get(`${API}/marketplace/billing/customer`, { headers: { Authorization: `Bearer ${token}` } })).json()).data.access.reveals.used;
  expect(after).toBe(before);
});

test('a customer without a pass books a visit and makes an offer; the business replies from its inbox', async ({ page, browser, baseURL }) => {
  test.setTimeout(120_000);
  await signIn(page, 'enquirer@e2e.test');
  await page.goto(LISTING);

  // Call needs a pass: it leads to the pass page and back.
  await page.getByRole('button', { name: 'Call', exact: true }).click();
  await expect(page).toHaveURL(/\/pass\?return=/);
  await page.goto(LISTING);

  await page.getByRole('button', { name: 'Book site visit' }).click();
  const visit = page.getByRole('dialog', { name: 'Book a site visit' });
  await expect(visit).toBeVisible();
  const day = await visit.getByLabel('Preferred date').getAttribute('min');
  await visit.getByLabel('Preferred date').fill(day!);
  await visit.locator('label').filter({ hasText: 'Morning' }).click();
  await expect(visit.getByRole('radio', { name: /^Morning/ })).toBeChecked();
  await visit.getByLabel('Note (optional)').fill('Fictional visit request from the browser test.');
  await visit.getByRole('button', { name: 'Send visit request' }).click();
  await expect(visit.getByText('Visit request sent')).toBeVisible();
  await visit.getByRole('button', { name: 'Done' }).click();
  await expect(visit).toBeHidden();

  // A second open visit request for the same listing is refused with a clear message.
  await page.getByRole('button', { name: 'Book site visit' }).click();
  const again = page.getByRole('dialog', { name: 'Book a site visit' });
  await again.getByLabel('Preferred date').fill(day!);
  await again.locator('label').filter({ hasText: 'Evening' }).click();
  await again.getByRole('button', { name: 'Send visit request' }).click();
  await expect(again.getByRole('link', { name: 'View my requests' })).toBeVisible();
  await page.keyboard.press('Escape');

  await page.getByRole('button', { name: 'Offer', exact: true }).click();
  const offer = page.getByRole('dialog', { name: 'Make an offer' });
  await offer.getByLabel('Your offer (₹)').fill('7000');
  await offer.getByRole('button', { name: 'Send offer' }).click();
  await expect(offer.getByText('Offer sent')).toBeVisible();
  await offer.getByRole('link', { name: 'View my requests' }).click();
  const requests = page.getByRole('region', { name: 'My visit requests and offers' });
  await expect(requests.getByRole('listitem')).toHaveCount(2);
  await expect(requests).toContainText('Waiting for reply');

  // The business accepts the visit with a reply.
  const vendorContext = await browser.newContext({ baseURL });
  const vendor = await vendorContext.newPage();
  try {
    await signIn(vendor, 'stay.owner@e2e.test');
    await vendor.goto('/vendor/enquiries');
    await expect(vendor.getByRole('tab', { name: /New \(\d+\)/ })).toBeVisible();
    const row = vendor.getByRole('listitem').filter({ hasText: 'Site visit request' }).filter({ hasText: 'Fictional visit request' });
    await expect(row).toBeVisible();
    await expect(row).not.toContainText('enquirer@e2e.test');
    await row.getByLabel('Reply (optional)').fill('See you then. Ask for the warden at the gate.');
    await row.getByRole('button', { name: 'Accept' }).click();
    await expect(row).toHaveCount(0);
    await vendor.getByRole('tab', { name: 'Accepted' }).click();
    await expect(vendor.getByRole('listitem').filter({ hasText: 'Fictional visit request' })).toContainText('Your reply:');
  } finally {
    await vendorContext.close();
  }

  await page.reload();
  const visitRow = page.getByRole('region', { name: 'My visit requests and offers' }).getByRole('listitem').filter({ hasText: 'Site visit' });
  await expect(visitRow).toContainText('Accepted');
  await expect(visitRow).toContainText('Ask for the warden at the gate.');
});

test('with a pass, Call unlocks the number, says it is calling, and maps never cover the header', async ({ page }) => {
  await signIn(page, 'caller@e2e.test');
  await page.goto('/directory/pg-rentals/e2e-stay-04');
  await page.getByRole('button', { name: 'Call', exact: true }).click();
  await expect(page.getByRole('status').filter({ hasText: 'Calling' })).toContainText('9000011111');
  // Unlocked: Call is now a real phone link and the owner card shows the number.
  await expect(page.getByRole('link', { name: 'Call', exact: true })).toHaveAttribute('href', 'tel:9000011111');
  await expect(contact(page).getByTestId('revealed-contact')).toContainText('9000011111');

  // Scroll the map up under the sticky header: the header must stay on top.
  const map = page.locator('.leaflet-container').first();
  const box = (await map.boundingBox())!;
  await page.evaluate((y) => window.scrollTo(0, y), box.y - 60);
  await expect.poll(() => page.evaluate(() => !!document.elementFromPoint(400, 60)?.closest('header'))).toBe(true);
});
