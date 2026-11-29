import { expect, test } from '@playwright/test';

test('independent landing drafts, localized SEO and copied blocks persist without affecting another page', async ({ page }, testInfo) => {
  test.skip(testInfo.project.name !== 'chromium-desktop', 'Mutating admin scenario runs once per database.');
  test.skip(!process.env.E2E_ADMIN_EMAIL || !process.env.E2E_ADMIN_PASSWORD, 'Admin credentials are required.');
  const suffix = Date.now();
  const a = 'campaign-a-' + suffix;
  const b = 'campaign-b-' + suffix;
  await page.goto('/admin/login');
  await page.locator('input[name="_username"]').fill(process.env.E2E_ADMIN_EMAIL!);
  await page.locator('input[name="_password"]').fill(process.env.E2E_ADMIN_PASSWORD!);
  await Promise.all([page.waitForURL(/\/admin(?:\/(?!login)|$)/), page.locator('button[type="submit"]').click()]);
  const editor = '/admin/appearance/landing?locale=uk-UA';
  const create = async (slug: string) => {
    await page.goto(editor);
    const form = page.locator('[data-landing-pages] form');
    await form.locator('[name="name"]').fill(slug);
    await form.locator('[name="slug"]').fill(slug);
    await Promise.all([page.waitForURL(url => url.searchParams.get('page') === slug), form.locator('button[type="submit"]').click()]);
  };
  const save = async () => {
    await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}), page.locator('[data-landing-save]').click()]);
  };
  const publicPage = await page.context().newPage();
  try {
    await create(a);
    expect((await publicPage.goto('/landing/' + a + '?lang=uk-UA'))?.status()).toBe(404);
    await page.locator('[name="hero[title]"]').fill('Campaign A ' + suffix);
    await page.locator('[name="seo[title]"]').fill('SEO A ' + suffix);
    await page.locator('[name="seo[description]"]').fill('Description A');
    await page.locator('[data-block-type]').selectOption('cards');
    await page.locator('[data-block-add]').click();
    const block = page.locator('[data-block-list] > [data-block]').first();
    await block.locator('[data-block-field="title"]').fill('Original block');
    await block.locator('[data-block-item-add]').click();
    await block.locator('[data-item-field="title"]').fill('Original item');
    await block.locator('[data-block-duplicate]').click();
    const duplicate = page.locator('[data-block-list] > [data-block]').last();
    await expect(duplicate.locator('[data-item-field="title"]')).toHaveValue('Original item');
    await duplicate.locator('[data-block-field="title"]').fill('Independent copy');
    await duplicate.locator('[data-item-field="title"]').fill('Copied item');
    await expect(block.locator('[data-item-field="title"]')).toHaveValue('Original item');
    await page.locator('[name="published"]').check();
    await page.locator('[name="seo[index]"]').check();
    await save();
    expect((await publicPage.goto('/landing/' + a + '?lang=uk-UA'))?.status()).toBe(200);
    await expect(publicPage).toHaveTitle('SEO A ' + suffix);
    await expect(publicPage.locator('meta[name="description"]')).toHaveAttribute('content','Description A');
    await expect(publicPage.locator('[data-landing-section^="block-"]')).toHaveCount(2);
    await expect(publicPage.getByRole('heading',{name:'Independent copy'})).toBeVisible();
    await create(b);
    await page.locator('[name="hero[title]"]').fill('Campaign B ' + suffix);
    await page.locator('[name="published"]').check();
    await save();
    await publicPage.goto('/landing/' + b + '?lang=uk-UA');
    await expect(publicPage.locator('.lp-hero h1')).toHaveText('Campaign B ' + suffix);
    await expect(publicPage.locator('[data-landing-section^="block-"]')).toHaveCount(0);
    await expect(publicPage.locator('meta[name="robots"]')).toHaveAttribute('content','noindex,nofollow');
    await publicPage.goto('/landing/' + a + '?lang=uk-UA');
    await expect(publicPage.locator('.lp-hero h1')).toHaveText('Campaign A ' + suffix);
    await expect(publicPage.locator('[data-landing-section^="block-"]')).toHaveCount(2);
    await page.goto(editor + '&page=' + a);
    await page.locator('[name="published"]').uncheck();
    await save();
    expect((await publicPage.goto('/landing/' + a + '?lang=uk-UA'))?.status()).toBe(404);
  } finally {
    for (const slug of [a,b]) {
      const response = await page.goto(editor + '&page=' + slug);
      if (response?.ok() && await page.locator('[name="published"]').count()) {
        await page.locator('[name="published"]').uncheck();
        await save();
      }
    }
    await publicPage.close();
  }
});
