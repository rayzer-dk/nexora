import { expect, test } from '@playwright/test';
import { expectNoServerError, loginAdmin, openProductTab } from './helpers';

test.beforeEach(({}, testInfo) => {
  test.skip(testInfo.project.name !== 'chromium-desktop', 'Edits one product, runs once.');
  test.skip(!process.env.E2E_ADMIN_EMAIL || !process.env.E2E_ADMIN_PASSWORD, 'Admin credentials are required.');
});

test('another language of a product is typed in the product form and saved with it', async ({ page }) => {
  await loginAdmin(page);
  await page.goto('/admin/catalog/products', { waitUntil: 'domcontentloaded' });
  const edit = await page.locator('a[href^="/admin/catalog/products/"][href$="/edit"]').first().getAttribute('href');
  await page.goto(edit!, { waitUntil: 'domcontentloaded' });
  await expectNoServerError(page);

  const block = page.locator('form[data-lang-scope]').first();
  await expect(block).toBeVisible();
  const tabs = block.locator('.lang-form-bar .lang-tabs__tab');
  const count = await tabs.count();
  expect(count, 'content language plus one tab for every other language').toBeGreaterThanOrEqual(2);
  const name = (code: string | null) => block.locator(`[data-lang-panel="${code}"] input[name$="[name]"]`).first();

  const last = tabs.nth(count - 1);
  const code = await last.getAttribute('data-lang-tab');
  await last.click();
  await expect(name(code)).toBeVisible();
  // name and description decide the mark of a language; only those of the chosen language are on screen
  const required = block.locator('label[data-lang-panel][data-lang-required]:visible');
  await expect(required).toHaveCount(2);
  for (const label of await required.all()) await expect(label).toHaveAttribute('data-lang-panel', code!);

  const field = name(code);
  const before = await field.inputValue();
  const typed = `Переклад ${Date.now() % 100000}`;
  await field.fill(typed);
  await Promise.all([page.waitForLoadState('domcontentloaded'), page.locator('.admin-save-bar button[data-primary-submit]').first().click()]);
  await expectNoServerError(page);

  await page.goto(edit!, { waitUntil: 'domcontentloaded' });
  await block.locator(`.lang-form-bar .lang-tabs__tab[data-lang-tab="${code}"]`).click();
  await expect(name(code)).toHaveValue(typed);

  // restore the earlier text so that other specs see the demo data they expect
  if (before !== '') {
    await name(code).fill(before);
    await Promise.all([page.waitForLoadState('domcontentloaded'), page.locator('.admin-save-bar button[data-primary-submit]').first().click()]);
  }
});

test('a category takes its other languages in the same form; "copy from" fills the language on screen', async ({ page }) => {
  await loginAdmin(page);
  await page.goto('/admin/catalog/categories', { waitUntil: 'domcontentloaded' });
  const edit = await page.locator('main a[href^="/admin/catalog/categories/"][href$="/edit"]').first().getAttribute('href');
  await page.goto(edit!, { waitUntil: 'domcontentloaded' });
  await expectNoServerError(page);

  const bar = page.locator('form[data-lang-scope] .lang-form-bar');
  const tabs = bar.locator('.lang-tabs__tab');
  expect(await tabs.count()).toBeGreaterThanOrEqual(2);
  await expect(bar.locator('.lang-tabs__item').first().locator('.lang-tabs__default')).toBeVisible();
  await expect(bar.locator('[data-lang-actions]')).toBeHidden();

  const code = await tabs.last().getAttribute('data-lang-tab');
  const locale = code!.replace(/^lang-/, '');
  await tabs.last().click();
  await expect(bar.locator('[data-lang-actions]')).toBeVisible();
  await expect(page.locator('input[name="name"]')).toBeHidden();
  const h1 = page.locator(`input[name="tr[${locale}][h1]"]`);
  const before = await h1.inputValue();

  // the main H1 is copied into the language on screen
  await tabs.first().click();
  const mainH1 = await page.locator('input[name="h1"]').inputValue();
  await tabs.last().click();
  await h1.fill('');
  page.once('dialog', (dialog) => dialog.accept());
  await bar.locator('[data-lang-copy]').click();
  if (mainH1 !== '') await expect(h1).toHaveValue(mainH1);

  const typed = `H1 ${locale} ${Date.now() % 100000}`;
  await h1.fill(typed);
  await Promise.all([page.waitForURL(/\/admin\/catalog\/categories/), page.locator('form[data-lang-scope] button[type="submit"].is-primary').click()]);
  await expectNoServerError(page);
  await page.goto(edit!, { waitUntil: 'domcontentloaded' });
  await tabs.last().click();
  await expect(h1).toHaveValue(typed);

  await h1.fill(before);
  await Promise.all([page.waitForURL(/\/admin\/catalog\/categories/), page.locator('form[data-lang-scope] button[type="submit"].is-primary').click()]);
});

