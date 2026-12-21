// G-35 (Gesamttest 21.12.): Ersatz und Geld im Dialog „Entscheiden“ der Retoure – Warnung, Mengenvorschlag, Bestätigung.
// Aufruf (check-all.sh): TZ=Europe/Berlin node --no-warnings --test tests/Arbeitsplatz/
import { test } from 'node:test';
import assert from 'node:assert/strict';
import {
    decidePayload, needsConfirmation, nothingLeft, showWarning, suggestedQuantities,
} from '../../src/Resources/app/administration/src/module/ld-ordo-service/component/lo-return-detail/double-settlement.js';

const conflicts = [{ orderLineItemId: 'aa', label: 'Flyer', returned: 3, replaced: 1, sources: ['Neuproduktion RK-10003'], suggested: 2, overlap: 1 }];
const positions = [{ orderLineItemId: 'aa', quantity: 3 }, { orderLineItemId: 'bb', quantity: 2 }];

test('Warnung nur bei Erstattung mit laufendem Ersatz', () => {
    assert.equal(showWarning('refund_full', conflicts), true);
    assert.equal(showWarning('refund_partial', conflicts), true);
    assert.equal(showWarning('replacement', conflicts), false);
    assert.equal(showWarning('none', conflicts), false);
    assert.equal(showWarning('refund_full', []), false);
});

test('Vorschlag ist um das Ersetzte gekürzt und braucht keine Bestätigung', () => {
    const q = suggestedQuantities(conflicts);
    assert.deepEqual(q, { aa: 2 });
    assert.equal(needsConfirmation('refund_full', conflicts, q), false);
    assert.deepEqual(decidePayload('refund_full', conflicts, q, false), { refundQuantities: { aa: 2 } });
});

test('Volle Menge trotz Ersatz nur mit Häkchen', () => {
    const q = { aa: 3 };
    assert.equal(needsConfirmation('refund_full', conflicts, q), true);
    assert.deepEqual(decidePayload('refund_full', conflicts, q, false), { refundQuantities: { aa: 3 } });
    assert.deepEqual(decidePayload('refund_full', conflicts, q, true), { refundQuantities: { aa: 3 }, confirmDoubleSettlement: true });
    assert.deepEqual(decidePayload('refund_full', conflicts, { aa: 9 }, true).refundQuantities, { aa: 3 });
    assert.deepEqual(decidePayload('none', conflicts, q, true), {});
});

test('Nichts mehr zu erstatten', () => {
    assert.equal(nothingLeft([positions[0]], conflicts, { aa: 0 }), true);
    assert.equal(nothingLeft(positions, conflicts, { aa: 0 }), false);
    assert.equal(nothingLeft([positions[0]], conflicts, { aa: 1 }), false);
});
