/**
 * Regeln der Warteschlange im Vollbild-Arbeitsplatz (umg-30-6 a, O1 und O2), ohne Shopware-Abhängigkeit,
 * damit sie sich mit `node --test` prüfen lassen (tests/Arbeitsplatz/queue.test.mjs).
 */
import { localDay } from '../../component/lo-complaint-file/complaint.js';
import { MOVE_PREFIX } from '../../constants.js';

const DAY = 24 * 60 * 60 * 1000;

/** Reihenfolge der Aktionen in der Sammelleiste: Abschließen zuerst, Anhalten und Stornieren zuletzt. */
const LAST_ACTIONS = ['hold', 'cancel'];

/**
 * Liefertermin einer Position als „JJJJ-MM-TT“: `ldDeliveryDate` der Bestellposition, sonst `ld_delivery_date` der
 * Bestellung (gleiche Quelle wie lo-complaint-action-modal und Opus); null ohne Termin.
 */
export function dueDay(position) {
    return localDay(position?.orderLineItem?.payload?.ldDeliveryDate)
        || localDay(position?.ordoOrder?.order?.customFields?.ld_delivery_date)
        || null;
}

export function isoToday(today) {
    const pad = (number) => String(number).padStart(2, '0');
    return `${today.getFullYear()}-${pad(today.getMonth() + 1)}-${pad(today.getDate())}`;
}

/**
 * Dringlichkeit eines Termins gegenüber `today` (Ortszeit): `overdue` (vor heute), `today`, `tomorrow`, `later` oder
 * `none` (ohne Termin); `days` = Tage bis zum Termin, negativ wenn überfällig.
 */
export function urgency(day, today = new Date()) {
    if (!day) {
        return { kind: 'none', days: null };
    }
    const noon = (iso) => new Date(`${iso}T12:00:00`).getTime();
    const days = Math.round((noon(day) - noon(isoToday(today))) / DAY);
    if (days < 0) {
        return { kind: 'overdue', days };
    }
    if (days === 0) {
        return { kind: 'today', days };
    }
    return { kind: days === 1 ? 'tomorrow' : 'later', days };
}

/**
 * Positionen nach Dringlichkeit: zuerst überfällige (älteste Termine zuerst), dann nach Termin, zuletzt die ohne Termin.
 * Gleicher Termin behält die Reihenfolge der Lieferung (älteste Bestellung zuerst). Gibt eine neue Liste zurück.
 */
export function sortByUrgency(positions, today = new Date()) {
    const rank = { overdue: 0, today: 1, tomorrow: 1, later: 1, none: 2 };
    return positions
        .map((position, index) => {
            const day = dueDay(position);
            return { position, index, day, rank: rank[urgency(day, today).kind] };
        })
        .sort((a, b) => a.rank - b.rank
            || (a.day && b.day ? a.day.localeCompare(b.day) : 0)
            || a.index - b.index)
        .map((entry) => entry.position);
}

/** Braucht der Wechsel einen Grund? (Server: 400 ohne Grund bei `hold` und `move_…`.) */
export function reasonRequired(action) {
    return action === 'hold' || String(action || '').startsWith(MOVE_PREFIX);
}

/**
 * Aktionen, die alle ausgewählten Positionen gemeinsam haben. `transitionsById` = { id: [{ action, to }] } aus
 * GET …/position/{id}/transitions; `allow(position, action)` filtert je Position (z. B. „In Produktion geben“ nur bei
 * interner Fertigung, wie der Knopf der Zeile). Ergebnis: `actions` (ohne Weiterleiten, sortiert nach `complete`,
 * dann wie geliefert, Anhalten/Stornieren zuletzt) und `moves` (gemeinsame Ziele zum Weiterleiten, [{ action, to }]).
 */
