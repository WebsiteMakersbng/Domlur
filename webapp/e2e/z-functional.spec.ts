import { execFileSync } from 'node:child_process';
import { randomUUID } from 'node:crypto';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { expect, test, type Page, type APIRequestContext } from '@playwright/test';
const API = 'http://127.0.0.1:8000/api/v1';
const TOKENS_FILE = process.env.E2E_TOKENS_FILE ?? '/tmp/domlur-e2e-tokens.json';
const tokens = () => JSON.parse(readFileSync(TOKENS_FILE, 'utf8')) as Record<string, string>;
// /auth/login allows 10 attempts per minute per IP. That limit is a real control worth keeping, so this suite signs in
// with tokens minted by FunctionalBrowserSeeder rather than spending the login budget on fixture accounts.
async function login(page: Page, _request: APIRequestContext, email: string) {
  const token = tokens()[email];
  expect(token, `no browser token seeded for ${email}; run the FunctionalBrowserSeeder`).toBeTruthy();
  await page.addInitScript(t => localStorage.setItem('flatxhub_token', t), token);
  return token;
}
test.beforeAll(() => {
  execFileSync('php', ['artisan', 'db:seed', '--class=FunctionalBrowserSeeder', '--force'], {
    cwd: resolve(process.cwd(), '../api'),
    env: {
      ...process.env, APP_ENV: 'local', DB_CONNECTION: 'sqlite', DB_DATABASE: process.env.E2E_DB ?? '/tmp/domlur-e2e.sqlite', MARKETPLACE_ENABLED: 'true', MAIL_MAILER: 'log',
      // Must be explicit. The seeder only mints tokens when this is set, and Playwright's own environment does not
      // inherit the value start-api.sh exports for the API process — so relying on the ambient value silently skips
      // seeding, which is exactly what broke the CI run.
      E2E_TOKENS_FILE: TOKENS_FILE,
    },
  });
  const seeded = Object.keys(tokens());
  expect(seeded, `FunctionalBrowserSeeder minted no tokens into ${TOKENS_FILE}`).toContain('tenant@functional.test');
});
for (const [role, routes] of Object.entries({
  tenant: ['/saved', '/interested', '/applications', '/visits', '/messages', '/notifications', '/profile', '/tenant', '/pass'],
  moderator: ['/admin/vendors', '/admin/listing-review', '/admin/services', '/admin/banner-review', '/admin/pm-applications', '/admin/listings', '/admin/users', '/admin/reviews', '/admin/coupons', '/admin/settings', '/admin/reports', '/admin/audit-log'],
  support: ['/admin/vendors', '/admin/marketplace-reports'],
  billing: ['/admin/vendors', '/admin/marketplace-orders'],
  super_admin: ['/admin/vendors', '/admin/listing-review', '/admin/services', '/admin/banner-review', '/admin/marketplace-reports', '/admin/marketplace-orders', '/admin/marketplace-plans', '/admin/audit-log'],
  property_manager: ['/pm', '/pm/listings', '/pm/leads', '/pm/applications', '/pm/tenants', '/pm/dues', '/pm/kyc', '/pm/reviews', '/pm/technicians', '/pm/maintenance', '/pm/announcements', '/pm/visits', '/pm/reports'],
})) {
  test(`${role}: authorized route sweep at mobile width`, async ({ page, request }) => {
    test.setTimeout(120000);
    const errors: string[] = [];
    page.on('pageerror', e => errors.push(e.message));
    await login(page, request, `${role}@functional.test`);
    await page.setViewportSize({ width: 390, height: 844 });
    for (const route of routes) {
      await page.goto(route);
      await page.waitForLoadState('networkidle');
      await expect(page.locator('main')).not.toContainText("That page doesn't exist.");
      await expect(page.locator('main')).not.toContainText('Something went wrong');
      expect(new URL(page.url()).pathname).toBe(route);
      expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), route).toBeTruthy();
    }
    expect(errors).toEqual([]);
  });
}
for (const signedIn of [false, true]) {
  test(`property enquiry: ${signedIn ? 'signed-in' : 'guest'} validation, submission and owner delivery`, async ({ page, request }) => {
    if (signedIn) await login(page, request, 'tenant@functional.test');
    const listings = await request.get(`${API}/listings`);
    const body = await listings.json();
    const rows = Array.isArray(body.data) ? body.data : body.data.listings ?? body.data.data;
    const property = rows.find((l: { title: string }) => l.title === 'Fictional Functional Test Flat');
    expect(property).toBeTruthy();
    await page.goto(`/listings/${property.id}`);
    if (!signedIn) {
      await page.getByPlaceholder('Your name', { exact: true }).fill('Fictional Guest');
      await page.getByPlaceholder('Phone number', { exact: true }).fill('bad');
      await page.getByRole('button', { name: 'Send interest' }).click();
      await expect(page.getByText('Enter a valid phone number.', { exact: true })).toBeVisible();
      await page.getByPlaceholder('Phone number', { exact: true }).fill('9000000123');
    }
    await page.getByPlaceholder('Message (optional)', { exact: true }).fill(`Fictional enquiry ${signedIn}`);
    await page.getByRole('button', { name: 'Send interest' }).click();
    await expect(page.getByText(signedIn ? 'Thanks — the owner will message you here on Domlur.com.' : 'Thanks — the owner will be in touch.', { exact: true })).toBeVisible();
    const leads = await request.get(`${API}/leads`, { headers: { Authorization: `Bearer ${tokens()['property_manager@functional.test']}` } });
    expect(leads.ok(), await leads.text()).toBeTruthy();
    expect(await leads.text()).toContain(`Fictional enquiry ${signedIn}`);
  });
}

