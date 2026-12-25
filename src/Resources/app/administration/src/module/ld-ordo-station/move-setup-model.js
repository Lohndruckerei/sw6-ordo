/**
 * Einrichtung „Verschieben“ (Vertrag 1.52, admin-api.md 5.34.2, 5.34.3, 5.34.12): Raster „Von × Nach“ und Gründe, ohne Shopware-Abhängigkeit,
 * damit sie sich mit `node --test` prüfen lassen (tests/Arbeitsplatz/move-setup-model.test.mjs). Der Server prüft beim Speichern erneut
 * (MoveRules::normalizeRules); hier steht kein Name, Code oder keine ID einer Station oder eines Arbeitsplatzes.
 */

/** Zellwerte des Rasters; `none` = „–“ (keine Regel). */
export const SCOPES = ['none', 'all', 'path', 'stations'];

/** Raster aus `GET /move/setup`: `cells[from][to] = { scope, stationIds }`, `flags[id] = { moveToAll, moveDefaultTarget }`. */
export function buildGrid(setup) {
    const workspaces = (setup?.workspaces || []).map((workspace) => ({ ...workspace, stations: workspace.stations || [] }));
    const known = new Set(workspaces.map((workspace) => workspace.id));
    const cells = {};
    const flags = {};
    workspaces.forEach((from) => {
        cells[from.id] = {};
        flags[from.id] = { moveToAll: !!from.moveToAll, moveDefaultTarget: !!from.moveDefaultTarget };
        workspaces.forEach((to) => {
            if (to.id !== from.id) {
                cells[from.id][to.id] = { scope: 'none', stationIds: [] };
            }
        });
    });
    (setup?.rules || []).forEach((rule) => {
        if (!known.has(rule.fromWorkspaceId) || !known.has(rule.toWorkspaceId) || rule.fromWorkspaceId === rule.toWorkspaceId) {
            return;
        }
        const scope = SCOPES.includes(rule.scope) ? rule.scope : 'none';
        cells[rule.fromWorkspaceId][rule.toWorkspaceId] = { scope, stationIds: scope === 'stations' ? [...(rule.stationIds || [])] : [] };
    });

    return { workspaces, cells, flags };
}

/** Anfrage für `POST /move/rules`: alle Regeln (ohne „–“ und Diagonale) und die Schalter je Arbeitsplatz. */
export function rulesPayload(grid) {
    const rules = [];
    grid.workspaces.forEach((from) => grid.workspaces.forEach((to) => {
        const cell = grid.cells[from.id]?.[to.id];
        if (!cell || from.id === to.id || cell.scope === 'none') {
            return;
        }
        rules.push({
            fromWorkspaceId: from.id,
            toWorkspaceId: to.id,
            scope: cell.scope,
            ...(cell.scope === 'stations' ? { stationIds: [...cell.stationIds] } : {}),
        });
    }));
    const workspaces = grid.workspaces.map((workspace) => ({ id: workspace.id, ...grid.flags[workspace.id] }));

    return { rules, workspaces };
}

/** Zellen mit „ausgewählte Stationen …“, aber ohne Station (der Server lehnt sie ab): `[{ from, to }]`. */
export function incompleteCells(grid) {
    const result = [];
    grid.workspaces.forEach((from) => grid.workspaces.forEach((to) => {
        const cell = grid.cells[from.id]?.[to.id];
        if (cell && cell.scope === 'stations' && !cell.stationIds.length) {
            result.push({ from, to });
        }
    }));

    return result;
}

/** Arbeitsplätze, die danach nur an eigene Stationen verschieben dürfen (Warnung beim Speichern, 5.34.12). */
export function stuckWorkspaces(grid) {
    return grid.workspaces.filter((from) => !grid.flags[from.id]?.moveToAll
        && !grid.workspaces.some((to) => to.id !== from.id && (grid.cells[from.id]?.[to.id]?.scope || 'none') !== 'none'));
}

/** Gründe aus `GET /move/setup` als bearbeitbare Zeilen, nach Reihenfolge. */
export function reasonRows(reasons) {
    return [...(reasons || [])]
        .sort((a, b) => (Number(a.position) || 0) - (Number(b.position) || 0))
        .map((reason) => ({
            id: reason.id,
            de: reason.label?.['de-DE'] || '',
            en: reason.label?.['en-GB'] || '',
            active: reason.active !== false,
            workspaceIds: Array.isArray(reason.workspaceIds) ? [...reason.workspaceIds] : [],
            used: !!reason.used,
            position: Number(reason.position) || 0,
            original: reason,
        }));
}

/** Anfrage für `POST /move/reason` je Zeile; `position` = Platz in der Liste (10, 20, …). Leere „nur für“ = überall (`null`). */
export function reasonPayload(row, index) {
    return {
        ...(row.id ? { id: row.id } : {}),
        label: { 'de-DE': row.de.trim(), 'en-GB': row.en.trim() || row.de.trim() },
        active: !!row.active,
        workspaceIds: row.workspaceIds.length ? [...row.workspaceIds] : null,
        position: (index + 1) * 10,
    };
}

/** Hat sich eine Zeile gegenüber dem Server geändert (neu, Text, Schalter, „nur für“, Platz)? */
export function reasonChanged(row, index) {
    const original = row.original;
    if (!row.id || !original) {
        return row.de.trim() !== '';
    }
    const payload = reasonPayload(row, index);
    const before = Array.isArray(original.workspaceIds) ? [...original.workspaceIds].sort().join(',') : '';
    const after = payload.workspaceIds ? [...payload.workspaceIds].sort().join(',') : '';

    return payload.label['de-DE'] !== (original.label?.['de-DE'] || '')
        || payload.label['en-GB'] !== (original.label?.['en-GB'] || original.label?.['de-DE'] || '')
        || payload.active !== (original.active !== false)
        || before !== after
        || payload.position !== (Number(original.position) || 0);
}