export function commonActions(positions, transitionsById, { complete = [], allow = () => true } = {}) {
    if (!positions.length) {
        return { actions: [], moves: [] };
    }
    const sets = positions.map((position) => (transitionsById[position.id] || [])
        .filter((transition) => allow(position, transition.action)));
    const [first, ...rest] = sets;
    const shared = first.filter((transition) => rest.every((set) => set.some((other) => other.action === transition.action
        && other.to === transition.to)));
    const order = (action) => {
        if (complete.includes(action)) {
            return 0;
        }
        return LAST_ACTIONS.includes(action) ? 2 + LAST_ACTIONS.indexOf(action) : 1;
    };
    const actions = shared
        .filter((transition) => !transition.action.startsWith(MOVE_PREFIX))
        .map((transition, index) => ({ ...transition, index }))
        .sort((a, b) => order(a.action) - order(b.action) || a.index - b.index)
        .map(({ action, to }) => ({ action, to }));
    const moves = shared.filter((transition) => transition.action.startsWith(MOVE_PREFIX));
    return { actions, moves };
}

/**
 * Bestätigung vor der Sammelaktion: bei Pflichtgrund, bei mehr als einer Position und beim Stornieren
 * (nicht umkehrbar). Eine einzelne Position mit einfachem Wechsel läuft ohne Dialog.
 */
export function needsConfirm(action, count) {
    return count > 1 || reasonRequired(action) || action === 'cancel';
}

/**
 * Grund einer Ablehnung für die Zusammenfassung: Text des Servers (errors[0].detail), sonst nach HTTP-Status.
 * Gibt { status, detail } zurück; `detail` null, wenn der Server keinen Text geschickt hat.
 */
export function rejection(error) {
    const response = error?.response;
    return {
        status: response?.status || null,
        detail: response?.data?.errors?.[0]?.detail || null,
    };
}

/**
 * Sammelaktion: nacheinander (nie parallel, damit Protokoll und Status-Maschine sauber bleiben) `run(position)`
 * je Position. Gibt { done: [position], rejected: [{ position, status, detail }] } zurück; `onProgress(n)` nach jeder.
 */
export async function runSequential(positions, run, onProgress = () => {}) {
    const done = [];
    const rejected = [];
    for (const position of positions) {
        try {
            // eslint-disable-next-line no-await-in-loop
            await run(position);
            done.push(position);
        } catch (error) {
            rejected.push({ position, ...rejection(error) });
        }
        onProgress(done.length + rejected.length);
    }
    return { done, rejected };
}

/**
 * Standardfilter „Heute fällig“ (B4): Grenze „vor morgen“ als „JJJJ-MM-TT“ (Ortszeit). Fällig ist eine Position, deren
 * Termin kleiner als diese Grenze ist; Werte mit Uhrzeit („2026-12-12T…“) vergleichen dabei richtig als Text.
 */
export function dueLimit(today = new Date()) {
    const tomorrow = new Date(today.getFullYear(), today.getMonth(), today.getDate() + 1, 12);

    return isoToday(tomorrow);
}

const DUE_ITEM = 'orderLineItem.payload.ldDeliveryDate';
const DUE_ORDER = 'ordoOrder.order.customFields.ld_delivery_date';

/**
 * DAL-Filter „Termin vor `limit`“ (B4) mit derselben Quelle wie dueDay(): Termin der Position, ohne ihn der Bestellung.
 * `undated` nimmt Positionen ganz ohne Termin dazu („Heute fällig“), ohne sie bleibt nur Überfälliges bzw. Fälliges.
 * `Criteria` = Shopware.Data.Criteria (hereingereicht, damit die Regel ohne Shopware prüfbar bleibt).
 */
export function dueFilter(Criteria, limit, { undated = true } = {}) {
    const orderDue = Criteria.range(DUE_ORDER, { lt: limit });
    return Criteria.multi('OR', [
        Criteria.range(DUE_ITEM, { lt: limit }),
        Criteria.multi('AND', [
            Criteria.equals(DUE_ITEM, null),
            undated ? Criteria.multi('OR', [orderDue, Criteria.equals(DUE_ORDER, null)]) : orderDue,
        ]),
    ]);
}

/**
 * Standard der Fälligkeit je Bereich (B4, G-7 Gesamttest 21.12.): Die Warteschlange öffnet mit „Heute fällig“; in der
 * Versandvorbereitung („shipping“) mit „Alle Termine“, denn versandbereite Ware soll nicht hinter dem Filter verschwinden
 * (Fall: Liefertermin in 17 Tagen, Zähler 1, Liste leer).
 */
export function defaultDueFilter(area) {
    return area === 'shipping' ? 'all' : 'today';
}
