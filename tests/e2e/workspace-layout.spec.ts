import { expect, test } from '@playwright/test';
import { loginAdmin } from './helpers';

test('workspace preferences: edit, move and resize columns, apply and reload', async ({ page, browser }, testInfo) => {
  test.skip(testInfo.project.name !== 'chromium-desktop', 'Workspace pointer and keyboard contract.');
  test.skip(!process.env.E2E_ADMIN_EMAIL || !process.env.E2E_ADMIN_PASSWORD, 'Admin credentials are required.');
  test.setTimeout(90_000);
  await loginAdmin(page);
  await page.goto('/admin/catalog/products');
  const nav = page.locator('.admin-nav');
  const groups = nav.locator('.admin-nav__label[data-group]');
  await expect(page.locator('[data-workspace-layout-key]').first()).toBeVisible();
  const originalPreferences = JSON.parse((await page.locator('body').getAttribute('data-workspace-preferences')) || '{}');
  const tableKey = (await page.locator('[data-workspace-layout-key]').first().getAttribute('data-workspace-layout-key'))!;
  try {
  const original = await groups.evaluateAll(nodes => nodes.map(n => (n as HTMLElement).dataset.group));
  expect(original.length).toBeGreaterThan(1);
  const editNav = page.locator('[data-workspace-nav-edit]');
  await editNav.click();
  await expect(editNav).toHaveAttribute('aria-pressed','true');
  await groups.nth(1).press('ArrowUp');
  const reordered = [original[1], original[0], ...original.slice(2)];
  await expect.poll(() => groups.evaluateAll(nodes => nodes.map(n => (n as HTMLElement).dataset.group))).toEqual(reordered);
  await editNav.click();
  await expect(editNav).toHaveAttribute('aria-pressed','false');
  await page.reload();
  await expect.poll(() => groups.evaluateAll(nodes => nodes.map(n => (n as HTMLElement).dataset.group))).toEqual(reordered);

  const table = page.locator('[data-workspace-layout-key]').first();
  const header = table.locator('thead th');
  const before = await header.allTextContents();
  expect(before.length).toBeGreaterThan(2);
  const toggle = page.locator('[data-workspace-columns-edit]').first();
  await toggle.click();
  await expect(toggle).toHaveAttribute('aria-pressed','true');
  const pin = page.locator('[data-workspace-pin-first]').first();
  if (await pin.getAttribute('aria-pressed') !== 'true') await pin.click();
  await expect(pin).toHaveAttribute('aria-pressed','true');
  await expect(table).toHaveClass(/mc-pin-first/);
  await header.nth(1).locator('.mc-column-move').press('ArrowRight');
  const after = before.slice(); [after[1],after[2]]=[after[2],after[1]];
  await expect.poll(() => header.allTextContents()).toEqual(after);
  const col = table.locator('colgroup col').nth(2);
  const sizeBefore = await col.evaluate(el => parseInt((el as HTMLElement).style.width,10));
  await header.nth(2).locator('.mc-column-resize').press('ArrowRight');
  const sizeAfter = Math.min(1200,sizeBefore+12);
  await expect.poll(() => col.evaluate(el => parseInt((el as HTMLElement).style.width,10))).toBe(sizeAfter);
  await toggle.click();
  await expect(toggle).toHaveAttribute('aria-pressed','false');
  await page.reload();
  await expect(table).toHaveClass(/mc-pin-first/);
  await expect.poll(() => header.allTextContents()).toEqual(after);
  await expect.poll(() => col.evaluate(el => parseInt((el as HTMLElement).style.width,10))).toBe(sizeAfter);
  // A fresh device has no browser-local layout but reads the same authenticated profile.
  const second=await browser.newContext({baseURL:testInfo.project.use.baseURL});
  try {
    const other=await second.newPage();
    await loginAdmin(other);
    await other.goto('/admin/catalog/products');
    await expect.poll(()=>other.locator('.admin-nav__label[data-group]').evaluateAll(nodes=>nodes.map(n=>(n as HTMLElement).dataset.group))).toEqual(reordered);
    await expect.poll(()=>other.locator('[data-workspace-layout-key]').first().locator('thead th').allTextContents()).toEqual(after);
  } finally {await second.close();}
  } finally {
    await page.goto('/admin/catalog/products');
    const token=await page.locator('body').getAttribute('data-workspace-csrf');
    for(const name of ['navigation',tableKey]){
      const response=await page.request.post('/admin/account/workspace',{
        headers:{'X-Requested-With':'XMLHttpRequest','X-CSRF-Token':token!},
        data:{name,value:originalPreferences[name]??null}
      });
      expect(response.ok()).toBeTruthy();
    }
  }
});

