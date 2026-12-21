// G-26 (Gesamttest 21.12.): Absender des neutralen Versands in der Akte.
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { senderLines } from '../../src/Resources/app/administration/src/module/ld-ordo/component/lo-dispatch-notes/dispatch-notes.js';

test('Absender als Zeilen', () => {
    assert.deepEqual(senderLines({ company: 'Werbetechnik Muster GmbH', name: 'Max Muster', street: 'Musterweg 5', zipcode: '90402', city: 'Nürnberg', countryIso: 'DE' }),
        ['Werbetechnik Muster GmbH', 'Max Muster', 'Musterweg 5', '90402 Nürnberg']);
    assert.deepEqual(senderLines({ company: 'X', countryIso: 'AT' }), ['X', 'AT']);
    assert.deepEqual(senderLines(null), []);
});

test('Texte in beiden Sprachen', () => {
    const keys = (lang) => Object.keys(JSON.parse(readFileSync(new URL(`../../src/Resources/app/administration/src/snippet/${lang}.json`, import.meta.url)))['ld-ordo'].dispatchNotes);
    assert.deepEqual(keys('de-DE'), keys('en-GB'));
    assert.ok(keys('de-DE').includes('enclose'));
});
