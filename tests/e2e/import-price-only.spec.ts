import { expect, test, type Page } from '@playwright/test';
import { loginAdmin } from './helpers';

const route = '/admin/commerce/import-wizard';

async function stage(page: Page, csv: string) {
  await page.goto(route, { waitUntil: 'domcontentloaded' });
  const upload = page.locator('form:has(input[name="import_file"])');
  await upload.locator('input[type="file"]').setInputFiles({ name: 'price-list.csv', mimeType: 'text/csv', buffer: Buffer.from(csv) });
  await upload.locator('button[type="submit"]').click();
  const form = page.locator('[data-import-steps]');
  await expect(form).toBeVisible();
  return { token: await form.locator('input[name="token"]').inputValue(), _csrf_token: await form.locator('input[name="_csrf_token"]').inputValue() };
}

test('price-only import skips bad rows and missing SKUs, retains stock and name, and continues across batches', async ({page}, testInfo) => {
  test.skip(testInfo.project.name !== 'chromium-desktop', 'Mutates shared demo data once.');
  test.setTimeout(120000);
  await loginAdmin(page);
  const a = 'PRICE-' + Date.now() + '-A';
  const b = a.replace(/-A$/, '-B');
  const initial = await stage(page, ['sku,name,price,stock_quantity', a+',InitialA,10.00,7',b+',InitialB,20.00,9'].join('\n'));
  const seed = await page.request.post(route,{form:{...initial,action:'run',mode:'apply',chunk:'100',offset:'0','mapping[sku]':'sku','mapping[name]':'name','mapping[price]':'price','mapping[stock_quantity]':'stock_quantity'}});
  expect(seed.ok()).toBeTruthy();
  expect(await seed.json()).toMatchObject({ok:true,created:2,failed:0,done:true});
  const read = async (sku:string) => {
    const response = await page.request.get('/admin/commerce/export/products.csv');
    expect(response.ok()).toBeTruthy();
    const line = (await response.text()).split(/\r?\n/).find(l => l.includes(','+sku+','));
    expect(line).toBeTruthy();
    return line!.split(',').slice(0,8);
  };
  const beforeA=await read(a);
  const beforeB=await read(b);
  const token = await stage(page, ['sku,price',a+',11.25',b+',invalid',a+'-UNKNOWN,999',b+',22.50'].join('\n'));
  const payload={...token,action:'run',mode:'apply',update_policy:'price_only','mapping[sku]':'sku','mapping[price]':'price',chunk:'2'};
  const first=await page.request.post(route,{form:{...payload,offset:'0'}});
  expect(first.ok()).toBeTruthy();
  expect(await first.json()).toMatchObject({ok:true,updated:1,failed:1,skipped:0,step:2,total:4,done:false});
  const last=await page.request.post(route,{form:{...payload,offset:'2'}});
  expect(last.ok()).toBeTruthy();
  expect(await last.json()).toMatchObject({ok:true,updated:1,failed:0,skipped:1,step:2,total:4,done:true});
  const afterA=await read(a);
  const afterB=await read(b);
  expect(afterA).toEqual(beforeA.map((v,i)=>i===5?'11.25':v));
  expect(afterB).toEqual(beforeB.map((v,i)=>i===5?'22.50':v));
  const selected = await page.request.get('/admin/commerce/export/products.csv?fields%5B%5D=sku&fields%5B%5D=price');
  expect(selected.ok()).toBeTruthy();
  const exported = (await selected.text()).replace(/^\uFEFF/, '').split(/\r?\n/);
  expect(exported[0]).toBe('sku,price');
  expect(exported).toContain(a + ',11.25');
  expect(exported).toContain(b + ',22.50');
  const rejected = await page.request.get('/admin/commerce/export/products.csv?fields%5B%5D=unknown_field');
  expect(rejected.status()).toBe(400);
});
