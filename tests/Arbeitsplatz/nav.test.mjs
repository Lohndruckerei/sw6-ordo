// Linke Leiste (Admin-Design 3.0.0, DESIGN.md 7.18): Einträge, Zähler in einer Abfrage, Hinweise.
// Aufruf (check-all.sh): TZ=Europe/Berlin node --no-warnings --test tests/Arbeitsplatz/
import test from 'node:test';
import assert from 'node:assert/strict';
import {
    daysBefore, inArea, navAreas, navCriteria, navEntries, navNotices, navSummary,
} from '../../src/Resources/app/administration/src/module/ld-ordo/page/lo-workspace/nav.js';

const AREAS = {
    chef: { privilege: 'ld_ordo.chef', icon: 'regular-chart-line', states: ['new', 'awaiting_payment', 'released', 'ready_to_ship'] },
    service: { privilege: 'ld_ordo.service', icon: 'regular-headset', states: ['new', 'awaiting_payment', 'released'] },
    artwork: { privilege: 'ld_ordo.artwork', icon: 'regular-file-search', states: ['artwork_check'] },
    production: { privilege: 'ld_ordo.production', icon: 'regular-cog', states: ['released', 'in_production'] },
    shipping: { privilege: 'ld_ordo.shipping', icon: 'regular-truck', states: ['ready_to_ship'] },
};
const registry = (...prefixes) => ({ workspaces: prefixes.map((privilegePrefix) => ({ privilegePrefix })) });
const can = (...keys) => (key) => keys.includes(key);

class FakeCriteria {
    constructor(page, limit) {
        this.page = page;
        this.limit = limit;
        this.aggregations = [];
    }

    addAggregation(aggregation) {
        this.aggregations.push(aggregation);
        return this;
    }

    static equalsAny(field, value) { return { type: 'equalsAny', field, value }; }
    static equals(field, value) { return { type: 'equals', field, value }; }
    static range(field, parameters) { return { type: 'range', field, parameters }; }
    static multi(operator, queries) { return { type: 'multi', operator, queries }; }
    static not(operator, queries) { return { type: 'not', operator, queries }; }
    static count(name, field) { return { type: 'count', name, field }; }
    static filter(name, filter, aggregation) { return { type: 'filter', name, filter, aggregation }; }
}

const today = new Date(2026, 11, 9, 9, 30); // Mi 09.12.2026

test('navAreas: eigene Rechte ohne ersetzte Bereiche; nur Leitstand-Ansehen → Kundenservice', () => {
    const all = can('ld_ordo.viewer', 'ld_ordo.chef', 'ld_ordo.service', 'ld_ordo.artwork', 'ld_ordo.production', 'ld_ordo.shipping');
    assert.deepEqual(navAreas(AREAS, all, registry('ld_ordo.')), ['chef', 'service', 'artwork', 'production', 'shipping']);
    assert.deepEqual(navAreas(AREAS, all, registry('ld_ordo.', 'ld_proba.', 'ld_opus.', 'ld_vectura.')), ['chef', 'service']);
    assert.deepEqual(navAreas(AREAS, can('ld_ordo.viewer'), null), ['service']);
    assert.deepEqual(navAreas(AREAS, can(), null), []);
    // Nur Versand-Recht und Vectura installiert: kein Ordo-Bereich mehr, aber Ansehen bleibt über Kundenservice
    assert.deepEqual(navAreas(AREAS, can('ld_ordo.viewer', 'ld_ordo.shipping'), registry('ld_vectura.')), ['service']);
});

test('navEntries: Snippet-Schlüssel und Icon je Bereich', () => {
    assert.deepEqual(navEntries(['chef'], AREAS), [{ name: 'chef', label: 'ld-ordo.workspace.areas.chef.tab', icon: 'regular-chart-line' }]);
});