test('property photo is visible to moderation while pending and to visitors after approval', async ({ page, request, browser }, testInfo) => {
  test.setTimeout(120000);
  const title = `Fictional Property Photo Review ${randomUUID().slice(0, 8)}`;
  const photo = resolve(process.cwd(), 'public/demo/pg-room.webp');
  await login(page, request, 'property_manager@functional.test');
  await page.goto('/pm/listings');
  await page.getByRole('button', { name: '+ New listing', exact: true }).click();
  const form = page.locator('form').filter({ hasText: 'Photos or short video clips' });
  await form.getByRole('combobox').filter({ has: page.getByRole('option', { name: 'Flat', exact: true }) }).selectOption('flat');
  await form.getByRole('combobox').filter({ has: page.getByRole('option', { name: 'Domlur', exact: true }) }).selectOption({ label: 'Domlur' });
  await form.getByPlaceholder(/^Title/).fill(title);
  await form.getByPlaceholder('Rent (₹/month)').fill('27500');
  await form.getByPlaceholder('BHK').fill('2');
  await form.locator('input[type=file]').setInputFiles(photo);
  await form.getByRole('button', { name: 'Submit for review' }).click();

  const ownerLink = page.getByRole('link', { name: title, exact: true });
  const ownerRow = ownerLink.locator('xpath=ancestor::div[contains(@class,"rounded-xl")][1]');
  await expect(ownerRow.getByText('pending', { exact: true })).toBeVisible();
  const detailPath = await ownerLink.getAttribute('href');
  expect(detailPath).toMatch(/^\/listings\/\d+$/);
  await page.screenshot({ path: testInfo.outputPath('property-pending.png') });

  const visitorContext = await browser.newContext();
  const staffContext = await browser.newContext();
  try {
    const visitor = await visitorContext.newPage();
    await visitor.goto(`/browse?type=flat&q=${encodeURIComponent(title)}`);
    await expect(visitor.getByText('No properties match these filters')).toBeVisible();
    await visitor.goto(detailPath!);
    await expect(visitor.getByText('Listing not found.', { exact: true })).toBeVisible();

    const staff = await staffContext.newPage();
    await login(staff, request, 'moderator@functional.test');
    await staff.goto('/admin/listings');
    const openPending = async () => {
      await staff.getByRole('cell', { name: 'All property managers', exact: true }).click();
      await staff.getByLabel('Filter by listing status').selectOption('pending');
    };
    const media = staff.waitForResponse((response) => /\/api\/v1\/listings\/\d+\/photos\/\d+$/.test(new URL(response.url()).pathname));
    await openPending();
    const reviewRow = staff.getByRole('link', { name: title, exact: true })
      .locator('xpath=ancestor::div[contains(@class,"rounded-xl")][1]');
    const thumbnail = reviewRow.getByRole('img', { name: `Photo for ${title}` });
    await expect(thumbnail).toBeVisible();
    await expect.poll(() => thumbnail.evaluate((element) => (element as HTMLImageElement).naturalWidth)).toBeGreaterThan(0);
    const reviewMedia = await media;
    expect(reviewMedia.headers()['content-type']).toContain('image/webp');
    expect((await visitor.request.get(reviewMedia.url())).status()).toBe(404);
    await staff.screenshot({ path: testInfo.outputPath('property-admin-photo.png') });

    await reviewRow.getByRole('button', { name: 'Approve', exact: true }).click();
    await expect(reviewRow).toHaveCount(0);
    await staff.reload();
    await openPending();
    await staff.getByLabel('Filter by listing status').selectOption('approved');
    await expect(reviewRow.getByText('approved', { exact: true })).toBeVisible();
    await page.reload();
    await expect(ownerRow.getByText('approved', { exact: true })).toBeVisible();
    await staff.screenshot({ path: testInfo.outputPath('property-admin-approved.png') });

    await visitor.goto('/');
    await visitor.getByRole('navigation', { name: 'Categories' }).getByRole('link', { name: 'House/Flat' }).click();
    await visitor.getByLabel('Search listings').fill(title);
    await visitor.getByRole('button', { name: 'Search', exact: true }).click();
    await visitor.locator('main li').filter({ has: visitor.getByRole('heading', { name: title, exact: true }) })
      .getByRole('link', { name: 'View details' }).click();
    await expect(visitor).toHaveURL(new RegExp(detailPath! + '$'));
    await visitor.reload();
    await expect(visitor.getByRole('heading', { name: title, exact: true })).toBeVisible();
    await expect(visitor.locator('main')).toContainText('₹27,500');
    await expect(visitor.locator('main')).toContainText('Domlur, Bengaluru');
    await expect(visitor.locator('main')).toContainText('Flat Available');
    const publishedPhoto = visitor.getByRole('region', { name: 'Photos' }).getByRole('img', { name: title });
    await expect(publishedPhoto).toBeVisible();
    await expect.poll(() => publishedPhoto.evaluate((element) => (element as HTMLImageElement).naturalWidth)).toBeGreaterThan(0);
    const response = await visitor.request.get((await publishedPhoto.getAttribute('src'))!);
    expect(response.headers()['content-type']).toContain('image/webp');
    expect(await response.body()).toEqual(readFileSync(photo));
    await visitor.screenshot({ path: testInfo.outputPath('property-public-photo.png') });
  } finally {
    await Promise.all([visitorContext.close(), staffContext.close()]);
  }
});

