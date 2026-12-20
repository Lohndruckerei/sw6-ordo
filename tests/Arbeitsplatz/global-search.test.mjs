import test from 'node:test';
import assert from 'node:assert/strict';
import { firstArea, globalSearchRoute, isRunSheetCode } from '../../src/Resources/app/administration/src/module/ld-ordo/global-search.js';

test('Laufzettel-Code erkannt', () => {
    assert.equal(isRunSheetCode('LD:270001:1'), true);
    assert.equal(isRunSheetCode(' ld : 270001'), true);
    assert.equal(isRunSheetCode('LDÖ270001Ö2'), true);
    assert.equal(isRunSheetCode('LD:'), false);
    assert.equal(isRunSheetCode('LDX'), false);
    assert.equal(isRunSheetCode('Müller'), false);
    assert.equal(isRunSheetCode(null), false);
});

test('Ziel: erster erlaubter Bereich mit Begriff', () => {
    assert.equal(firstArea(() => false), 'service');
    const route = globalSearchRoute(' LD:270001:1 ', () => true);
    assert.equal(route.name, 'ld.ordo.workspace');
    assert.equal(route.query.term, 'LD:270001:1');
    assert.equal(typeof route.params.area, 'string');
});
