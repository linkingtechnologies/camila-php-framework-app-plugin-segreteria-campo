// An operator checks the volunteers of one organisation in, typing its totem code,
// and then checks them out again.
'use strict';

const { run } = require('./lib');

run('oper1', async (page, input, problems) => {
  const button = (name) => page.getByRole('button', { name });

  // check-in, as on a totem: the code, the volunteers, the confirmation
  await page.goto(input.base + 'index.php?dashboard=massive-check-in&totem=1');
  await page.getByPlaceholder('Codice organizzazione').fill(String(input.code));
  await button('Conferma').click();
  await button('Seleziona preaccreditati visibili').click();
  await button(/Check-in volontari selezionati/).click();
  await button(/Inserisci volontari \([1-9]\d*\)/).click();
  await page.getByText('Inseriti: ' + input.volunteers, { exact: true }).waitFor();
  await page.waitForLoadState('networkidle');   // the movements are written after the volunteers

  // check-out, choosing the organisation from the list
  await page.goto(input.base + 'index.php?dashboard=massive-check-out');
  await page.locator('#app .menu-list button', { has: page.getByText(input.organization, { exact: true }) })
    .first().click();
  await button('Seleziona visibili').first().click();

  // the server refuses one volunteer: the others go on, and that one can be tried again
  const before = [...problems];
  let refused = false;
  await page.route(
    (url) => url.pathname.includes('/records/volontari/'),
    (route) => {
      if (refused || route.request().method() !== 'PUT') return route.fallback();
      refused = true;
      return route.fulfill({ status: 500, contentType: 'application/json',
        body: JSON.stringify({ code: 9999, message: 'refused by the test' }) });
    }
  );
  await button(/Check-out volontari selezionati \([1-9]\d*\)/).click();
  await page.getByText('Check-out completato: ' + (input.volunteers - 1) + ' volontari').waitFor();
  await page.getByText(/non riuscito per 1 .*refused by the test/s).waitFor();
  await page.waitForLoadState('networkidle');
  problems.splice(0, problems.length, ...before);   // the refusal above is expected

  await button('Check-out volontari selezionati (1)').click();
  await page.getByText('Check-out completato: 1 volontario aggiornato').waitFor();
  // the page lists them all as no longer in service
  await page.getByRole('heading', { name: new RegExp('non più in servizio\\s*' + input.volunteers + '$') }).waitFor();
  await page.waitForLoadState('networkidle');

  return { problems };
});
