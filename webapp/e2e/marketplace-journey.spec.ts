import { readFileSync } from 'node:fs';
import { expect, test, type Page, type APIRequestContext } from '@playwright/test';

const API = 'http://127.0.0.1:8000/api/v1';
const PASSWORD = 'E2e@Pass123'; // only the journey's real login form uses it
const PHONE = '9000011111';
const EMAIL = 'e2e-stay@biz.example';
const listingPath = (n: number) => `/directory/pg-rentals/e2e-stay-${String(n).padStart(2, '0')}`;

// Tokens minted by the e2e seeder (e2e/start-api.sh). Not logins: /auth/login is throttled per IP.
const TOKENS_FILE = process.env.E2E_TOKENS_FILE ?? '/tmp/domlur-e2e-tokens.json';

async function token(_request: APIRequestContext, email: string): Promise<string> {
  const tokens = JSON.parse(readFileSync(TOKENS_FILE, 'utf8')) as Record<string, string>;
  expect(tokens[email], `seeded token for ${email}`).toBeTruthy();
  return tokens[email];
}

/** Signs in through the API and hands the browser the token, so a test starts already signed in. */
async function signIn(page: Page, request: APIRequestContext, email: string) {
  const t = await token(request, email);
  await page.addInitScript((value) => localStorage.setItem('flatxhub_token', value), t);
  return t;
}

/** Records every API response body so a test can prove private contact data never travelled before it should have. */
function watchForContact(page: Page) {
  const leaks: string[] = [];
  page.on('response', async (r) => {
    if (!r.url().includes('/api/')) return;
    if (r.url().endsWith('/reveal-contact') || r.url().endsWith('/contact')) return; // the protected endpoints are checked separately
    try {
      const body = await r.text();
      if (body.includes(PHONE) || body.includes(EMAIL)) leaks.push(r.url());
    } catch {
      /* body unavailable (redirect etc.) */
    }
  });
  return leaks;
}

