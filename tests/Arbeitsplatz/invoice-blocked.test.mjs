// Hinweis „Rechnungskauf gesperrt“ im Kopf der Akte (Vertrag 1.17, 5.10.2): wann er erscheint und wohin der Verweis führt.
// Aufruf (check-all.sh): TZ=Europe/Berlin node --no-warnings --test tests/Arbeitsplatz/
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { activeBlock, blockLink } from '../../src/Resources/app/administration/src/module/ld-ordo/component/lo-order-file/invoice-blocked.js';

const A = '0192aaaaaaaaaaaaaaaaaaaaaaaaaaaa';
const B = '0192bbbbbbbbbbbbbbbbbbbbbbbbbbbb';
const blocked = { blocked: true, reason: 'Inkasso', since: '2026-12-10T08:00:00+00:00', orderNumber: '10042', ordoOrderId: B };

test('Hinweis nur bei blocked: true', () => {
    assert.equal(activeBlock(null), null);
    assert.equal(activeBlock(undefined), null);
    assert.equal(activeBlock({ blocked: false, reason: null, since: null, orderNumber: null, ordoOrderId: null }), null);
    assert.equal(activeBlock(blocked), blocked);
});

test('Verweis auf eine andere Akte in der Administration', () => {
    assert.deepEqual(blockLink(blocked, A, { name: 'ld.ordo.detail', params: { id: A } }), { name: 'ld.ordo.detail', params: { id: B } });
    assert.deepEqual(blockLink(blocked, A), { name: 'ld.ordo.detail', params: { id: B } });
});

test('kein Verweis auf dieselbe Akte (auch bei anderer Schreibweise) und ohne Akte', () => {
    assert.equal(blockLink(blocked, B.toUpperCase()), null);
    assert.equal(blockLink({ ...blocked, ordoOrderId: null }, A), null);
    assert.equal(blockLink(null, A), null);
});

test('im Vollbild-Arbeitsplatz bleibt der Sprung im Arbeitsplatz', () => {
    const route = { name: 'ld.ordo.workspaceOrder', params: { area: 'service', id: A } };
    assert.deepEqual(blockLink(blocked, A, route), { name: 'ld.ordo.workspaceOrder', params: { area: 'service', id: B } });
});
