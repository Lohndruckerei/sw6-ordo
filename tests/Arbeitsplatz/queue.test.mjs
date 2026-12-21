// Regeln der Warteschlange im Vollbild-Arbeitsplatz (O1 Dringlichkeit, O2 Sammelaktion).
// Aufruf (check-all.sh): TZ=Europe/Berlin node --no-warnings --test tests/Arbeitsplatz/
import { test } from 'node:test';
import assert from 'node:assert/strict';
import {
    commonActions, defaultDueFilter, dueDay, dueFilter, dueLimit, needsConfirm, reasonRequired, runSequential, sortByUrgency, urgency,
} from '../../src/Resources/app/administration/src/module/ld-ordo/page/lo-workspace/queue.js';

const today = new Date(2026, 11, 9, 9, 30); // Mi 09.12.2026, 09:30 Ortszeit

const position = (id, line, order) => ({
    id,
    orderLineItem: { payload: line === undefined ? {} : { ldDeliveryDate: line } },
    ordoOrder: { order: { customFields: order === undefined ? {} : { ld_delivery_date: order } } },
});

test('Termin: Position vor Bestellung, sonst Bestellung, sonst null', () => {
    assert.equal(dueDay(position('a', '2026-12-11', '2026-12-20')), '2026-12-11');
    assert.equal(dueDay(position('a', undefined, '2026-12-20')), '2026-12-20');
    assert.equal(dueDay(position('a', '', '2026-12-20T10:00:00.000+00:00')), '2026-12-20');
    assert.equal(dueDay(position('a')), null);
    assert.equal(dueDay({}), null);
});

test('Dringlichkeit: überfällig, heute, morgen, später, ohne', () => {
    assert.deepEqual(urgency('2026-12-06', today), { kind: 'overdue', days: -3 });
    assert.deepEqual(urgency('2026-12-08', today), { kind: 'overdue', days: -1 });
    assert.deepEqual(urgency('2026-12-09', today), { kind: 'today', days: 0 });
    assert.deepEqual(urgency('2026-12-10', today), { kind: 'tomorrow', days: 1 });
    assert.deepEqual(urgency('2026-12-15', today), { kind: 'later', days: 6 });
    assert.deepEqual(urgency(null, today), { kind: 'none', days: null });
    // spät am Abend bleibt „heute“ heute
    assert.equal(urgency('2026-12-09', new Date(2026, 11, 9, 23, 59)).kind, 'today');
    // über die Zeitumstellung (29.03.2026) zählt ganze Tage
    assert.deepEqual(urgency('2026-03-30', new Date(2026, 2, 28, 12)), { kind: 'later', days: 2 });
});

test('Sortierung: überfällig zuerst, dann nach Termin, ohne Termin zuletzt, sonst Lieferreihenfolge', () => {
    const list = [
        position('ohne1'),
        position('spaeter', '2026-12-20'),
        position('morgen', '2026-12-10'),
        position('ueber1', '2026-12-08'),
        position('ohne2'),
        position('heute', undefined, '2026-12-09'),
        position('ueber3', '2026-12-06'),
        position('morgen2', undefined, '2026-12-10'),
    ];
    assert.deepEqual(sortByUrgency(list, today).map((entry) => entry.id),
        ['ueber3', 'ueber1', 'heute', 'morgen', 'morgen2', 'spaeter', 'ohne1', 'ohne2']);
    assert.equal(list[0].id, 'ohne1', 'Eingabe bleibt unverändert');
});

test('Pflichtgrund nur bei Anhalten und Weiterleiten', () => {
    assert.equal(reasonRequired('hold'), true);
    assert.equal(reasonRequired('move_in_production'), true);
    assert.equal(reasonRequired('ready'), false);
    assert.equal(reasonRequired(null), false);
});

test('Bestätigung nur bei Pflichtgrund, Stornieren oder mehr als einer Position', () => {
    assert.equal(needsConfirm('ready', 1), false);
    assert.equal(needsConfirm('ready', 2), true);
    assert.equal(needsConfirm('hold', 1), true);
    assert.equal(needsConfirm('move_released', 1), true);
    assert.equal(needsConfirm('cancel', 1), true);
});

