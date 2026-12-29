# AGENTS.md — segreteria-campo plugin

What one must know to change this plugin. What it is: [README.md](README.md).

**Read first**, in the framework repository:

* [plugin SPA guidelines](https://github.com/linkingtechnologies/camila-php-framework/blob/master/camila/specs/framework/plugin-spa-guidelines.md):
  files, mount, entry points, views, state, data, visibility, errors, texts, interface, specs, guides,
  security, testing
* [WorkTableClient](https://github.com/linkingtechnologies/camila-php-framework/blob/master/camila/specs/api/worktable-client.md)
* [plugin endpoints](https://github.com/linkingtechnologies/camila-php-framework/blob/master/camila/specs/framework/plugin-endpoints.md)

Below is only what is specific to this plugin. Interface labels, table and field names are Italian and are
quoted as they are.

---

## Operational context

```
Check-in massivo  →  Stato organizzazione  →  Check-out massivo
(arrival)             (monitoring)              (departure)
```

1. **Check-in massivo** registers the arrival of an organization's volunteers, vehicles and materials:
   `data-inizio-attestato = today`.
2. **Stato organizzazione** shows resources in and out of service per organization.
3. **Check-out massivo** registers the departure: `servizio = "USCITA DEFINITIVA"`,
   `data-fine-attestato = today`, `data/ora-uscita-definitiva`, and a movement record in `mov-risorse`.

### Registered resources and declared teams

The system knows resources at **two resolutions**, both answering "who is on a service":

| | Where | What is known |
|---|---|---|
| Registered resources | `volontari`, `mezzi`, `materiali` | one row per person or item |
| Declared teams | `squadre-dichiarate` | counts only, declared by the organization |

Declared teams are for when names are missing: sudden emergencies without a staging camp, teams working
remotely, lists arriving days later or never.

* They are **not a temporary stopgap**: where there is no camp they are the only record there will be.
* They **do not go through check-in**, so they have no dates at all (no attestato dates, no
  `data/ora-registrazione`, no `data/ora-uscita-definitiva`), and views showing them do not apply the date
  filter used for registered resources. Where a team is now is `servizio`, with `USCITA DEFINITIVA`.
* What a team declares is its **availability window**, `inizio-disponibilita` and `fine-disponibilita`: not
  when it arrived, but when it is there.
* `volontari`, `mezzi` and `materiali` do have `data/ora-registrazione` and `data/ora-uscita-definitiva`,
  written by check-in and check-out. Same names, another table.
* The `squadra` field of volunteers, vehicles and materials is the other side: after check-in, resources
  carry the team name. That name links the two phases and lets *declared* and *registered* be compared
  (`specs/team-manager/design.md` §Dichiarati e registrati).

---

## Pages

Read the spec of a page before changing it. Specs are in Italian.

| Page | Entry point | Views | Spec |
|---|---|---|---|
| Comunicazioni live | `app-comms-feed.js` | `views/comms-feed/` | [`specs/comms-feed/`](specs/comms-feed/) |
| Mappe | `app-map-center.js` | `views/map-center/` | [`specs/map-center/`](specs/map-center/) |
| Massive check-in | `app-massive-check-in.js` | `views/massive-check-in/` (7 steps) | [`specs/massive-check-in/`](specs/massive-check-in/) |
| Massive check-out | `app-massive-check-out.js` | `views/massive-check-out/` (4 steps) | [`specs/massive-check-out/`](specs/massive-check-out/) |
| Org status | `app-org-status.js` | `views/org-status/` (2 steps) | [`specs/org-status/`](specs/org-status/) |
| Riepilogo preaccreditamenti | `app-pre-accreditations-summary.js` | `views/pre-accreditations-summary/` | [`specs/pre-accreditations-summary/`](specs/pre-accreditations-summary/) |
| Gestione richieste | `app-requests-board.js` | `views/requests-board/` | [`specs/requests-board/`](specs/requests-board/) |
| Movimentazione risorse | `app-resource-board.js` | `views/resource-board/` | [`specs/resource-board/`](specs/resource-board/) |
| Database risorse | `app-resource-manager.js` | `views/resource-manager/` (2 steps) | [`specs/resource-manager/`](specs/resource-manager/) |
| Gestione interventi | `app-intervention-manager.js` | `views/intervention-manager/` | [`specs/intervention-manager/`](specs/intervention-manager/) |
| Gestione servizi | `app-service-manager.js` | `views/service-manager/` | [`specs/service-manager/`](specs/service-manager/) |
| Squadre dichiarate | `app-team-manager.js` | `views/team-manager/` | [`specs/team-manager/`](specs/team-manager/) |
| Smart Assistant | `app-smart-assistant.js` | `views/smart-assistant/` | [`specs/smart-assistant/`](specs/smart-assistant/) |
| Movimentazione consumabili | `app-stock-manager.js` | `views/stock-manager/` | [`specs/stock-manager/`](specs/stock-manager/) |
| Gestione magazzini | `app-warehouse-manager.js` | `views/warehouse-manager/` | [`specs/warehouse-manager/`](specs/warehouse-manager/) |
| Page guides (infrastructure) | `guide.php` | `views/shared/guide.js` | [`specs/guide/`](specs/guide/) |

Missing `use-case.md`: `map-center`, `requests-board`. When changing a page whose spec is missing, write it
first or with the change. A spec is `use-case.md` plus `design.md` (also under `specs/api/<endpoint>/`); there
are no other kinds (`requirements.md`, `tasks.md`, `uispec`): do not create them. The use case headings are in
Italian: Identificativo, Contesto di sistema, Goal, Primary Actor, Stakeholders e interessi, Precondizioni,
Postcondizioni, Classificazione stati, Main Success Scenario, Extensions.

* **Squadre dichiarate** is managed in one place (button in the *Anagrafiche* box).
  `intervention-manager` only creates a team, with the quick creation of its "Squadre e referente" block.
* **Riepilogo preaccreditamenti** has two entrances (home, and the PREACCREDITAMENTI tab). It is listed in
  the `<pages>` of that tab, so the right tab lights up from either.
* The PREACCREDITAMENTI tab has its own entry page (`dashboard_pre-accreditations.inc.php`) with the summary
  and the three pivots. PDF forms and raw lists are only on the pivot pages, built per shift from the
  `DISTINCT` query of `pre-accreditations.inc.php`.

### The two views on pre-accredited resources are different

| | `pre-accreditations-summary` (SPA) | `pre-accreditations*-by-*` (PHP) |
|---|---|---|
| Axis | organization | organization × shift (pivot) |
| Content | counts of volunteers, vehicles, materials | the assigned service or overnight stay |
| Compared with arrivals | yes, its distinctive feature | no |
| PDF forms | no | yes, total and per shift |
| How | three `list()`, in memory | SQL pivot + `report` class, read only |

The three PHP dashboards (`by-service`, `vehicles-by-service`, `by-overnight-stay`) are served by the same
`pre-accreditations.inc.php`, which reads `$_REQUEST['dashboard']`. They answer "who does what and when";
the SPA answers "how many do I expect and how many arrived".

---

## Plugin endpoints

`api/handlers.inc.php`, base path `cf_api.php/segreteria-campo`. Specs in [`specs/api/`](specs/api/).

| Route | Access |
|---|---|
| `GET /status` | session |
| `GET /organization-codes` (also `GET /totem/organization-codes`) | session with `?code=`; the whole list for administrators |
| `POST /telegram/webhook` | public, own authentication (`var/segreteria-campo-telegram.json`) |
| `GET /radio/health`, `PUT /radio/messages` | public, Basic Auth (`var/segreteria-campo-radio.json`) |

* Pass every free text through `sc_utf8_sanitize()` before inserting: columns are `utf8`, not `utf8mb4`,
  and 4-byte characters (emoji) make the query fail.
* The numeric codes of the organisations come from `CamilaCode` (the same in every installation, unless
  there is a `var/code.key`); reports get them with the `numeric-code` component, never with SQL
  ([`specs/api/totem/`](specs/api/totem/)).
* The pages also use the framework's `GET /whoami` ([`specs/api/whoami/`](specs/api/whoami/)) and the
  extended `describe()` ([`specs/api/describe/`](specs/api/describe/)).

Operations already in use (not extensions to introduce): `sequence()` in `massive-check-in/step6.js` and
`resource-manager/step2.js`; `call()` for the totem codes in check-in, check-out, org-status and in
`smart-assistant`, and for `/whoami` in `resource-manager/step1.js`; `permissions()` in
`intervention-manager`, `team-manager`, `stock-manager` and `resource-manager` (`step1.js`, `orgs.js`).
Existing pages use almost only the `eq` operator: check any other against these tables before relying on it.

---

## Wiring a page

This plugin keeps the mount apart from the dashboard file and spells dashboards with an underscore. For id
`<id>`:

1. `<id>.inc.php`
   ```php
   <?php
   $camilaUI = new CamilaUserInterface();
   $camilaUI->mountMiniApp(basename(__DIR__), '/app-<id>.js', '/app.css');
   ```
2. `dashboard_<id>.inc.php`: `<?php require('<id>.inc.php');`
3. `conf/menu.xml`: add `<id>` to the `<pages>` of its tab
4. `dashboard_m0.inc.php`: the button,
   `$camilaUI->insertButton('?dashboard=<id>', 'Label', 'remix-icon-name');` (icon name without `ri-` and
   without suffix)

Exceptions:

* **Smart Assistant** has no `.inc.php`, dashboard or menu entry: `dashboard_m0.inc.php` mounts it directly
  because it lives on the home page. Its view module is `home.js` (`mountSpa` option `module`).
* **The pages of the `worktable` plugin** (explorer, example import, backup, integrations, server info,
  configuration) are reached from the configuration tab (`dashboard_m2.inc.php`, `<admin>` in
  `conf/menu.xml`): this plugin has no pages of its own for them. Their buttons are not written by hand:
  the page asks `wt_sections()` of `worktable` for the sections *data*, *integrations* and *system*, so a
  page added to one of them shows up by itself; a new section has to be added to `$wtSections`. Example files
  stay here, in `examples/<lang>/`, named `SHEET NAME_description.xlsx`.

**Totem mode.** `dashboard_m0.inc.php` recognizes a totem user
(`strncasecmp($_CAMILA['user'] ?? '', 'totem', 5) === 0`) and shows only the kiosk buttons, with `&totem=1`.
JavaScript reads `new URLSearchParams(location.search).get("totem") === "1"`. Add a page there only when
asked.

---

## Home page and buttons

`insertButton()` is solid (`is-primary`), `insertSecondaryButton()` neutral. Solid marks the few actions
that count.

The home has **four** boxes, by criterion, ordered by frequency of use:

| # | Box | Answers | Buttons |
|---|---|---|---|
| 1 | Operatività | what is done every day | movements, interventions, requests |
| 2 | Monitoraggio | how it is going | live communications, maps, reports |
| 3 | Accreditamento risorse | who comes and goes | check-in, pre-accreditation summary, registration status, check-out, certificates |
| 4 | Anagrafiche | reference data | declared teams, the databases (volunteers, vehicles, materials, organizations), services, warehouses |

* A fifth box per resource type was removed (registration is the massive check-in, movements have their own
  page, raw lists are in the explorer). Do not add it back without a new reason.
* In *Anagrafiche* labels are plain nouns ("Servizi"), except the resource databases ("Database volontari"),
  because next to "Squadre dichiarate" the bare "Volontari" would read as the volunteers in the field.
  Column order: declared teams, the four databases, services and warehouses.
* Buttons in *Monitoraggio* are all secondary: looking is not acting. Read-only pages
  (`pre-accreditations-summary`, `org-status`) sit in *Accreditamento* and are tonal.
* Certificates sit under check-out, where they are produced, as "Attestati volontari" and "Attestati
  mezzi" (materials have none).
* `resource-manager` works on the permanent registry (`db-volontari`, `db-mezzi`, `db-materiali`,
  `db-organizzazioni`, opened with `?tab=…`); check-in and check-out touch the event tables `volontari`,
  `mezzi`, `materiali`.
* Box classes `sc-home` (tonal blue) and `sc-home-quiet` (grey, unused today). `openBox()` takes no class:
  emit the box with `add_raw()`, as in `dashboard_m0.inc.php`.

---

## Styling

| File | Loaded by | For |
|---|---|---|
| `app.css` | `mountMiniApp()`, only where there is a SPA | SPA styles |
| `dashboard.css` | `dashboards.inc.php`, on **every** dashboard | what must also apply to PHP pages |

The `spa-title-box` rule is in `dashboard.css` (`#app .spa-title-box, .box.spa-title-box`) because boxes
emitted by `openBox()` are siblings of `#app`. `comms-feed`, `requests-board` and `smart-assistant` have no
header box and no such class: it is not an omission.

Two `<select>` still use `.value` and work because their options are static: the SI/NO one in
`massive-check-out/step2.js` and "Per pagina" in `resource-manager/step1.js`. lit-html compares with the
last value *applied*: if you add a state reset or make the options dynamic, move to `?selected`.

---

## Shared code and views

`views/shared/` holds what several views use:

| Module | What |
|---|---|
| `map-picker.js` | position picker (Leaflet + Nominatim); the **only** Leaflet loader of the plugin, `loadLeaflet()`, from the local `camila/js/leaflet/` (tiles and Nominatim stay on the internet) |
| `org-picker.js` | multiple choice of organizations with search and province filter |
| `vocabularies.js` | value lists read from the columns |
| `spreadsheet.js` | writes `.xlsx` and `.ods` in the browser (`specs/resource-manager/design.md` §7d) |
| `guide.js` | Markdown guides and the "?" panel |

`app-boot.js` is not there: it is boot infrastructure next to the entry points.

The helpers every view repeats (`getRecords`, `norm`, `normalizeApiError`, `userFriendlyErrorText`,
`withRetry`) stay duplicated: extracting them would touch fifteen working files.

Dynamic versioned imports also apply to `views/resource-board/timeline.js` (availability timeline, kept out
of a huge `index.js`) and to `views/team-manager/index.js` when embedded.

**Embeddable panels.** A view can live alone or inside another: `views/team-manager/index.js` exports the
factory `createTeamPanel({ client, html, rerender, embedded })`, which returns `{ template, start, reload }`,
and the SPA `TeamManager` that wraps it. `embedded: true` omits the outer box and heading. The host calls
`start()` on first opening (lazy). The panel neither reads nor writes the host's context.

**Creating in a popup.** Long records are created in a window with the essential fields only; the new record
is then selected in the full form (`intervention-manager`, team panel). So there is no "new, unsaved" form
state. Keep the popup minimal.

**Create where needed, manage where it belongs.** A screen offers creation of an object that lives elsewhere,
not its management:

| From | Creates | Managed in |
|---|---|---|
| intervention | log note | `brogliaccio` (sheet) |
| intervention | request | `requests-board` |
| intervention | declared team | `team-manager` |

`resource-manager` marks its root with `rm-loading` during a `refresh()` that waits for the server
(`specs/resource-manager/design.md` §Caricamento dentro la pagina); other views have no in-page loading
indicator.

---

## Session errors in the views

The rule is in the guidelines; here is how existing views apply it. Every view that calls the API handles it
with a local `isSessionError()` (`err.payload.code`), the sentence `SESSIONE_NON_VALIDA`, a yellow box and
**Esci e rientra** (`cf_logout.php`):

* the five copies of `userFriendlyErrorText` choose in the `auth` branch between the session sentence and
  *Permessi insufficienti per questa operazione.*;
* the other views have a local `errorText()`, or the same branch inline (`smart-assistant`), with the button
  before *Riprova*;
* **per-row writes** (`massive-check-in` steps 3, 5, 7): each row says *Sessione non piu' valida*
  (`SESSIONE_BREVE`), the full sentence and button appear once;
* **inline editing** of `resource-manager/step1` passes the text, not the object, and recognizes the case by
  comparing sentences.

Older views discard stale replies with a `cancelled` flag; new code uses a sequence number.

---

## Data conventions

### Value lists come from the column

`stato`, `mansione`, `priorita`, `tipo` and the like are the `listbox_options` of the column.
`views/shared/vocabularies.js` reads them with `describe()`:

| Column | Used by |
|---|---|
| `mezzi.categoria`, `.tipologia` | `massive-check-in/step4.js` |
| `materiali.categoria`, `.tipologia` | `massive-check-in/step6.js` |
| `db-mezzi`, `db-materiali` (`.categoria`, `.tipologia`) | `resource-manager` |
| `richieste.stato`, `.tipo-richiesta`, `.priorita` | `requests-board`, `intervention-manager` |
| `servizi.stato` | `intervention-manager` |
| `volontari.mansione` | `massive-check-in/step3.js`, `massive-check-out/step2.js` |
| `squadre-dichiarate.mansione-principale` | `team-manager` |
| `mov-consumabili.tipologia`, `.articolo`, `.unita-di-misura` | `stock-manager` |

* Homonymous columns of different tables stay distinct and may differ.
* Still hard coded, on purpose: `COLORI` and `LETTERE` (they come with a colour map or a marker alphabet),
  and in `intervention-manager` the state derived from `inizio` and `fine` when `stato` is empty, plus the
  three names used as keys of the colour map.
* `vocabularies.js` keeps **one** fallback copy, used when `describe()` fails or answers without
  configuration (a framework that does not extend it). Event and permanent tables share one definition there
  (`VOC_MEZZI`, `VOC_MATERIALI`).
* Categories are marked `--Name` inside the list of types, and must match the `categoria` column character
  by character, or the filter stays empty without error. A comma splits a value: there is no escape.

### Column order

`resource-manager` follows the `sequence` of `describe()` (`specs/resource-manager/design.md` §7c).
`PREFERRED_COLS` is only a fallback and a tie breaker. To change the order, change the worktable, not the
code. A user's own order and hidden columns are kept in `localStorage`.

### Empty fields

`payload[k] = norm(form[k]) || null`. Exception: empty **mandatory** fields are omitted (in
`requests-board` only `assegnatario-richiesta`, `servizio` and `note` can be cleared).

### References by name

| From | To |
|---|---|
| `volontari.servizio`, `mezzi.servizio`, `materiali.servizio` | `servizi.nome` |
| `volontari.squadra`, `mezzi.squadra`, `materiali.squadra` | `squadre-dichiarate.nome` |
| `servizi.squadre-attivate` | names of teams and organizations |
| `brogliaccio.servizio`, `richieste.servizio` | `servizi.nome` |

A name cannot be empty; a rename does not propagate, so the page must warn; count the users before deleting.

### Codes read aloud

A code an operator will dictate by radio or phone uses an alphabet without confusable pairs. The
intervention code is 5 random characters of `ACDEFGHJKLMNPQRTUWXY3479`. Random, not sequential. Uniqueness:
a `Set` of the loaded values plus a filtered `list()` before writing; if that check fails, keep the code.

### Field names

`tables/xls/it/` is the **initial** definition, not the current one (`91_Servizi.xlsx` lacks columns the
table has). Check a recent field on the live table, then write its name explicitly. A field assigned by the
system stays **out of `EDITABLE`** (like `id` and `codice-intervento`), or `save()` would clear it.

### Copy or reference

`mov-risorse` keeps `risorsa` and `gruppo` as **text**: it is a history. `squadre-dichiarate.servizio` says
where a team is now, `servizi.squadre-attivate` who has worked there. A failure writing the movement must
not fail the main save: warn and keep it.

---

## Guides and manual

The common rules are in the guidelines; the format is specified in [`specs/guide/`](specs/guide/). Here:

* Italian is the source language; other languages are checked by section id, not by label, because the
  interface is all Italian.
* The manual tells the event by phases. `docs/guide/it/generale.md` is its root;
  `docs/guide/it/manuale/` holds Part I (`01`-`02`), Part II (`03`-`09`, where 9 indexes the procedures by
  task) and Part III (`A`-`H`). A chapter that names a page links it with `guide:<view>`.
* `guide-links.js` adds the "?" next to the dashboard buttons that open a page with a guide, and a fixed one
  inside PHP dashboards (`views/dashboards/<id>/`; their `guide.json` entry lists extra files in `source` for
  the check). In a wizard the panel follows the step. No "?" in totem mode.
* There is no printable file: the manual is `guide.php`, printed from the browser. The manual chapters were written
  without checking them against the running interface.
* `php docs/check-guides.php` also lists reachable dashboards without a guide (`22`-`26`, whose tab is
  commented out in `menu.xml`, and `gmap`/`omap`, another application).
* **Alignment rule**: a change the operator sees updates `use-case.md`, the guide of the page **and** the
  chapters that describe it (search for the page name); a new page goes in the table above and in
  `guide.json`.

---

## Tests

HTTP tests of installation, pages and endpoints, and browser tests of the single page applications,
run by the framework's runner and in CI: how to run them and what they cover is in
[tests/README.md](tests/README.md). A new `app-*.js` is opened by the browser tests without changes
to them; it needs a `dashboard_<name>.inc.php` with the same name.

## Old section names

Code comments and specs cite sections of the previous, longer version of this file:

| Cited as | Now |
|---|---|
| §Module loading, §L'import deve essere dinamico, §SPA Entry Points | guidelines §5 |
| §Moduli condivisi, §Pannelli incorporabili, §Si crea da dove serve | guidelines §5 and *Shared code and views* |
| §La sessione decaduta | guidelines §10 and *Session errors in the views* |
| §Permissions, §Derived fields, §Unknowns, §Security | guidelines §7, §12, §1, §15 |
| §Operatori confermati | [WorkTableClient, operators](https://github.com/linkingtechnologies/camila-php-framework/blob/master/camila/specs/api/worktable-client.md#filter-operators) |
| §Fotografia o riferimento, §I file in tables/xls, §Chi referenzia | *Data conventions* |
| §Manuale utente | *Guides and manual* |
