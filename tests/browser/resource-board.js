// "Movimentazione risorse" as an operator: one resource with its button, one dragged, a whole
// card, a change of squad and a declared squad. tests/cases/browser.php checks what is saved.
const { run } = require('./lib');

run('oper1', async (page, input, problems, settled) => {
  const column = (service) => page.locator('.gor-column')
    .filter({ has: page.locator(`.gor-col-header span[title="${service}"]`) });
  const card = (service, group) => column(service).locator('.box', { hasText: group });
  const modal = page.locator('.modal.is-active');
  const confirm = async () => {
    await modal.getByRole('button', { name: 'Conferma' }).click();
    await modal.waitFor({ state: 'detached' });
    await settled();
  };
  const toService = async (button, service) => {
    await button.click();
    await modal.locator('select').selectOption(service);
    await confirm();
  };

  await page.goto(input.base + 'index.php?dashboard=resource-board');

  // one volunteer, with the button on its row
  const waiting = card('IN ATTESA DI SERVIZIO', 'Gruppo Prova');
  await waiting.getByTitle('Espandi dettagli').click();
  await toService(waiting.locator('tr', { hasText: 'Cognome1' }).getByTitle('Cambia servizio'), 'CUCINA');
  await card('CUCINA', 'Gruppo Prova').waitFor();

  // one vehicle, dragged onto the column of a service: the one without a plate, which the
  // board names by its inventory code
  const plateless = waiting.locator('tr', { hasText: 'INV2' });
  await plateless.dragTo(column('CUCINA').locator('.gor-col-header'));
  await plateless.waitFor({ state: 'detached' });
  await settled();

  // all the others, from the card
  await toService(waiting.locator('.buttons').getByTitle('Cambia servizio'), 'LOGISTICA');

  // their squad
  await card('LOGISTICA', 'Gruppo Prova').getByTitle('Cambia squadra').click();
  await modal.locator('input.input').fill('Squadra Beta');
  await confirm();

  // the search finds the plateless vehicle by its inventory code
  const search = page.getByPlaceholder('Cerca gruppo, risorsa, servizio');
  await search.fill('INV2');
  await card('LOGISTICA', 'Gruppo Prova').waitFor({ state: 'detached' });
  await card('CUCINA', 'Gruppo Prova').waitFor();
  await search.fill('');

  // a declared squad
  await page.getByRole('button', { name: 'Squadre dichiarate' }).click();
  await toService(card('IN ATTESA DI SERVIZIO', 'Squadra Alfa').getByTitle('Cambia servizio'), 'CUCINA');
  await card('CUCINA', 'Squadra Alfa').waitFor();

  return { problems };
});
