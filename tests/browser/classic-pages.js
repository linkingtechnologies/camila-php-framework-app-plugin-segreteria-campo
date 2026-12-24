// Opens the pages the framework draws by itself, outside the single page applications.
'use strict';

const { run } = require('./lib');

run('admin1', async (page, input, problems, settled) => {
  for (const url of input.pages) {
    await page.goto(input.base + url);
    await page.waitForLoadState('load');
    await settled();
  }
  // a click on a cell starts the selection of a range, the next one closes it
  await page.goto(input.base + input.table);
  await page.waitForLoadState('load');
  await settled();
  const cells = page.locator('table td:visible');
  const found = await cells.count();
  if (found > 1) {
    await cells.first().click();
    await cells.nth(1).click();
    await settled();
  }
  // a cell of a sheet is changed in place, the main use the framework makes of jQuery (with x-editable)
  await page.goto(input.base + input.sheet);
  await page.waitForLoadState('load');
  await settled();
  await page.locator('td', { hasText: input.from }).first().click();
  const field = page.locator('.editable-input input');
  await field.waitFor();
  await field.fill(input.to);
  await page.click('.editable-submit');
  await settled();
  return { problems, cells: found };
});
