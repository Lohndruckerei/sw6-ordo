// Werkzeugkasten „Position bewegen“ (Vertrag 1.53.7, admin-api.md 5.34.15; Admin-Design 4.25, DESIGN.md 7.53)
import test from 'node:test';
import assert from 'node:assert/strict';
import { boxProps, bulkMovable, hasToolbox, loadToolboxes, toolboxIndex } from '../../src/Resources/app/administration/src/module/ld-ordo/toolbox.js';
import { PATH_RETURN, moveButtons, productionDone, serverKey } from '../../src/Resources/app/administration/src/module/ld-ordo/component/lo-order-path/path.js';

const move = { mode: 'move', text: 'Verschieben', reason: null };
const none = { mode: 'none', text: 'Verschieben', reason: 'Schon versendet. Ändern geht nur über eine Reklamation.' };
const back = { enabled: true, text: 'Zurückgeben', reason: null, target: { stationId: 's1', stationName: 'RIP', workspaceName: 'Datenprüfung', via: 'path' } };

test('Mit den Feldern des Servers steht der Kasten immer da (auch grau), sonst die alte Regel', () => {
    assert.equal(hasToolbox({ moveButton: move }), true);
    assert.equal(hasToolbox({ canMove: true }), false, 'älterer Server');
    assert.equal(hasToolbox(null), false);

    const box = boxProps({ moveButton: none, returnButton: back }, { positionId: 'p1', label: '2610019 - 1', workspaceId: 'w1' });
    assert.deepEqual(box.move, { positionIds: ['p1'], labels: { p1: '2610019 - 1' }, workspaceId: 'w1' }, 'auch bei mode none: grau mit Grund');
    assert.equal(box.moveButton, none);
    assert.equal(box.returnButton, back);

    assert.deepEqual(boxProps({ canMove: true }, { positionId: 'p1', fallback: true }),
        { move: { positionIds: ['p1'], labels: { p1: '' } }, moveButton: null, returnButton: null }, 'alter Server mit Recht');
    assert.deepEqual(boxProps({ canMove: false }, { positionId: 'p1' }), { move: null, moveButton: null, returnButton: null }, 'alter Server ohne Recht');
    assert.deepEqual(boxProps(null, { positionId: null, fallback: true }), { move: null, moveButton: null, returnButton: null }, 'ohne Position kein Kasten');
});

test('Sammelleiste: alte Regel oder mindestens eine bewegbare Zeile', () => {
    assert.equal(bulkMovable([{ moveButton: none }], false), false);
    assert.equal(bulkMovable([{ moveButton: none }, { moveButton: { mode: 'fetch' } }], false), true, '„Zu mir holen“ zählt');
    assert.equal(bulkMovable([{}], true), true, 'älterer Server mit Recht');
    assert.equal(bulkMovable(null, false), false);
});

test('Kästen aus der DAL nach Position und Bestellposition, ohne Felder keine', () => {
    const index = toolboxIndex([
        { id: 'p1', orderLineItemId: 'l1', moveButton: move, returnButton: back },
        { id: 'p2', orderLineItemId: 'l2' },
    ]);
    assert.deepEqual(Object.keys(index.byPosition), ['p1']);
    assert.deepEqual(index.byLineItem.l1, { positionId: 'p1', moveButton: move, returnButton: back });
    assert.equal(index.byLineItem.l2, undefined);
});

test('Eine Anfrage für die ganze Liste; Fehler lassen die Liste ohne Kasten', async () => {
    const calls = [];
    class Criteria {
        constructor(page, limit) { this.page = page; this.limit = limit; this.filters = []; }
        static equalsAny(field, value) { return { type: 'equalsAny', field, value }; }
        static multi(operator, queries) { return { type: 'multi', operator, queries }; }
        addFilter(filter) { this.filters.push(filter); }
    }
    const factory = (rows) => ({ create: (entity) => ({ search: async (criteria) => { calls.push({ entity, criteria }); return rows; } }) });
    const result = await loadToolboxes(factory([{ id: 'p1', orderLineItemId: 'l1', moveButton: move }]), Criteria, { positionIds: ['p1', 'p1'], lineItemIds: ['l1'] });
    assert.equal(calls.length, 1);
    assert.equal(calls[0].entity, 'ld_ordo_position');
    assert.equal(calls[0].criteria.filters[0].type, 'multi');
    assert.equal(calls[0].criteria.limit, 2);
    assert.equal(result.byPosition.p1.moveButton, move);

    assert.deepEqual(await loadToolboxes(factory([]), Criteria, {}), { byPosition: {}, byLineItem: {} });
    assert.equal(calls.length, 1, 'ohne IDs keine Anfrage');
    const failing = { create: () => ({ search: async () => { throw new Error('403'); } }) };
    assert.deepEqual(await loadToolboxes(failing, Criteria, { positionIds: ['p1'] }), { byPosition: {}, byLineItem: {} });
});

test('Fertig produziert wie MoveRules::productionDone (Heiner: Ersatz über Reklamation)', () => {
    const production = (...states) => ({ steps: [{ section: 'artwork', state: 'done' }, ...states.map((state) => ({ section: 'production', state }))] });
    assert.equal(productionDone({ stateMachineState: { technicalName: 'ready_to_ship' } }, null), true);
    assert.equal(productionDone({ stateMachineState: { technicalName: 'on_hold' }, heldFrom: 'ready_to_ship' }, null), true, 'angehalten aus Versandbereit');
    assert.equal(productionDone({ state: 'shipped' }, null), true);
    assert.equal(productionDone({ state: 'cancelled' }, production('done')), false);
    assert.equal(productionDone({ state: 'in_production' }, production('done', 'skipped')), true, 'alle Produktionsschritte erledigt');
    assert.equal(productionDone({ state: 'in_production' }, production('done', 'current')), false);
    assert.equal(productionDone({ state: 'released' }, { steps: [{ section: 'artwork', state: 'done' }] }), false, 'ohne Produktionsschritt');
    assert.equal(productionDone(null, null), false);
});

test('„Zurück auf den Weg“ bleibt neben dem Werkzeugkasten im Menü (eigener Schlüssel)', () => {
    const buttons = moveButtons([{ key: 'forward', main: true }, { key: 'return', label: 'Zurück auf den Weg' }]);
    assert.deepEqual(buttons.map((button) => button.key), ['forward', PATH_RETURN]);
    assert.equal(buttons[1].label, 'Zurück auf den Weg');
    assert.equal(serverKey(PATH_RETURN), 'return');
    assert.equal(serverKey('problem'), 'problem');
});
