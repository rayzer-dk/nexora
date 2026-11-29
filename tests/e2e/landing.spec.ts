import { expect, test } from '@playwright/test';
import { expectNoServerError } from './helpers';

test('a landing-profile site opens on the one-page landing, editable from the admin', async ({ page }, testInfo) => {
  test.skip(testInfo.project.name !== 'chromium-desktop', 'Mutating site profile runs once per CI database.');
  test.skip(!process.env.E2E_ADMIN_EMAIL || !process.env.E2E_ADMIN_PASSWORD, 'Admin credentials are required.');

  const marker = `Landing headline ${Date.now()}`;
  await page.goto('/admin/login', { waitUntil: 'domcontentloaded' });
  await page.locator('input[name="_username"]').fill(process.env.E2E_ADMIN_EMAIL!);
  await page.locator('input[name="_password"]').fill(process.env.E2E_ADMIN_PASSWORD!);
  await Promise.all([page.waitForURL(/\/admin(?:\/(?!login)|$)/), page.locator('button[type="submit"]').click()]);

  const setMode = async (mode: string) => {
    await page.goto('/admin/system/site', { waitUntil: 'domcontentloaded' });
    await page.locator(`input[name="mode"][value="${mode}"]`).check({ force: true });
    await Promise.all([page.waitForLoadState('domcontentloaded'), page.locator('form[data-site-mode-profiles] button[type="submit"]').first().click()]);
    await expectNoServerError(page);
  };

  try {
    await setMode('landing');
    await page.goto('/', { waitUntil: 'domcontentloaded' });
    await expectNoServerError(page);
    await expect(page.locator('.lp-hero h1')).toBeVisible();
    await expect(page.locator('.lp-card')).toHaveCount(6);
    await expect(page.locator('[data-landing-section="hero"]')).not.toHaveAttribute('data-lp-device', 'auto');
    await expect(page.locator('.lp-faq details')).toHaveCount(5);
    await expect(page.locator('#contact form.lp-form')).toBeVisible();
    // The shop is switched off in this profile.
    expect((await page.goto('/cart'))?.status()).toBe(404);

    await page.goto('/admin/appearance/landing?locale=uk-UA', { waitUntil: 'domcontentloaded' });
    await page.locator('input[name="hero[title]"]').fill(marker);
    await page.locator('[data-landing-template-preset="editorial"]').click();
    await expect(page.locator('select[name="design[preset]"]')).toHaveValue('editorial');
    await expect(page.locator('select[name="design[hero_layout]"]')).toHaveValue('image');
    await expect(page.locator('[data-landing-template-preset="editorial"]')).toHaveAttribute('aria-pressed', 'true');
    await page.locator('select[name="design[features_layout]"]').selectOption('list');
    await page.locator('input[name="section_visible[pricing]"]').check();
    const pricing = page.locator('details').filter({ has: page.locator('[data-landing-list="pricing"]') });
    await pricing.locator('summary').click();
    await pricing.locator('input[name="extra[pricing][title]"]').fill('Plans');
    await pricing.locator('[data-landing-add]').click();
    await pricing.locator('input[name$="[title]"]').last().fill('Professional');
    await pricing.locator('input[name$="[value]"]').fill('99 EUR');
    const section = page.locator('[data-landing-section-options="pricing"]');
    await section.locator('summary').click();
    await section.locator('[data-landing-section-template="airy"]').click();
    await expect(section.locator('select[name="section_style[pricing][width]"]')).toHaveValue('narrow');
    await expect(section.locator('[data-landing-section-template="airy"]')).toHaveAttribute('aria-pressed', 'true');
    await section.locator('select[name="section_style[pricing][spacing]"]').selectOption('compact');
    await section.locator('select[name="section_style[pricing][width]"]').selectOption('narrow');
    await section.locator('select[name="section_style[pricing][devices]"]').selectOption('desktop');
    await section.locator('select[name="section_style[pricing][animation]"]').selectOption('stagger');
    await section.locator('select[name="section_style[pricing][speed]"]').selectOption('fast');
    await page.locator('select[name="design[hero_height]"]').selectOption('full');
    await page.locator('select[name="design[button_shape]"]').selectOption('square');
    await page.locator('select[name="design[button_size]"]').selectOption('large');
    await page.locator('[data-landing-preview-toggle]').click();
    const preview = page.frameLocator('[data-landing-preview-frame]');
    await expect(preview.locator('.lp-hero h1')).toHaveText(marker);
    await expect(preview.locator('.lp-hero .lp-btn--primary')).toHaveCSS('border-radius', '0px');
    await expect(preview.locator('.lp-hero .lp-btn--primary')).toHaveCSS('min-height', '60px');
    await preview.locator('[data-landing-section="stats"] [data-lp-preview-move="up"]').click();
    await expect(page.locator('.admin-landing-order > li').first()).toHaveAttribute('data-sort-id', 'stats');
    await expect(preview.locator('.lp-page > [data-landing-section]').first()).toHaveAttribute('data-landing-section', 'stats');
    await preview.locator('[data-landing-section="stats"] [data-lp-preview-move="down"]').click();
    await expect(page.locator('.admin-landing-order > li').first()).toHaveAttribute('data-sort-id', 'hero');
    await expect(preview.locator('#pricing')).toContainText('99 EUR');
    await expect(preview.locator('#pricing')).toHaveAttribute('style', /--lp-content-width:820px/);
    await expect(preview.locator('.lp-hero')).toHaveAttribute('data-lp-full','');
    await page.locator('[data-landing-width="390px"]').click();
    await expect(page.locator('[data-landing-preview-frame]')).toHaveCSS('width', '390px');
    await expect(preview.locator('#pricing')).toBeHidden();
    const publicPage = await page.context().newPage();
    try {
      await publicPage.goto('/');
      await expect(publicPage.locator('.lp-hero h1')).not.toHaveText(marker);
    } finally {
      await publicPage.close();
    }
    await page.locator('[data-landing-preview-toggle]').click();
    await Promise.all([page.waitForLoadState('domcontentloaded'), page.locator('form[action$="/landing/save"] button[type="submit"]:not([name])').click()]);
    await expectNoServerError(page);
    await page.goto('/', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.lp-hero h1')).toHaveText(marker);
    await expect(page.locator('.lp-page')).toHaveAttribute('data-lp-preset', 'editorial');
    await expect(page.locator('.lp-page')).toHaveAttribute('data-lp-features', 'list');
    await expect(page.locator('#pricing')).toContainText('Professional');
    await expect(page.locator('#pricing')).toContainText('99 EUR');
    await expect(page.locator('#pricing')).toHaveAttribute('style', /--lp-content-width:820px/);
    await expect(page.locator('#pricing')).toHaveAttribute('data-lp-device', 'desktop');
    await expect(page.locator('#pricing')).toHaveAttribute('data-lp-animation', 'stagger');
    await expect(page.locator('#pricing')).toHaveAttribute('data-lp-speed', 'fast');
    await page.emulateMedia({ reducedMotion: 'reduce' });
    await page.locator('#pricing').scrollIntoViewIfNeeded();
    await expect(page.locator('#pricing')).toBeVisible();
    expect(await page.locator('#pricing').evaluate(el => el.getAnimations({subtree:true}).length)).toBe(0);
    await page.emulateMedia({ reducedMotion: 'no-preference' });
    await expect(page.locator('.lp-hero')).toHaveAttribute('data-lp-full','');

    // Reset restores the translated default.
    await page.goto('/admin/appearance/landing?locale=uk-UA', { waitUntil: 'domcontentloaded' });
    await page.locator('button[name="reset"]').click();
    await page.locator('[data-confirm-accept]').click();
    await page.waitForLoadState('domcontentloaded');
    await page.goto('/', { waitUntil: 'domcontentloaded' });
    await expect(page.locator('.lp-hero h1')).not.toHaveText(marker);
  } finally {
    await setMode('hybrid');
  }
});
