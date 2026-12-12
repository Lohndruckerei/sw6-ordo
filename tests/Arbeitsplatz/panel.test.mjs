// Seitenleiste „Auftrag“ (lo-order-panel, Vertrag 1.20, 5.11): Fortsetzen und Auswahl der Einträge
import test from 'node:test';
import assert from 'node:assert/strict';
import { hasMoves, resumeTransition, splitEvents, stateBeforeHold } from '../../src/Resources/app/administration/src/module/ld-ordo/component/lo-order-panel/panel.js';

const ev = (id, type, createdAt, positionId = null, payload = {}) => ({ id, type, createdAt, positionId, payload });

test('stateBeforeHold nimmt den jüngsten Wechsel nach on_hold der Position', () => {
    const events = [
        ev('1', 'state_changed', '2026-12-10T08:00:00Z', 'p1', { from: 'released', to: 'on_hold' }),
        ev('2', 'state_changed', '2026-12-11T08:00:00Z', 'p1', { from: 'on_hold', to: 'released' }),
        ev('3', 'state_changed', '2026-12-12T08:00:00Z', 'p1', { from: 'in_production', to: 'on_hold' }),
        ev('4', 'state_changed', '2026-12-12T09:00:00Z', 'p2', { from: 'new', to: 'on_hold' }),
    ];
    assert.equal(stateBeforeHold(events, 'p1'), 'in_production');
    assert.equal(stateBeforeHold(events, 'p2'), 'new');
    assert.equal(stateBeforeHold(events, 'p3'), null);
    assert.equal(stateBeforeHold(null, 'p1'), null);
});

test('resumeTransition bevorzugt die normale Aktion vor move_, nie cancel', () => {
    const transitions = [
        { action: 'move_released', to: 'released' },
        { action: 'release', to: 'released' },
        { action: 'cancel', to: 'cancelled' },
        { action: 'move_in_production', to: 'in_production' },
    ];
    assert.deepEqual(resumeTransition('released', transitions), { action: 'release', to: 'released' });
    assert.deepEqual(resumeTransition('in_production', transitions), { action: 'move_in_production', to: 'in_production' });
    assert.equal(resumeTransition('new', transitions), null);
    assert.equal(resumeTransition(null, transitions), null);
    assert.equal(resumeTransition('cancelled', transitions), null);
});

test('hasMoves erkennt Weiterleiten', () => {
    assert.equal(hasMoves([{ action: 'cancel', to: 'cancelled' }]), false);
    assert.equal(hasMoves([{ action: 'move_released', to: 'released' }]), true);
    assert.equal(hasMoves(undefined), false);
});

test('splitEvents trennt Notizen, sortiert neueste zuerst, filtert nach Position und begrenzt', () => {
    const events = [
        ev('a', 'note', '2026-12-10T08:00:00Z'),
        ev('b', 'state_changed', '2026-12-12T08:00:00Z', 'p1'),
        ev('c', 'state_changed', '2026-12-12T09:00:00Z', 'p2'),
        ev('d', 'note', '2026-12-11T08:00:00Z'),
        ev('e', 'payment_released', '2026-12-09T08:00:00Z'),
    ];
    const all = splitEvents(events);
    assert.deepEqual(all.notes.map((e) => e.id), ['d', 'a']);
    assert.deepEqual(all.log.map((e) => e.id), ['c', 'b', 'e']);
    const p1 = splitEvents(events, 'p1');
    assert.deepEqual(p1.log.map((e) => e.id), ['b', 'e']);
    assert.equal(splitEvents(events, null, 1).log.length, 1);
});
