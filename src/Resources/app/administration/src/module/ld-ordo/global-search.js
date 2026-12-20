/**
 * Übergabe an die Suche für alles (W1, Vertrag 1.41): Listen mit eigenem Filterfeld (Station, Angebote, Anfragen, Retouren)
 * geben einen Begriff an den Ordo-Arbeitsplatz weiter (`#/ordo/<bereich>?term=…`), der dort wie eine Eingabe in der Leiste sucht.
 * Reine Funktionen bis auf `globalSearchRoute` (Shopware-ACL), geprüft mit tests/Arbeitsplatz/global-search.test.mjs.
 */
import { AREAS } from './constants.js';

/** Laufzettel-/Auftragsblatt-Code `LD:<Nr>[:<Pos>]` (auch „Ö“ statt „:“, US-Scanner an deutscher Tastatur). */
export function isRunSheetCode(term) {
    return /^\s*LD\s*[:Ö]\s*[^:Ö\s]/i.test(String(term ?? ''));
}

/** Erster Bereich, den der Benutzer sehen darf (sonst Kundenservice). */
export function firstArea(can) {
    return Object.keys(AREAS).find((name) => can(AREAS[name].privilege)) || 'service';
}

export function globalSearchRoute(term, can = (privilege) => Shopware.Service('acl').can(privilege)) {
    return { name: 'ld.ordo.workspace', params: { area: firstArea(can) }, query: { term: String(term ?? '').trim() } };
}
