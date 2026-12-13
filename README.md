# segreteria-campo plugin

Field operations for civil protection events, on the
[Camila PHP Framework](https://github.com/linkingtechnologies/camila-php-framework): check-in, monitoring and
check-out of volunteers, vehicles and materials, with declared teams, interventions, requests, resource
movements, consumables, maps, live communications and the permanent resource databases. The interface is in
Italian.

## Install

Needs a framework of 2026-12-13 or later and the
[worktable plugin](https://github.com/linkingtechnologies/camila-php-framework-app-plugin-worktable), whose
pages (data explorer, example import, backup, server info) this plugin links.

Copy this repository into `app/<app>/plugins/segreteria-campo/`, then from `app/<app>/`:

```
php cli.php init-plugin segreteria-campo it
php cli.php generate-plugin-docs segreteria-campo it
```

## Documentation

* Operators: the **Manuale** button of the AIUTO tab (`docs/`, `views/*/guide.it.md`).
* Developers: [AGENTS.md](AGENTS.md) and `specs/` (in Italian).
* Rules common to all plugins:
  [plugin SPA guidelines](https://github.com/linkingtechnologies/camila-php-framework/blob/master/camila/specs/framework/plugin-spa-guidelines.md).

The [preaccreditamenti plugin](https://github.com/linkingtechnologies/camila-php-framework-app-plugin-preaccreditamenti)
shares some of this code: see its AGENTS.md.
