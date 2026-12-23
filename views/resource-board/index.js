// views/resource-board/index.js — Gestione Operativa Risorse

// The entry point's cache-busting query does not propagate to modules this view
// imports, so the timeline is loaded dynamically with the version in the URL
// (AGENTS.md, section "L'import deve essere dinamico").
const VERSION = window.APP_CONFIG?.version || Date.now();

const WAITING = "IN ATTESA DI SERVIZIO";
const USCITA  = "USCITA DEFINITIVA";

// ---- utils ----------------------------------------------------------------

function getRecords(res) {
  if (Array.isArray(res)) return res;
  if (res && Array.isArray(res.records)) return res.records;
  return [];
}

function norm(v) { return String(v ?? "").trim(); }
function safe(v) { return norm(v); }
// What a vehicle is called: its plate, or the inventory code if it has none.
function vehicleName(r) { return norm(r.targa) || norm(r["codice-inventario"]); }

function isActive(r) {
  return !!norm(r["data-inizio-attestato"]) && !norm(r["data-fine-attestato"]);
}

function nowDateTime() {
  return new Date().toLocaleString("sv-SE", { hour12: false }).replace(",", "");
}

// Session lost, as opposed to a permission refusal. Both are HTTP 403, so the
// status alone cannot tell them apart: php-crud-api code 1011 is "Authentication
// required" and 1012 "Authentication failed", while 1014 is "Operation
// forbidden". See AGENTS.md §La sessione decaduta.
const SESSIONE_NON_VALIDA =
  "Sessione non più valida: probabilmente lo stesso utente è entrato da un altro browser o dispositivo. Esci e rifai l'accesso per riprendere da qui.";
function isSessionError(e) {
  const c = e?.payload?.code;
  return c === 1011 || c === 1012;
}
function errorText(e) {
  if (isSessionError(e)) return SESSIONE_NON_VALIDA;
  return String(e?.payload?.message || e?.message || e || "Errore sconosciuto");
}

function normalizeError(e) {
  return errorText(e);
}

// ---- data loading ----------------------------------------------------------

async function loadAll(client) {
  const [resV, resM, resMat, resSrv, resSq] = await Promise.all([
    client.table("volontari").list({
      include: ["id","cognome","nome","codice-fiscale","organizzazione","provincia","squadra",
                "servizio","data-inizio-attestato","data-fine-attestato"],
      size: 5000
    }),
    client.table("mezzi").list({
      include: ["id","targa","codice-inventario","categoria","marca","modello",
                "organizzazione","provincia","squadra","servizio","data-inizio-attestato","data-fine-attestato"],
      size: 5000
    }),
    client.table("materiali").list({
      include: ["id","id-materiale","codice-inventario","categoria","tipologia",
                "organizzazione","provincia","squadra","servizio","data-inizio-attestato","data-fine-attestato"],
      size: 5000
    }),
    client.table("servizi").list({ include: ["nome"], size: 1000 }),
    // Squadre dichiarate: quarta risorsa, con `servizio` come le altre.
    // allSettled a parte, cosi' se la tabella non esiste la bacheca funziona.
    client.table("squadre-dichiarate").list({
      // niente date di attestato: la tabella non ha piu' quelle colonne, e le
      // squadre dichiarate non passano comunque dal filtro sulle date
      include: ["id", "nome", "organizzazioni", "n-volontari", "n-mezzi",
                "attrezzature", "servizio",
                "inizio-disponibilita", "fine-disponibilita"],
      size: 2000
    }).catch(() => null)
  ]);

  const filterActive = r => isActive(r) && norm(r.servizio) !== USCITA;

  return {
    volontari:    getRecords(resV).filter(filterActive),
    mezzi:        getRecords(resM).filter(filterActive),
    materiali:    getRecords(resMat).filter(filterActive),
    // Le squadre dichiarate non passano dal check-in: nelle emergenze senza
    // campo le date di attestato possono restare vuote per sempre. Filtrarle
    // come le risorse registrate le farebbe sparire tutte.
    //
    // Nemmeno quelle a USCITA DEFINITIVA si filtrano, al contrario delle
    // risorse: una squadra non ha un check-out da cui passare, quindi la
    // colonna di uscita della kanban e' l'unico posto in cui si registra che
    // se n'e' andata - e una card che sparisce appena trascinata li' sembra
    // un dato perso. Restano quindi visibili nella loro colonna, e fuori dai
    // contatori di testata.
    squadreDich: resSq ? getRecords(resSq) : [],
    serviziTable: getRecords(resSrv)
      .map(r => norm(r.nome))
      .filter(s => s && s !== USCITA)
  };
}

// ---- card building ---------------------------------------------------------

function buildCards(volontari, mezzi, materiali, groupBy, squadreDich = []) {
  const map = new Map();

  function ensure(groupValue, service) {
    const key = `${groupValue}|||${service}`;
    if (!map.has(key)) {
      map.set(key, {
        key, groupValue, service,
        volontari: [], mezzi: [], materiali: [], squadra: null
      });
    }
    return map.get(key);
  }

  // Modalita' dedicata: una scheda per squadra dichiarata, niente risorse
  // registrate. Sono due oggetti di natura diversa e mescolarli renderebbe
  // ambigui i conteggi della scheda.
  if (groupBy === "squadre-dichiarate") {
    for (const sq of squadreDich) {
      const c = ensure(norm(sq.nome) || "(senza nome)", norm(sq.servizio) || WAITING);
      c.squadra = sq;
    }
    return Array.from(map.values())
      .sort((a, b) => a.groupValue.localeCompare(b.groupValue, "it"));
  }

  function getGroup(r) {
    if (groupBy === "squadra") return norm(r.squadra) || norm(r.organizzazione) || "—";
    return norm(r.organizzazione) || "—";
  }

  for (const r of volontari) ensure(getGroup(r), norm(r.servizio) || WAITING).volontari.push(r);
  for (const r of mezzi)     ensure(getGroup(r), norm(r.servizio) || WAITING).mezzi.push(r);
  for (const r of materiali) ensure(getGroup(r), norm(r.servizio) || WAITING).materiali.push(r);

  return Array.from(map.values())
    .sort((a, b) => a.groupValue.localeCompare(b.groupValue, "it"));
}

function nInt(v) {
  return parseInt(v, 10) || 0;
}

// Declared consistency of a squad: `attrezzature` is free text, not a count
// (specs/team-manager/design.md), so only these two are summable.
function dichiarati(sq) {
  return nInt(sq?.["n-volontari"]) + nInt(sq?.["n-mezzi"]);
}

function buildServices(cards, serviziTable) {
  const fromResources = new Set(cards.map(c => c.service));

  const active = [
    WAITING,
    ...Array.from(fromResources)
      .filter(s => s !== WAITING)
      .sort((a, b) => a.localeCompare(b, "it"))
  ];

  const available = serviziTable
    .filter(s => !fromResources.has(s) && s !== WAITING)
    .sort((a, b) => a.localeCompare(b, "it"));

  return { active, available };
}

// ---- search ----------------------------------------------------------------

function cardMatchesSearch(card, q) {
  if (!q) return true;
  const needle = q.toLocaleLowerCase("it");
  const hay = [
    card.groupValue,
    card.service,
    card.squadra ? `${norm(card.squadra.nome)} ${norm(card.squadra.organizzazioni)}` : "",
    ...card.volontari.map(r  => `${norm(r.cognome)} ${norm(r.nome)} ${norm(r["codice-fiscale"])}`),
    ...card.mezzi.map(r      => `${norm(r.targa)} ${norm(r["codice-inventario"])} ${norm(r.marca)} ${norm(r.modello)}`),
    ...card.materiali.map(r  => `${norm(r["id-materiale"])} ${norm(r["codice-inventario"])} ${norm(r.categoria)} ${norm(r.tipologia)}`)
  ].join(" ").toLocaleLowerCase("it");
  return hay.includes(needle);
}

// ---- persistence -----------------------------------------------------------

