// Versandart umgestellt im Protokoll der Akte (Vectura sendungen.md 8.4, Benutzer 21.12.).
// Aufruf (check-all.sh): TZ=Europe/Berlin node --no-warnings --test tests/Arbeitsplatz/
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { methodEvents, withMethodEvents } from '../../src/Resources/app/administration/src/module/ld-ordo/component/lo-order-file/vectura-method.js';

const entry = { at: '2026-12-21T21:27:33+00:00', userName: 'admin', fromName: 'Standard', toName: 'Express', shippingBefore: 11.9, shippingAfter: 0.0 };

test('ohne Feld oder ohne Vectura keine Einträge', () => {
    assert.deepEqual(methodEvents(null), []);
    assert.deepEqual(methodEvents({ customFields: null }), []);
    assert.deepEqual(methodEvents({ customFields: { ld_vectura_method_log: 'kaputt' } }), []);
    assert.deepEqual(methodEvents({ customFields: { ld_vectura_method_log: [null, { at: 'kein Datum' }] } }), []);
});

test('Eintrag wird ein Ereignis mit wer, wann, alt → neu und Versandkosten', () => {
    const [event] = methodEvents({ customFields: { ld_vectura_method_log: [entry] } });
    assert.equal(event.type, 'vectura_method_changed');
    assert.equal(event.createdAt, entry.at);
    assert.equal(event.userName, 'admin');
    assert.deepEqual(event.payload, { plugin: 'vectura', from: 'Standard', to: 'Express', shippingBefore: 11.9, shippingAfter: 0 });
});

test('mit Ordos Ereignissen nach Zeit gemischt, neueste zuerst', () => {
    const own = [{ id: 'a', createdAt: '2026-12-21T21:30:00+00:00' }, { id: 'b', createdAt: '2026-12-21T20:00:00+00:00' }];
    const back = { ...entry, at: '2026-12-21T21:27:40+00:00', fromName: 'Express', toName: 'Standard' };
    const ids = withMethodEvents(own, { customFields: { ld_vectura_method_log: [entry, back] } }).map((e) => e.id);
    assert.deepEqual(ids, ['a', `vectura-method-1-${back.at}`, `vectura-method-0-${entry.at}`, 'b']);
    assert.deepEqual(withMethodEvents(undefined, null), []);
});