test('storefront shortcut returns authenticated, permission-scoped edit targets', async ({ page, browser }, testInfo) => {
  test.skip(testInfo.project.name !== 'chromium-desktop', 'Admin session contract.');
  test.setTimeout(60_000);
  const guest = await browser.newContext({baseURL:testInfo.project.use.baseURL});
  try {
    const shop=await guest.newPage();
    await shop.goto('/');
    await expect(shop.locator('[data-admin-shortcut]')).toHaveCount(0);
    const denied=await guest.request.get('/admin/api/storefront-target',{headers:{'X-Requested-With':'XMLHttpRequest'},maxRedirects:0});
    expect([302,303,401,403]).toContain(denied.status());
  } finally {await guest.close();}
  await loginAdmin(page);
  await page.goto('/admin');
  const token=await page.locator('body').getAttribute('data-workspace-csrf');
  const invalid=await page.request.post('/admin/account/workspace',{
    headers:{'X-Requested-With':'XMLHttpRequest','X-CSRF-Token':token!},
    data:{name:'table.0123456789abcdef',value:{order:[0,0],widths:[80,80]}}
  });
  expect(invalid.status()).toBe(422);
  const missingCsrf=await page.request.post('/admin/account/workspace',{
    headers:{'X-Requested-With':'XMLHttpRequest'},data:{name:'navigation',value:[]}
  });
  expect(missingCsrf.status()).toBe(403);
  await page.goto('/');
  const shortcut=page.locator('[data-admin-shortcut]');
  await expect(shortcut).toBeVisible();
  await expect(shortcut).toHaveAttribute('href',/^\/admin\?/);
  await page.goto('/catalog');
  const product=await page.locator('.catalog-card__body h2 a').first().getAttribute('href');
  expect(product).toBeTruthy();
  await page.goto(product!);
  await expect(shortcut).toBeVisible();
  await expect(shortcut).toHaveAttribute('href',/^\/admin\/catalog\/products\/[a-f0-9-]+\/edit\?/i);
  const reference=await page.locator('body').getAttribute('data-admin-edit-ref');
  const checked=await page.request.get('/admin/api/storefront-target',{params:{kind:'product',ref:reference!},headers:{'X-Requested-With':'XMLHttpRequest'}});
  expect(checked.ok()).toBeTruthy();
  expect(checked.headers()['cache-control']).toContain('no-store');
  expect((await checked.json()).href).toContain('/edit?');
});

test('dashboard preset and widget width persist per administrator', async ({ page }, testInfo) => {
  test.skip(testInfo.project.name !== 'chromium-desktop', 'Mutating dashboard layout runs once.');
  await loginAdmin(page);
  await page.goto('/admin');
  const open=page.locator('[data-dash-edit]');
  const layout=page.locator('[data-dash-layout]');
  const widgets=page.locator('[data-dash-widget]');
  try {
    await open.click();
    await layout.locator('[data-dash-preset="orders"]').click();
    await expect(widgets.first()).toHaveAttribute('data-dash-widget','orders');
    const orderHandle = page.locator('[data-dash-widget="orders"] [data-dash-handle]');
    await orderHandle.press('ArrowDown');
    await expect(widgets.nth(1)).toHaveAttribute('data-dash-widget','orders');
    await orderHandle.press('ArrowUp');
    await expect(widgets.first()).toHaveAttribute('data-dash-widget','orders');
    const orders=page.locator('[data-dash-widget="orders"]');
    await orders.locator('[data-dash-width-toggle]').click();
    await expect(orders).toHaveAttribute('data-dash-width','half');
    await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),layout.locator('button[type="submit"]:not([name])').click()]);
    await expect(widgets.first()).toHaveAttribute('data-dash-widget','orders');
    await expect(orders).toHaveAttribute('data-dash-width','half');
  } finally {
    await page.goto('/admin');
    await open.click();
    await layout.locator('[data-dash-preset="overview"]').click();
    await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}),layout.locator('button[type="submit"]:not([name])').click()]);
  }
});
