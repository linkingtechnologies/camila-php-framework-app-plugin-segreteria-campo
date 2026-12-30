// The summary of the pre-accreditations is exported to Excel: as shown, then after a search.
'use strict';

const { run } = require('./lib');

run('admin1', async (page, input, problems) => {
  await page.goto(input.base + 'index.php?dashboard=pre-accreditations-summary');
  await page.waitForLoadState('networkidle');

  const files = [];
  for (const [search, path] of [['', input.all], [input.search, input.searched]]) {
    await page.getByPlaceholder('Cerca organizzazione').fill(search);
    const [download] = await Promise.all([
      page.waitForEvent('download'),
      page.getByRole('button', { name: /Esporta in Excel/ }).click(),
    ]);
    await download.saveAs(path);
    files.push(download.suggestedFilename());
  }
  return { files, problems: problems.slice(0, 5) };
});
