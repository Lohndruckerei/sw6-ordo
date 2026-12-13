// Stationen und Arbeitsplätze, Stufe 1 (Vertrag 1.21 Entwurf, admin-api.md 5.12): Einträge, Vorschläge, Zähler, Abschalten.
import test from 'node:test';
import assert from 'node:assert/strict';
import {
    buildOffers, collectEntries, deactivateMode, listKey, loadCounts, move, parseListKey, stationCount, stationState,
} from '../../src/Resources/app/administration/src/module/ld-ordo-station/station-model.js';

const OPUS_A = 'a'.repeat(32);
const OPUS_B = 'b'.repeat(32);
const registry = {
    workspaces: [
        { route: 'ld.ordo.workspace', title: 'Ordo', icon: 'regular-clipboard', overview: true, entries: () => [{ name: 'chef' }], counts: async () => ({ artwork: { count: 2 } }) },
        {
            route: 'ld.proba.workspace',
            title: 'Proba',
            entries: [{ name: 'eingang', label: 'Eingang', icon: 'regular-inbox' }, { name: 'setup', label: 'Einrichtung', setup: true }],
            counts: async () => ({ eingang: { count: 3, warn: true } }),
        },
        { route: 'ld.opus.workspace', title: 'Opus', entries: async () => [{ name: OPUS_A, label: 'RIP' }, { name: OPUS_B, label: 'Mimaki A' }], counts: async () => ({ [OPUS_A]: { count: 1 }, [OPUS_B]: { count: 4, warn: true } }) },
        { route: 'ld.fremd.workspace', title: 'Fremd', entries: [{ name: 'x' }] },
        { route: 'ld.vectura.dispatch', title: 'Versand', entries: () => { throw new Error('kaputt'); } },
    ],
};
const LIST = { 'ld.ordo.workspace': 'ordo', 'ld.proba.workspace': 'proba', 'ld.opus.workspace': 'opus', 'ld.vectura.dispatch': 'vectura' };

test('Listen-Schlüssel hin und zurück', () => {
    assert.equal(listKey('ld.proba.workspace', 'eingang'), 'list:ld.proba.workspace/eingang');
    assert.deepEqual(parseListKey('list:ld.proba.workspace/eingang'), { route: 'ld.proba.workspace', entry: 'eingang' });
    assert.equal(parseListKey('opus.station'), null);
});

test('Einträge: nur bekannte Routen, ohne Einrichtung, Ordo immer alle fünf Bereiche, kaputte Einträge übergangen', async () => {
    const entries = await collectEntries(registry, LIST, { areaLabel: (area) => `ld-ordo.workspace.areas.${area}.tab` });
    assert.deepEqual(entries.filter((e) => e.route === 'ld.ordo.workspace').map((e) => e.entry), ['chef', 'service', 'artwork', 'production', 'shipping']);
    assert.equal(entries.find((e) => e.entry === 'chef').overview, true);
    assert.equal(entries.find((e) => e.entry === 'artwork').overview, false);
    assert.deepEqual(entries.filter((e) => e.route === 'ld.proba.workspace').map((e) => e.entry), ['eingang']);
    assert.equal(entries.some((e) => e.route === 'ld.fremd.workspace'), false);
    assert.equal(entries.some((e) => e.route === 'ld.vectura.dispatch'), false);
});

test('Vorschläge: Opus als opus.station, vorhandene Stationen fallen weg', async () => {
    const entries = await collectEntries(registry, LIST);
    const stations = [
        { typeKey: 'list:ld.proba.workspace/eingang', config: {} },
        { typeKey: 'opus.station', config: { opusStationIds: [OPUS_A.toUpperCase()] } },
    ];
    const offers = buildOffers({ entries, stations, types: [{ key: 'opus.station' }] });
    assert.equal(offers.some((o) => o.typeKey === 'list:ld.proba.workspace/eingang'), false);
    const opus = offers.filter((o) => o.typeKey === 'opus.station');
    assert.deepEqual(opus.map((o) => o.config.opusStationIds[0]), [OPUS_B]);
    assert.equal(opus[0].name, 'Mimaki A');
    assert.equal(offers.filter((o) => o.typeKey.startsWith('list:ld.ordo.workspace/')).length, 5);
});