test('navCriteria: eine Abfrage mit limit 1, je Bereich offen/überfällig, Summe und Zahlung', () => {
    const criteria = navCriteria(FakeCriteria, ['chef', 'production'], AREAS, today);
    assert.equal(criteria.limit, 1);
    const names = criteria.aggregations.map((aggregation) => aggregation.aggregation.name);
    assert.deepEqual(names, ['chef-open', 'chef-overdue', 'production-open', 'production-overdue', 'all-open', 'all-overdue', 'payment-long']);
    const all = criteria.aggregations[4].filter[0];
    assert.equal(all.operator, 'OR');
    assert.equal(all.queries.length, 2);
    const payment = criteria.aggregations[6].filter;
    assert.deepEqual(payment[1], { type: 'range', field: 'ordoOrder.order.orderDateTime', parameters: { lt: '2026-12-02 00:00:00' } });

    const withoutPayment = navCriteria(FakeCriteria, ['production'], AREAS, today);
    assert.ok(!withoutPayment.aggregations.some((aggregation) => aggregation.aggregation.name === 'payment-long'));
    // Ein Bereich: kein OR um den Bereichsfilter
    assert.equal(withoutPayment.aggregations[2].filter[0].operator, 'AND');
    // A3/L1: „offen“ ohne Fälligkeitsfilter (nur der Bereich), gleich wie die Server-Zählung der Stationen
    assert.equal(criteria.aggregations[0].filter.length, 1);
});

test('inArea: Produktion zählt „Freigegeben“ nur bei interner Fertigung', () => {
    assert.deepEqual(inArea(FakeCriteria, 'chef', AREAS), { type: 'equalsAny', field: 'stateMachineState.technicalName', value: AREAS.chef.states });
    const production = inArea(FakeCriteria, 'production', AREAS);
    assert.equal(production.operator, 'AND');
    assert.deepEqual(production.queries[1].queries[1], { type: 'equals', field: 'target', value: 'internal' });
});

test('daysBefore: Tagesgrenze in Ortszeit', () => {
    assert.equal(daysBefore(today, 7), '2026-12-02 00:00:00');
    assert.equal(daysBefore(new Date(2026, 0, 3), 7), '2025-12-27 00:00:00');
});

test('navSummary: Zähler und Warnton je Eintrag, Summe ohne Doppelte', () => {
    const summary = navSummary({
        'chef-open': { count: 10 }, 'chef-overdue': { count: 2 },
        'service-open': { count: 4 }, 'service-overdue': { count: 0 },
        'all-open': { count: 10 }, 'all-overdue': { count: 2 },
        'payment-long': { count: 1 },
    }, ['chef', 'service']);
    assert.deepEqual(summary.entries, { chef: { count: 10, warn: true }, service: { count: 4, warn: false } });
    assert.deepEqual(summary.total, { count: 10, warn: true });
    assert.equal(summary.overdue, 2);
    assert.equal(summary.paymentLong, 1);
    assert.deepEqual(navSummary({}, ['chef']).entries, { chef: { count: 0, warn: false } });
});

test('navNotices: nur aktuelle Hinweise, Texte ohne Zahlen, Sprungziele', () => {
    const tc = (key) => key;
    const to = (area) => ({ name: 'ld.ordo.workspace', params: { area } });
    const none = navNotices({ overdue: 0, paymentLong: 0 }, { names: ['service'], tc, to });
    assert.deepEqual(none, []);

    const notices = navNotices({ overdue: 3, paymentLong: 2 }, { names: ['chef', 'service'], newComplaints: 1, tc, to, complaintsTo: { name: 'ld.ordo.complaints' } });
    assert.deepEqual(notices.map((notice) => [notice.key, notice.level]), [['ordo.overdue', 'warn'], ['ordo.complaints.new', 'warn'], ['ordo.payment.long', 'info']]);
    assert.deepEqual(notices[0].to, to('chef'));
    assert.deepEqual(notices[2].to, to('service'));
    assert.deepEqual(notices[1].to, { name: 'ld.ordo.complaints' });

    const workspaceOnly = navNotices({ overdue: 0, paymentLong: 0 }, { names: ['service'], newComplaints: 1, tc, to });
    assert.equal(workspaceOnly[0].to, undefined);
});
