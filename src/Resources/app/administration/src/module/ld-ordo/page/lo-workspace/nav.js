/**
 * Linke Leiste des Ordo-Arbeitsplatzes (Admin-Design 3.0.0, DESIGN.md 7.18): Einträge, Zähler und Hinweise.
 * Ohne Shopware-Abhängigkeit (tests/Arbeitsplatz/nav.test.mjs); die Anmeldung in ../../index.js reicht Criteria, Rechte,
 * Register und Übersetzung herein.
 *
 * Zähler je Eintrag = alle offenen Positionen des Bereichs (Testtag A3/L1: eine Zählregel für Leiste, „Jetzt zu tun“ und Seite;
 * gleich wie die Server-Zählung der Stationen `list:ld.ordo.workspace/<bereich>` und „Alle Termine“ der Warteschlange),
 * Warnton bei Überfälligem. Alles in EINER Abfrage: ld_ordo_position mit limit 1 und Filter-Aggregationen.
 */
import { visibleAreas } from './areas.js';
import { dueFilter, isoToday } from './queue.js';

/** Ab so vielen Tagen nach der Bestellung gilt „Wartet auf Zahlung“ als zu lang (wie die 2. Zahlungserinnerung). */
export const PAYMENT_LONG_DAYS = 7;

/** Bereiche, die in der Leiste erscheinen: eigene Rechte, ohne die von Fach-Arbeitsplätzen ersetzten (A1). */
export function navAreas(areas, can, registry) {
    const own = visibleAreas(Object.keys(areas).filter((name) => can(areas[name].privilege)), registry);

    // Leitstand-Berechtigte ohne eigenen Bereich arbeiten in der Kundenservice-Sicht (wie lo-workspace allowedAreas)
    return own.length || !can('ld_ordo.viewer') ? own : ['service'];
}

/** Einträge für registerWorkspace: `{ name, label (Snippet-Schlüssel), icon }`. */
export function navEntries(names, areas) {
    return names.map((name) => ({ name, label: `ld-ordo.workspace.areas.${name}.tab`, icon: areas[name].icon }));
}

/** Tag `days` Tage vor `today` als YYYY-MM-DD 00:00 (Grenze für „zu lange“). */
export function daysBefore(today, days) {
    const date = new Date(today.getFullYear(), today.getMonth(), today.getDate() - days);

    return `${isoToday(date)} 00:00:00`;
}

/**
 * Criteria (limit 1, nur Aggregationen): je Bereich `<name>-open` (alle offenen) und `<name>-overdue`, dazu `all-open`/`all-overdue`
 * über alle Bereiche (Summe ohne Doppelte, Leitstand überschneidet sich mit den anderen) und `payment-long`.
 */
export function navCriteria(Criteria, names, areas, today, { paymentDays = PAYMENT_LONG_DAYS } = {}) {
    const criteria = new Criteria(1, 1);
    const overdue = () => dueFilter(Criteria, isoToday(today), { undated: false });
    const add = (key, filters) => criteria.addAggregation(Criteria.filter(`f-${key}`, filters, Criteria.count(key, 'ld_ordo_position.id')));
    const all = () => (names.length === 1 ? inArea(Criteria, names[0], areas) : Criteria.multi('OR', names.map((name) => inArea(Criteria, name, areas))));

    names.forEach((name) => {
        add(`${name}-open`, [inArea(Criteria, name, areas)]);
        add(`${name}-overdue`, [inArea(Criteria, name, areas), overdue()]);
    });
    add('all-open', [all()]);
    add('all-overdue', [all(), overdue()]);
    if (names.some((name) => areas[name].states.includes('awaiting_payment'))) {
        add('payment-long', [
            Criteria.equals('stateMachineState.technicalName', 'awaiting_payment'),
            Criteria.range('ordoOrder.order.orderDateTime', { lt: daysBefore(today, paymentDays) }),
        ]);
    }

    return criteria;
}

/**
 * Filter „Position gehört in den Bereich“: Status des Bereichs; in der Produktion „Freigegeben“ nur bei interner Fertigung
 * (wie die Warteschlange, lo-workspace criteria).
 */
export function inArea(Criteria, name, areas) {
    const states = Criteria.equalsAny('stateMachineState.technicalName', areas[name].states);
    if (name !== 'production') {
        return states;
    }

    return Criteria.multi('AND', [states, Criteria.multi('OR', [
        Criteria.not('AND', [Criteria.equals('stateMachineState.technicalName', 'released')]),
        Criteria.equals('target', 'internal'),
    ])]);
}

/** Leiste und Hinweise aller offenen Rahmen neu laden (nach einer Aktion, die Zähler ändert; DESIGN.md 7.18). */
export function refreshWorkspaces() {
    globalThis.window?.ldAdminWorkspaces?.refresh?.();
}

/** Zahl einer Count-Aggregation aus dem Suchergebnis (fehlend = 0). */
function countOf(aggregations, key) {
    return Number(aggregations?.[key]?.count ?? 0);
}

/** Ergebnis → `{ entries: { <name>: { count, warn } }, total: { count, warn }, overdue, paymentLong }`. */
export function navSummary(aggregations, names) {
    const entries = Object.fromEntries(names.map((name) => [name, {
        count: countOf(aggregations, `${name}-open`),
        warn: countOf(aggregations, `${name}-overdue`) > 0,
    }]));
    const overdue = countOf(aggregations, 'all-overdue');

    return {
        entries,
        total: { count: countOf(aggregations, 'all-open'), warn: overdue > 0 },
        overdue,
        paymentLong: countOf(aggregations, 'payment-long'),
    };
}

/**
 * Hinweise für Streifen und Glocke. Texte ohne Zahlen, damit der ausgeblendete Streifen nicht bei jeder neuen Position
 * zurückkommt (DESIGN.md 7.18); die Zahl steht am Eintrag. `tc` übersetzt, `to(area)` liefert das Sprungziel.
 */
export function navNotices(summary, { names, newComplaints = 0, tc, to, complaintsTo = null }) {
    const notices = [];
    const first = (wanted) => wanted.find((name) => names.includes(name)) || names[0] || null;

    if (summary.overdue > 0) {
        notices.push({ key: 'ordo.overdue', level: 'warn', text: tc('ld-ordo.workspace.notices.overdue'), to: to(first(['chef', 'service'])) });
    }
    if (newComplaints > 0) {
        notices.push({ key: 'ordo.complaints.new', level: 'warn', text: tc('ld-ordo.workspace.notices.complaints'), ...(complaintsTo ? { to: complaintsTo } : {}) });
    }
    if (summary.paymentLong > 0) {
        notices.push({ key: 'ordo.payment.long', level: 'info', text: tc('ld-ordo.workspace.notices.paymentLong'), to: to(first(['service', 'chef'])) });
    }

    return notices;
}