test.describe('browse → sandbox checkout → contact reveal', () => {
  test('a new customer browses, signs in, pays in the sandbox and is returned to the listing to reveal the contact', async ({ page }) => {
    const leaks = watchForContact(page);

    // Browse the public directory: no contact anywhere.
    await page.goto('/directory');
    await page.getByRole('link', { name: /PG|rentals/i }).first().click();
    await page.getByRole('link', { name: 'E2E Stay 01' }).first().click();
    await expect(page).toHaveURL(new RegExp(`${listingPath(1)}$`));
    await expect(page.getByRole('heading', { name: 'E2E Stay 01' })).toBeVisible();
    await expect(page.locator('body')).not.toContainText(PHONE);

    // Signed out: the only action is to sign in; nothing is revealed.
    await page.getByRole('link', { name: 'Sign in to reveal contact' }).click();
    await page.getByPlaceholder('Email address').fill('journey@e2e.test');
    await page.getByPlaceholder('Password').fill(PASSWORD);
    await page.locator('form').getByRole('button', { name: 'Log in' }).click();

    // Back on the listing, signed in but without a pass.
    await expect(page).toHaveURL(new RegExp(`${listingPath(1)}$`));
    await expect(page.getByText('Contact pass needed')).toBeVisible();
    await expect(page.locator('body')).not.toContainText(PHONE);
    await page.getByRole('link', { name: 'Get contact pass' }).click();

    // Checkout: pending → failed → retried → confirmed, always as reported by the server.
    await expect(page).toHaveURL(/\/pass\?return=/);
    await expect(page.getByText('No active pass')).toBeVisible();
    await page.getByRole('button', { name: 'Get contact pass' }).click();
    await expect(page.getByTestId('payment-status')).toHaveAttribute('data-status', 'created');
    await page.getByRole('button', { name: 'Simulate pending' }).click();
    await expect(page.getByTestId('payment-status')).toHaveAttribute('data-status', 'pending');
    await expect(page.getByText('Payment pending')).toBeVisible();
    await page.getByRole('button', { name: 'Simulate failure' }).click();
    await expect(page.getByTestId('payment-status')).toHaveAttribute('data-status', 'failed');
    await expect(page.getByText('Payment failed')).toBeVisible();
    await expect(page.getByText('Your pass')).toBeVisible();
    await expect(page.getByText('No active pass')).toBeVisible(); // still nothing unlocked after a failure
    await page.getByRole('button', { name: /Try payment again/ }).click();
    await expect(page.getByTestId('payment-status')).toHaveAttribute('data-status', 'paid');
    await expect(page.getByText('Payment confirmed')).toBeVisible();
    await expect(page.getByTestId('pass-usage')).toHaveText('0 of 10');

    // Confirmed customer checkout returns the customer to the listing they started from.
    await expect(page).toHaveURL(new RegExp(`${listingPath(1)}$`), { timeout: 10_000 });
    await expect(page.locator('body')).not.toContainText(PHONE); // arriving does not spend an unlock
    await page.getByRole('button', { name: 'Reveal contact' }).click();
    await expect(page.getByTestId('revealed-contact')).toContainText(PHONE);
    await expect(page.getByTestId('revealed-contact')).toContainText(EMAIL);
    await expect(page.getByTestId('reveal-usage')).toContainText('1 of 10');

    // Reload: reopening the same contact is free and does not need another click.
    await page.reload();
    await expect(page.getByTestId('revealed-contact')).toContainText(PHONE);
    await expect(page.getByTestId('reveal-usage')).toContainText('1 of 10');
    await expect(page.getByTestId('reveal-usage')).toContainText('free');

    // The pass page shows the usage and expiry, and the payment history.
    await page.goto('/pass');
    await expect(page.getByTestId('pass-usage')).toHaveText('1 of 10');
    await expect(page.getByTestId('pass-expiry')).toContainText('days left');
    await expect(page.getByText('Confirmed', { exact: true })).toBeVisible();

    expect(leaks, 'private contact must only appear in the protected reveal responses').toEqual([]);
  });

  test('an unpaid customer sees no contact and the API refuses to give one', async ({ page, request }) => {
    const t = await signIn(page, request, 'unpaid@e2e.test');
    await page.goto(listingPath(3));
    await expect(page.getByText('Contact pass needed')).toBeVisible();
    await expect(page.locator('body')).not.toContainText(PHONE);
    await expect(page.getByRole('button', { name: 'Reveal contact' })).toHaveCount(0);

    const res = await request.post(`${API}/marketplace/listings/e2e-stay-03/reveal-contact`, { headers: { Authorization: `Bearer ${t}`, Accept: 'application/json' } });
    expect(res.status()).toBe(402);
    expect(await res.text()).not.toContain(PHONE);
  });

  test('an expired pass cannot reveal, not even a contact it unlocked before, and offers renewal', async ({ page, request }) => {
    const t = await signIn(page, request, 'expired@e2e.test');
    await page.goto(listingPath(1)); // unlocked back when the pass was active
    await expect(page.getByText('Contact pass needed')).toBeVisible();
    await expect(page.getByText(/Your pass ended/)).toBeVisible();
    await expect(page.locator('body')).not.toContainText(PHONE);
    await expect(page.getByRole('link', { name: 'Renew pass' })).toBeVisible();

    const res = await request.get(`${API}/marketplace/listings/e2e-stay-01/contact`, { headers: { Authorization: `Bearer ${t}`, Accept: 'application/json' } });
    expect(res.status()).toBe(402);

    await page.goto('/pass');
    await expect(page.getByText('Pass expired')).toBeVisible();
    await expect(page.getByRole('button', { name: 'Renew pass' })).toBeVisible();
  });

  test('repeated reveals are free; the eleventh distinct contact is refused; old ones still reopen', async ({ page, request }) => {
    await signIn(page, request, 'nine@e2e.test'); // 9 of 10 used (listings 01-09)

    await page.goto(listingPath(1)); // already unlocked: shows without a click
    await expect(page.getByTestId('revealed-contact')).toContainText(PHONE);
    await expect(page.getByTestId('reveal-usage')).toContainText('9 of 10');

    await page.goto(listingPath(10)); // the last unlock
    await page.getByRole('button', { name: 'Reveal contact' }).click();
    await expect(page.getByTestId('revealed-contact')).toContainText(PHONE);
    await expect(page.getByTestId('reveal-usage')).toContainText('10 of 10');

    await page.goto(listingPath(11)); // no unlock left
    await expect(page.getByText(/9 left|1 left|0 left/)).toBeVisible();
    await page.getByRole('button', { name: 'Reveal contact' }).click();
    await expect(page.getByText('No unlocks left this period')).toBeVisible();
    await expect(page.locator('body')).not.toContainText(PHONE);
    await expect(page.getByRole('link', { name: 'Renew pass' })).toBeVisible();

    await page.goto(listingPath(10)); // reopening a previous one costs nothing
    await expect(page.getByTestId('revealed-contact')).toContainText(PHONE);
    await expect(page.getByTestId('reveal-usage')).toContainText('10 of 10');
  });

  test('two simultaneous requests for the last unlock leave exactly one winner', async ({ request }) => {
    // Smoke check through the real HTTP stack on SQLite. The authoritative race is the MySQL test
    // (MarketplaceRevealConcurrencyTest), which runs real parallel processes against InnoDB row locks.
    const t = await token(request, 'race@e2e.test');
    const h = { Authorization: `Bearer ${t}`, Accept: 'application/json' };
    const [a, b] = await Promise.all([
      request.post(`${API}/marketplace/listings/e2e-stay-11/reveal-contact`, { headers: h }),
      request.post(`${API}/marketplace/listings/e2e-stay-12/reveal-contact`, { headers: h }),
    ]);
    // Exactly one request wins. SQLite has no row locks, so the loser is normally a 402 but can also be SQLite's own
    // "database is locked" (500); MySQL always answers 402, which MarketplaceRevealConcurrencyTest proves in CI.
    const statuses = [a.status(), b.status()];
    expect(statuses.filter((s) => s === 200)).toHaveLength(1);
    expect(statuses.filter((s) => s !== 200).every((s) => s === 402 || s === 500)).toBeTruthy();
    const summary = await (await request.get(`${API}/marketplace/billing/customer`, { headers: h })).json();
    expect(summary.data.access.reveals.used).toBe(10);
  });

  test('revealed contact responses are never cacheable', async ({ request }) => {
    const t = await token(request, 'repeat@e2e.test');
    const res = await request.post(`${API}/marketplace/listings/e2e-stay-05/reveal-contact`, { headers: { Authorization: `Bearer ${t}`, Accept: 'application/json' } });
    expect(res.status()).toBe(200);
    expect(res.headers()['cache-control']).toContain('no-store');
    expect(res.headers()['cache-control']).toContain('private');
    // and the public listing the same person just revealed still carries no contact
    const pub = await request.get(`${API}/marketplace/listings/e2e-stay-05`);
    expect(await pub.text()).not.toContain(PHONE);
  });

  test('a customer with an active pass renews early; the new 30 days are added after the current expiry', async ({ page, request }) => {
    const t = await signIn(page, request, 'repeat@e2e.test');
    const h = { Authorization: `Bearer ${t}`, Accept: 'application/json' };
    const before = (await (await request.get(`${API}/marketplace/billing/customer`, { headers: h })).json()).data;
    const currentEnd = new Date(before.access.expires_at).getTime();

    await page.goto('/pass');
    await page.getByRole('button', { name: 'Renew early (+30 days)' }).click();
    await page.getByRole('button', { name: /Pay .* \(sandbox\)/ }).click();
    await expect(page.getByText('Payment confirmed')).toBeVisible();
    await expect(page.getByRole('button', { name: 'Renew early (+30 days)' })).toBeEnabled(); // not stuck after paying

    const after = (await (await request.get(`${API}/marketplace/billing/customer`, { headers: h })).json()).data;
    expect(after.orders.filter((o: { status: string }) => o.status === 'paid')).toHaveLength(1);
    expect(new Date(after.access.expires_at).getTime()).toBe(currentEnd); // the running period is untouched
    // the next period starts exactly where the current one ends and runs 30 days
    expect(new Date(after.renewal.new_window_starts_at).getTime()).toBeGreaterThanOrEqual(currentEnd);
    const added = new Date(after.renewal.new_expires_at).getTime() - new Date(after.renewal.new_window_starts_at).getTime();
    expect(Math.round(added / 86_400_000)).toBe(30);
    expect(new Date(after.renewal.new_window_starts_at).getTime()).toBe(currentEnd + 30 * 86_400_000);
  });

  test('the checkout return link only ever goes to a directory listing', async ({ page, request }) => {
    await signIn(page, request, 'repeat@e2e.test');
    await page.goto('/pass?return=' + encodeURIComponent('https://evil.example/steal'));
    await expect(page.getByRole('heading', { name: 'Contact pass' })).toBeVisible();
    await expect(page.getByText('You will be taken back')).toHaveCount(0);
    await expect(page.getByRole('link', { name: 'Back to listing' })).toHaveCount(0);
  });
});

