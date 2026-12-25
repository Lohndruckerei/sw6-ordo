// Abweichung von der Bestellung in der Akte (Vertrag 1.53, admin-api.md 5.35)
import test from 'node:test';
import assert from 'node:assert/strict';
import {
    decideBody, decisionState, deviationLock, deviationsFor, textOf,
} from '../../src/Resources/app/administration/src/module/ld-ordo/component/lo-position-deviations/deviation-model.js';

test('Text je Sprache', () => {
    assert.equal(textOf({ 'de-DE': 'Laminat', 'en-GB': 'Laminate' }, 'en-GB'), 'Laminate');
    assert.equal(textOf({ 'de-DE': 'Laminat' }, 'en-GB'), 'Laminat');
    assert.equal(textOf(null), '');
});

test('Sperren wie DeviationRules::decideBlocked', () => {
    assert.equal(deviationLock({ state: 'open', decision: null }, false), null);
    assert.equal(deviationLock({ state: 'open', decision: null }, true), null);
    assert.equal(deviationLock({ state: 'decided', decision: 'notice' }, false), null);
    assert.equal(deviationLock({ state: 'decided', decision: 'notice' }, true), 'invoice');
    assert.equal(deviationLock({ state: 'decided', decision: 'surcharge' }, false), 'surcharge');
    assert.equal(deviationLock({ state: 'withdrawn', decision: null }, false), 'withdrawn');
});

test('Status: offen gilt als Hinweis, entschieden grün, hinfällig grau', () => {
    assert.deepEqual(decisionState({ state: 'open', decision: null }), { state: 'warn', key: 'open' });
    assert.deepEqual(decisionState({ state: 'open', decision: 'notice' }), { state: 'warn', key: 'open' });
    assert.deepEqual(decisionState({ state: 'decided', decision: 'silent' }), { state: 'ok', key: 'silent' });
    assert.deepEqual(decisionState({ state: 'withdrawn' }), { state: 'off', key: 'withdrawn' });
});

test('Auswahl je Position bzw. Aufgabe, nie zurückgezogene', () => {
    const list = [
        { id: 'd1', positionId: 'p1', state: 'open' },
        { id: 'd2', positionId: 'p1', state: 'withdrawn' },
        { id: 'd3', positionId: 'p2', state: 'decided' },
    ];
    assert.deepEqual(deviationsFor(list, { positionId: 'p1' }).map((d) => d.id), ['d1']);
    assert.deepEqual(deviationsFor(list, { deviationId: 'd3' }).map((d) => d.id), ['d3']);
    assert.deepEqual(deviationsFor(list).map((d) => d.id), ['d1', 'd3']);
});

test('Anfrage: Text nur, wenn geändert; Notiz freiwillig', () => {
    const deviation = { customerText: 'Laminat: matt → glänzend' };
    assert.deepEqual(decideBody(deviation, 'notice', 'Laminat: matt → glänzend', ''), { decision: 'notice' });
    assert.deepEqual(decideBody(deviation, 'notice', ' Laminat glänzend statt matt ', ''), { decision: 'notice', customerText: 'Laminat glänzend statt matt' });
    assert.deepEqual(decideBody(deviation, 'silent', '', ' abgesprochen '), { decision: 'silent', reason: 'abgesprochen' });
});