test('Gemeinsame Aktionen: Schnittmenge, Abschließen zuerst, Weiterleiten getrennt, Filter je Position', () => {
    const a = { id: 'a', target: 'internal' };
    const b = { id: 'b', target: 'supplier' };
    const c = { id: 'c', target: 'internal' };
    const transitions = {
        a: [{ action: 'cancel', to: 'cancelled' }, { action: 'hold', to: 'on_hold' }, { action: 'start_production', to: 'in_production' },
            { action: 'move_ready_to_ship', to: 'ready_to_ship' }, { action: 'move_artwork_check', to: 'artwork_check' }],
        b: [{ action: 'start_production', to: 'in_production' }, { action: 'hold', to: 'on_hold' }, { action: 'cancel', to: 'cancelled' },
            { action: 'move_ready_to_ship', to: 'ready_to_ship' }],
        c: [{ action: 'hold', to: 'on_hold' }, { action: 'start_production', to: 'in_production' }, { action: 'cancel', to: 'cancelled' },
            { action: 'move_ready_to_ship', to: 'ready_to_ship' }, { action: 'move_artwork_check', to: 'artwork_check' }],
    };
    const options = {
        complete: ['start_production'],
        allow: (position, action) => action !== 'start_production' || position.target === 'internal',
    };
    assert.deepEqual(commonActions([a, c], transitions, options), {
        actions: [{ action: 'start_production', to: 'in_production' }, { action: 'hold', to: 'on_hold' }, { action: 'cancel', to: 'cancelled' }],
        moves: [{ action: 'move_ready_to_ship', to: 'ready_to_ship' }, { action: 'move_artwork_check', to: 'artwork_check' }],
    });
    // Lieferanten-Position: „In Produktion geben“ fällt für alle weg, Weiterleiten nur noch an gemeinsame Ziele
    assert.deepEqual(commonActions([a, b, c], transitions, options), {
        actions: [{ action: 'hold', to: 'on_hold' }, { action: 'cancel', to: 'cancelled' }],
        moves: [{ action: 'move_ready_to_ship', to: 'ready_to_ship' }],
    });
    // Position ohne erlaubte Wechsel (anderer Bereich) → nichts gemeinsam
    assert.deepEqual(commonActions([a, { id: 'x' }], transitions, options), { actions: [], moves: [] });
    assert.deepEqual(commonActions([], transitions, options), { actions: [], moves: [] });
});

test('Sammelaktion: nacheinander, Ablehnungen mit Status und Text des Servers', async () => {
    const order = [];
    const http = (status, detail) => Object.assign(new Error('http'), { response: { status, data: detail ? { errors: [{ detail }] } : {} } });
    const progress = [];
    const result = await runSequential([{ id: 1 }, { id: 2 }, { id: 3 }, { id: 4 }], async (entry) => {
        order.push(`start ${entry.id}`);
        await new Promise((resolve) => { setTimeout(resolve, 5 - entry.id); });
        order.push(`ende ${entry.id}`);
        if (entry.id === 2) {
            throw http(403);
        }
        if (entry.id === 4) {
            throw http(400, 'Dieser Statuswechsel ist im aktuellen Status nicht erlaubt.');
        }
    }, (count) => progress.push(count));
    assert.deepEqual(order, ['start 1', 'ende 1', 'start 2', 'ende 2', 'start 3', 'ende 3', 'start 4', 'ende 4']);
    assert.deepEqual(result.done.map((entry) => entry.id), [1, 3]);
    assert.deepEqual(result.rejected.map(({ position, status, detail }) => [position.id, status, detail]), [
        [2, 403, null],
        [4, 400, 'Dieser Statuswechsel ist im aktuellen Status nicht erlaubt.'],
    ]);
    assert.deepEqual(progress, [1, 2, 3, 4]);
});

test('dueLimit: „Heute fällig“ endet vor morgen, auch am Monats- und Jahresende', () => {
    assert.equal(dueLimit(today), '2026-12-10');
    assert.equal(dueLimit(new Date(2026, 11, 31, 23, 59)), '2027-01-01');
    assert.equal(dueLimit(new Date(2026, 1, 28, 0, 5)), '2026-03-01');
    // Text-Vergleich wie in der DAL: Datum und Datum mit Uhrzeit von heute liegen davor, morgen nicht
    assert.ok('2026-12-09' < dueLimit(today));
    assert.ok('2026-12-09T23:00:00+00:00' < dueLimit(today));
    assert.ok(!('2026-12-10' < dueLimit(today)));
});

// Nachbau von Shopware.Data.Criteria: Filter als einfache Objekte
const FakeCriteria = {
    range: (field, parameters) => ({ type: 'range', field, parameters }),
    equals: (field, value) => ({ type: 'equals', field, value }),
    multi: (operator, queries) => ({ type: 'multi', operator, queries }),
};

test('dueFilter: Termin der Position, sonst der Bestellung; ohne Termin nur mit undated', () => {
    const withUndated = dueFilter(FakeCriteria, '2026-12-10');
    assert.equal(withUndated.operator, 'OR');
    assert.deepEqual(withUndated.queries[0], { type: 'range', field: 'orderLineItem.payload.ldDeliveryDate', parameters: { lt: '2026-12-10' } });
    const fallback = withUndated.queries[1];
    assert.equal(fallback.operator, 'AND');
    assert.deepEqual(fallback.queries[0], { type: 'equals', field: 'orderLineItem.payload.ldDeliveryDate', value: null });
    assert.equal(fallback.queries[1].operator, 'OR');
    assert.deepEqual(fallback.queries[1].queries[1], { type: 'equals', field: 'ordoOrder.order.customFields.ld_delivery_date', value: null });

    const overdue = dueFilter(FakeCriteria, '2026-12-09', { undated: false });
    assert.deepEqual(overdue.queries[1].queries[1], { type: 'range', field: 'ordoOrder.order.customFields.ld_delivery_date', parameters: { lt: '2026-12-09' } });
});

test('G-7: Versandvorbereitung öffnet mit „Alle Termine“, die anderen Bereiche mit „Heute fällig“', () => {
    assert.equal(defaultDueFilter('shipping'), 'all');
    assert.equal(defaultDueFilter('service'), 'today');
    assert.equal(defaultDueFilter(null), 'today');
});
