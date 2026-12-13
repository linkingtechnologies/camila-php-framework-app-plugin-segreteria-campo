// app-pre-accreditations-summary.js — Riepilogo preaccreditamenti
//
// Entry point only. The shared bootstrap lives in app-boot.js and is imported
// dynamically with the version in the query string: a static import carries
// none, so the browser could keep serving an old app-boot.js.
const VERSION = window.APP_CONFIG?.version || Date.now();

import(`./app-boot.js?v=${VERSION}`).then(({ mountSpa }) =>
  mountSpa({ view: "pre-accreditations-summary", exportName: "PreAccreditationsSummary" })
);