test('the product list shows which languages are translated and sorts by it', async ({ page }) => {
  await loginAdmin(page);
  await page.goto('/admin/catalog/products?sort=translations&dir=asc', { waitUntil: 'domcontentloaded' });
  await expectNoServerError(page);
  const cells = page.locator('a.admin-translations');
  test.skip((await cells.count()) === 0, 'The store has one language.');
  const total = await page.locator('.admin-translations').first().locator('.admin-translations__lang').count();
  expect(total).toBeGreaterThanOrEqual(2);
  const done = async () => (await cells.locator('small').allTextContents()).map((text) => Number(text.split('/')[0]));
  const ascending = await done();
  expect(ascending).toEqual([...ascending].sort((a, b) => a - b));
  await expect(page.locator('th[data-sort-key="translations"]')).toHaveAttribute('aria-sort', 'ascending');

  await page.goto('/admin/catalog/products?sort=translations&dir=desc', { waitUntil: 'domcontentloaded' });
  const descending = await done();
  expect(descending).toEqual([...descending].sort((a, b) => b - a));
});

test('a language that only has the default-language copy stays a copy until its text is changed', async ({ page }) => {
  await loginAdmin(page);
  await page.goto('/admin/catalog/products/new', { waitUntil: 'domcontentloaded' });
  const sku = `E2E-FB-${Date.now()}`;
  await page.locator('input[name="name"]').fill('E2E fallback copy');
  await page.locator('input[name="sku"]').fill(sku);
  await openProductTab(page, 'sales');
  await page.locator('input[name="price"]').fill('10.00');
  await Promise.all([
    page.waitForLoadState('domcontentloaded'),
    page.locator('form:has(input[name="sku"]) button[type="submit"]:not([formaction]):visible').first().click(),
  ]);
  await expectNoServerError(page);
  await page.goto(`/admin/catalog/products?search=${sku}`, { waitUntil: 'domcontentloaded' });
  const edit = (await page.locator('a[href*="/admin/catalog/products/"][href$="/edit"]').first().getAttribute('href'))!;

  // the second language has only the copy: the form shows the notice and the default text
  const codes = await page.locator('select[name="locale"] option').evaluateAll((options) => options.map((o) => (o as HTMLOptionElement).value));
  const second = codes.find((code) => code !== codes[0]);
  test.skip(!second, 'The store has one language.');
  await page.goto(`${edit}?locale=${second}`, { waitUntil: 'domcontentloaded' });
  await expect(page.locator('[data-translation-fallback]')).toBeVisible();
  await expect(page.locator('input[name="name"]')).toHaveValue('E2E fallback copy');

  // changing only the price keeps the copy a copy
  await openProductTab(page, 'sales');
  await page.locator('input[name="price"]').fill('12.50');
  await Promise.all([page.waitForLoadState('domcontentloaded'), page.locator('.admin-save-bar button[data-primary-submit]').first().click()]);
  await expectNoServerError(page);
  await page.goto(`${edit}?locale=${second}`, { waitUntil: 'domcontentloaded' });
  await expect(page.locator('[data-translation-fallback]')).toBeVisible();

  // typing a text of its own makes it a translation
  await openProductTab(page, 'general');
  await page.locator('input[name="name"]').fill('E2E own translation');
  await Promise.all([page.waitForLoadState('domcontentloaded'), page.locator('.admin-save-bar button[data-primary-submit]').first().click()]);
  await expectNoServerError(page);
  await page.goto(`${edit}?locale=${second}`, { waitUntil: 'domcontentloaded' });
  await expect(page.locator('[data-translation-fallback]')).toHaveCount(0);
  await expect(page.locator('input[name="name"]')).toHaveValue('E2E own translation');

  // the product was made for this test: remove it so the shared catalog keeps its demo data first
  await page.goto(`/admin/catalog/products?search=${sku}`, { waitUntil: 'domcontentloaded' });
  const row = page.locator('tr', { hasText: sku });
  await row.locator('button[form^="del-"]').click();
  await expect(page.locator('[data-admin-confirm]:not([hidden])')).toBeVisible(); // asked first, nothing deleted yet
  await page.locator('[data-admin-confirm] [data-confirm-accept]').click();
  await page.waitForLoadState('domcontentloaded');
  await page.goto(`/admin/catalog/products?search=${sku}`, { waitUntil: 'domcontentloaded' });
  await expect(page.locator('tr', { hasText: sku })).toHaveCount(0);
});

