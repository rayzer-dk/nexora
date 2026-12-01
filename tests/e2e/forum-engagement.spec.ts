import { execFileSync } from 'node:child_process';
import { expect, test } from '@playwright/test';
import { expectNoServerError } from './helpers';

test('forum votes, favorites and the formatting toolbar work for a signed-in member', async ({ page }, testInfo) => {
  test.skip(testInfo.project.name !== 'chromium-desktop', 'Mutating forum flow runs once per CI database.');

  // This scenario covers registration, verification, karma, editor, avatar and a new topic.
  test.setTimeout(60_000);
  const suffix = `${Date.now()}-${testInfo.retry}`;
  const email = `e2e-forum-${suffix}@example.test`;
  const password = 'Nexora-Customer-2026!';

  await page.goto('/account/register', { waitUntil: 'domcontentloaded' });
  const registerForm = page.locator('form.account-form');
  await registerForm.locator('input[name="display_name"]').fill(`Forum Member ${suffix}`);
  await registerForm.locator('input[name="email"]').fill(email);
  await registerForm.locator('input[name="password"]').fill(password);
  await Promise.all([page.waitForURL(/\/account\/login(?:\?|$)/), registerForm.locator('button[type="submit"]').click()]);
  await page.locator('input[name="_username"]').fill(email);
  await page.locator('input[name="_password"]').fill(password);
  await Promise.all([page.waitForURL(/\/account(?:\?.*)?$/), page.locator('form.account-form button[type="submit"]').click()]);

  await page.goto('/account/verification', { waitUntil: 'domcontentloaded' });
  const requestForm = page.locator('form[action="/account/verification/request"]');
  if (await requestForm.count()) {
    await requestForm.locator('input[name="channel"][value="email"]').check().catch(() => {});
    await requestForm.locator('button[type="submit"]').click();
    await page.waitForLoadState('domcontentloaded');
  }
  const code = execFileSync('php', ['tests/e2e/read-verification-code.php', email], { encoding: 'utf8', env: process.env }).trim();
  const confirmForm = page.locator('form[action="/account/verification/confirm"]');
  await confirmForm.locator('select[name="channel"]').selectOption('email');
  await confirmForm.locator('input[name="code"]').fill(code);
  await Promise.all([page.waitForURL(/\/account\/verification/), confirmForm.locator('button[type="submit"]').click()]);

  await page.goto('/forum', { waitUntil: 'domcontentloaded' });
  await expectNoServerError(page);
  await expect(page.locator('.fx-board').first()).toBeVisible();
  await expect(page.locator('[data-forum-notification-bar]')).toBeVisible();
  const counters = await page.request.get('/forum/notifications/count');
  expect(counters.ok()).toBeTruthy();
  expect(await counters.json()).toEqual(expect.objectContaining({notifications:expect.any(Number),unread:expect.any(Number)}));
  await page.goto('/forum/notifications');
  await expect(page.locator('[data-forum-inbox]')).toBeVisible();
  await expectNoServerError(page);

  await page.goto('/forum/t/1/welcome-demo', { waitUntil: 'domcontentloaded' });
  await expectNoServerError(page);
  const post = page.locator('.fx-post').first();
  const score = post.locator('.fx-vote__score');
  const before = Number(((await score.innerText()).replace('+', '')).trim());
  await Promise.all([page.waitForLoadState('domcontentloaded'), post.locator('.fx-vote__btn[aria-label]').first().click()]);
  await expectNoServerError(page);
  const after = Number(((await page.locator('.fx-post').first().locator('.fx-vote__score').innerText()).replace('+', '')).trim());
  expect(after).toBe(before + 1);
  const helpful = page.locator('.fx-post').first().locator('form').filter({has:page.locator('input[name="reaction"][value="helpful"]')}).locator('button');
  await expect(helpful).toHaveAttribute('aria-pressed','false');
  await helpful.click();
  await expect(helpful).toHaveAttribute('aria-pressed','true');
  const thanks = page.locator('.fx-post').first().locator('form').filter({has:page.locator('input[name="reaction"][value="thanks"]')}).locator('button');
  await thanks.click();
  await expect(thanks).toHaveAttribute('aria-pressed','true');
  await expect(helpful).toHaveAttribute('aria-pressed','false');
  await thanks.click();
  await expect(thanks).toHaveAttribute('aria-pressed','false');

  // The shop-team post is not a member profile; the seeded demo reply belongs to a real demo member.
  await expect(post.locator('strong.fx-author__name')).toBeVisible();
  await expect(post.locator('a.fx-author__name')).toHaveCount(0);
  const memberLink = page.locator('.fx-post a.fx-author__name').first();
  await expect(memberLink).toBeVisible();
  const memberHref = await memberLink.getAttribute('href');
  expect(memberHref).toBeTruthy();
  await page.goto(memberHref!);
  const karmaScore = page.locator('[data-forum-karma-score]');
  const karmaBefore = Number(await karmaScore.innerText());
  const karmaForm = page.locator('form').filter({has:page.locator('[data-forum-karma-give]')});
  const karmaAction = await karmaForm.getAttribute('action');
  const karmaToken = await karmaForm.locator('input[name="_csrf_token"]').inputValue();
  await karmaForm.locator('button').click();
  await expect(karmaScore).toHaveText(String(karmaBefore + 1));
  await expect(page.locator('[data-forum-karma-give]')).toHaveCount(0);
  await page.request.post(karmaAction!, {form:{_csrf_token:karmaToken}});
  await page.reload();
  await expect(karmaScore).toHaveText(String(karmaBefore + 1));
  await page.goto('/forum/t/1/welcome-demo');
  const cookieConsent = page.locator('[data-commerce-consent] [data-consent-accept-all]');
  if (await cookieConsent.isVisible()) await cookieConsent.click();

  const favorite = page.locator('.fx-head__actions form button').first();
  await expect(favorite).toHaveAttribute('aria-pressed', 'false');
  await Promise.all([page.waitForLoadState('domcontentloaded'), favorite.click()]);
  await expect(page.locator('.fx-head__actions form button').first()).toHaveAttribute('aria-pressed', 'true');

  await page.locator('[data-forum-compose-open]').click();
  const dialog = page.locator('[data-forum-compose]');
  await expect(dialog).toBeVisible();
  const textarea = dialog.locator('textarea[name="body"]');
  await textarea.fill('hello');
  await textarea.evaluate((el: HTMLTextAreaElement) => { el.focus(); el.setSelectionRange(0, 5); });
  await dialog.locator('.fx-toolbar button').first().click();
  await expect(textarea).toHaveValue(/\*\*hello\*\*/);
  const richToggle = dialog.locator('[data-fx-rich-toggle]');
  await richToggle.click();
  const rich = dialog.locator('.fx-rich-content');
  await expect(rich).toBeVisible();
  await expect(rich.locator('strong')).toHaveText('hello');
  await richToggle.click();
  await expect(textarea).toBeVisible();
  await expect(textarea).toHaveValue('**hello**');
  await textarea.fill('Color sample');
  await textarea.evaluate((el: HTMLTextAreaElement) => { el.focus(); el.setSelectionRange(0, el.value.length); });
  await dialog.locator('[data-fx-color="blue"]').click();
  await expect(textarea).toHaveValue('[color=blue]Color sample[/color]');
  await richToggle.click();
  await expect(rich.locator('[data-fx-color="blue"]')).toHaveText('Color sample');
  await richToggle.click();
  await dialog.locator('[data-forum-compose-close]').last().click();
  const bookmark = page.locator('[data-forum-bookmark]').first();
  await expect(bookmark).toHaveAttribute('aria-pressed','false');
  await bookmark.click();
  await expect(page.locator('[data-forum-bookmark]').first()).toHaveAttribute('aria-pressed','true');
  await page.goto('/forum/bookmarks');
  await expect(page.locator('[data-forum-bookmarks] article')).toHaveCount(1);
  await page.locator('[data-forum-bookmarks] form button').click();
  await expect(page.locator('[data-forum-bookmarks] article')).toHaveCount(0);

  // Avatar upload re-encodes the picture and shows it on the profile.
  const png = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAoAAAAKCAYAAACNMs+9AAAAFUlEQVR42mP8z8BQz0AEYBxVSF+FABJADveWkH6oAAAAAElFTkSuQmCC', 'base64');
  await page.goto('/forum/profile', { waitUntil: 'domcontentloaded' });
  await page.locator('input[name="avatar"]').setInputFiles({ name: 'me.png', mimeType: 'image/png', buffer: png });
  await Promise.all([page.waitForLoadState('domcontentloaded'), page.locator('form.account-form button[type="submit"]').click()]);
  await expectNoServerError(page);
  await expect(page.locator('.fx-avatar-edit img.fx-avatar')).toHaveAttribute('src', /\/media\/forum\/avatars\/.+\.webp$/);
  await expect(page.locator('input[name="avatar_preset"][value="fox"]')).toBeVisible();
  await page.locator('input[name="avatar_preset"][value="fox"]').check();
  await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),page.locator('form.account-form button[type="submit"]').click()]);
  await expect(page.locator('.fx-avatar-edit img.fx-avatar')).toHaveAttribute('src','/assets/forum-avatars/fox.svg');

  // A new topic can carry a picture and a poll (it still waits for moderation).
  await page.goto('/forum/general', { waitUntil: 'domcontentloaded' });
  const consent = page.locator('[data-commerce-consent] button').last();
  if (await consent.isVisible()) await consent.click();
  await page.locator('[data-forum-compose-open]').first().click();
  const topicForm = page.locator('form[action="/forum/general/topics"]');
  await expect(topicForm.locator('input[name="title"]')).toBeVisible();
  await topicForm.locator('input[name="title"]').fill(`Poll topic ${suffix}`);
  await topicForm.locator('textarea[name="body"]').fill('Which one do you prefer? @someone');
  await topicForm.locator('input[name="images[]"]').setInputFiles({ name: 'pic.png', mimeType: 'image/png', buffer: png });
  await topicForm.locator('.fx-pollform summary').click();
  await topicForm.locator('input[name="poll_question"]').fill('Best colour?');
  await topicForm.locator('textarea[name="poll_options"]').fill('Red\nBlue');
  // A poll is an inline disclosure, not a dismiss-on-outside-click popover.
  await topicForm.locator('input[name="title"]').click();
  await expect(topicForm.locator('.fx-pollform')).toHaveJSProperty('open', true);
  await expect(topicForm.locator('input[name="poll_question"]')).toHaveValue('Best colour?');
  // Respect the minimum form age enforced by the public anti-spam guard.
  await page.waitForTimeout(1500);
  const [submitted] = await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}), topicForm.locator('button[type="submit"]').click()]);
  expect(submitted?.ok()).toBeTruthy();
  expect(new URL(page.url()).pathname).toBe('/forum/general');
  // The notice may already have been replaced by a transient toast after navigation.
  const html = await submitted!.text();
  expect(html).toMatch(/class="[^"]*store-notice is-success[^"]*"/);
  expect(html).not.toMatch(/class="[^"]*store-notice is-error[^"]*"/);
  await expectNoServerError(page);
});