test('vendor onboarding, verification, paid plan, service rejection/correction/publication', async ({ page, request, browser }) => {
  test.setTimeout(120000);
  await login(page, request, 'tenant@functional.test');
  await page.goto('/vendor/onboard');
  await page.getByLabel('Business name', { exact: true }).fill('Fictional Journey Business');
  await page.getByLabel('Main category').selectOption('home-services');
  await page.getByLabel('Locality', { exact: true }).selectOption({ label: 'Domlur' });
  await page.getByLabel('Email', { exact: true }).fill('contact@fictional.example');
  await page.getByRole('checkbox').check();
  await page.getByRole('button', { name: 'Create business', exact: true }).click();
  await page.getByRole('link', { name: 'Business Profile', exact: true }).click();
  await page.getByRole('button', { name: 'Submit for verification', exact: true }).click();
  await expect(page.getByText('Submitted and waiting for review.')).toBeVisible();
  const staffContext = await browser.newContext();
  const staff = await staffContext.newPage();
  await login(staff, request, 'moderator@functional.test');
  await staff.goto('/admin/vendors');
  const business = staff.locator('li').filter({ hasText: 'Fictional Journey Business' });
  await business.getByRole('button', { name: 'Review', exact: true }).click();
  await staff.getByRole('button', { name: 'Verify', exact: true }).click();
  await page.goto('/vendor/billing');
  await page.getByRole('button', { name: /Get.*plan|Buy.*plan|Activate|Subscribe/ }).first().click();
  await page.getByRole('button', { name: /^Pay .*\(sandbox\)$/ }).click();
  await expect(page.getByTestId('payment-status')).toHaveAttribute('data-status', 'paid');
  await page.goto('/vendor/services');
  await page.getByRole('button', { name: '+ New service', exact: true }).click();
  // The category select is required and only gains options once the list loads; Save must not be a dead click before then.
  await expect(page.getByLabel('Category', { exact: true })).toContainText('Home Services');
  await page.getByLabel('Title', { exact: true }).fill('Fictional Journey Service');
  await page.getByRole('button', { name: 'Save', exact: true }).click();
  await expect(page.getByText('Draft saved. Submit it when you are ready.')).toBeVisible();
  const saved = page.locator('li').filter({ hasText: 'Fictional Journey Service' });
  await expect(saved).toHaveCount(1);
  await saved.getByRole('button', { name: 'Submit for review', exact: true }).click();
  await expect(saved.getByRole('button', { name: 'Submit for review', exact: true })).toHaveCount(0);
  await staff.goto('/admin/listing-review');
  const item = staff.locator('li').filter({ hasText: 'Fictional Journey Service' });
  await item.getByRole('button', { name: 'Reject…', exact: true }).click();
  await item.getByRole('textbox').fill('Please add a useful description.');
  await item.getByRole('button', { name: 'Reject', exact: true }).click();
  await expect(item).toHaveCount(0); // saved: it has left the review queue
  await page.reload();
  await expect(page.getByText('Please add a useful description.')).toBeVisible();
  await page.getByRole('button', { name: 'Edit', exact: true }).click();
  await page.getByLabel('Description', { exact: true }).fill('Fictional plumbing service for testing.');
  await page.getByRole('button', { name: 'Save', exact: true }).click();
  await page.getByRole('button', { name: 'Submit for review', exact: true }).click();
  await expect(page.getByRole('button', { name: 'Submit for review', exact: true })).toHaveCount(0);
  await staff.reload();
  await item.getByRole('button', { name: 'Approve', exact: true }).click();
  await expect(item).toHaveCount(0); // the public page is only updated once the approval is saved
  await page.goto('/directory/home-services');
  await expect(page.getByText('Fictional Journey Service', { exact: true })).toBeVisible();
  await staffContext.close();
});