test('quick product creation keeps localized names and one shared price and stock', async ({ page }) => {
  await loginAdmin(page);
  await page.goto('/admin/catalog/products/quick', { waitUntil: 'domcontentloaded' });
  await expectNoServerError(page);
  const form = page.locator('[data-quick-add-form]');
  const tabs = form.locator('[data-lang-tab]');
  test.skip(await tabs.count() < 2, 'Requires at least two enabled content languages.');
  const stamp = Date.now();
  const mainName = 'Quick multilingual ' + stamp;
  const translated = 'Quick translated ' + stamp;
  await form.locator('input[name="name"]').fill(mainName);
  await form.locator('input[name="price"]').fill('123.45');
  await form.locator('input[name="stock_quantity"]').fill('7');
  const categories = form.locator('[data-multiselect]:has(input[name="category_ids[]"])');
  await categories.locator('summary').click();
  const checks = categories.locator('input[name="category_ids[]"]');
  expect(await checks.count()).toBeGreaterThanOrEqual(2);
  await checks.nth(0).check();
  await checks.nth(1).check();
  const primary = await checks.nth(1).inputValue();
  await form.locator('[data-primary-category-select]').selectOption(primary);
  await categories.locator('summary').click();
  const other = tabs.last();
  const code = (await other.getAttribute('data-lang-tab'))!;
  const locale = code.replace(/^lang-/, '');
  await other.click();
  const localized = form.locator('input[name="tr[' + locale + '][name]"]');
  await expect(localized).toBeVisible();
  await localized.fill(translated);
  await expect(form.locator('input[name="price"]')).toHaveValue('123.45');
  await expect(form.locator('input[name="stock_quantity"]')).toHaveValue('7');
  await form.locator('[data-lang-tab][aria-pressed="false"]').first().click();
  await Promise.all([
    page.waitForURL(/\/admin\/catalog\/products\/[^/]+\/edit/),
    form.locator('button[type="submit"]').click(),
  ]);
  await expectNoServerError(page);
  await openProductTab(page, 'general');
  await page.locator('[data-lang-tab="' + code + '"]').click();
  await expect(page.locator('input[name="tr[' + locale + '][name]"]')).toHaveValue(translated);
  await expect(page.locator('input[name="category_ids[]"]:checked')).toHaveCount(2);
  await expect(page.locator('[data-primary-category-select]')).toHaveValue(primary);
  const originalUrl = page.url();
  const originalSku = await page.locator('input[name="sku"]').inputValue();
  await page.goto('/admin/catalog/products?search=' + encodeURIComponent(originalSku), { waitUntil: 'domcontentloaded' });
  const originalRow = page.locator('tr', { hasText: originalSku }).first();
  await Promise.all([
    page.waitForURL(url => url.href !== originalUrl && /\/admin\/catalog\/products\/[^/]+\/edit/.test(url.pathname)),
    originalRow.locator('button[form^="dup-"]').click(),
  ]);
  await expectNoServerError(page);
  expect(await page.locator('input[name="sku"]').inputValue()).not.toBe(originalSku);
  await openProductTab(page, 'general');
  await page.locator('[data-lang-tab="' + code + '"]').click();
  await expect(page.locator('input[name="tr[' + locale + '][name]"]')).toHaveValue(translated);
  await expect(page.locator('input[name="category_ids[]"]:checked')).toHaveCount(2);
  await expect(page.locator('[data-primary-category-select]')).toHaveValue(primary);
});
