// Arbeitstage-Kalender, Anzeige in der Einrichtung (Vertrag 1.29, 5.19): Monatsraster und Einordnung der Tage.
import test from 'node:test';
import assert from 'node:assert/strict';
import { buildMonths, dayState, entriesOfYear, toggleKind } from '../../src/Resources/app/administration/src/module/ld-ordo-station/calendar-model.js';

const open = { work: false, production: false, shipping: false, delivery: false, orders: false };
const all = { work: true, production: true, shipping: true, delivery: true, orders: true };

test('Einordnung der Tage', () => {
    assert.equal(dayState({ off: all, weekend: false, holiday: { key: 'christmas' }, entries: [] }), 'holiday');
    assert.equal(dayState({ off: all, weekend: false, entries: [{ kinds: ['closed'] }] }), 'closed');
    assert.equal(dayState({ off: all, weekend: true, entries: [{ kinds: ['closed'] }] }), 'closed');
    assert.equal(dayState({ off: { ...open, shipping: true }, weekend: false, entries: [{ kinds: ['no_shipping'] }] }), 'partial');
    assert.equal(dayState({ off: all, weekend: true, entries: [] }), 'weekend');
    assert.equal(dayState({ off: open, weekend: false, entries: [] }), 'open');
    assert.equal(dayState({ off: { ...open, delivery: true }, weekend: false, entries: [] }), 'partial');
});

test('Monatsraster Montag zuerst, mit KW', () => {
    const months = buildMonths(2026, [{ date: '2026-01-01', weekday: 4, week: 1, off: all, weekend: false, holiday: { key: 'new_year' }, entries: [] }]);
    assert.equal(months.length, 12);
    const first = months[0].weeks[0];
    assert.equal(first.days.length, 7);
    assert.equal(first.days[0], null); // 1.1.2026 ist ein Donnerstag
    assert.equal(first.days[3].number, 1);
    assert.equal(first.days[3].state, 'holiday');
    assert.equal(first.number, 1);
    assert.equal(months[1].weeks.flatMap((week) => week.days).filter(Boolean).length, 28);
    assert.ok(months.every((month) => month.weeks.every((week) => week.days.length === 7)));
});

test('Arten umschalten', () => {
    let entry = { kinds: ['closed'], carrier: null };
    entry = toggleKind(entry, 'no_delivery', true);
    assert.deepEqual(entry.kinds, ['no_delivery']);
    entry = toggleKind({ ...entry, carrier: 'dhl' }, 'no_shipping', true);
    assert.equal(entry.carrier, 'dhl');
    entry = toggleKind(entry, 'no_orders', true);
    assert.equal(entry.carrier, null);
    assert.deepEqual(toggleKind(entry, 'closed', true).kinds, ['closed']);
});

test('Einträge eines Jahres', () => {
    const list = entriesOfYear([
        { from: '2027-03-01', to: '2027-03-01', yearly: false },
        { from: '2026-12-24', to: '2026-12-24', yearly: true },
        { from: '2026-08-03', to: '2026-08-14', yearly: false },
        { from: '2025-12-29', to: '2026-01-02', yearly: false },
    ], 2026);
    assert.deepEqual(list.map((entry) => entry.from), ['2025-12-29', '2026-08-03', '2026-12-24']);
});