test('new service: a failed category load explains itself and can be retried', async ({ page, request }) => {
  // Uses the seeded verified vendor so this test does not depend on another test having onboarded one first.
  await login(page, request, 'active.vendor@domlur.test');
  // The category list is the only thing standing between the user and a save, so break it deliberately.
  let fail = true;
  await page.route('**/api/v1/marketplace/categories', route => (fail ? route.abort() : route.continue()));
  await page.goto('/vendor/services');
  await page.getByRole('button', { name: '+ New service', exact: true }).click();
  await expect(page.getByText('We could not load the category list.', { exact: true })).toBeVisible();
  const save = page.getByRole('button', { name: 'Save', exact: true });
  await expect(save).toBeDisabled();
  // A disabled button must say why, and point at the way out, rather than sitting there inert.
  await expect(page.getByText('We could not load the category list. Use Try again above.', { exact: true })).toBeVisible();
  fail = false;
  await page.getByRole('button', { name: 'Try again', exact: true }).click();
  await expect(page.getByLabel('Category', { exact: true })).toContainText('Home Services');
  await expect(save).toBeEnabled();
  await expect(page.getByText(/Use Try again above/)).toHaveCount(0);
});

test('live banner edit preserves approved public creative; vendor performance date presets work', async ({ page, request }) => {
  await login(page, request, 'active.vendor@domlur.test');
  const before = await (await request.get(`${API}/marketplace/banners?placement=home_top`)).json();
  await page.goto('/vendor/banners');
  await page.getByRole('button', { name: 'Edit', exact: true }).click();
  await page.getByLabel('Title', { exact: true }).fill('Fictional Pending Banner Edit');
  await page.getByRole('button', { name: 'Send change for review', exact: true }).click();
  await expect(page.getByText('Change waiting for review', { exact: true })).toBeVisible();
  const after = await (await request.get(`${API}/marketplace/banners?placement=home_top`)).json();
  expect(after.data).toEqual(before.data);
  await page.goto('/vendor/performance');
  for (const days of [7, 30, 90]) {
    const button = page.getByRole('button', { name: `Last ${days} days`, exact: true });
    await button.click();
    await expect(button).toHaveAttribute('aria-pressed', 'true');
  }
  await page.getByLabel('From', { exact: true }).fill('2020-01-01');
  await page.getByLabel('To', { exact: true }).fill('2020-01-02');
  await expect(page.getByText(/not recorded|before.*tracking|before.*record/i).first()).toBeVisible();
});

