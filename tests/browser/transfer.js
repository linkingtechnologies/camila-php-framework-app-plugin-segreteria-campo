// "Database risorse" as an operator: a vehicle and a piece of equipment go to another
// organization. The first time the register refuses the line for the equipment, so that
// transfer has to be undone. tests/cases/browser.php checks what is saved.
const { run } = require('./lib');

run('oper1', async (page, input, problems, settled) => {
  const modal = page.locator('.modal.is-active');
  const transfer = () => modal.getByRole('button', { name: 'Trasferisci', exact: true }).click();
  const registered = async () => {
    await modal.getByText('Il trasferimento è stato registrato.').waitFor();
    await modal.locator('footer').getByRole('button', { name: 'Chiudi' }).click();
    await settled();
  };
  const open = async (tab, resource) => {
    await page.locator('.tabs a', { hasText: tab }).click();
    await page.locator('tr', { hasText: resource }).getByTitle("Trasferisci a un'altra organizzazione").click();
    await modal.getByPlaceholder('Cerca per denominazione o codice…').fill(input.destination);
    await modal.getByRole('button', { name: input.destination }).click();
    await modal.getByPlaceholder('Perché cambia organizzazione (obbligatoria)').fill(input.reason);
  };

  await page.goto(input.base + 'index.php?dashboard=resource-manager');

  await open('Mezzi', 'TEST001');
  await transfer();
  await registered();

  // no transfer without its line in the register
  const before = [...problems];
  let refused = false;
  const register = (url) => url.pathname.includes('/records/trasferimenti-risorse');
  await page.route(register, (route) => {
    if (refused || route.request().method() !== 'POST') return route.fallback();
    refused = true;
    return route.fulfill({ status: 500, contentType: 'application/json',
      body: JSON.stringify({ code: 9999, message: 'refused by the test' }) });
  });
  await open('Materiali', 'MAT001');
  await transfer();
  await modal.getByText(/è stato annullato.*refused by the test/s).waitFor();
  await settled();
  // what the message says is true in the list behind it
  await page.locator('tr', { hasText: 'MAT001' }).filter({ hasText: 'Gruppo Prova' }).waitFor();
  problems.splice(0, problems.length, ...before);   // the refusal above is expected

  await transfer();
  await registered();

  return { problems };
});