async function writeMov(client, { groupValue, risorsa, tipoRisorsa, da, a }) {
  await client.table("mov-risorse").create({
    "data/ora":     nowDateTime(),
    "gruppo":       safe(groupValue),
    "risorsa":      safe(risorsa),
    "tipo-risorsa": safe(tipoRisorsa),
    "da":           safe(da),
    "a":            safe(a)
  });
}

function splitCsv(v) {
  return norm(v).split(",").map(x => norm(x)).filter(Boolean);
}

// A declared squad moved onto a real intervention joins its `squadre-attivate`
// and its organizations are merged into `organizzazioni-attivate` (union with
// what is already there, deduplicated and sorted like intervention-manager
// does). Nothing is ever removed: the columns say who worked there, while
// `squadre-dichiarate.servizio` says where the squad is now.
//
// Never throws: the move itself has already succeeded, so a failure here is
// returned as a warning text (null when everything went fine or there was
// nothing to do). A service with no row in `servizi` is only a label coming
// from the resources, not an intervention, so it is skipped silently.
async function attivaSquadraSuServizio(client, sq, newService) {
  if (!newService || newService === WAITING || newService === USCITA) return null;

  try {
    const res = await client.table("servizi").list({
      filters: [client.filter("nome", "eq", newService)],
      include: ["id", "nome", "squadre-attivate", "organizzazioni-attivate"],
      size: 5
    });
    const found = Array.isArray(res) ? res : (res && Array.isArray(res.records) ? res.records : []);
    const intervento = found.find(r => norm(r.nome) === newService);
    if (!intervento) return null;

    const nome = norm(sq.nome);
    const squadre = splitCsv(intervento["squadre-attivate"]);
    const orgs = new Set([
      ...splitCsv(intervento["organizzazioni-attivate"]),
      ...splitCsv(sq.organizzazioni)
    ]);

    const payload = {};
    if (nome && !squadre.includes(nome)) payload["squadre-attivate"] = [...squadre, nome].join(", ");
    const orgsCsv = Array.from(orgs).sort((a, b) => a.localeCompare(b, "it")).join(", ");
    if (orgsCsv !== norm(intervento["organizzazioni-attivate"])) {
      payload["organizzazioni-attivate"] = orgsCsv || null;
    }
    if (Object.keys(payload).length === 0) return null;

    await client.table("servizi").update(intervento.id, payload);
    return null;
  } catch (e) {
    return `La squadra "${norm(sq.nome)}" e' stata spostata, ma non e' stato possibile aggiornare squadre e organizzazioni attivate dell'intervento "${newService}": aggiungila a mano dalla scheda intervento.`;
  }
}

// Returns a warning text when a follow-up write failed after the move
// succeeded, null otherwise.
async function applyServiceChange(client, card, newService, selectedTypes) {
  // Scheda di una squadra dichiarata: un solo oggetto da spostare.
  if (card.squadra) {
    const sq = card.squadra;
    await client.table("squadre-dichiarate").update(sq.id, { servizio: newService });
    await writeMov(client, {
      groupValue:  norm(sq.organizzazioni),
      risorsa:     norm(sq.nome),
      tipoRisorsa: "SQUADRA DICHIARATA",
      da: card.service,
      a:  newService
    });
    return attivaSquadraSuServizio(client, sq, newService);
  }

  for (const r of (selectedTypes.has("volontari") ? card.volontari : [])) {
    await client.table("volontari").update(r.id, { servizio: newService });
    await writeMov(client, {
      groupValue: card.groupValue,
      risorsa:    `${safe(r.cognome)} ${safe(r.nome)}`,
      tipoRisorsa: "VOLONTARIO",
      da: card.service,
      a:  newService
    });
  }
  for (const r of (selectedTypes.has("mezzi") ? card.mezzi : [])) {
    await client.table("mezzi").update(r.id, { servizio: newService });
    await writeMov(client, {
      groupValue: card.groupValue,
      risorsa:    vehicleName(r),
      tipoRisorsa: "MEZZO",
      da: card.service,
      a:  newService
    });
  }
  for (const r of (selectedTypes.has("materiali") ? card.materiali : [])) {
    await client.table("materiali").update(r.id, { servizio: newService });
    await writeMov(client, {
      groupValue: card.groupValue,
      risorsa:    safe(r["id-materiale"]) || safe(r["codice-inventario"]) || "—",
      tipoRisorsa: "MATERIALE",
      da: card.service,
      a:  newService
    });
  }
}

async function applySquadraChange(client, card, newSquadra, selectedTypes) {
  for (const r of (selectedTypes.has("volontari") ? card.volontari : [])) {
    const oldSquadra = safe(r.squadra);
    await client.table("volontari").update(r.id, { squadra: newSquadra });
    await writeMov(client, {
      groupValue:  card.groupValue,
      risorsa:     `${safe(r.cognome)} ${safe(r.nome)}`,
      tipoRisorsa: "VOLONTARIO",
      da:          `SQUADRA: ${oldSquadra || "—"}`,
      a:           `SQUADRA: ${newSquadra}`
    });
  }
  for (const r of (selectedTypes.has("mezzi") ? card.mezzi : [])) {
    const oldSquadra = safe(r.squadra);
    await client.table("mezzi").update(r.id, { squadra: newSquadra });
    await writeMov(client, {
      groupValue:  card.groupValue,
      risorsa:     vehicleName(r),
      tipoRisorsa: "MEZZO",
      da:          `SQUADRA: ${oldSquadra || "—"}`,
      a:           `SQUADRA: ${newSquadra}`
    });
  }
  for (const r of (selectedTypes.has("materiali") ? card.materiali : [])) {
    const oldSquadra = safe(r.squadra);
    await client.table("materiali").update(r.id, { squadra: newSquadra });
    await writeMov(client, {
      groupValue:  card.groupValue,
      risorsa:     safe(r["id-materiale"]) || safe(r["codice-inventario"]) || "—",
      tipoRisorsa: "MATERIALE",
      da:          `SQUADRA: ${oldSquadra || "—"}`,
      a:           `SQUADRA: ${newSquadra}`
    });
  }
}

async function applySingleMove(client, { category, resource, card, fromService }, newService) {
  let table, risorsa, tipoRisorsa;
  if (category === "volontari") {
    table = "volontari";
    risorsa = `${safe(resource.cognome)} ${safe(resource.nome)}`;
    tipoRisorsa = "VOLONTARIO";
  } else if (category === "mezzi") {
    table = "mezzi";
    risorsa = vehicleName(resource);
    tipoRisorsa = "MEZZO";
  } else {
    table = "materiali";
    risorsa = safe(resource["id-materiale"]) || safe(resource["codice-inventario"]) || "—";
    tipoRisorsa = "MATERIALE";
  }
  await client.table(table).update(resource.id, { servizio: newService });
  await writeMov(client, { groupValue: card.groupValue, risorsa, tipoRisorsa, da: fromService, a: newService });
}

// ---- main export -----------------------------------------------------------