test('Vorschläge: ohne Server-Typ opus.station wird die Maschine eine Liste; Server-Angebote nur, wenn noch nicht eingerichtet', async () => {
    const entries = await collectEntries(registry, LIST);
    const offers = buildOffers({
        entries,
        stations: [{ typeKey: `list:ld.opus.workspace/${OPUS_A}`, config: {} }, { typeKey: 'x.y', config: { a: 1 } }],
        serverOffers: [{ key: 'x.y.1', typeKey: 'x.y', name: 'Eins', config: { a: 1 } }, { key: 'x.y.2', typeKey: 'x.y', name: 'Zwei', config: { a: 2 } }],
        types: [],
    });
    assert.deepEqual(offers.filter((o) => o.typeKey.startsWith('list:ld.opus.workspace/')).map((o) => o.typeKey), [`list:ld.opus.workspace/${OPUS_B}`]);
    assert.deepEqual(offers.filter((o) => o.source === 'server').map((o) => o.key), ['x.y.2']);
});

test('Zähler: Liste aus dem Eintrag, opus.station als Summe mit Warnung, unbekannt null', async () => {
    const stations = [
        { typeKey: 'list:ld.proba.workspace/eingang' },
        { typeKey: 'opus.station', config: { opusStationIds: [OPUS_A, OPUS_B] } },
        { typeKey: 'list:ld.ordo.workspace/artwork' },
        { typeKey: 'list:ld.ordo.workspace/shipping' },
        { typeKey: 'andere.art' },
    ];
    const counts = await loadCounts(registry, stations);
    assert.deepEqual(Object.keys(counts).sort(), ['ld.opus.workspace', 'ld.ordo.workspace', 'ld.proba.workspace']);
    assert.deepEqual(stationCount(stations[0], counts), { count: 3, warn: true });
    assert.deepEqual(stationCount(stations[1], counts), { count: 5, warn: true });
    assert.deepEqual(stationCount(stations[2], counts), { count: 2, warn: false });
    assert.equal(stationCount(stations[3], counts), null);
    assert.equal(stationCount(stations[4], counts), null);
});

test('Status und Abschalten (A3)', () => {
    assert.equal(stationState({ available: false, active: true }), 'missing');
    assert.equal(stationState({ available: true, active: false }), 'off');
    assert.equal(stationState({ available: true, active: true, hidden: true }), 'hidden');
    assert.equal(stationState({ available: true, active: true, hidden: false }), 'active');
    assert.equal(deactivateMode({ typeKey: 'list:ld.ordo.workspace/artwork' }, null), 'server');
    assert.equal(deactivateMode({ typeKey: 'list:ld.proba.workspace/eingang' }, null), 'unknown');
    assert.equal(deactivateMode({ typeKey: 'list:ld.proba.workspace/eingang' }, { count: 2 }), 'hide');
    assert.equal(deactivateMode({ typeKey: 'list:ld.proba.workspace/eingang' }, { count: 0 }), 'deactivate');
});

test('Reihenfolge verschieben', () => {
    assert.deepEqual(move(['a', 'b', 'c'], 0, 1), ['b', 'a', 'c']);
    assert.deepEqual(move(['a', 'b', 'c'], 2, 1), ['a', 'b', 'c']);
    assert.deepEqual(move(['a', 'b', 'c'], 2, -2), ['c', 'a', 'b']);
});

test('Server-Vorschläge ohne Plugin bekommen das Plugin ihres Typs (Ordo-Typen 1.22)', async () => {
    const { buildOffers } = await import('../../src/Resources/app/administration/src/module/ld-ordo-station/station-model.js');
    const offers = buildOffers({
        serverOffers: [{ key: 'ordo.supplier.internal', typeKey: 'ordo.supplier', name: 'INTERN', config: { internal: true } }],
        types: [{ key: 'ordo.supplier', plugin: 'ordo', kind: 'flow' }],
    });
    assert.equal(offers[0].plugin, 'ordo');
});
