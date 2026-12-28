// The parameters of the event (dashboard 05): one value is changed, one is refused,
// and both are read again after a reload.
'use strict';

const { run } = require('./lib');

run('admin1', async (page, input, problems, settled) => {
  const open = async () => {
    await page.goto(input.base + 'index.php?dashboard=05');
    await page.waitForSelector('#app [data-param="comune"] input');
  };
  const town = page.locator('#app [data-param="comune"] input');
  const template = page.locator('#app [data-param="modelloattestatomezzi"] select');
  const address = page.locator('#app [data-param="URL_geotracker"] input');
  const save = page.locator('#app button[type="submit"]');

  await open();
  const enabledAtStart = await save.isEnabled();
  const groups = await page.locator('#app form h4').allInnerTexts();
  await town.fill('Città di prova');
  await template.selectOption(input.template);
  await address.fill('not an address');
  await save.click();
  await settled();
  const refused = await page.locator('#app [data-param="URL_geotracker"] .help.is-danger').innerText();

  await open();
  return {
    enabledAtStart,
    groups,
    refused,
    town: await town.inputValue(),
    template: await template.inputValue(),
    address: await address.inputValue(),
    // the refused value is answered with 400, which the browser logs
    problems: problems.filter((problem) => !/\b400\b/.test(problem)),
  };
});
