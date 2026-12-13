/**
 * Stationen und Arbeitsplätze, Stufe 1 (Vertrag 1.21 Entwurf, admin-api.md 5.12): reine Logik ohne Shopware, mit node --test geprüft
 * (tests/Arbeitsplatz/station-model.test.mjs).
 *
 * Typ „Liste“ (Übergang, Admin-Design 4.0): Jeder `entries`-Eintrag (ohne `setup`) eines Arbeitsplatzes aus registerWorkspace ist ein
 * Stationstyp `list:<route>/<eintrag>`. Opus-Maschinen schlägt die Einrichtung als Typ `opus.station` vor (`config.opusStationIds`),
 * damit mehrere Maschinen eine Station bilden können.
 */

export const LIST_PREFIX = 'list:';
export const ORDO_ROUTE = 'ld.ordo.workspace';
export const OPUS_ROUTE = 'ld.opus.workspace';
export const OPUS_TYPE = 'opus.station';
/** Ordo-Bereiche in fester Reihenfolge (gleich wie constants.js AREAS und PHP OrdoStationTypesSubscriber::AREAS). */
export const ORDO_AREAS = ['chef', 'service', 'artwork', 'production', 'shipping'];

export function listKey(route, entry) {
    return `${LIST_PREFIX}${route}/${entry}`;
}

/** `list:<route>/<eintrag>` → { route, entry } oder null. */
export function parseListKey(key) {
    const match = /^list:([^/]+)\/(.+)$/.exec(String(key || ''));

    return match ? { route: match[1], entry: match[2] } : null;
}

/**
 * Einträge aller angemeldeten Arbeitsplätze, die Stationen werden können (ohne `setup`), nur für Routen, die der Server kennt
 * (`listWorkspaces` aus `stations/setup`). Ordo bietet immer alle fünf Bereiche an, auch die, die im Ordo-Arbeitsplatz gerade
 * ausgeblendet sind (5.11.3). `areaLabel(area)` liefert den Snippet-Schlüssel eines Ordo-Bereichs.
 * → [{ route, plugin, title, entry, label, icon, overview }]
 */
export async function collectEntries(registry, listWorkspaces, { areaLabel = (area) => area, areaIcon = () => null } = {}) {
    const result = [];
    const known = listWorkspaces || {};
    for (const workspace of registry?.workspaces || []) {
        if (!known[workspace.route]) {
            continue;
        }
        const base = { route: workspace.route, plugin: known[workspace.route], title: workspace.title, overview: !!workspace.overview };
        if (workspace.route === ORDO_ROUTE) {
            ORDO_AREAS.forEach((area) => result.push({ ...base, entry: area, label: areaLabel(area), icon: areaIcon(area) || workspace.icon, overview: area === 'chef' }));
            continue;
        }
        let entries = [];
        try {
            entries = typeof workspace.entries === 'function' ? await workspace.entries() : (workspace.entries || []);
        } catch {
            entries = [];
        }
        (entries || []).filter((entry) => entry && entry.name && !entry.setup).forEach((entry) => result.push({
            ...base,
            entry: String(entry.name),
            label: entry.label || String(entry.name),
            icon: entry.icon || workspace.icon || null,
        }));
    }

    return result;
}

/** Opus-Stations-IDs, die schon eine Ordo-Station abdeckt (Typ `opus.station` oder Liste aus dem Opus-Arbeitsplatz). */
function coveredOpusIds(stations) {
    const ids = new Set();
    (stations || []).forEach((station) => {
        if (station.typeKey === OPUS_TYPE) {
            (station.config?.opusStationIds || []).forEach((id) => ids.add(String(id).toLowerCase()));
        }
        const list = parseListKey(station.typeKey);
        if (list && list.route === OPUS_ROUTE) {
            ids.add(String(list.entry).toLowerCase());
        }
    });

    return ids;
}

/**
 * Vorschläge neuer Stationen (A2): jeder Eintrag, für den es noch keine Station gibt (Opus-Maschinen als `opus.station`, nur wenn
 * der Server den Typ kennt), dazu die Angebote der Plugins vom Server, deren Ziel noch nicht eingerichtet ist.
 * → [{ key, typeKey, name, icon, kind, config, plugin, source: 'entry'|'server', label? }]
 */