test('customer report reaches support and can be resolved', async ({ page, request, browser }) => {
  await login(page, request, 'tenant@functional.test');
  await page.goto('/directory/pg-rentals/e2e-stay-01');
  await page.getByRole('button', { name: 'Report this listing', exact: true }).click();
  await page.getByLabel('What is the problem?').selectOption('wrong_info');
  await page.getByLabel('Details (optional)').fill('Fictional report for functional testing');
  await page.getByRole('button', { name: 'Send report', exact: true }).click();
  await expect(page.getByText('Thanks, we will review this listing.').first()).toBeVisible();
  const context = await browser.newContext();
  const support = await context.newPage();
  await login(support, request, 'support@functional.test');
  await support.goto('/admin/marketplace-reports');
  const report = support.locator('li').filter({ hasText: 'Fictional report for functional testing' });
  await report.getByRole('button', { name: 'Resolve…', exact: true }).click();
  await report.getByLabel('Note for the record').fill('Fictional report reviewed and resolved.');
  await report.getByRole('button', { name: 'Resolve', exact: true }).click();
  await support.getByRole('tab', { name: 'resolved', exact: true }).click();
  await expect(support.getByText('Fictional report for functional testing', { exact: true })).toBeVisible();
  await context.close();
});

test('admin contact-leak warnings meet normal-text contrast', async ({ page, request }) => {
  await login(page, request, 'moderator@functional.test');
  await page.goto('/admin/listing-review');
  const warning = page.locator('p').filter({ hasText: /^⚠ Text/ }).first();
  await expect(warning).toBeVisible();
  const contrast = await warning.evaluate(el => {
    const rgb = (v: string) => v.match(/[\d.]+/g)!.slice(0, 3).map(Number).map(x => x / 255);
    const luminance = (v: number[]) => v.map(x => x <= .04045 ? x / 12.92 : ((x + .055) / 1.055) ** 2.4).reduce((sum, x, i) => sum + x * [.2126, .7152, .0722][i], 0);
    let ancestor: Element | null = el;
    let background = 'rgb(255, 255, 255)';
    while (ancestor) {
      const color = getComputedStyle(ancestor).backgroundColor;
      if (color !== 'rgba(0, 0, 0, 0)' && color !== 'transparent') { background = color; break; }
      ancestor = ancestor.parentElement;
    }
    const a = luminance(rgb(getComputedStyle(el).color));
    const b = luminance(rgb(background));
    return (Math.max(a, b) + .05) / (Math.min(a, b) + .05);
  });
  expect(contrast).toBeGreaterThanOrEqual(4.5);
});

