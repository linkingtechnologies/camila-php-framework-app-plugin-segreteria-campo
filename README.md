# segreteria-campo plugin

Field operations for civil protection events, on the
[Camila PHP Framework](https://github.com/linkingtechnologies/camila-php-framework): check-in, monitoring and
check-out of volunteers, vehicles and materials, with declared teams, interventions, requests, resource
movements, consumables, maps, live communications and the permanent resource databases. The interface is in
Italian.

## Ways to run it

| Way | For | What you need |
| --- | --- | --- |
| [Windows package](#windows-package) | a PC in the field, also offline | Windows |
| [Linux package](#linux-package) | a PC in the field, also offline | x86-64 with Debian 12, Ubuntu 24.04 or later |
| [Docker](#docker) | a server or PC with containers | Docker, x86-64 |
| [Server package](#server-package) | your own web server | PHP 8.3, MySQL or SQLite |
| [Existing application](#existing-application) | adding the plugin to a Camila application | the framework |

Ready-made packages are attached to the
[releases](https://github.com/linkingtechnologies/camila-php-framework-app-plugin-segreteria-campo/releases).
*Source code* in a release holds only the sources of this plugin.

**Change the initial passwords before giving anyone access**, above all on a network or a server.

### Windows package

Unzip `segreteriacampo-win-local-nginx-<date>.zip` into a writable folder and run `avvia_server.bat`
(`avvia_server_8080.bat` if port 80 is taken). Open `http://localhost/app/segreteriacampo/`
(`http://localhost:8080/app/segreteriacampo/` with the second). Stop it with `ferma_server.bat`;
`mostra_indirizzi_IP.bat` lists the addresses for other computers of the network.

### Linux package

```bash
mkdir segreteriacampo
tar -xzf segreteriacampo-linux-local-nginx-<date>.tar.gz -C segreteriacampo
cd segreteriacampo
./avvia_server_8080.sh
```

Run it as a normal user, not with `sudo`, and open `http://localhost:8080/app/segreteriacampo/`.
Stop it with `./ferma_server.sh`.

### Docker

```bash
docker run -p 8080:8080 -v segreteriacampo-dati:/opt/app/nginx/html/app/segreteriacampo/var ghcr.io/linkingtechnologies/segreteriacampo:latest
```

Open `http://localhost:8080/app/segreteriacampo/`. Data and configuration stay in the volume when the
image is updated (`docker pull`, then a new container).

### Server package

1. Copy the content of `segreteriacampo-remote-<date>.zip` into the web folder of the server.
2. Write the MySQL data in the `$dsn` line of `app/segreteriacampo/var/database-config.inc.php`.
3. Open `app/segreteriacampo/install.php` **once**: it creates the tables, and running it again erases the data.
   Then delete it.

The `app/segreteriacampo/var/` folder must not be reachable from the web.

### Experimental: GrugletDB

The same application on [GrugletDB](https://github.com/linkingtechnologies/grugletdb) instead of SQLite.
GrugletDB is alpha: **synthetic data only**, never in an emergency.

* Packages: `segreteriacampo-win-local-nginx-grugletdb-<date>.zip` and
  `segreteriacampo-linux-local-nginx-grugletdb-<date>.tar.gz`, used like the others.
* Docker: the tag `grugletdb`, with a volume of its own, never the one of the SQLite image:

```bash
docker run -p 8080:8080 -v segreteriacampo-grugletdb-dati:/opt/app/nginx/html/app/segreteriacampo/var ghcr.io/linkingtechnologies/segreteriacampo:grugletdb
```

### Existing application

Needs a framework of 2026-12-13 or later and the
[worktable plugin](https://github.com/linkingtechnologies/camila-php-framework-app-plugin-worktable), whose
pages (data explorer, example import, backup, server info) this plugin links.

Copy this repository into `app/<app>/plugins/segreteria-campo/`, then from `app/<app>/`:

```bash
php cli.php init-plugin segreteria-campo it
php cli.php generate-plugin-docs segreteria-campo it
```

## Building the packages

The [workflow](.github/workflows/build.yml) of this repository (*Actions* > *build packages*) builds and
tests them; with the *release* option it also publishes the release and the Docker images. It uses
[peichp](https://github.com/linkingtechnologies/peichp) and the profile [`.peichp/app.env`](.peichp/app.env).

By hand, from WSL or Linux, with `git`, `wget`, `unzip`, `zip`, `tar`, `sed` and `jq`:

```bash
git clone https://github.com/linkingtechnologies/peichp.git
cd peichp
chmod +x *.sh
```

| Package | Command |
| --- | --- |
| Windows | `./build-win-segreteria-campo.sh` |
| Linux | `./build-linux-segreteria-campo.sh` |
| Server, MySQL to be written on the server | `./build-remote-segreteria-campo.sh` |
| Server, SQLite | `DB_ENGINE=sqlite ./build-remote-segreteria-campo.sh` |
| Windows, GrugletDB | `./build-win-grugletdb-segreteria-campo.sh` |
| Linux, GrugletDB | `./build-linux-grugletdb-segreteria-campo.sh` |

The Linux builds compile PHP and nginx, and may ask for the `sudo` password to install the development
packages. For a Docker image made from your Linux package, see the first lines of
[peichp's Dockerfile](https://github.com/linkingtechnologies/peichp/blob/main/templates/docker/Dockerfile).

## Documentation

* Operators: the **Manuale** button of the AIUTO tab (`docs/`, `views/*/guide.it.md`).
* Developers: [AGENTS.md](AGENTS.md) and `specs/` (in Italian).
* Rules common to all plugins:
  [plugin SPA guidelines](https://github.com/linkingtechnologies/camila-php-framework/blob/master/camila/specs/framework/plugin-spa-guidelines.md).

The [preaccreditamenti plugin](https://github.com/linkingtechnologies/camila-php-framework-app-plugin-preaccreditamenti)
shares some of this code: see its AGENTS.md.