test.describe('vendor plan checkout and renewal', () => {
  test('a verified business buys the 30-day plan, sees usage and expiry, then renews early (+30 days)', async ({ page, request }) => {
    await signIn(page, request, 'fresh.vendor@e2e.test');
    await page.goto('/vendor/billing');

    await expect(page.getByText('No plan yet')).toBeVisible();
    await page.getByRole('button', { name: 'Buy plan' }).click();
    await page.getByRole('button', { name: 'Simulate failure' }).click();
    await expect(page.getByTestId('payment-status')).toHaveAttribute('data-status', 'failed');
    await expect(page.getByText('Payment failed')).toBeVisible();
    await page.getByRole('button', { name: /Try payment again/ }).click();
    await expect(page.getByTestId('payment-status')).toHaveAttribute('data-status', 'paid');
    await expect(page.getByText('Payment confirmed')).toBeVisible();

    await expect(page.getByTestId('plan-expiry')).toContainText('days left');
    await expect(page.getByText('0 of 5 used')).toBeVisible();
    await expect(page.getByText('0 of 1 used')).toBeVisible();
    const first = await page.getByTestId('plan-expiry').innerText();
    const firstDays = Number(first.match(/\((\d+) days left\)/)![1]);
    expect(firstDays).toBeGreaterThanOrEqual(29);

    // Early renewal adds 30 days to the existing expiry; the running plan is unchanged until then.
    await expect(page.getByRole('button', { name: 'Renew early (+30 days)' })).toBeVisible();
    await expect(page.getByText(/Renewing now adds 30 days after your current expiry/)).toBeVisible();
    await page.getByRole('button', { name: 'Renew early (+30 days)' }).click();
    await page.getByRole('button', { name: /Pay .* \(sandbox\)/ }).click();
    await expect(page.getByTestId('payment-status')).toHaveAttribute('data-status', 'paid');
    await expect(page.getByText('Confirmed', { exact: true })).toHaveCount(2);

    // The API view of the business confirms two windows chained back-to-back.
    const t = await token(request, 'fresh.vendor@e2e.test');
    const biz = await (await request.get(`${API}/vendor/businesses`, { headers: { Authorization: `Bearer ${t}` } })).json();
    const id = biz.data[0].id;
    const summary = await (await request.get(`${API}/vendor/businesses/${id}/billing`, { headers: { Authorization: `Bearer ${t}` } })).json();
    expect(summary.data.access.has_renewed).toBe(true);
    expect(summary.data.orders.filter((o: { status: string }) => o.status === 'paid')).toHaveLength(2);
  });
});
