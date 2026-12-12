// A1 (Vertrag 1.20, 5.11.3): Bereiche, die ein registrierter Fach-Arbeitsplatz ersetzt
import test from 'node:test';
import assert from 'node:assert/strict';
import { replacedAreas, visibleAreas } from '../../src/Resources/app/administration/src/module/ld-ordo/page/lo-workspace/areas.js';

const ALL = ['chef', 'service', 'artwork', 'production', 'shipping'];
const registry = (...prefixes) => ({ workspaces: prefixes.map((privilegePrefix) => ({ privilegePrefix })) });

test('ohne Register oder ohne Fach-Arbeitsplätze bleiben alle Bereiche', () => {
    assert.deepEqual(visibleAreas(ALL, null), ALL);
    assert.deepEqual(visibleAreas(ALL, registry('ld_ordo.')), ALL);
});

test('Proba, Opus und Vectura blenden ihren Bereich aus, chef und service bleiben', () => {
    assert.deepEqual(visibleAreas(ALL, registry('ld_ordo.', 'ld_proba.')), ['chef', 'service', 'production', 'shipping']);
    assert.deepEqual(visibleAreas(ALL, registry('ld_proba.', 'ld_opus.', 'ld_vectura.')), ['chef', 'service']);
    assert.deepEqual(replacedAreas(registry('ld_vectura.')), ['shipping']);
});
