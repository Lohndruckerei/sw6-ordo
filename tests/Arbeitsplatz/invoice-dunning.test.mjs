// G-36 (Gesamttest 21.12.): Mahnstand der Rechnung auf der Zahlungskarte der Akte (Pecunia forOrders ab 1.3).
// Aufruf (check-all.sh): TZ=Europe/Berlin node --no-warnings --test tests/Arbeitsplatz/
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { isDunning, rows, statusState, statusText } from '../../src/Resources/app/administration/src/module/ld-ordo/component/lo-payment-gate/invoice-dunning.js';

const format = { day: (v) => (v ? `T:${v}` : ''), money: (v) => `${Number(v).toFixed(2)} €` };
// Akte 2610038 im Gesamttest: Zahlungserinnerung, 1. Mahnung, Mahnsperre
const notice = {
    invoiceNumber: '1016', state: 'open', closed: false, level: 2, levelName: '1. Mahnung', kind: 'notice', openAmount: 119, feeTotal: 2.5,
    dueDate: '2026-12-01', overdue: true, nextDueDate: '2026-12-28', lastNoticeAt: '2026-12-21T09:00:00+00:00', dunningBlocked: true,
    blockReason: 'Kunde klärt mit Buchhaltung', collection: false, source: 'pecunia', sourceDate: null,
};

test('Gemahnte Rechnung: nie „Zahlung geklärt“, rot, mit Stufe, Gebühr und Mahnsperre', () => {
    assert.equal(isDunning(notice), true);
    assert.equal(statusState(notice), 'error');
    assert.deepEqual(statusText(notice), { key: 'statusLevel', values: { number: '1016', level: '1. Mahnung' } });
    assert.deepEqual(rows(notice, format).map((r) => r.key), ['levelAt', 'openDue', 'feesValue', 'blockedReason']);
    assert.equal(rows(notice, format)[0].values.at, 'T:2026-12-21T09:00:00+00:00');
    assert.equal(rows(notice, format)[2].values.amount, '2.50 €');
});

test('Erinnerung ohne Sperre: gelb, nächste Stufe', () => {
    const reminder = { ...notice, level: 1, levelName: 'Zahlungserinnerung', kind: 'reminder', feeTotal: 0, dunningBlocked: false, blockReason: null };
    assert.equal(statusState(reminder), 'warn');
    assert.deepEqual(rows(reminder, format).map((r) => r.key), ['levelAt', 'openDue', 'nextValue']);
});

test('Offen, noch nicht fällig: kein Mahnwesen, Karte darf „geklärt“ zeigen', () => {
    const open = { invoiceNumber: '1017', state: 'open', closed: false, level: 0, levelName: null, kind: null, openAmount: 50, feeTotal: 0, dueDate: '2027-01-10', overdue: false };
    assert.equal(isDunning(open), false);
    assert.equal(statusState(open), 'off');
    assert.equal(statusText(open).key, 'statusOpen');
    assert.deepEqual(rows(open, format).map((r) => r.key), ['levelNone', 'openDue']);
});

test('Bezahlt nach Mahnung und Inkasso', () => {
    const paid = { ...notice, state: 'closed', closed: true, dunningBlocked: false };
    assert.equal(isDunning(paid), false);
    assert.equal(statusState(paid), 'ok');
    assert.deepEqual(statusText(paid), { key: 'statusPaidAfter', values: { number: '1016', level: '1. Mahnung' } });
    assert.deepEqual(rows(paid, format).map((r) => r.key), ['levelAt', 'feesValue']);
    assert.equal(statusText({ ...paid, level: 0, levelName: null }).key, 'statusPaid');
    assert.equal(statusText({ ...notice, collection: true }).key, 'statusCollection');
    assert.equal(statusState({ ...notice, kind: 'reminder', collection: true }), 'error');
    assert.equal(statusState(null), null);
});

test('Lexware-Stand', () => {
    assert.equal(rows({ ...notice, source: 'lexware', sourceDate: '2026-12-20' }, format).at(-1).key, 'sourceLexwareAt');
});