export function buildOffers({ entries = [], stations = [], serverOffers = [], types = [] }) {
    const used = new Set((stations || []).map((station) => station.typeKey));
    const opusCovered = coveredOpusIds(stations);
    const hasOpusType = (types || []).some((type) => type.key === OPUS_TYPE);
    const offers = [];
    entries.forEach((entry) => {
        if (entry.route === OPUS_ROUTE && hasOpusType) {
            if (opusCovered.has(entry.entry.toLowerCase())) {
                return;
            }
            offers.push({
                key: `${OPUS_TYPE}:${entry.entry}`,
                typeKey: OPUS_TYPE,
                name: entry.label,
                icon: entry.icon,
                kind: 'flow',
                config: { opusStationIds: [entry.entry] },
                plugin: entry.plugin,
                source: 'entry',
            });

            return;
        }
        const key = listKey(entry.route, entry.entry);
        if (used.has(key)) {
            return;
        }
        offers.push({
            key,
            typeKey: key,
            name: entry.label,
            icon: entry.icon,
            kind: entry.overview ? 'overview' : 'flow',
            config: {},
            plugin: entry.plugin,
            source: 'entry',
        });
    });
    (serverOffers || []).forEach((offer) => {
        const same = (stations || []).some((station) => station.typeKey === offer.typeKey
            && JSON.stringify(station.config || {}) === JSON.stringify({ ...(station.config || {}), ...(offer.config || {}) }));
        if (!same) {
            // Plugin des Vorschlags aus seinem Typ, wenn der Server es nicht mitschickt (Ordo-Typen, 1.22)
            const type = (types || []).find((item) => item.key === offer.typeKey);
            offers.push({ ...offer, plugin: offer.plugin || type?.plugin || null, kind: offer.kind || type?.kind || 'flow', source: 'server' });
        }
    });

    return offers;
}

/**
 * Zähler je Station aus den `counts` der Arbeitsplätze (eine Abfrage je Arbeitsplatz, wie die Leiste):
 * `counts` = { <route>: { <eintrag>: { count, warn } } }. Typ „Liste“ = Zähler des Eintrags, `opus.station` = Summe der Maschinen,
 * Warnung, wenn eine warnt. Unbekannt → null.
 */
export function stationCount(station, counts) {
    const list = parseListKey(station?.typeKey);
    if (list) {
        const value = counts?.[list.route]?.[list.entry];

        return value && value.count !== undefined && value.count !== null ? { count: Number(value.count), warn: !!value.warn } : null;
    }
    if (station?.typeKey === OPUS_TYPE) {
        const values = (station.config?.opusStationIds || []).map((id) => counts?.[OPUS_ROUTE]?.[id]).filter((value) => value && value.count !== undefined && value.count !== null);
        if (!values.length) {
            return null;
        }

        return { count: values.reduce((sum, value) => sum + Number(value.count || 0), 0), warn: values.some((value) => value.warn) };
    }

    return null;
}

/** Zähler der Arbeitsplätze, die die Stationen brauchen: { <route>: { <eintrag>: { count, warn } } }; Fehler einzelner → leer. */
export async function loadCounts(registry, stations) {
    const routes = new Set();
    (stations || []).forEach((station) => {
        const list = parseListKey(station.typeKey);
        if (list) {
            routes.add(list.route);
        } else if (station.typeKey === OPUS_TYPE) {
            routes.add(OPUS_ROUTE);
        }
    });
    const result = {};
    await Promise.all([...routes].map(async (route) => {
        const workspace = (registry?.workspaces || []).find((item) => item.route === route);
        if (!workspace || typeof workspace.counts !== 'function') {
            return;
        }
        try {
            result[route] = (await workspace.counts()) || {};
        } catch {
            result[route] = {};
        }
    }));

    return result;
}

/** Status einer Station für die Liste: off (abgeschaltet), err (Plugin fehlt), warn (ausgeblendet), ok. */
export function stationState(station) {
    if (!station.available) {
        return 'missing';
    }
    if (!station.active) {
        return 'off';
    }

    return station.hidden ? 'hidden' : 'active';
}

/**
 * Was die Einrichtung beim Abschalten anbietet (A3): leer → abschalten; nicht leer → nur ausblenden; Zähler unbekannt → ausblenden
 * und Hinweis. Ordo-Bereiche zählt der Server selbst (`server`).
 */
export function deactivateMode(station, count) {
    const list = parseListKey(station?.typeKey);
    if (list && list.route === ORDO_ROUTE) {
        return 'server';
    }
    if (!count) {
        return 'unknown';
    }

    return count.count > 0 ? 'hide' : 'deactivate';
}

/** Reihenfolge ändern: Element an Stelle `index` um `delta` verschieben (neue Liste). */
export function move(list, index, delta) {
    const target = index + delta;
    if (target < 0 || target >= list.length) {
        return [...list];
    }
    const copy = [...list];
    const [item] = copy.splice(index, 1);
    copy.splice(target, 0, item);

    return copy;
}