test('banner upload, rejection, correction, approval and public artwork', async ({ page, request, browser }) => {
  test.setTimeout(120000);
  const context = await browser.newContext();
  const staff = await context.newPage();
  const staffToken = await login(staff, request, 'moderator@functional.test');
  const publicBanners = (await (await request.get(`${API}/marketplace/banners?placement=home_top`)).json()).data;
  for (const banner of publicBanners) {
    const response = await request.post(`${API}/admin/marketplace/banners/${banner.id}/stop`, {
      headers: { Authorization: `Bearer ${staffToken}` }, data: { reason: 'End fictional fixture campaign for upload test.' },
    });
    expect(response.ok(), await response.text()).toBeTruthy();
  }
  await login(page, request, 'active.vendor@domlur.test');
  await page.goto('/vendor/banners');
  await page.getByRole('button', { name: '+ New banner', exact: true }).click();
  await page.getByLabel('Title', { exact: true }).fill('Fictional Upload Banner');
  await page.getByLabel('Image description (alt text)', { exact: true }).fill('Fictional blue banner for testing');
  await page.getByLabel('Link (where the banner goes)', { exact: true }).fill('https://example.com/fictional');
  const localTime = (time: number) => { const d = new Date(time); return new Date(time - d.getTimezoneOffset() * 60000).toISOString().slice(0,16); };
  await page.getByLabel('Starts', { exact: true }).fill(localTime(Date.now() - 60000));
  await page.getByLabel('Ends', { exact: true }).fill(localTime(Date.now() + 86400000));
  const png = execFileSync('php', ['-r', '$im=imagecreatetruecolor(970,90); imagefill($im,0,0,imagecolorallocate($im,20,60,120)); imagepng($im);']);
  await page.getByLabel('Image', { exact: true }).setInputFiles({ name: 'fictional.png', mimeType: 'image/png', buffer: png });
  await page.getByRole('button', { name: 'Save draft', exact: true }).click();
  const banner = page.locator('li').filter({ hasText: 'Fictional Upload Banner' });
  await banner.getByRole('button', { name: 'Submit for review', exact: true }).click();
  await staff.goto('/admin/banner-review');
  const review = staff.locator('li').filter({ hasText: 'Fictional Upload Banner' });
  await review.getByRole('button', { name: 'Reject…', exact: true }).click();
  await review.getByRole('textbox').fill('Please improve the image description.');
  await review.getByRole('button', { name: 'Reject', exact: true }).click();
  await page.reload();
  await banner.getByRole('button', { name: 'Edit', exact: true }).click();
  await page.getByLabel('Image description (alt text)', { exact: true }).fill('Fictional blue promotional strip with no contact details');
  await page.getByRole('button', { name: 'Save changes', exact: true }).click();
  await banner.getByRole('button', { name: 'Submit for review', exact: true }).click();
  await staff.reload();
  await review.getByRole('button', { name: 'Approve', exact: true }).click();
  await expect(review).toHaveCount(0);
  await page.goto('/');
  await expect(page.getByAltText('Fictional blue promotional strip with no contact details')).toBeVisible();
  await context.close();
});

test('staff change a plan price and the public pricing shows it; the services list filters by status', async ({ page, request }) => {
  const priceOf = async (code: string) => {
    const plans = (await (await request.get(`${API}/marketplace/billing/plans`)).json()).data as { code: string; price: string }[];
    return plans.find((p) => p.code === code)?.price;
  };
  await login(page, request, 'super_admin@functional.test');
  await page.goto('/admin/marketplace-plans');
  const row = page.getByRole('listitem').filter({ hasText: 'vendor_lite_30d' });
  const editAndSave = async (price: string) => {
    await row.getByRole('button', { name: 'Edit', exact: true }).click();
    await page.getByLabel('Price (INR)').fill(price);
    await page.getByRole('button', { name: 'Save plan' }).click();
    await expect(row).toContainText(`₹${price}.00`);
  };
  const before = await priceOf('vendor_lite_30d');
  expect(before).toBeTruthy();
  try {
    await editAndSave('525');
    expect(await priceOf('vendor_lite_30d')).toBe('₹525.00');
  } finally {
    // Put the price back for anything that runs after this.
    await editAndSave(before!.replace(/[₹,]/g, '').replace(/\.00$/, ''));
  }
  expect(await priceOf('vendor_lite_30d')).toBe(before);

  await page.goto('/admin/services');
  await page.getByLabel('Status').selectOption('published');
  await expect(page.locator('main')).not.toContainText('Something went wrong');
  const rows = page.locator('main li');
  await expect.poll(() => rows.count()).toBeGreaterThan(0);
  for (const text of await rows.allInnerTexts()) expect(text.toLowerCase()).not.toMatch(/\bdraft\b|pending review/);
});
