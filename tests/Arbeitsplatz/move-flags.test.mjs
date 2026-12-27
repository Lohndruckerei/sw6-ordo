// Verschieben in den Listen (Vertrag 1.52, admin-api.md 5.34, DESIGN.md 7.51) und Kennzeichen „Abweichung“ (1.53, 5.35.3)
import test from 'node:test';
import assert from 'node:assert/strict';
import { deviationFlags, latestMoves, moveInFromEntity, positionFlags } from '../../src/Resources/app/administration/src/module/ld-ordo/move-flags.js';
import { mayReroute, moveButtons } from '../../src/Resources/app/administration/src/module/ld-ordo/component/lo-order-path/path.js';

const t = (key, count) => `${key}#${count}`;

test('Kennzeichen: Weg verlassen und Abweichung (offen bzw. entschieden)', () => {
    assert.deepEqual(positionFlags({}, t), []);
    assert.deepEqual(positionFlags({ offPath: true }, t), [{ key: 'offPath', label: 'ld-ordo.path.offPath#1', color: 'c4', icon: 'regular-exclamation-triangle', title: 'ld-ordo.path.offPathHelp#1' }]);
    assert.deepEqual(positionFlags({ deviation: { count: 2, open: 1 } }, t), [{ key: 'deviation', label: 'ld-ordo.deviation.flagOpen#2', color: 'c3', icon: 'regular-exclamation-triangle', title: 'ld-ordo.deviation.flagHelp#1' }]);
    assert.deepEqual(positionFlags({ deviation: { count: 1, open: 0 } }, t), [{ key: 'deviation', label: 'ld-ordo.deviation.flag#1', color: 'c3', icon: 'regular-exclamation-triangle', title: 'ld-ordo.deviation.flagHelp#1' }]);
    assert.deepEqual(positionFlags({ deviation: { count: 0, open: 0 } }, t), []);
});

test('moveIn aus ld_ordo_move: nur offen/begonnen, Rückgängig nur für Absender oder Chef und nur solange offen', () => {
    const move = { id: 'm1', state: 'open', userId: 'u1', userName: 'Sepp', fromWorkspaceName: 'Produktion', fromStationName: 'Mimaki A', reasonLabel: 'Material fehlt', text: null, createdAt: '2026-12-25T10:00:00Z' };
    assert.deepEqual(moveInFromEntity(move, { userId: 'u1', canReturn: true }), {
        moveId: 'm1', fromWorkspaceName: 'Produktion', fromStationName: 'Mimaki A', kind: 'move', userName: 'Sepp', reason: 'Material fehlt', text: null,
        at: '2026-12-25T10:00:00Z', canUndo: true, canReturn: true,
    });
    assert.equal(moveInFromEntity(move, { userId: 'u2' }).canUndo, false);
    assert.equal(moveInFromEntity(move, { userId: 'u2', chef: true }).canUndo, true);
    assert.equal(moveInFromEntity({ ...move, state: 'started' }, { userId: 'u1' }).canUndo, false);
    assert.equal(moveInFromEntity({ ...move, state: 'closed' }), null);
    assert.equal(moveInFromEntity({ ...move, state: 'undone' }), null);
    assert.equal(moveInFromEntity(null), null);
    // G19: „Zu mir holen“ trägt kind fetch (Kennzeichen „von Logistik, geholt durch …“)
    assert.equal(moveInFromEntity({ ...move, kind: 'fetch' }).kind, 'fetch');
    assert.equal(moveInFromEntity({ ...move, kind: 'irgendwas' }).kind, 'move');
});

test('Neueste offene Verschiebung je Position', () => {
    const result = latestMoves([
        { id: 'a', positionId: 'p1', state: 'open', createdAt: '2026-12-25T09:00:00Z' },
        { id: 'b', positionId: 'p1', state: 'started', createdAt: '2026-12-25T10:00:00Z' },
        { id: 'c', positionId: 'p2', state: 'closed', createdAt: '2026-12-25T11:00:00Z' },
        { id: 'd', positionId: null, state: 'open', createdAt: '2026-12-25T11:00:00Z' },
    ]);
    assert.deepEqual(Object.keys(result), ['p1']);
    assert.equal(result.p1.id, 'b');
});

test('Abweichungen je Position wie der Server: ohne zurückgezogene, offene gezählt', () => {
    assert.deepEqual(deviationFlags([
        { positionId: 'p1', state: 'open' },
        { positionId: 'p1', state: 'decided' },
        { positionId: 'p2', state: 'withdrawn' },
        { positionId: 'p3', state: 'decided' },
    ]), { p1: { count: 2, open: 1 }, p3: { count: 1, open: 0 } });
});

test('Ab 1.52 kein Zurück, Verschieben (alt), Überspringen; Umleiten nur als „Lieferant wechseln“ für Kundenservice und Chef', () => {
    const buttons = [{ key: 'forward', main: true }, { key: 'back' }, { key: 'move' }, { key: 'skip' }, { key: 'reroute', reason: true }, { key: 'problem' }];
    assert.deepEqual(moveButtons(buttons).map((button) => button.key), ['forward', 'problem']);
    const withSupplier = moveButtons(buttons, { reroute: { label: 'Lieferant wechseln', icon: 'regular-exchange-s' } });
    assert.deepEqual(withSupplier.map((button) => button.key), ['forward', 'switch_supplier', 'problem']);
    assert.deepEqual(withSupplier[1], { key: 'switch_supplier', reason: false, variant: 'secondary', label: 'Lieferant wechseln', icon: 'regular-exchange-s' });
    const acl = (keys) => ({ can: (key) => keys.includes(key) });
    assert.equal(mayReroute(acl(['ld_ordo.editor', 'ld_ordo.service'])), true);
    assert.equal(mayReroute(acl(['ld_ordo.editor'])), false, 'Logistik: editor ohne Kundenservice');
    assert.equal(mayReroute(acl(['ld_ordo.chef'])), true);
    assert.equal(mayReroute(acl(['ld_ordo.production', 'ld_ordo.move'])), false);
    assert.equal(mayReroute(null), false);
});
