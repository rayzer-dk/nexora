import { expect, test } from '@playwright/test';
import { expectNoServerError } from './helpers';

test('forum hub has working server-side feeds and a responsive category filter', async ({ page }) => {
  await page.goto('/forum');
  await expectNoServerError(page);
  await expect(page.locator('[data-forum-hub] .fx-board').first()).toBeVisible();
  for (const view of ['latest','new','top','popular','unanswered','solved']) {
    await page.goto('/forum?view=' + view);
    await expectNoServerError(page);
    await expect(page.locator('[data-forum-feed]')).toBeVisible();
    await expect(page.locator('.fx-hub-links [aria-current="page"]')).toHaveCount(1);
    await expect(page.locator('meta[name="robots"]')).toHaveAttribute('content','noindex,follow');
  }
  await page.goto('/forum?view=latest');
  await page.locator('select[name="board"]').selectOption('general');
  await Promise.all([page.waitForURL(url => url.searchParams.get('board') === 'general'),page.locator('.fx-hub-filter button').click()]);
  await expectNoServerError(page);
  await expect(page.locator('select[name="board"]')).toHaveValue('general');
  const count = await page.locator('[data-forum-feed] .fx-topic').count();
  expect(count).toBeLessThanOrEqual(30);
  await page.goto('/forum?view=unread');
  await expect(page.locator('[data-forum-hub] .fx-board').first()).toBeVisible();
  await page.setViewportSize({width:390,height:844});
  expect(await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth)).toBeLessThanOrEqual(0);
});


test('advanced forum search retains category, scope, status and period filters', async ({ page }) => {
  await page.goto('/forum/search');
  const form = page.locator('[data-forum-search]');
  await form.locator('[name="q"]').fill('welcome');
  await form.locator('[name="board"]').selectOption('general');
  await form.locator('[name="scope"]').selectOption('title');
  await form.locator('[name="state"]').selectOption('unsolved');
  await form.locator('[name="sort"]').selectOption('views');
  await form.locator('[name="days"]').selectOption('365');
  await Promise.all([page.waitForURL(url => url.searchParams.get('scope') === 'title'), form.locator('button[type="submit"]').click()]);
  await expectNoServerError(page);
  await expect(form.locator('[name="scope"]')).toHaveValue('title');
  await expect(form.locator('[name="board"]')).toHaveValue('general');
  await expect(form.locator('[name="days"]')).toHaveValue('365');
  await expect(page.locator('[data-forum-search-results]')).toBeVisible();
  await expect(page.locator('meta[name="robots"]')).toHaveAttribute('content','noindex,follow');
  await page.goto('/forum/search?q=%25%25&tag=unmatched-tag-zzzz&scope=body');
  await expectNoServerError(page);
  await expect(page.locator('[data-forum-search-results] .fx-topic')).toHaveCount(0);
});
