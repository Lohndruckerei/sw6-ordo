// Stationen Stufe 2 (Vertrag 1.22, 5.13.10/5.13.11): Auftragsweg und Knöpfe in der Akte, Sperre der Statusfelder
import test from 'node:test';
import assert from 'node:assert/strict';
import { actionButtons, findAction, formReady, labelOf, latest, mayMove, pathSteps, targetOptions } from '../../src/Resources/app/administration/src/module/ld-ordo/component/lo-order-path/path.js';
import { isLocked } from '../../src/Resources/app/administration/src/module/ld-ordo/extension/sw-order-detail/lock.js';

test('Beschriftung als Text oder je Sprache', () => {
    assert.equal(labelOf('Prüfen'), 'Prüfen');
    assert.equal(labelOf({ 'de-DE': 'Prüfen', 'en-GB': 'Check' }, 'en-GB'), 'Check');
    assert.equal(labelOf({ 'en-GB': 'Check' }, 'de-DE'), 'Check');
    assert.equal(labelOf(null), '');
});

test('Schritte für ldd-order-path mit Hinweis und Sprung zur Station', () => {
    const steps = pathSteps([
        { key: 'ordo:intake', label: { 'de-DE': 'Annahme' }, state: 'done', by: 'Anna', at: '2026-12-13T10:00:00+00:00', stationIds: [] },
        { key: 'opus:rip', label: 'RIP', state: 'current', hint: null, stationIds: ['s1'] },
        { key: 'ordo:shipping', label: 'Versand', stationIds: [] },
    ], 'de-DE', (id) => ({ name: 'x', params: { stationId: id } }));
    assert.deepEqual(steps[0], { key: 'ordo:intake', label: 'Annahme', state: 'done', hint: 'Anna · 2026-12-13' });
    assert.deepEqual(steps[1].to, { name: 'x', params: { stationId: 's1' } });
    assert.equal(steps[2].state, 'planned');
    assert.equal(steps[2].to, undefined);
});

test('Knöpfe: Formular-Aktionen ohne Grund-Feld der Leiste, Fachaktion mit Beschriftung, eigene Aktion', () => {
    const buttons = actionButtons([
        { key: 'forward', kind: 'rule', reasonRequired: false },
        { key: 'back', kind: 'rule', reasonRequired: true, targets: [{ key: 'artwork', label: 'Zur Datenprüfung' }] },
        { key: 'hold', kind: 'rule', reasonRequired: true },
        { key: 'problem', kind: 'rule', reasonRequired: true },
        { key: 'specific:stock_ok', kind: 'specific', reasonRequired: false, label: { 'de-DE': 'Geprüft' }, icon: 'regular-checkmark', primary: false },
        { key: 'return', kind: 'exception', reasonRequired: true },
    ], 'de-DE', { return: { label: 'Zurück auf den Weg', icon: 'regular-undo' } });
    assert.deepEqual(buttons.map((button) => [button.key, button.reason]), [
        ['forward', false], ['back', false], ['hold', true], ['problem', false], ['specific:stock_ok', false], ['return', true],
    ]);
    assert.equal(buttons[4].label, 'Geprüft');
    assert.equal(buttons[4].variant, 'secondary');
    assert.equal(buttons[5].label, 'Zurück auf den Weg');
});

test('Ziele und Formular: Zurück braucht Ziel und Grund, Problem nur Grund', () => {
    const actions = [{ key: 'back', targets: [{ key: 'artwork', label: { 'de-DE': 'Zur Datenprüfung' } }] }];
    assert.deepEqual(targetOptions(findAction(actions, 'back')), [{ value: 'artwork', label: 'Zur Datenprüfung' }]);
    assert.equal(findAction(actions, 'move'), null);
    assert.equal(formReady({ key: 'back', target: null, reason: 'x' }), false);
    assert.equal(formReady({ key: 'back', target: 'artwork', reason: '  ' }), false);
    assert.equal(formReady({ key: 'back', target: 'artwork', reason: 'Farbe' }), true);
    assert.equal(formReady({ key: 'problem', target: null, reason: 'Papier fehlt' }), true);
});

test('Protokoll: neueste zuerst, gekürzt', () => {
    const list = latest([{ at: '2026-12-01' }, { at: '2026-12-03' }, { at: '2026-12-02' }], 2);
    assert.deepEqual(list.map((entry) => entry.at), ['2026-12-03', '2026-12-02']);
});

test('Statusfelder: gesperrt mit Akte und Einstellung an (Vorgabe), nicht Zahlungsstatus, freigegeben von Hand', () => {
    assert.equal(isLocked('order', null, 'abc'), true);
    assert.equal(isLocked('order_delivery', true, 'abc'), true);
    assert.equal(isLocked('order_transaction', true, 'abc'), false);
    assert.equal(isLocked('order', false, 'abc'), false);
    assert.equal(isLocked('order', true, null), false);
    assert.equal(isLocked('order', true, 'abc', true), false);
});

test('Ware über uns: nur Lieferanten-Positionen, Weiterverarbeitung verlangt Prozesse, wenn Opus welche anbietet', async () => {
    const { goodsInPossible, goodsInReady } = await import('../../src/Resources/app/administration/src/module/ld-ordo/component/lo-order-path/path.js');
    assert.equal(goodsInPossible({ target: 'supplier', state: 'supplier_ordered' }), true);
    assert.equal(goodsInPossible({ target: 'internal', state: 'released' }), false);
    assert.equal(goodsInPossible({ target: 'supplier', stateMachineState: { technicalName: 'shipped' } }), false);
    assert.equal(goodsInPossible({ target: 'supplier', state: 'supplier_ordered', goodsIn: { receivedAt: 'x' } }), false);
    assert.equal(goodsInReady({ next: 'production', processes: [], reason: 'Kaschieren' }, 3), false);
    assert.equal(goodsInReady({ next: 'production', processes: ['p1'], reason: 'Kaschieren' }, 3), true);
    assert.equal(goodsInReady({ next: 'production', processes: [], reason: 'Kaschieren' }, 0), true);
    assert.equal(goodsInReady({ next: 'shipping', processes: [], reason: '' }, 3), false);
    assert.equal(goodsInReady({ next: 'none', reason: 'zurück' }, 3), true);
});

test('1.53.5 „Verschieben“ nur mit Recht und canMove; ohne canMove (alter Server) nach Recht', () => {
    const acl = (rights) => ({ can: (key) => rights.includes(key) });
    assert.equal(mayMove({ canEdit: false, canMove: false, actions: [] }, acl(['ld_ordo.move'])), false, 'Akte 2610107: test-hs/test-lv an RIP');
    assert.equal(mayMove({ canEdit: true, canMove: true, actions: [] }, acl(['ld_ordo.move'])), true);
    assert.equal(mayMove({ canEdit: true, actions: [] }, acl(['ld_ordo.move'])), true, 'alter Server');
    assert.equal(mayMove(undefined, acl(['ld_ordo.move'])), true, 'Knöpfe noch nicht geladen');
    assert.equal(mayMove({ canMove: true }, acl([])), false, 'ohne Recht');
    assert.equal(mayMove({ canMove: true }, null), false);
});
