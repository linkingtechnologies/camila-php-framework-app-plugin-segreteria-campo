# Tests

The tests of this plugin. The runner is the framework's
([tests of the framework](https://github.com/linkingtechnologies/camila-php-framework/blob/master/tests/README.md)):
from the framework folder, with the plugins next to it,

```
php tests/run.php --plugin=../camila-php-framework-app-plugin-segreteria-campo --with=../camila-php-framework-app-plugin-worktable
```

`--filter=api` and `--keep` work as for the framework's tests. A run takes a few minutes and needs
PHP 8.3 with curl, sqlite3 and pdo_sqlite. It creates a throw-away application with this plugin and
`worktable` installed: installations and their data are never touched.

`.github/workflows/tests.yml` runs them at every push and pull request, every night and by hand.

| File | What must stay true |
|---|---|
| `cases/install.php` | every sheet definition is installed, every example workbook is imported |
| `cases/pages.php` | dashboards and sheets open without PHP errors, their files exist, access is checked, the activity log shows the radio messages |
| `cases/api.php` | the endpoints of `api/handlers.inc.php`; the report prints the same organization codes; who gets the list of codes and the report |

`cases/00_helpers.php` holds what they share. A fixed bug deserves a test that fails without the fix.

## Not covered

The JavaScript of the views in a browser, the content of PDFs and printed reports, Telegram and radio
beyond the plugin's own endpoints, MySQL and GrugletDB.
