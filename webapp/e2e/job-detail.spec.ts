import { readFileSync } from 'node:fs';
import AxeBuilder from '@axe-core/playwright';
import { expect, test, type Page } from '@playwright/test';

// Job listing page: job overview & details, job-specific safety copy, Apply for job flow,
// Call HR & locked/unlocked HR contact card.
const JOB_PATH = '/directory/jobs/e2e-job-01';
const TOKENS_FILE = process.env.E2E_TOKENS_FILE ?? '/tmp/domlur-e2e-tokens.json';

async function signInWithToken(page: Page, email: string) {
  const token = (JSON.parse(readFileSync(TOKENS_FILE, 'utf8')) as Record<string, string>)[email];
  expect(token, `seeded token for ${email}`).toBeTruthy();
  await page.addInitScript((value) => localStorage.setItem('flatxhub_token', value), token);
}

for (const width of [1440, 390]) {
  test(`job page shows job details, Apply for job, Call HR, and HR contact without leaks at ${width}px`, async ({ page }) => {
    await page.setViewportSize({ width, height: 844 });
    await page.goto(JOB_PATH);

    await expect(page.getByRole('heading', { name: 'E2E Front Office Executive', level: 1 })).toBeVisible();
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(width);

    // Details column: job overview, Job details, Job description, Job location, and job-specific Stay safe.
    await expect(page.getByRole('region', { name: 'Job overview' })).toContainText('E2E Care Clinic');
    await expect(page.getByRole('heading', { name: 'Job details', level: 2 })).toBeVisible();
    await expect(page.locator('#details-h').locator('xpath=ancestor::section[1]')).toContainText('₹18,000 / month');
    await expect(page.locator('#details-h').locator('xpath=ancestor::section[1]')).toContainText('On-site');
    await expect(page.getByRole('heading', { name: 'Job description', level: 2 })).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Job location', level: 2 })).toBeVisible();

    const safety = page.locator('#safety-tips').locator('xpath=ancestor::section[1]');
    await expect(safety).toContainText('registration fee');
    await expect(safety).not.toContainText('rental agreement');

    // Side column: Apply for job, Call HR, and locked HR contact (never Book site visit or Offer).
    const side = page.getByRole('complementary', { name: 'Salary, apply and HR contact' });
    await expect(side.getByRole('button', { name: 'Apply for job' })).toBeVisible();
    await expect(side.getByRole('button', { name: 'Call HR' })).toBeVisible();
    await expect(side.getByRole('button', { name: 'Book site visit' })).toHaveCount(0);
    await expect(side.getByRole('button', { name: 'Offer' })).toHaveCount(0);

    const hrCard = page.getByRole('region', { name: 'HR contact' });
    await expect(hrCard.getByText('HR name and number are locked')).toBeAttached();
    await expect(hrCard.getByRole('link', { name: /Unlock HR name and number/ })).toBeVisible();

    // Private HR contact never leaks before unlock.
    const html = await page.content();
    for (const secret of ['9000022222', 'hr@hiring.example', 'E2E Hiring Co']) {
      expect(html).not.toContain(secret);
    }

    if (width === 1440) {
      const results = await new AxeBuilder({ page }).analyze();
      expect(results.violations.map(({ id }) => id)).toEqual([]);
    }

    // Signed-out Apply for job routes to login.
    await side.getByRole('button', { name: 'Apply for job' }).click();
    await expect(page).toHaveURL(/\/login$/);
  });
}

test('candidate applies for a job and employer accepts in Enquiries', async ({ page, browser, baseURL }) => {
  test.setTimeout(90_000);
  await signInWithToken(page, 'enquirer@e2e.test');
  await page.goto(JOB_PATH);

  await page.getByRole('button', { name: 'Apply for job' }).click();
  const dialog = page.getByRole('dialog', { name: 'Apply for this job' });
  await expect(dialog).toBeVisible();
  await dialog.locator('label').filter({ hasText: 'Fresher' }).click();
  await dialog.locator('label').filter({ hasText: 'Immediate' }).click();
  await dialog.getByLabel('Skills & short note (optional)').fill('Good spoken English and front-desk reception skills.');
  await dialog.getByRole('button', { name: 'Submit application' }).click();
  await expect(dialog.getByText('Application sent')).toBeVisible();
  await dialog.getByRole('link', { name: 'View my applications' }).click();

  const apps = page.getByRole('region', { name: 'My job applications' });
  await expect(apps.getByRole('listitem').filter({ hasText: 'E2E Front Office Executive' })).toContainText('Waiting for reply');

  // Employer reviews and replies in /vendor/enquiries.
  const vendorContext = await browser.newContext({ baseURL });
  const vendor = await vendorContext.newPage();
  try {
    await signInWithToken(vendor, 'hr.owner@e2e.test');
    await vendor.goto('/vendor/enquiries');
    const row = vendor.getByRole('listitem').filter({ hasText: 'Job application' }).filter({ hasText: 'E2E Front Office Executive' });
    await expect(row).toBeVisible();
    await expect(row).toContainText('Fresher');
    await expect(row).toContainText('Immediate');
    await expect(row).not.toContainText('enquirer@e2e.test');
    await row.getByLabel('Reply (optional)').fill('Please attend an interview tomorrow at 11am.');
    await row.getByRole('button', { name: 'Accept' }).click();
    await expect(row).toHaveCount(0);
  } finally {
    await vendorContext.close();
  }

  await page.reload();
  const row = page.getByRole('region', { name: 'My job applications' }).getByRole('listitem').filter({ hasText: 'E2E Front Office Executive' });
  await expect(row).toContainText('Accepted');
  await expect(row).toContainText('Please attend an interview tomorrow at 11am.');
});

test('candidate with a pass unlocks HR number via Call HR', async ({ page }) => {
  await signInWithToken(page, 'caller@e2e.test');
  await page.goto(JOB_PATH);

  await page.getByRole('button', { name: 'Call HR', exact: true }).click();
  await expect(page.getByRole('status').filter({ hasText: 'Calling HR' })).toContainText('9000022222');
  await expect(page.getByRole('link', { name: 'Call HR', exact: true })).toHaveAttribute('href', 'tel:9000022222');
  const revealed = page.getByRole('region', { name: 'HR contact' }).getByTestId('revealed-contact');
  await expect(revealed).toContainText('E2E Hiring Co');
  await expect(revealed).toContainText('9000022222');
  await expect(revealed).toContainText('hr@hiring.example');
});
