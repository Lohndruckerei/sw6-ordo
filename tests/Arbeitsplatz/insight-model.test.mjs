// Stationen Stufe 5 (Vertrag 1.25, admin-api.md 5.16): Hilfen für Statistik, Nachkalkulation und Kontakt.
import test from 'node:test';
import assert from 'node:assert/strict';
import {
    canSeePurchase, contradictionChecks, contradictionRows, duration, isoDay, maxOf, percent,
} from '../../src/Resources/app/administration/src/module/ld-ordo-insight/insight-model.js';

const acl = (rights, admin = false) => ({ isAdmin: () => admin, can: (key) => rights.includes(key) });

test('EK-Recht wie der Server', () => {
    assert.equal(canSeePurchase(null), false);
    assert.equal(canSeePurchase(acl([], true)), true);
    assert.equal(canSeePurchase(acl(['ld_ordo.purchase'])), false);
    assert.equal(canSeePurchase(acl(['ld_ordo.purchase', 'ld_mensura.purchase'])), true);
});

test('Beträge, Anteile, Maximum', () => {
    assert.equal(percent(0.816), '82 %');
    assert.equal(percent(null), '–');
    assert.equal(maxOf([3, '7', null, -2]), 7);
    assert.equal(maxOf([]), 0);
});

test('Dauer lesbar', () => {
    assert.equal(duration(null), '–');
    assert.equal(duration(2700), '45 Min.');
    assert.equal(duration(5.5 * 3600), '5,5 Std.');
    assert.equal(duration(3.2 * 86400), '3,2 Tage');
    assert.equal(duration(2700, false), '45 min');
});

test('Tag als JJJJ-MM-TT', () => {
    assert.equal(isoDay(''), null);
    assert.equal(isoDay('2026-12-13'), '2026-12-13');
    assert.equal(isoDay(new Date(2026, 0, 5, 23, 30)), '2026-01-05');
    assert.equal(isoDay('kein Datum'), null);
});

// E-4a (Vertrag 1.50, 5.33): Reiter „Widersprüche“ in der Statistik
const contradictions = {
    checkedAt: '2026-12-22T02:00:00+00:00', count: 2, checks: ['shipped_without_shipment', 'paid_with_open_claim'],
    items: [
        { kind: 'shipped_without_shipment', partner: 'Vectura', orderId: 'o1', ordoOrderId: 'a1', orderNumber: '10014', positionId: 'p1',
            positionNumber: '10014 - 2', label: 'Banner', state: 'shipped', detail: 'Vectura kennt keine Sendung mit dieser Position.' },
        { kind: 'paid_with_open_claim', orderId: 'o2', ordoOrderId: null, orderNumber: '10015', positionId: null, detail: 'x' },
    ],
    kinds: {
        shipped_without_shipment: { 'de-DE': 'Versendet ohne Sendung', 'en-GB': 'Shipped without a shipment', partner: 'Vectura' },
        paid_with_open_claim: { 'de-DE': 'Bezahlt, Forderung offen', partner: 'Pecunia' },
    },
};

test('Widersprüche: Art und Partner aus kinds, Ziel Akte mit Position', () => {
    const rows = contradictionRows(contradictions);
    assert.equal(rows[0].kindLabel, 'Versendet ohne Sendung');
    assert.equal(rows[0].number, '10014 - 2');
    assert.deepEqual(rows[0].to, { name: 'ld.ordo.detail', params: { id: 'a1' }, query: { position: 'p1' } });
    assert.equal(rows[1].partner, 'Pecunia');
    assert.equal(rows[1].number, '10015');
    assert.equal(rows[1].to, null);
    assert.equal(contradictionRows(contradictions, false)[1].kindLabel, 'Bezahlt, Forderung offen');
    assert.notEqual(rows[0].key, rows[1].key);
});

test('Widersprüche: leer vor der ersten Prüfung, unbekannte Art bleibt lesbar', () => {
    assert.deepEqual(contradictionRows({ checkedAt: null, count: 0, items: [] }), []);
    assert.deepEqual(contradictionRows(null), []);
    assert.equal(contradictionRows({ items: [{ kind: 'neu', ordoOrderId: 'a' }] })[0].kindLabel, 'neu');
    assert.deepEqual(contradictionChecks(contradictions, false), ['Shipped without a shipment', 'paid_with_open_claim']);
});
