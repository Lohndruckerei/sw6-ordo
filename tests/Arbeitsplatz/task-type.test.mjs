// G-21 (Gesamttest 21.12.): eigene Beschriftung der Aufgabe „Daten fehlen“ nach einer unbeantworteten Fehlermeldung.
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { taskTypeKey } from '../../src/Resources/app/administration/src/module/ld-ordo/constants.js';

test('Proba-Status customer_action → „Kunde reagiert nicht auf Fehlermeldung“', () => {
    assert.equal(taskTypeKey('artwork_missing', { status: 'customer_action' }), 'artwork_customer_action');
    assert.equal(taskTypeKey('artwork_missing', { status: 'missing' }), 'artwork_missing');
    assert.equal(taskTypeKey('artwork_missing'), 'artwork_missing');
    assert.equal(taskTypeKey('approval_missing', { status: 'customer_action' }), 'approval_missing');
});

test('Text in beiden Sprachen', () => {
    for (const lang of ['de-DE', 'en-GB']) {
        const snippets = JSON.parse(readFileSync(new URL(`../../src/Resources/app/administration/src/snippet/${lang}.json`, import.meta.url)));
        assert.ok(snippets['ld-ordo'].tasks.types.artwork_customer_action, lang);
    }
});
