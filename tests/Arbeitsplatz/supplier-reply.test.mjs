// G-10/G-17 (Gesamttest 21.12.): „Antwort erfassen“ – Paketdienst Pflicht, Sandbox-Hinweis, Auftragsnummer vorbelegt.
import test from 'node:test';
import assert from 'node:assert/strict';
import {
    knownReference, nonSandboxCodes, replyValid, trackingCodes,
} from '../../src/Resources/app/administration/src/module/ld-ordo/component/lo-supplier-orders/reply.js';

const sandbox = { payload: { supplierNumber: 'SANDBOX' } };

test('Versandmeldung nur mit Paketdienst', () => {
    assert.equal(replyValid({ kind: 'shipment', carrier: '' }), false);
    assert.equal(replyValid({ kind: 'shipment', carrier: '  ' }), false);
    assert.equal(replyValid({ kind: 'shipment', carrier: 'DHL' }), true);
    assert.equal(replyValid({ kind: 'confirmation' }), true);
    assert.equal(replyValid({ kind: 'problem', errorText: '' }), false);
    assert.equal(replyValid(null), false);
});

test('Hinweis bei Nummern ohne TEST- nur beim Testlieferanten', () => {
    assert.deepEqual(nonSandboxCodes(sandbox, '00340434161234567890, TEST-261221-ABC'), ['00340434161234567890']);
    assert.deepEqual(nonSandboxCodes(sandbox, 'TEST-1\nTEST-2'), []);
    assert.deepEqual(nonSandboxCodes({ payload: { supplierNumber: 'COMDATEK' } }, '00340434161234567890'), []);
    assert.deepEqual(trackingCodes(' a, b\na '), ['a', 'b']);
});

test('Auftragsnummer des Lieferanten vorbelegt', () => {
    assert.equal(knownReference({ supplierReference: 'CD-GT-1' }), 'CD-GT-1');
    assert.equal(knownReference({ replies: [{ kind: 'confirmation', reference: 'CD-GT-2' }] }), 'CD-GT-2');
    assert.equal(knownReference({}), '');
});
