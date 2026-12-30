# Tests

The tests of this plugin. The runner is the framework's
([tests of the framework](https://github.com/linkingtechnologies/camila-php-framework/blob/master/tests/README.md)):
from the framework folder, with the plugins next to it,

```
php tests/run.php --plugin=../camila-php-framework-app-plugin-segreteria-campo --with=../camila-php-framework-app-plugin-worktable
```

`--filter=api` and `--keep` work as for the framework's tests. A run takes several minutes and needs
PHP 8.3 or 8.4 with curl, sqlite3 and pdo_sqlite. It creates a throw-away application with this plugin and
`worktable` installed: installations and their data are never touched.

## Browser tests

The logic of the single page applications is JavaScript, so `cases/browser.php` drives a real browser
with [playwright-core](https://playwright.dev/): Edge on Windows, Chrome elsewhere (`BROWSER_CHANNEL`
chooses another one). No browser is downloaded. They need Node and, once:

```
npm ci --prefix tests/browser
```

`--filter=browser` runs only these. Without Node or the package they are not run, and the runner says
so; in CI (`CI` set) that is a failure. The browser reaches the test server only: maps, fonts and
geocoding get an empty answer. The test application uses the Bulma interface, as the installer does.

`.github/workflows/tests.yml` runs them at every push and pull request, every night and by hand.

| File | What must stay true |
|---|---|
| `cases/install.php` | every sheet definition is installed, every example workbook is imported |
| `cases/empty.php` | a row with an empty cell is still listed by the checks on the data, corrected by them and counted by the reports |
| `cases/pages.php` | dashboards and sheets open without PHP errors, their files exist, access is checked, the activity log shows the radio messages, every template a sheet offers under "Applica modello" becomes a PDF |
| `cases/api.php` | the endpoints of `api/handlers.inc.php`: credentials, payload, priority and repeats of the radio, secret, texts, positions and attachments of Telegram; the report prints the same organization codes; who gets the list of codes and the report; on the data API, an operator may do everything on every sheet but the three registers of movements, which only grow, and an anonymous visitor nothing |
| `cases/browser.php`, `browser/pages.js` | every single page application (each `app-*.js`) starts: it draws itself, with no script error, failed request or error message |
| `cases/browser.php`, `browser/summary-export.js` | the summary of the pre-accreditations is exported to Excel, a row for each organization shown, its code as written |
| `cases/browser.php`, `browser/classic-pages.js` | the pages the framework draws by itself (home, preferences, a sheet, a refused page, a table with a range of cells selected) raise no script error and ask for no missing file; a cell of a sheet is changed in place and saved |
| `cases/browser.php`, `browser/check-in-out.js`, `browser/check-out-resources.js` | volunteers are checked in with the totem code and then checked out: records and movements; a refused check-out does not stop the others and can be tried again; the same for the check-out of vehicles and materials |
| `cases/browser.php`, `browser/full-cycle.js` | volunteers, vehicles and materials of one organization are checked in and out twice over: by an operator who picks it from the list, and by a totem account that starts from its home page and types the code; group, type, resource, from and to of every movement |
| `cases/browser.php`, `browser/resource-board.js` | on the resource board an operator moves one volunteer with the button, a vehicle without a plate by dragging it, the rest of a card, changes their squad and moves a declared squad, which is added to the service: what each resource says and every movement |
| `cases/browser.php`, `browser/transfer.js` | an operator transfers a vehicle and equipment to another organization: new owner and one line each in the register; a transfer the register refuses is undone |

`cases/00_helpers.php` holds what they share. A fixed bug deserves a test that fails without the fix.

## Not covered

What the applications do after they start, except massive check-in and check-out, the moves on the
resource board and the transfer in the resource database: organisation status, requests,
interventions, teams, services, stock, warehouse, map, communications, the rest of the resource
database. On the resource board, the filters, the search and the timeline of availability; in
check-in, the resources that are not pre-accredited. In the applications without a test of their own,
what a user who is not an administrator sees when they start. Also the QR scan with a camera, the
content of PDFs and printed reports, Telegram and radio beyond the plugin's own endpoints, what a
totem account may change through the data API (today, what an operator may), MySQL and GrugletDB.
