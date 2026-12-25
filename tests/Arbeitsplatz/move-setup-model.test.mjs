// Einrichtung „Verschieben“ (Vertrag 1.52, admin-api.md 5.34.2, 5.34.3, 5.34.12): Raster „Von × Nach“ und Gründe
import test from 'node:test';
import assert from 'node:assert/strict';
import {
    buildGrid, incompleteCells, reasonChanged, reasonPayload, reasonRows, rulesPayload, stuckWorkspaces,
} from '../../src/Resources/app/administration/src/module/ld-ordo-station/move-setup-model.js';

const SETUP = {
    workspaces: [
        { id: 'ws', name: 'Kundenservice', moveToAll: true, moveDefaultTarget: true, stations: [{ id: 's1', name: 'Kundenservice' }] },
        { id: 'wp', name: 'Produktion', moveToAll: false, moveDefaultTarget: false, stations: [{ id: 'p1', name: 'Mimaki A' }, { id: 'p2', name: 'Mimaki B' }] },
        { id: 'wl', name: 'Logistik', moveToAll: false, moveDefaultTarget: false, stations: [{ id: 'l1', name: 'Verpackung' }] },
    ],
    rules: [
        { fromWorkspaceId: 'wp', toWorkspaceId: 'ws', scope: 'all', stationIds: null },
        { fromWorkspaceId: 'wp', toWorkspaceId: 'wl', scope: 'stations', stationIds: ['l1'] },
        { fromWorkspaceId: 'wp', toWorkspaceId: 'wp', scope: 'all' },
        { fromWorkspaceId: 'gone', toWorkspaceId: 'ws', scope: 'all' },
    ],
    reasons: [
        { id: 'r2', label: { 'de-DE': 'Maschine belegt', 'en-GB': 'Machine busy' }, active: true, position: 20, workspaceIds: ['wp'], used: false },
        { id: 'r1', label: { 'de-DE': 'Material fehlt', 'en-GB': 'Material missing' }, active: true, position: 10, workspaceIds: null, used: true },
    ],
};

test('Raster aus dem Setup: Diagonale und unbekannte Arbeitsplätze ohne Zelle, sonst „–“', () => {
    const grid = buildGrid(SETUP);
    assert.equal(grid.cells.wp.wp, undefined);
    assert.deepEqual(grid.cells.wp.ws, { scope: 'all', stationIds: [] });
    assert.deepEqual(grid.cells.wp.wl, { scope: 'stations', stationIds: ['l1'] });
    assert.deepEqual(grid.cells.wl.ws, { scope: 'none', stationIds: [] });
    assert.deepEqual(grid.flags.ws, { moveToAll: true, moveDefaultTarget: true });
});

test('Speichern: Regeln ohne „–“, Stationen nur bei „ausgewählte“, Schalter je Arbeitsplatz', () => {
    const grid = buildGrid(SETUP);
    grid.cells.wl.wp.scope = 'path';
    const payload = rulesPayload(grid);
    assert.deepEqual(payload.rules, [
        { fromWorkspaceId: 'wp', toWorkspaceId: 'ws', scope: 'all' },
        { fromWorkspaceId: 'wp', toWorkspaceId: 'wl', scope: 'stations', stationIds: ['l1'] },
        { fromWorkspaceId: 'wl', toWorkspaceId: 'wp', scope: 'path' },
    ]);
    assert.deepEqual(payload.workspaces, [
        { id: 'ws', moveToAll: true, moveDefaultTarget: true },
        { id: 'wp', moveToAll: false, moveDefaultTarget: false },
        { id: 'wl', moveToAll: false, moveDefaultTarget: false },
    ]);
});

test('Warnung: Arbeitsplatz darf nirgends hin (außer „darf zu allen“); „ausgewählte“ ohne Station', () => {
    const grid = buildGrid(SETUP);
    assert.deepEqual(stuckWorkspaces(grid).map((workspace) => workspace.id), ['wl']);
    grid.cells.wl.ws.scope = 'all';
    assert.deepEqual(stuckWorkspaces(grid), []);
    grid.cells.wl.wp = { scope: 'stations', stationIds: [] };
    assert.deepEqual(incompleteCells(grid).map(({ from, to }) => `${from.id}>${to.id}`), ['wl>wp']);
});

test('Gründe: nach Reihenfolge, Platz 10/20/…, leeres „nur für“ = überall, Änderungen erkannt', () => {
    const rows = reasonRows(SETUP.reasons);
    assert.deepEqual(rows.map((row) => row.id), ['r1', 'r2']);
    assert.equal(rows[0].used, true);
    assert.deepEqual(reasonPayload(rows[0], 0), { id: 'r1', label: { 'de-DE': 'Material fehlt', 'en-GB': 'Material missing' }, active: true, workspaceIds: null, position: 10 });
    assert.equal(reasonChanged(rows[0], 0), false);
    assert.equal(reasonChanged(rows[1], 1), false);
    assert.equal(reasonChanged(rows[1], 0), true);
    rows[0].active = false;
    assert.equal(reasonChanged(rows[0], 0), true);
    const fresh = { id: null, de: ' Falsche Station ', en: '', active: true, workspaceIds: [], original: null };
    assert.equal(reasonChanged(fresh, 2), true);
    assert.deepEqual(reasonPayload(fresh, 2), { label: { 'de-DE': 'Falsche Station', 'en-GB': 'Falsche Station' }, active: true, workspaceIds: null, position: 30 });
    assert.equal(reasonChanged({ ...fresh, de: ' ' }, 2), false);
});
