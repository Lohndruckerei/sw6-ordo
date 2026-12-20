import { test } from 'node:test';
import assert from 'node:assert/strict';
import { decisionDefaults } from '../../src/Resources/app/administration/src/module/ld-ordo/component/lo-complaint-file/complaint.js';

// Testtag 20.12. A4: Entscheidungsdialog mit dem Vorschlag des Kunden vorbelegen
test('Preisnachlass: Wunschbetrag brutto vorbelegt', () => {
    assert.deepEqual(decisionDefaults({ proposalType: 'price_reduction', proposalAmount: { net: 8.4, gross: 10 }, proposalPercent: null }),
        { resolution: 'price_reduction', amountKind: 'gross', amount: 10, percent: null });
});

test('Preisnachlass: Wunsch in Prozent', () => {
    assert.deepEqual(decisionDefaults({ proposalType: 'price_reduction', proposalAmount: null, proposalPercent: 20 }),
        { resolution: 'price_reduction', amountKind: 'percent', amount: null, percent: 20 });
});

test('Andere Vorschläge nur die Art, ohne Vorschlag leer', () => {
    assert.deepEqual(decisionDefaults({ proposalType: 'reproduction' }), { resolution: 'reproduction', amountKind: 'net', amount: null, percent: null });
    assert.deepEqual(decisionDefaults({ proposalType: null }), { resolution: null, amountKind: 'net', amount: null, percent: null });
    assert.deepEqual(decisionDefaults({ proposalType: 'unbekannt' }).resolution, null);
});
