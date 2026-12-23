// Massive check-out of vehicles and materials, as an operator, through the steps of the page.
const { run } = require('./lib');

run('oper1', async (page, input, problems) => {
  const button = (name) => page.getByRole('button', { name });

  await page.goto(input.base + 'index.php?dashboard=massive-check-out');
  await page.locator('#app .menu-list button', { has: page.getByText(input.organization, { exact: true }) }).first().click();

  for (const [sheet, next, one, many] of [
    ['mezzi', 'Passa a Check-out mezzi', 'mezzo aggiornato', 'mezzi aggiornati'],
    ['materiali', 'Passa a Check-out materiali', 'materiale aggiornato', 'materiali aggiornati'],
  ]) {
    await button(next).click();
    await button('Seleziona visibili').first().click();

    // the server refuses one record: the others go on, and that one can be tried again
    const before = [...problems];
    let refused = false;
    const update = (url) => url.pathname.includes(`/records/${sheet}/`);
    await page.route(update, (route) => {
      if (refused || route.request().method() !== 'PUT') return route.fallback();
      refused = true;
      return route.fulfill({ status: 500, contentType: 'application/json',
        body: JSON.stringify({ code: 9999, message: 'refused by the test' }) });
    });
    const checkOut = (count) => button(`Check-out ${sheet} selezionati (${count})`);
    await checkOut(input.count).click();
    await page.getByText(`Check-out ${sheet} completato: ${input.count - 1} ${many}`).waitFor();
    await page.getByText(/non riuscito per 1 .*refused by the test/s).waitFor();
    await page.waitForLoadState('networkidle');
    problems.splice(0, problems.length, ...before);   // the refusal above is expected

    await checkOut(1).click();
    await page.getByText(`Check-out ${sheet} completato: 1 ${one}`).waitFor();
    await page.waitForLoadState('networkidle');
    await page.unroute(update);
  }

  return { problems };
});
