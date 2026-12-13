// Stationen Stufe 5 (Vertrag 1.25, admin-api.md 5.16): Hilfen für Statistik, Nachkalkulation und Kontakt.
import test from 'node:test';
import assert from 'node:assert/strict';
import {
    canSeePurchase, duration, isoDay, maxOf, money, percent,
} from '../../src/Resources/app/administration/src/module/ld-ordo-insight/insight-model.js';

const acl = (rights, admin = false) => ({ isAdmin: () => admin, can: (key) => rights.includes(key) });

test('EK-Recht wie der Server', () => {
    assert.equal(canSeePurchase(null), false);
    assert.equal(canSeePurchase(acl([], true)), true);
    assert.equal(canSeePurchase(acl(['ld_ordo.purchase'])), false);
    assert.equal(canSeePurchase(acl(['ld_ordo.purchase', 'ld_mensura.purchase'])), true);
});

test('Beträge, Anteile, Maximum', () => {
    assert.equal(money(null), '–');
    assert.equal(money(1234.5, 'EUR', 'de-DE').replace(/\s/g, ' '), '1.234,50 €');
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
