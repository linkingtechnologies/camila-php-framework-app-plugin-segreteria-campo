// What the browser scripts share. tests/cases/browser.php starts them and passes
// its data in the BROWSER_TEST environment variable.
'use strict';

const { chromium } = require('playwright-core');

const input = JSON.parse(process.env.BROWSER_TEST);

/* Opens a browser already installed on the machine, logs a user in and runs the script.
   What the script returns is printed after "RESULT ". */
async function run(user, script) {
  // Edge comes with Windows, Chrome with the GitHub runners
  const channel = process.env.BROWSER_CHANNEL || (process.platform === 'win32' ? 'msedge' : 'chrome');
  const browser = await chromium.launch({ channel });
  try {
    const page = await browser.newPage();
    page.setDefaultTimeout(30000);

    // nothing leaves the machine: maps, fonts and geocoding get an empty answer
    await page.route(
      (url) => url.hostname !== '127.0.0.1',
      (route) => route.fulfill({ status: 200, body: '' })
    );

    const problems = [];
    page.on('pageerror', (error) => problems.push('script error: ' + error.message + ' on ' + page.url().replace(input.base, '') + ' at ' + String(error.stack).split('\n').slice(1, 3).join(' ').replaceAll(input.base, '')));
    page.on('console', (message) => {
      if (message.type() === 'error') problems.push('console: ' + message.text());
    });
    page.on('response', (response) => {
      if (response.status() >= 400) {
        problems.push('status ' + response.status() + ': ' + response.url().replace(input.base, ''));
      }
    });
    page.on('dialog', (dialog) => dialog.accept());

    // Waits for the requests still running. waitForLoadState('networkidle') only speaks of
    // page loads, not of what a click started.
    const running = new Set();
    page.on('request', (request) => running.add(request));
    page.on('requestfinished', (request) => running.delete(request));
    page.on('requestfailed', (request) => running.delete(request));
    const settled = async () => {
      const end = Date.now() + 30000;
      do {
        if (Date.now() > end) throw new Error('requests still running after 30 seconds');
        await page.waitForTimeout(250);
      } while (running.size);
    };

    await page.goto(input.base + 'index.php');
    await page.fill('input[name=username]', user);
    await page.fill('input[name=pwd]', input.password);
    await Promise.all([page.waitForNavigation(), page.press('input[name=pwd]', 'Enter')]);

    // the home page is not under test (the framework writes its start script before jQuery
    // there, so it logs "$ is not defined")
    await page.waitForLoadState('networkidle');
    problems.length = 0;

    const result = await script(page, input, problems, settled);
    console.log('RESULT ' + JSON.stringify(result));
  } finally {
    await browser.close();
  }
}

module.exports = { run };
