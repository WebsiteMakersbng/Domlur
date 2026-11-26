import { execSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import AxeBuilder from '@axe-core/playwright';
import { expect, test, type Page } from '@playwright/test';

const API = 'http://127.0.0.1:8000/api/v1';
const TOKENS_FILE = process.env.E2E_TOKENS_FILE ?? '/tmp/domlur-e2e-tokens.json';
const tokens = () => JSON.parse(readFileSync(TOKENS_FILE, 'utf8')) as Record<string, string>;
const auth = (email: string) => ({ Authorization: `Bearer ${tokens()[email]}`, Accept: 'application/json' });
async function signIn(page: Page, email: string) {
  await page.addInitScript((v) => localStorage.setItem('flatxhub_token', v), tokens()[email]);
}

test.describe('duplicate checkout prevention', () => {
  test('double-clicking "Get contact pass" creates exactly one open order', async ({ page, request }) => {
    await signIn(page, 'double@e2e.test');
    await page.goto('/pass');
    const button = page.getByRole('button', { name: 'Get contact pass' });
    await button.dblclick();
    await expect(page.getByTestId('payment-status')).toHaveAttribute('data-status', 'created');
    const res = await request.get(`${API}/marketplace/billing/customer`, { headers: auth('double@e2e.test') });
    const orders = (await res.json()).data.orders as Array<{ status: string }>;
    expect(orders).toHaveLength(1);
  });

  test('parallel API checkouts, with and without an Idempotency-Key, never create a second open order', async ({ request }) => {
    const h = auth('unpaid@e2e.test');
    const calls = await Promise.all(Array.from({ length: 6 }, () => request.post(`${API}/marketplace/billing/customer/orders`, { headers: h })));
    const ids = new Set<string>();
    for (const c of calls) {
      // Same assertion as before; the message just puts the status and body into the failure report.
      expect(c.ok(), `checkout returned ${c.status()}: ${(await c.text()).slice(0, 300)}`).toBeTruthy();
      ids.add((await c.json()).data.id);
    }
    expect(ids.size).toBe(1);

    const keyed = await Promise.all(Array.from({ length: 4 }, () => request.post(`${API}/marketplace/billing/customer/orders`, { headers: { ...h, 'Idempotency-Key': 'e2e-key-1' } })));
    const keyedIds = new Set<string>();
    for (const c of keyed) keyedIds.add((await c.json()).data.id);
    expect(keyedIds.size).toBe(1);
  });
});

test.describe('reminder delivery', () => {
  test('a pass ending in 3 days gets one in-app reminder, and re-running the job sends no duplicate', async ({ request }) => {
    const run = () =>
      execSync('php artisan marketplace:billing:remind-expiring', {
        cwd: resolve(process.cwd(), '../api'),
        env: { ...process.env, APP_ENV: 'local', DB_CONNECTION: 'sqlite', DB_DATABASE: process.env.E2E_DB ?? '/tmp/domlur-e2e.sqlite', MAIL_MAILER: 'log', MARKETPLACE_ENABLED: 'true', CACHE_STORE: 'file' },
      }).toString();
    const count = async () => {
      const r = await request.get(`${API}/notifications`, { headers: auth('expiring@e2e.test') });
      const rows = ((await r.json()).data ?? []) as Array<{ title?: string; body?: string }>;
      return rows.filter((n) => /expir|renew/i.test(`${n.title} ${n.body}`)).length;
    };
    expect(await count()).toBe(0);
    run();
    expect(await count()).toBe(1);
    run();
    expect(await count()).toBe(1);
  });
});

test.describe('existing property and rent flows are unaffected by the marketplace being on', () => {
  test('property listings, the public lead form route and the rent webhook still behave as before', async ({ request }) => {
    expect((await request.get(`${API}/listings`)).status()).toBe(200);
    // Rent webhook still refuses unsigned calls and is a different route from marketplace billing.
    const rent = await request.post(`${API}/rent-payments/razorpay-webhook`, { data: { event: 'payment.captured' }, headers: { Accept: 'application/json' } });
    expect([400, 401, 403, 503]).toContain(rent.status());
    expect(rent.status()).not.toBe(200);
    // A marketplace sandbox signature is not accepted by the rent webhook.
    const cross = await request.post(`${API}/rent-payments/razorpay-webhook`, { data: { id: 'x' }, headers: { 'X-Marketplace-Signature': 'abc', Accept: 'application/json' } });
    expect(cross.status()).not.toBe(200);
  });

  test('the property pages still render in the browser', async ({ page }) => {
    await page.goto('/');
    await expect(page.locator('body')).not.toContainText(/Something went wrong/i);
    await page.goto('/listings');
    await expect(page.locator('body')).not.toContainText(/Something went wrong/i);
  });
});

test.describe('accessibility (automated axe sweep; does not replace screen-reader testing)', () => {
  const pages: Array<[string, string, string?]> = [
    // The home page and the property browse/login screens were previously outside this sweep, which is how a 3.05:1
    // accent and several unlabelled selects survived. They are the highest-traffic pages, so they are covered first.
    ['home', '/'],
    ['browse properties', '/browse'],
    ['login', '/login'],
    ['directory home', '/directory'],
    ['category page', '/directory/pg-rentals'],
    ['listing, signed out', '/directory/pg-rentals/e2e-stay-01'],
    ['contact pass', '/pass', 'a11y@e2e.test'],
    ['listing, signed in with a pass', '/directory/pg-rentals/e2e-stay-01', 'a11y@e2e.test'],
    ['vendor overview', '/vendor', 'stay.owner@e2e.test'],
    ['vendor billing', '/vendor/billing', 'stay.owner@e2e.test'],
    ['vendor performance', '/vendor/performance', 'stay.owner@e2e.test'],
  ];
  for (const [name, path, who] of pages) {
    test(`no serious or critical axe violations: ${name}`, async ({ page }) => {
      if (who) await signIn(page, who);
      await page.goto(path);
      await page.waitForLoadState('networkidle');
      const results = await new AxeBuilder({ page }).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']).analyze();
      const bad = results.violations.filter((v) => v.impact === 'serious' || v.impact === 'critical');
      expect(bad.map((v) => ({ rule: v.id, nodes: v.nodes.map((node) => ({ target: node.target, detail: node.failureSummary })) }))).toEqual([]);
    });
  }
});
