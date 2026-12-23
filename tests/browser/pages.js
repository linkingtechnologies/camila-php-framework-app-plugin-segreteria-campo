// Opens every single page application and reports what went wrong while it started.
'use strict';

const { run } = require('./lib');

run('admin1', async (page, input, problems) => {
  const report = {};
  for (const [app, dashboard] of Object.entries(input.apps)) {
    problems.length = 0;
    await page.goto(input.base + 'index.php?dashboard=' + dashboard);
    try {
      await page.waitForLoadState('networkidle');
      // drawn, and past its loading message
      await page.waitForFunction(() => {
        const text = document.querySelector('#app')?.innerText.trim() || '';
        return text !== '' && !/Caricamento(…|\.\.\.)/.test(text);
      });
    } catch {
      problems.push('the page was not drawn');
    }
    const shown = await page.locator('#app .notification.is-danger, #app article.message.is-danger').allInnerTexts();
    report[app] = [...problems, ...shown.map((text) => 'error shown: ' + text.slice(0, 200))];
  }
  return report;
});
