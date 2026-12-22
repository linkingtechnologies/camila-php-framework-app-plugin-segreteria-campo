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

## Packages

Ready-made packages are built by the [workflow](.github/workflows/build.yml) of this repository with
[peichp](https://github.com/linkingtechnologies/peichp), from the profile [`.peichp/app.env`](.peichp/app.env).
To build one by hand, from WSL or Linux with peichp cloned next to this repository:

```
cd ../peichp
./build-app.sh ../camila-php-framework-app-plugin-segreteria-campo/.peichp/app.env win-local-nginx
```

## Docker

A release also publishes the image of the Linux package (x86-64), on SQLite:

```
docker run -p 8080:8080 -v segreteriacampo-dati:/opt/app/nginx/html/app/segreteriacampo/var ghcr.io/linkingtechnologies/segreteriacampo:latest
```

Open `http://localhost:8080/app/segreteriacampo/` and **change the initial passwords at once**. Data and
configuration stay in the volume when the image is updated.

The tag `grugletdb` is the experimental image on GrugletDB (alpha): **synthetic data only**. Use a volume of its
own, never the one of the SQLite image:

```
docker run -p 8080:8080 -v segreteriacampo-grugletdb-dati:/opt/app/nginx/html/app/segreteriacampo/var ghcr.io/linkingtechnologies/segreteriacampo:grugletdb
```

## Documentation

* Operators: the **Manuale** button of the AIUTO tab (`docs/`, `views/*/guide.it.md`).
* Developers: [AGENTS.md](AGENTS.md) and `specs/` (in Italian).
* Rules common to all plugins:
  [plugin SPA guidelines](https://github.com/linkingtechnologies/camila-php-framework/blob/master/camila/specs/framework/plugin-spa-guidelines.md).

The [preaccreditamenti plugin](https://github.com/linkingtechnologies/camila-php-framework-app-plugin-preaccreditamenti)
shares some of this code: see its AGENTS.md.
