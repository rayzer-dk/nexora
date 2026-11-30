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