export async function GOR({ state, client, html, render, root }) {

  const timelineMod = await import(`./timeline.js?v=${VERSION}`);
  const timeline = timelineMod.createTimeline({ html, rerender });

  // --- local state ---
  let loading          = true;
  let error            = null;
  // Non-blocking warning: a follow-up write failed after a move that succeeded.
  let notice           = null;
  let search           = "";
  // `vista` dice COSA si guarda, `groupBy` COME e' raggruppato. Sono due cose
  // diverse e stavano in un controllo solo: le squadre dichiarate non sono un
  // raggruppamento alternativo delle risorse, sono un altro insieme.
  // "disponibilita" is a read-only timeline of the declared squads: same data
  // as "squadre-dichiarate", drawn over time instead of by service.
  let vista            = "risorse";        // "risorse" | "squadre-dichiarate" | "disponibilita"
  let groupBy          = "organizzazione"; // vale solo per la vista risorse

  let allVolontari     = [];
  let allMezzi         = [];
  let allMateriali     = [];
  let allSquadreDich   = [];
  let squadreFiltered  = [];   // allSquadreDich after the org/province filter
  let serviziTable     = [];

  let cards             = [];
  let activeServices    = [WAITING];
  let availableServices = [];
  let distinctSquadre   = [];

  let filterOrg        = "";
  let filterProvincia  = "";
  let distinctOrgs     = [];
  let distinctProvince = [];

  let expandedCards    = new Set();
  let showAvailable    = false;
  let modal            = null;
  // modal shape: { type, card, newService, selectedTypes: Set, busy, error }
  // type: "cambio-servizio" | "cambio-squadra"

  let dragPayload      = null; // { mode:"card"|"category"|"resource", card, fromService, types?, category?, resource? }
  let dropTarget       = null; // service string being hovered

  // ---

  function squadreForTimeline() {
    const q = search.trim().toLowerCase();
    return squadreFiltered.filter(sq =>
      norm(sq.servizio) !== USCITA &&
      (!q || `${norm(sq.nome)} ${norm(sq.organizzazioni)}`.toLowerCase().includes(q)));
  }

  function rerender() {
    render(view(), root);
    attachKanbanScroll();
  }

  function kanbanScrollBy(delta) {
    const kanban = root.querySelector(".gor-kanban");
    kanban?.scrollBy({ left: delta, behavior: "smooth" });
  }

  function attachKanbanScroll() {
    const wrap   = root.querySelector(".gor-kanban-wrap");
    const kanban = wrap?.querySelector(".gor-kanban");
    if (!kanban) return;

    function update() {
      const scrollLeft  = kanban.scrollLeft;
      const clientWidth = kanban.clientWidth;
      const scrollWidth = kanban.scrollWidth;
      const hasMore  = scrollLeft + clientWidth < scrollWidth - 4;
      const hasPrev  = scrollLeft > 4;

      wrap.classList.toggle("has-more", hasMore);

      const btnLeft  = root.querySelector("#gor-scroll-left");
      const btnRight = root.querySelector("#gor-scroll-right");
      const badge    = root.querySelector("#gor-scroll-badge");

      if (btnLeft)  btnLeft.style.visibility  = hasPrev ? "visible" : "hidden";
      if (btnRight) btnRight.style.visibility = hasMore ? "visible" : "hidden";

      if (badge) {
        if (hasMore) {
          const colW   = 270 + 12;
          const hidden = Math.round((scrollWidth - clientWidth - scrollLeft) / colW);
          badge.style.visibility = "visible";
          badge.textContent      = hidden > 0 ? `+${hidden} →` : "→";
        } else {
          badge.style.visibility = "hidden";
          badge.textContent      = "";
        }
      }
    }

    if (!kanban._scrollBound) {
      kanban._scrollBound = true;
      kanban.addEventListener("scroll", update);
      new ResizeObserver(update).observe(kanban);
    }
    update();
  }

  function rebuildDerived() {
    const all = [...allVolontari, ...allMezzi, ...allMateriali];

    // Distinct org e provincia da TUTTE le risorse (prima del filtro)
    const orgSet  = new Set();
    const provSet = new Set();
    for (const r of all) {
      const o = norm(r.organizzazione); if (o) orgSet.add(o);
      const p = norm(r.provincia);      if (p) provSet.add(p);
    }
    distinctOrgs     = Array.from(orgSet).sort((a, b) => a.localeCompare(b, "it"));
    distinctProvince = Array.from(provSet).sort((a, b) => a.localeCompare(b, "it"));

    // Applica filtro opzionale
    const match = r =>
      (!filterOrg       || norm(r.organizzazione) === filterOrg) &&
      (!filterProvincia || norm(r.provincia)       === filterProvincia);

    const fV   = allVolontari.filter(match);
    const fM   = allMezzi.filter(match);
    const fMat = allMateriali.filter(match);

    // Le squadre dichiarate hanno `organizzazioni` al plurale e nessuna
    // provincia: il filtro per organizzazione le confronta per contenuto.
    const fSq = allSquadreDich.filter(sq =>
      (!filterOrg || norm(sq.organizzazioni).includes(filterOrg)) && !filterProvincia);
    squadreFiltered = fSq;

    cards             = buildCards(fV, fM, fMat,
      vista === "squadre-dichiarate" ? "squadre-dichiarate" : groupBy, fSq);
    const svc         = buildServices(cards, serviziTable);
    activeServices    = svc.active;
    availableServices = svc.available;

    // Nella vista squadre la colonna di uscita c'e' sempre: trascinarci una
    // squadra e' l'unico modo di segnarla uscita, visto che il check-out
    // massivo non le tocca. Nella vista risorse NON va aggiunta: li' l'uscita
    // la fa il check-out, che scrive anche le date di attestato e il
    // movimento - un drag scriverebbe il solo servizio.
    if (vista === "squadre-dichiarate") {
      availableServices = availableServices.filter(s => s !== USCITA);
      if (!activeServices.includes(USCITA)) activeServices = [...activeServices, USCITA];
    }

    // Ovunque compaia, la colonna di uscita e' l'ULTIMA a destra. E' il posto
    // da cui si esce dalla bacheca: in mezzo a due servizi attivi sarebbe un
    // bersaglio di drag come gli altri, e si legge male. Vale anche per i chip
    // della barra servizi, che scorrono la stessa lista.
    if (activeServices.includes(USCITA)) {
      activeServices = [...activeServices.filter(s => s !== USCITA), USCITA];
    }

    // distinctSquadre dalle risorse filtrate
    const sqSet = new Set();
    for (const r of [...fV, ...fM, ...fMat]) {
      const s = norm(r.squadra); if (s) sqSet.add(s);
    }
    distinctSquadre = Array.from(sqSet).sort((a, b) => a.localeCompare(b, "it"));
  }

  async function load() {
    loading = true;
    error   = null;
    rerender();
    try {
      const data    = await loadAll(client);
      allVolontari  = data.volontari;
      allMezzi      = data.mezzi;
      allMateriali  = data.materiali;
      allSquadreDich = data.squadreDich;
      serviziTable  = data.serviziTable;
      rebuildDerived();
    } catch (e) {
      error = e;
    } finally {
      loading = false;
      rerender();
    }
  }

  async function reloadData() {
    try {
      const data    = await loadAll(client);
      allVolontari  = data.volontari;
      allMezzi      = data.mezzi;
      allMateriali  = data.materiali;
      allSquadreDich = data.squadreDich;
      serviziTable  = data.serviziTable;
      rebuildDerived();
    } catch (e) {
      error = e;
    }
  }

  // ---- drag & drop --------------------------------------------------------

  function onDragStart(e, card) {
    dragPayload = { mode: "card", card, fromService: card.service, types: new Set(["volontari", "mezzi", "materiali"]) };
    e.dataTransfer.effectAllowed = "move";
    e.dataTransfer.setData("text/plain", card.key);
  }

  function onDragStartCategory(e, card, category) {
    e.stopPropagation();
    dragPayload = { mode: "category", card, fromService: card.service, category, types: new Set([category]) };
    e.dataTransfer.effectAllowed = "move";
    e.dataTransfer.setData("text/plain", `${card.key}|||${category}`);
  }

  function onDragStartResource(e, card, category, resource) {
    e.stopPropagation();
    dragPayload = { mode: "resource", card, fromService: card.service, category, resource };
    e.dataTransfer.effectAllowed = "move";
    e.dataTransfer.setData("text/plain", String(resource.id));
  }

  function onDragEnd() {
    dragPayload = null;
    dropTarget  = null;
    rerender();
  }

  function onDragOver(e, service) {
    if (!dragPayload) return;
    e.preventDefault();
    e.dataTransfer.dropEffect = "move";
    if (dropTarget !== service) {
      dropTarget = service;
      rerender();
    }
  }

  function onDragLeave(e, service) {
    // Ignore events caused by mouse moving over a child element
    if (e.currentTarget.contains && e.currentTarget.contains(e.relatedTarget)) return;
    if (dropTarget === service) {
      dropTarget = null;
      rerender();
    }
  }

  async function onDrop(e, service) {
    e.preventDefault();
    if (!dragPayload) return;

    const payload = dragPayload;
    dragPayload = null;
    dropTarget  = null;

    if (payload.fromService === service) { rerender(); return; }

    loading = true;
    notice  = null;
    rerender();
    try {
      if (payload.mode === "resource") {
        await applySingleMove(client, payload, service);
      } else {
        notice = (await applyServiceChange(client, payload.card, service, payload.types)) || null;
      }
      await reloadData();
    } catch (err) {
      error = err;
    } finally {
      loading = false;
      rerender();
    }
  }

  // ---- modals -------------------------------------------------------------

  function openResourceServiceModal(card, category, resource) {
    modal = {
      type:       "cambio-risorsa",
      card,
      category,
      resource,
      newService: "",
      busy:       false,
      error:      null
    };
    rerender();
  }

  async function confirmResourceServiceChange() {
    if (!modal || modal.type !== "cambio-risorsa") return;
    if (!modal.newService || modal.busy) return;

    modal.busy  = true;
    modal.error = null;
    rerender();

    try {
      await applySingleMove(client, {
        category:    modal.category,
        resource:    modal.resource,
        card:        modal.card,
        fromService: modal.card.service
      }, modal.newService);
      modal   = null;
      loading = true;
      rerender();
      await reloadData();
    } catch (e) {
      if (modal) { modal.busy = false; modal.error = e; }
      else error = e;
    } finally {
      loading = false;
      rerender();
    }
  }

  function openServiceChangeModal(card) {
    modal = {
      type:          "cambio-servizio",
      card,
      newService:    "",
      selectedTypes: new Set(
        card.squadra ? [] : ["volontari", "mezzi", "materiali"].filter(t => card[t].length > 0)
      ),
      busy:  false,
      error: null
    };
    rerender();
  }

  function openSquadraModal(card) {
    modal = {
      type:          "cambio-squadra",
      card,
      newSquadra:    "",
      selectedTypes: new Set(
        ["volontari", "mezzi", "materiali"].filter(t => card[t].length > 0)
      ),
      busy:  false,
      error: null
    };
    rerender();
  }

  async function confirmSquadraChange() {
    if (!modal || modal.type !== "cambio-squadra") return;
    if (!modal.newSquadra || modal.busy || modal.selectedTypes.size === 0) return;

    modal.busy  = true;
    modal.error = null;
    rerender();

    try {
      await applySquadraChange(client, modal.card, modal.newSquadra, modal.selectedTypes);
      modal   = null;
      loading = true;
      rerender();
      await reloadData();
    } catch (e) {
      if (modal) { modal.busy = false; modal.error = e; }
      else error = e;
    } finally {
      loading = false;
      rerender();
    }
  }

  function closeModal() {
    if (modal?.busy) return;
    modal = null;
    rerender();
  }

  async function confirmServiceChange() {
    if (!modal || modal.type !== "cambio-servizio") return;
    if (!modal.newService || modal.busy) return;
    if (!modal.card.squadra && modal.selectedTypes.size === 0) return;

    modal.busy  = true;
    modal.error = null;
    rerender();

    try {
      notice = (await applyServiceChange(client, modal.card, modal.newService, modal.selectedTypes)) || null;
      modal   = null;
      loading = true;
      rerender();
      await reloadData();
    } catch (e) {
      if (modal) { modal.busy = false; modal.error = e; }
      else error = e;
    } finally {
      loading = false;
      rerender();
    }
  }

  // ---- card rendering -----------------------------------------------------

  function renderCardDetail(card) {
    const dragRow = "cursor:grab;user-select:none";

    const volTable = card.volontari.length === 0 ? "" : html`
      <div class="mt-2">
        <p class="is-size-7 has-text-weight-semibold mb-1"
           draggable="true"
           style="${dragRow}"
           title="Trascina tutti i volontari"
           @dragstart=${e => onDragStartCategory(e, card, "volontari")}
           @dragend=${e => { e.stopPropagation(); onDragEnd(); }}
        ><i class="ri-user-line"></i> Volontari (${card.volontari.length}) ⠿</p>
        <table class="table is-narrow is-fullwidth is-size-7" style="margin-bottom:0">
          <thead><tr><th></th><th>Cognome</th><th>Nome</th><th></th></tr></thead>
          <tbody>
            ${card.volontari.map(r => html`
              <tr draggable="true" style="${dragRow}"
                  title="Trascina ${norm(r.cognome)} ${norm(r.nome)}"
                  data-id="${r.id}"
                  @dragstart=${e => onDragStartResource(e, card, "volontari", r)}
                  @dragend=${e => { e.stopPropagation(); onDragEnd(); }}
              >
                <td style="width:1rem;color:#aaa">⠿</td>
                <td>${norm(r.cognome) || "—"}</td>
                <td>${norm(r.nome)    || "—"}</td>
                <td style="width:1.5rem">
                  <button class="button is-white is-small p-0" style="height:1.2rem;min-width:1.2rem"
                    title="Cambia servizio"
                    @click=${e => { e.stopPropagation(); openResourceServiceModal(card, "volontari", r); }}
                    @dragstart=${e => e.stopPropagation()}
                  ><i class="ri-swap-line"></i></button>
                </td>
              </tr>
            `)}
          </tbody>
        </table>
      </div>
    `;

    const mezziTable = card.mezzi.length === 0 ? "" : html`
      <div class="mt-2">
        <p class="is-size-7 has-text-weight-semibold mb-1"
           draggable="true"
           style="${dragRow}"
           title="Trascina tutti i mezzi"
           @dragstart=${e => onDragStartCategory(e, card, "mezzi")}
           @dragend=${e => { e.stopPropagation(); onDragEnd(); }}
        ><i class="ri-truck-line"></i> Mezzi (${card.mezzi.length}) ⠿</p>
        <table class="table is-narrow is-fullwidth is-size-7" style="margin-bottom:0">
          <thead><tr><th></th><th>Targa / Inv.</th><th>Marca/Modello</th><th></th></tr></thead>
          <tbody>
            ${card.mezzi.map(r => html`
              <tr draggable="true" style="${dragRow}"
                  title="Trascina ${vehicleName(r)}"
                  data-id="${r.id}"
                  @dragstart=${e => onDragStartResource(e, card, "mezzi", r)}
                  @dragend=${e => { e.stopPropagation(); onDragEnd(); }}
              >
                <td style="width:1rem;color:#aaa">⠿</td>
                <td>${vehicleName(r) || "—"}</td>
                <td>${[norm(r.marca), norm(r.modello)].filter(Boolean).join(" ") || "—"}</td>
                <td style="width:1.5rem">
                  <button class="button is-white is-small p-0" style="height:1.2rem;min-width:1.2rem"
                    title="Cambia servizio"
                    @click=${e => { e.stopPropagation(); openResourceServiceModal(card, "mezzi", r); }}
                    @dragstart=${e => e.stopPropagation()}
                  ><i class="ri-swap-line"></i></button>
                </td>
              </tr>
            `)}
          </tbody>
        </table>
      </div>
    `;

    const matTable = card.materiali.length === 0 ? "" : html`
      <div class="mt-2">
        <p class="is-size-7 has-text-weight-semibold mb-1"
           draggable="true"
           style="${dragRow}"
           title="Trascina tutti i materiali"
           @dragstart=${e => onDragStartCategory(e, card, "materiali")}
           @dragend=${e => { e.stopPropagation(); onDragEnd(); }}
        ><i class="ri-tools-line"></i> Materiali (${card.materiali.length}) ⠿</p>
        <table class="table is-narrow is-fullwidth is-size-7" style="margin-bottom:0">
          <thead><tr><th></th><th>ID / Inv.</th><th>Categoria</th><th></th></tr></thead>
          <tbody>
            ${card.materiali.map(r => html`
              <tr draggable="true" style="${dragRow}"
                  title="Trascina ${norm(r['id-materiale']) || norm(r['codice-inventario'])}"
                  @dragstart=${e => onDragStartResource(e, card, "materiali", r)}
                  @dragend=${e => { e.stopPropagation(); onDragEnd(); }}
              >
                <td style="width:1rem;color:#aaa">⠿</td>
                <td>${norm(r["id-materiale"]) || norm(r["codice-inventario"]) || "—"}</td>
                <td>${[norm(r.categoria), norm(r.tipologia)].filter(Boolean).join(" / ") || "—"}</td>
                <td style="width:1.5rem">
                  <button class="button is-white is-small p-0" style="height:1.2rem;min-width:1.2rem"
                    title="Cambia servizio"
                    @click=${e => { e.stopPropagation(); openResourceServiceModal(card, "materiali", r); }}
                    @dragstart=${e => e.stopPropagation()}
                  ><i class="ri-swap-line"></i></button>
                </td>
              </tr>
            `)}
          </tbody>
        </table>
      </div>
    `;

    return html`${volTable}${mezziTable}${matTable}`;
  }

  function renderCard(card) {
    const expanded    = expandedCards.has(card.key);
    const isDropTgt   = dropTarget === card.service && dragPayload?.card.key !== card.key;

    const totalCount  = card.volontari.length + card.mezzi.length + card.materiali.length;

    return html`
      <div
        class="box p-3 mb-2"
        style="cursor:grab;user-select:none;background:${isDropTgt ? '#e8f5e9' : '#fff'}"
        draggable="true"
        @dragstart=${e => onDragStart(e, card)}
        @dragend=${onDragEnd}
      >
        <!-- header row -->
        <div style="display:flex;justify-content:space-between;align-items:center;gap:6px">
          <strong class="is-size-7" style="flex:1;min-width:0;word-break:break-word"
            ><i class="ri-team-line"></i> ${card.groupValue}</strong>
          <button
            class="button is-white is-small p-1"
            style="height:1.5rem;min-width:1.5rem;flex-shrink:0"
            title="${expanded ? 'Comprimi' : 'Espandi dettagli'}"
            @click=${e => {
              e.stopPropagation();
              expanded ? expandedCards.delete(card.key) : expandedCards.add(card.key);
              rerender();
            }}
          >${expanded ? "▲" : "▼"}</button>
        </div>

        <!-- counts -->
        <div class="is-size-7 has-text-grey mt-1" style="display:flex;gap:10px;flex-wrap:wrap">
          ${card.squadra ? html`
            <span title="Dichiarati"><i class="ri-user-line"></i> ${norm(card.squadra["n-volontari"]) || 0}</span>
            <span title="Dichiarati"><i class="ri-truck-line"></i> ${norm(card.squadra["n-mezzi"]) || 0}</span>
            <span style="flex-basis:100%;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">
              <i class="ri-building-line"></i> ${norm(card.squadra.organizzazioni) || "—"}
            </span>
            ${timelineMod.fmtDisponibilita(card.squadra)
              ? html`<span style="flex-basis:100%;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap" title="Disponibilità">
                  <i class="ri-calendar-line"></i> ${timelineMod.fmtDisponibilita(card.squadra)}
                </span>`
              : ""}
          ` : ""}
          ${card.volontari.length  > 0 ? html`<span><i class="ri-user-line"></i> ${card.volontari.length}</span>`  : ""}
          ${card.mezzi.length      > 0 ? html`<span><i class="ri-truck-line"></i> ${card.mezzi.length}</span>`      : ""}
          ${card.materiali.length  > 0 ? html`<span><i class="ri-tools-line"></i> ${card.materiali.length}</span>`  : ""}
          ${card.squadra
            ? (dichiarati(card.squadra) === 0
                ? html`<span class="has-text-danger">nessuna consistenza</span>`
                : "")
            : (totalCount === 0 ? html`<span class="has-text-danger">vuoto</span>` : "")}
        </div>

        <!-- detail (expanded) -->
        ${expanded ? html`<div style="overflow-x:auto">${renderCardDetail(card)}</div>` : ""}

        <!-- actions -->
        <div class="buttons mt-2" style="gap:4px">
          <button
            class="button is-small is-info is-light"
            title="Cambia servizio"
            @click=${e => { e.stopPropagation(); openServiceChangeModal(card); }}
          ><span class="icon"><i class="ri-swap-line"></i></span></button>
          ${card.squadra ? "" : html`
            <button
              class="button is-small is-warning is-light"
              title="Cambia squadra"
              @click=${e => { e.stopPropagation(); openSquadraModal(card); }}
            ><span class="icon"><i class="ri-team-line"></i></span></button>
          `}
        </div>
      </div>
    `;
  }

  // ---- modal rendering ----------------------------------------------------

  function renderModal() {
    if (!modal) return "";

    // --- cambio servizio singola risorsa ---
    if (modal.type === "cambio-risorsa") {
      const { card, category, resource } = modal;

      const label = category === "volontari"
        ? `${norm(resource.cognome)} ${norm(resource.nome)}`
        : category === "mezzi"
          ? vehicleName(resource) || "—"
          : norm(resource["id-materiale"]) || norm(resource["codice-inventario"]) || "—";

      const selectableServices = [
        WAITING,
        ...activeServices.filter(s => s !== WAITING && s !== card.service),
        ...availableServices
      ].filter(s => s !== card.service);

      const canConfirm = !modal.busy && !!modal.newService;

      return html`
        <div class="modal is-active">
          <div class="modal-background" @click=${closeModal}></div>
          <div class="modal-card">
            <header class="modal-card-head">
              <p class="modal-card-title">Cambia servizio — ${label}</p>
              <button class="delete" ?disabled=${modal.busy} @click=${closeModal}></button>
            </header>
            <section class="modal-card-body">
              <p class="is-size-7 has-text-grey mb-3">
                Da: <strong>${card.service}</strong>
              </p>
              <div class="field">
                <label class="label is-small">Nuovo servizio</label>
                <div class="control">
                  <div class="select is-fullwidth">
                    <select ?disabled=${modal.busy}
                      @change=${e => { modal.newService = e.target.value; rerender(); }}
                    >
                      <option value="">— seleziona —</option>
                      ${selectableServices.map(s => html`<option value="${s}">${s}</option>`)}
                    </select>
                  </div>
                </div>
              </div>
              ${modal.error ? html`
                <article class="message is-danger is-small mt-2">
                  <div class="message-body is-size-7">${normalizeError(modal.error)}</div>
                </article>
              ` : ""}
            </section>
            <footer class="modal-card-foot" style="gap:8px">
              <button class="button is-info" ?disabled=${!canConfirm} @click=${confirmResourceServiceChange}>
                ${modal.busy ? "Salvataggio…" : "Conferma"}
              </button>
              <button class="button" ?disabled=${modal.busy} @click=${closeModal}>Annulla</button>
            </footer>
          </div>
        </div>
      `;
    }

    // --- cambio squadra ---
    if (modal.type === "cambio-squadra") {
      const { card } = modal;
      const hasVol = card.volontari.length > 0;
      const hasMez = card.mezzi.length     > 0;
      const hasMat = card.materiali.length > 0;
      const canConfirm = !modal.busy && modal.newSquadra && modal.selectedTypes.size > 0;

      function toggleTypeS(type, checked) {
        checked ? modal.selectedTypes.add(type) : modal.selectedTypes.delete(type);
        rerender();
      }

      return html`
        <div class="modal is-active">
          <div class="modal-background" @click=${closeModal}></div>
          <div class="modal-card">
            <header class="modal-card-head">
              <p class="modal-card-title">Cambia squadra — ${card.groupValue}</p>
              <button class="delete" ?disabled=${modal.busy} @click=${closeModal}></button>
            </header>
            <section class="modal-card-body">
              <p class="is-size-7 has-text-grey mb-3">Servizio: <strong>${card.service}</strong></p>

              <div class="field">
                <label class="label is-small">Nuova squadra</label>
                <div class="control">
                  <input
                    class="input"
                    type="text"
                    list="gor-squadre-list"
                    placeholder="Seleziona o digita una nuova squadra…"
                    .value=${modal.newSquadra}
                    ?disabled=${modal.busy}
                    @input=${e => { modal.newSquadra = e.target.value.trim(); rerender(); }}
                  />
                  <datalist id="gor-squadre-list">
                    ${distinctSquadre.map(s => html`<option value="${s}"></option>`)}
                  </datalist>
                </div>
                ${distinctSquadre.length === 0 ? html`
                  <p class="help has-text-grey">Nessuna squadra esistente — digita il nome della nuova squadra.</p>
                ` : ""}
              </div>

              <div class="field">
                <label class="label is-small">Tipi di risorsa da spostare</label>
                <div class="control">
                  ${hasVol ? html`
                    <label class="checkbox is-block mb-1">
                      <input type="checkbox"
                        ?checked=${modal.selectedTypes.has("volontari")}
                        ?disabled=${modal.busy}
                        @change=${e => toggleTypeS("volontari", e.target.checked)}
                      />
                      &nbsp;<i class="ri-user-line"></i> Volontari (${card.volontari.length})
                    </label>
                  ` : ""}
                  ${hasMez ? html`
                    <label class="checkbox is-block mb-1">
                      <input type="checkbox"
                        ?checked=${modal.selectedTypes.has("mezzi")}
                        ?disabled=${modal.busy}
                        @change=${e => toggleTypeS("mezzi", e.target.checked)}
                      />
                      &nbsp;<i class="ri-truck-line"></i> Mezzi (${card.mezzi.length})
                    </label>
                  ` : ""}
                  ${hasMat ? html`
                    <label class="checkbox is-block mb-1">
                      <input type="checkbox"
                        ?checked=${modal.selectedTypes.has("materiali")}
                        ?disabled=${modal.busy}
                        @change=${e => toggleTypeS("materiali", e.target.checked)}
                      />
                      &nbsp;<i class="ri-tools-line"></i> Materiali (${card.materiali.length})
                    </label>
                  ` : ""}
                </div>
              </div>

              ${modal.selectedTypes.size === 0 ? html`
                <p class="help is-danger">Seleziona almeno un tipo di risorsa.</p>
              ` : ""}

              ${modal.error ? html`
                <article class="message is-danger is-small mt-2">
                  <div class="message-body is-size-7">${normalizeError(modal.error)}</div>
                </article>
              ` : ""}
            </section>
            <footer class="modal-card-foot" style="gap:8px">
              <button class="button is-warning" ?disabled=${!canConfirm} @click=${confirmSquadraChange}>
                ${modal.busy ? "Salvataggio…" : "Conferma"}
              </button>
              <button class="button" ?disabled=${modal.busy} @click=${closeModal}>Annulla</button>
            </footer>
          </div>
        </div>
      `;
    }

    // --- cambio servizio ---
    const { card } = modal;

    const selectableServices = [
      WAITING,
      ...activeServices.filter(s => s !== WAITING && s !== card.service),
      ...availableServices
    ].filter(s => s !== card.service);

    const hasVol = card.volontari.length > 0;
    const hasMez = card.mezzi.length     > 0;
    const hasMat = card.materiali.length > 0;

    const canConfirm = !modal.busy
      && modal.newService
      && (card.squadra || modal.selectedTypes.size > 0);

    function toggleType(type, checked) {
      checked
        ? modal.selectedTypes.add(type)
        : modal.selectedTypes.delete(type);
      rerender();
    }

    return html`
      <div class="modal is-active">
        <div class="modal-background" @click=${closeModal}></div>
        <div class="modal-card">
          <header class="modal-card-head">
            <p class="modal-card-title">Cambia servizio — ${card.groupValue}</p>
            <button class="delete" ?disabled=${modal.busy} @click=${closeModal}></button>
          </header>
          <section class="modal-card-body">
            <p class="is-size-7 has-text-grey mb-3">
              Da: <strong>${card.service}</strong>
            </p>

            <div class="field">
              <label class="label is-small">Nuovo servizio</label>
              <div class="control">
                <div class="select is-fullwidth">
                  <select
                    ?disabled=${modal.busy}
                    @change=${e => { modal.newService = e.target.value; rerender(); }}
                  >
                    <option value="">— seleziona —</option>
                    ${selectableServices.map(s => html`
                      <option value="${s}">${s}</option>
                    `)}
                  </select>
                </div>
              </div>
            </div>

            <div class="field" style=${card.squadra ? "display:none" : ""}>
              <label class="label is-small">Tipi di risorsa da spostare</label>
              <div class="control">
                ${hasVol ? html`
                  <label class="checkbox is-block mb-1">
                    <input
                      type="checkbox"
                      ?checked=${modal.selectedTypes.has("volontari")}
                      ?disabled=${modal.busy}
                      @change=${e => toggleType("volontari", e.target.checked)}
                    />
                    &nbsp;<i class="ri-user-line"></i> Volontari (${card.volontari.length})
                  </label>
                ` : ""}
                ${hasMez ? html`
                  <label class="checkbox is-block mb-1">
                    <input
                      type="checkbox"
                      ?checked=${modal.selectedTypes.has("mezzi")}
                      ?disabled=${modal.busy}
                      @change=${e => toggleType("mezzi", e.target.checked)}
                    />
                    &nbsp;<i class="ri-truck-line"></i> Mezzi (${card.mezzi.length})
                  </label>
                ` : ""}
                ${hasMat ? html`
                  <label class="checkbox is-block mb-1">
                    <input
                      type="checkbox"
                      ?checked=${modal.selectedTypes.has("materiali")}
                      ?disabled=${modal.busy}
                      @change=${e => toggleType("materiali", e.target.checked)}
                    />
                    &nbsp;<i class="ri-tools-line"></i> Materiali (${card.materiali.length})
                  </label>
                ` : ""}
              </div>
            </div>

            ${!card.squadra && modal.selectedTypes.size === 0 ? html`
              <p class="help is-danger">Seleziona almeno un tipo di risorsa.</p>
            ` : ""}

            ${modal.error ? html`
              <article class="message is-danger is-small mt-2">
                <div class="message-body is-size-7">${normalizeError(modal.error)}</div>
              </article>
            ` : ""}
          </section>
          <footer class="modal-card-foot" style="gap:8px">
            <button
              class="button is-info"
              ?disabled=${!canConfirm}
              @click=${confirmServiceChange}
            >
              ${modal.busy ? "Salvataggio…" : "Conferma"}
            </button>
            <button class="button" ?disabled=${modal.busy} @click=${closeModal}>Annulla</button>
          </footer>
        </div>
      </div>
    `;
  }

  // ---- main view ----------------------------------------------------------

  function view() {

    if (loading) {
      return html`
        <section class="section">
          <div class="container has-text-centered">
            <p class="has-text-grey mb-2">Caricamento risorse…</p>
            <progress class="progress" style="max-width:400px;margin:0 auto"></progress>
          </div>
        </section>
      `;
    }

    if (error) {
      return html`
        <section class="section">
          <div class="container">
            <article class="message ${isSessionError(error) ? "is-warning" : "is-danger"}">
              <div class="message-header"><p>Errore caricamento</p></div>
              <div class="message-body">
                <p>${normalizeError(error)}</p>
                <div class="buttons mt-3">
                  ${isSessionError(error)
                    ? html`<a class="button is-primary" href="cf_logout.php">Esci e rientra</a>`
                    : ""}
                  <button class="button is-light" @click=${load}>🔄 Riprova</button>
                </div>
              </div>
            </article>
          </div>
        </section>
      `;
    }

    const visibleCards = search
      ? cards.filter(c => cardMatchesSearch(c, search))
      : cards;

    const totalResources = allVolontari.length + allMezzi.length + allMateriali.length;
    const nV = allVolontari.length, nM = allMezzi.length, nMat = allMateriali.length;

    // In the declared-squads view the board shows squads, not resources, so the
    // counter has to add up what the squads DECLARE - otherwise it reads 0 on an
    // event with no registered resources, which is exactly when squads are used.
    // `attrezzature` is free text and not a count (specs/team-manager/design.md),
    // so there is no third number to sum: that slot shows how many squads there
    // are. Like the resource counter, this totals everything loaded; the active
    // filter is reported by its own bar below.
    const squadreMode = vista !== "risorse";
    const squadreInCampo = allSquadreDich.filter(sq => norm(sq.servizio) !== USCITA);
    const totSquadre = squadreInCampo.reduce(
      (a, sq) => ({
        v: a.v + nInt(sq["n-volontari"]),
        m: a.m + nInt(sq["n-mezzi"]),
      }),
      { v: 0, m: 0 }
    );

    return html`
      <style>
        .gor-available-bar {
          display: flex;
          flex-wrap: wrap;
          align-items: center;
          gap: 6px;
          padding: 2px 1.5rem 10px;
          min-height: 32px;
        }
        .gor-available-bar-label {
          font-size: 0.72rem;
          font-weight: 700;
          color: #888;
          white-space: nowrap;
        }
        .gor-active-chip {
          padding: 3px 10px;
          border-radius: 4px;
          background: #e8f4fd;
          border: 1px solid #b5d9f5;
          font-size: 0.72rem;
          font-weight: 600;
          color: #2276ac;
          white-space: nowrap;
        }
        .gor-available-toggle {
          display: inline-flex;
          align-items: center;
          gap: 4px;
          padding: 3px 8px;
          border-radius: 4px;
          background: #f0f0f0;
          border: 1px solid #ccc;
          font-size: 0.72rem;
          font-weight: 700;
          color: #666;
          cursor: pointer;
          white-space: nowrap;
          user-select: none;
        }
        .gor-available-toggle:hover {
          background: #e8e8e8;
          border-color: #aaa;
        }
        .gor-available-chip {
          padding: 3px 10px;
          border-radius: 4px;
          background: #fff8e1;
          border: 1px solid #ffe082;
          font-size: 0.72rem;
          font-weight: 600;
          color: #888;
          cursor: default;
          transition: background 0.1s, border-color 0.1s;
          white-space: nowrap;
        }
        .gor-available-chip.is-drop-target,
        .gor-active-chip.is-drop-target {
          background: #dceeff;
          border-color: #3273dc;
          outline: 2px dashed #3273dc;
          color: #3273dc;
        }
        .gor-kanban-wrap {
          position: relative;
        }
        .gor-kanban-wrap::after {
          content: "▶▶";
          position: absolute;
          top: 50%; right: 6px;
          transform: translateY(-50%);
          font-size: 0.7rem;
          color: #888;
          letter-spacing: -2px;
          pointer-events: none;
          opacity: 0;
          transition: opacity 0.2s;
          z-index: 1;
        }
        .gor-kanban-wrap::before {
          content: "";
          position: absolute;
          top: 0; right: 0; bottom: 16px;
          width: 100px;
          background: linear-gradient(to left, rgba(255,255,255,1) 20%, transparent);
          pointer-events: none;
          opacity: 0;
          transition: opacity 0.2s;
          z-index: 1;
        }
        .gor-kanban-wrap.has-more::after,
        .gor-kanban-wrap.has-more::before {
          opacity: 1;
        }
        .gor-kanban {
          display: flex;
          gap: 12px;
          padding: 0 1.5rem 1.5rem;
          align-items: flex-start;
          overflow-x: auto;
        }
        .gor-kanban-spacer {
          flex-shrink: 0;
          width: 108px;
        }
        .gor-column {
          min-width: 270px;
          width: 270px;
          flex-shrink: 0;
          background: #f5f5f5;
          border-radius: 8px;
          padding: 10px;
        }
        .gor-column.is-drop-target {
          background: #dceeff;
          outline: 2px dashed #3273dc;
        }
        .gor-col-header {
          display: flex;
          justify-content: space-between;
          align-items: center;
          font-size: 0.8rem;
          font-weight: 700;
          margin-bottom: 8px;
          padding-bottom: 6px;
          border-bottom: 2px solid #dbdbdb;
          gap: 6px;
        }
        .gor-col-header span:first-child {
          flex: 1;
          word-break: break-word;
        }
      </style>

      <div class="box spa-title-box" style="padding:0;overflow:hidden">

      ${notice ? html`
        <div class="notification is-warning is-light is-size-7" style="margin:0;border-radius:0">
          <button class="delete" @click=${() => { notice = null; rerender(); }}></button>
          ${notice}
        </div>
      ` : ""}

      <!-- Toolbar -->
      <div style="background:#f8f9fa;border-bottom:1px solid #e8e8e8">
      <!-- Riga 1: filtri -->
      <div style="display:flex;align-items:center;flex-wrap:wrap;gap:10px;padding:10px 1.25rem 8px">
        <!-- Cerca -->
        <div class="field has-addons mb-0" style="flex:1;min-width:180px;max-width:300px">
          <div class="control is-expanded">
            <input
              class="input is-small"
              type="text"
              placeholder="Cerca gruppo, risorsa, servizio…"
              .value=${search}
              @input=${e => { search = e.target.value; rerender(); }}
            />
          </div>
          ${search ? html`
            <div class="control">
              <button class="button is-small" @click=${() => { search = ""; rerender(); }}>✕</button>
            </div>
          ` : ""}
        </div>

        <!-- Cosa si guarda -->
        <div style="display:flex;align-items:center;gap:6px">
          <span class="is-size-7 has-text-grey" style="white-space:nowrap">Mostra:</span>
          <div class="field has-addons mb-0">
            <p class="control">
              <button
                class="button is-small ${vista === "risorse" ? "is-info" : ""}"
                @click=${() => { vista = "risorse"; rebuildDerived(); rerender(); }}
              >Risorse registrate</button>
            </p>
            <p class="control">
              <button
                class="button is-small ${vista === "squadre-dichiarate" ? "is-info" : ""}"
                @click=${() => { vista = "squadre-dichiarate"; rebuildDerived(); rerender(); }}
              >Squadre dichiarate</button>
            </p>
            <p class="control">
              <button
                class="button is-small ${vista === "disponibilita" ? "is-info" : ""}"
                @click=${() => { vista = "disponibilita"; rebuildDerived(); rerender(); }}
              >Disponibilità nel tempo</button>
            </p>
          </div>
        </div>

        <!-- Come e' raggruppato: solo per le risorse registrate -->
        <div style=${`display:${vista === "risorse" ? "flex" : "none"};align-items:center;gap:6px`}>
          <span class="is-size-7 has-text-grey" style="white-space:nowrap">Raggruppa:</span>
          <div class="field has-addons mb-0">
            <p class="control">
              <button
                class="button is-small ${groupBy === "organizzazione" ? "is-info" : ""}"
                @click=${() => { groupBy = "organizzazione"; rebuildDerived(); rerender(); }}
              >Organizzazione</button>
            </p>
            <p class="control">
              <button
                class="button is-small ${groupBy === "squadra" ? "is-info" : ""}"
                @click=${() => { groupBy = "squadra"; rebuildDerived(); rerender(); }}
              >Squadra</button>
            </p>
          </div>
        </div>

        <!-- Filtro provincia -->
        ${distinctProvince.length > 1 ? html`
          <div class="select is-small">
            <select @change=${e => { filterProvincia = e.target.value; rebuildDerived(); rerender(); }}>
              <option value="">Tutte le province</option>
              ${distinctProvince.map(p => html`
                <option value="${p}" ?selected=${filterProvincia === p}>${p}</option>
              `)}
            </select>
          </div>
        ` : ""}

        <!-- Filtro organizzazione -->
        ${distinctOrgs.length > 1 ? html`
          <div class="select is-small">
            <select @change=${e => { filterOrg = e.target.value; rebuildDerived(); rerender(); }}>
              <option value="">Tutte le organizzazioni</option>
              ${distinctOrgs.map(o => html`
                <option value="${o}" ?selected=${filterOrg === o}>${o}</option>
              `)}
            </select>
          </div>
        ` : ""}

      </div><!-- /riga 1 -->

      <!-- Riga 2: contatori + navigazione + aggiorna -->
      <div style="display:flex;align-items:center;gap:8px;padding:6px 1.25rem 10px">
        <!-- Contatore risorse -->
        <span class="tag is-info is-light" style="white-space:nowrap;gap:6px;display:inline-flex;align-items:center">
          ${squadreMode
            ? html`
                <span title="Squadre dichiarate, uscite escluse"><i class="ri-group-line"></i> ${squadreInCampo.length}</span>
                <span style="opacity:.4">·</span>
                <span title="Volontari dichiarati"><i class="ri-user-line"></i> ${totSquadre.v}</span>
                <span style="opacity:.4">·</span>
                <span title="Mezzi dichiarati"><i class="ri-truck-line"></i> ${totSquadre.m}</span>
              `
            : html`
                <span title="Volontari"><i class="ri-user-line"></i> ${nV}</span>
                <span style="opacity:.4">·</span>
                <span title="Mezzi"><i class="ri-truck-line"></i> ${nM}</span>
                <span style="opacity:.4">·</span>
                <span title="Materiali"><i class="ri-tools-line"></i> ${nMat}</span>
              `}
        </span>

        <div style="flex:1"></div>

        <!-- Navigazione colonne kanban -->
        ${vista === "disponibilita" ? "" : html`
        <button class="button is-small is-light" id="gor-scroll-left"
          @click=${() => kanbanScrollBy(-300)}>
          <i class="ri-arrow-left-s-line"></i>
        </button>
        <span class="tag is-info is-light" id="gor-scroll-badge"
          style="cursor:pointer" @click=${() => kanbanScrollBy(300)}>
        </span>
        <button class="button is-small is-light" id="gor-scroll-right"
          @click=${() => kanbanScrollBy(300)}>
          <i class="ri-arrow-right-s-line"></i>
        </button>`}

        <!-- Aggiorna -->
        <button class="button is-small is-light" @click=${load} style="white-space:nowrap">
          🔄 Aggiorna
        </button>
      </div><!-- /riga 2 -->
      </div><!-- /toolbar -->

      <!-- Banner filtro attivo -->
      ${(filterOrg || filterProvincia) ? html`
        <div style="
          background:#fff8e1;
          border-bottom:1px solid #ffe082;
          padding:6px 1.25rem;
          display:flex;
          align-items:center;
          gap:8px;
          font-size:0.8rem;
        ">
          <i class="ri-filter-line" style="color:#f59e0b"></i>
          <span>
            Filtro attivo:
            ${filterProvincia ? html`<strong>${filterProvincia}</strong>` : ""}
            ${filterProvincia && filterOrg ? " · " : ""}
            ${filterOrg ? html`<strong>${filterOrg}</strong>` : ""}
            ${vista === "disponibilita"
              ? html`— stai vedendo ${squadreForTimeline().length} di ${squadreInCampo.length} squadre`
              : html`— stai vedendo ${cards.reduce((n, c) => n + c.volontari.length + c.mezzi.length + c.materiali.length, 0)}
            di ${totalResources}
            (<i class="ri-user-line"></i> ${nV} · <i class="ri-truck-line"></i> ${nM} · <i class="ri-tools-line"></i> ${nMat}) risorse attive`}
          </span>
          <button class="delete is-small" title="Rimuovi filtri"
            @click=${() => { filterOrg = ""; filterProvincia = ""; rebuildDerived(); rerender(); }}
          ></button>
        </div>
      ` : ""}

      ${vista === "disponibilita"
        ? timeline.template({ squadre: squadreForTimeline() })
        : html`
      <!-- Barra servizi -->
      <div class="gor-available-bar">
        <span class="gor-available-bar-label">Servizi:</span>

        <!-- Assegnati (sempre visibili, drop target durante drag) -->
        ${activeServices.map(s => html`
          <div
            class="gor-active-chip ${dropTarget === s ? "is-drop-target" : ""}"
            @dragover=${e => { e.preventDefault(); if (dropTarget !== s) { dropTarget = s; rerender(); } }}
            @dragleave=${e => { if (!e.currentTarget.contains(e.relatedTarget) && dropTarget === s) { dropTarget = null; rerender(); } }}
            @drop=${e => onDrop(e, s)}
          >${s}</div>
        `)}

        <!-- Non assegnati: sempre visibili durante drag, altrimenti dietro toggle -->
        ${availableServices.length > 0 ? html`
          ${!dragPayload ? html`
            <span
              class="gor-available-toggle"
              @click=${() => { showAvailable = !showAvailable; rerender(); }}
              title="${showAvailable ? "Nascondi servizi non assegnati" : "Mostra servizi non assegnati"}"
            >+${availableServices.length} ${showAvailable ? "▲" : "▼"}</span>
          ` : ""}
          ${(showAvailable || dragPayload) ? availableServices.map(s => html`
            <div
              class="gor-available-chip ${dropTarget === s ? "is-drop-target" : ""}"
              @dragover=${e => { e.preventDefault(); if (dropTarget !== s) { dropTarget = s; rerender(); } }}
              @dragleave=${e => { if (!e.currentTarget.contains(e.relatedTarget) && dropTarget === s) { dropTarget = null; rerender(); } }}
              @drop=${e => onDrop(e, s)}
            >${s}</div>
          `) : ""}
        ` : ""}
      </div>

      <!-- Kanban (scroll orizzontale) -->
      <div class="gor-kanban-wrap">
      <div class="gor-kanban">
        ${activeServices.map(service => {
          const colCards  = visibleCards.filter(c => c.service === service);
          const isTarget  = dropTarget === service;
          const isWaiting = service === WAITING;

          // A declared-squad card holds no registered resources, so its numbers
          // are the DECLARED counts (same rule as the toolbar counter). `attrezzature`
          // is free text, not a count, so there is no materials subtotal for squads.
          const colV   = colCards.reduce((s, c) => s + (c.squadra ? nInt(c.squadra["n-volontari"]) : c.volontari.length), 0);
          const colM   = colCards.reduce((s, c) => s + (c.squadra ? nInt(c.squadra["n-mezzi"]) : c.mezzi.length), 0);
          const colMat = colCards.reduce((s, c) => s + (c.squadra ? 0 : c.materiali.length), 0);

          return html`
            <div
              class="gor-column ${isTarget ? "is-drop-target" : ""}"
              @dragover=${e => onDragOver(e, service)}
              @dragleave=${e => onDragLeave(e, service)}
              @drop=${e => onDrop(e, service)}
            >
              <div class="gor-col-header">
                <span title="${service}">${isWaiting ? "⏳" : "📋"} ${service}</span>
                <span class="tag is-light is-small" style="flex-shrink:0;gap:4px"><i class="ri-team-line"></i> ${colCards.length}</span>
              </div>
              <div class="is-size-7 has-text-grey mb-2" style="display:flex;gap:10px;padding:0 2px">
                ${colV   > 0 ? html`<span><i class="ri-user-line"></i> ${colV}</span>`   : ""}
                ${colM   > 0 ? html`<span><i class="ri-truck-line"></i> ${colM}</span>`  : ""}
                ${colMat > 0 ? html`<span><i class="ri-tools-line"></i> ${colMat}</span>` : ""}
                ${colV + colM + colMat === 0 ? html`<span style="opacity:.5">—</span>` : ""}
              </div>
              ${colCards.length === 0
                ? html`<p class="has-text-grey is-size-7 has-text-centered py-4">—</p>`
                : colCards.map(c => renderCard(c))
              }
            </div>
          `;
        })}
        <div class="gor-kanban-spacer"></div>
      </div>
      </div><!-- /.gor-kanban-wrap -->
      `}

      </div><!-- /.box -->

      <!-- Modal -->
      ${renderModal()}
    `;
  }

  // boot
  load();
  return view();
}
