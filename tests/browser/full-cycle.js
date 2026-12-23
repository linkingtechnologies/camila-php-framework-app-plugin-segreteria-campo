// Check-in and check-out of everything an organization has, volunteers, vehicles and materials:
// as an operator, who picks it from the list, or as a totem account, which types its code.
const { run } = require('./lib');

const { user, totem } = JSON.parse(process.env.BROWSER_TEST);

run(user, async (page, input, problems, settled) => {
  const button = (name) => page.getByRole('button', { name });

  const chooseOrganization = async () => {
    if (totem) {
      await page.getByPlaceholder('Codice organizzazione').fill(String(input.code));
      await button('Conferma').click();
    } else {
      await page.locator('#app .menu-list button', { has: page.getByText(input.organization, { exact: true }) }).first().click();
    }
  };
  const insert = async (kind) => {
    await button(`Inserisci ${kind} (${input.count})`).click();
    await page.getByText(`Inseriti: ${input.count}`, { exact: true }).waitFor();
    await settled();
  };

  // check-in: a totem account starts from the buttons of its home page
  if (totem) {
    await page.getByRole('link', { name: 'Check-in' }).click();
  } else {
    await page.goto(input.base + 'index.php?dashboard=massive-check-in');
  }
  await chooseOrganization();
  await button('Seleziona preaccreditati visibili').click();
  await button(`Check-in volontari selezionati (${input.count})`).click();
  await insert('volontari');
  await button('Check-in mezzi').click();
  await button('Seleziona preaccreditati visibili').click();
  await button(`Check-in mezzi (${input.count})`).click();
  await insert('mezzi');
  await button('Inserimento materiali').click();
  await button('Seleziona preaccreditati visibili').click();
  await button(`Check-in materiali (${input.count})`).click();
  await insert('materiali');

  // check-out
  await page.goto(input.base + 'index.php?dashboard=massive-check-out' + (totem ? '&totem=1' : ''));
  await chooseOrganization();
  for (const [next, selected, done] of [
    [null, 'Check-out volontari selezionati', `Check-out completato: ${input.count} volontari`],
    ['Passa a Check-out mezzi', 'Check-out mezzi selezionati', `Check-out mezzi completato: ${input.count} mezzi`],
    ['Passa a Check-out materiali', 'Check-out materiali selezionati', `Check-out materiali completato: ${input.count} materiali`],
  ]) {
    if (next) await button(next).click();
    await button('Seleziona visibili').first().click();
    await button(`${selected} (${input.count})`).click();
    await page.getByText(done).waitFor();
    await settled();
  }

  return { problems };
});
