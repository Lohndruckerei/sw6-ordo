/**
 * Startseite aus Widgets (Vertrag 1.32, admin-api.md 5.20; KONZEPT-STATIONEN §11.11): reine Hilfen ohne Shopware, getestet in
 * tests/Kern/widget-model.test.mjs. Die Seite `lo-widget-home` hält die Widgets wie `GET /widgets` sie liefert.
 */

export const NOW = 'ordo.now';

/** Gespeichertes Layout aus den Widgets der Seite: [{ key, size, settings }]. */
export function layoutOf(items) {
    return (items || []).map((item) => ({ key: item.key, size: String(item.size || 'S').toUpperCase(), settings: { ...(item.settings || {}) } }));
}

/** ID eines Widgets wie der Server: `key`, bei Stationen `key#stationId`. */
export function widgetId(key, settings = {}) {
    return key === 'ordo.station' && settings.stationId ? `${key}#${settings.stationId}` : key;
}

/**
 * Widget aus der Bibliothek anhängen (ohne Daten; die kommen beim nächsten Laden). Doppelte (außer Stationen) und Pflicht-Widgets
 * werden nicht noch einmal angehängt.
 */
export function addWidget(items, definition, size = null, settings = {}) {
    if (!definition || definition.required) {
        return items;
    }
    const id = widgetId(definition.key, settings);
    if (items.some((item) => item.id === id)) {
        return items;
    }
    const wanted = String(size || definition.size || 'S').toUpperCase();
    const sizes = (definition.sizes || ['S']).map((value) => String(value).toUpperCase());

    return [...items, {
        id,
        key: definition.key,
        plugin: definition.plugin,
        area: definition.area,
        label: definition.label,
        description: definition.description,
        kind: definition.kind,
        size: sizes.includes(wanted) ? wanted : sizes[0],
        sizes,
        required: false,
        settings: { ...settings },
        settingsSchema: definition.settings || [],
        to: definition.to || null,
        data: null,
        fresh: true,
    }];
}

export function removeWidget(items, id) {
    return items.filter((item) => item.id !== id || item.required);
}

export function resizeWidget(items, id, size) {
    const wanted = String(size || '').toUpperCase();

    return items.map((item) => (item.id === id && (item.sizes || []).map((s) => String(s).toUpperCase()).includes(wanted)
        ? { ...item, size: wanted } : item));
}

export function applySettings(items, id, settings) {
    return items.map((item) => (item.id === id ? { ...item, settings: { ...item.settings, ...settings }, fresh: true } : item));
}

/** Anordnung der Startseite (Admin-Design 4.24 `ldd-widget-grid`): `grouped` (Vorgabe) oder `free`. */
export const GROUPED = 'grouped';
export const FREE = 'free';

export function arrangementOf(value) {
    return value === FREE ? FREE : GROUPED;
}

/** Fest oben steht nur, was Pflicht und nicht verschiebbar ist („Jetzt zu tun“); „Meine Aufgaben“ ist Pflicht, aber `movable`. */
export function isFixed(item) {
    return !!item?.required && !item?.movable;
}

/** Neue Reihenfolge aus dem Raster übernehmen; „Jetzt zu tun“ bleibt vorn, „Meine Aufgaben“ darf wandern. */
export function reorder(items, ordered) {
    const byId = new Map(items.map((item) => [item.id, item]));
    const list = (ordered || []).map((entry) => byId.get(entry.id)).filter(Boolean);
    items.forEach((item) => {
        if (!list.includes(item)) {
            list.push(item);
        }
    });

    return [...list.filter(isFixed), ...list.filter((item) => !isFixed(item))];
}

/** Stationen aus der Leiste des Rahmens (`@nav`): Map id → { count, warn, info, to, label, icon }. */
export function navStations(nav) {
    const map = new Map();
    (nav?.workspaces || []).forEach((workspace) => (workspace.stations || []).forEach((station) => {
        if (!map.has(station.id)) {
            map.set(station.id, {
                count: station.count ?? null,
                warn: !station.info && !!station.warn,
                info: !!station.info,
                to: station.to || null,
                label: station.label || station.name || '',
                icon: station.icon || null,
            });
        }
    }));

    return map;
}

/**
 * Zähler der Leiste einmischen: Stationen anderer Plugins in „Jetzt zu tun“ (`data.foreignStations`) und Stations-Widgets ohne Daten.
 * Ziel der Stations-Widgets ist immer das der Leiste (gleiches Ziel wie ein Klick links).
 */
export function withNav(items, nav) {
    const stations = navStations(nav);
    if (!stations.size) {
        return items;
    }

    return items.map((item) => {
        if (item.kind === 'station' && item.stationId) {
            const station = stations.get(item.stationId);
            if (!station) {
                return item;
            }
            // Volltest 2 A-2: Infolisten (`info`, z. B. „Heute versendet“) zeigen ihre Zahl grau, nie als Arbeit
            const data = item.data || (station.count === null ? null : {
                value: station.count, format: 'number', state: !station.info && station.warn ? 'warn' : (station.count > 0 && !station.info ? 'ok' : 'muted'),
                rows: [], series: [],
            });

            return { ...item, to: station.to || item.to, icon: item.icon || station.icon, data };
        }
        if (item.key !== NOW || !item.data) {
            return item;
        }
        const foreign = (item.data.foreignStations || [])
            .map((entry) => ({ entry, station: stations.get(entry.id) }))
            // Volltest 2 A-1/A-2: wie die Leiste (Admin-Design 4.9 AD-2) zählen Infolisten (Erledigtes, Archiv, Übergabe-Verlauf) nicht mit
            .filter(({ station }) => station && !station.info && Number(station.count) > 0)
            .map(({ entry, station }) => ({ label: entry.name || station.label, value: Number(station.count), warn: station.warn ? 1 : 0,
                stationId: entry.id, to: station.to }));
        // Ordo-Zeilen mit dem Ziel der Leiste (gleicher Arbeitsplatz wie links gewählt)
        const own = (item.data.rows || []).map((row) => (row.stationId && stations.get(row.stationId)?.to
            ? { ...row, to: stations.get(row.stationId).to } : row));
        const rows = [...own, ...foreign].sort((a, b) => (Number(b.warn > 0) - Number(a.warn > 0)) || (b.value - a.value));
        const value = rows.reduce((sum, row) => sum + Number(row.value || 0), 0);
        const warn = rows.some((row) => row.warn > 0);

        return {
            ...item,
            data: {
                ...item.data,
                rows: rows.slice(0, 8),
                value,
                state: warn ? 'warn' : (value > 0 ? 'ok' : 'muted'),
                hint: value === 0 ? item.data.hint || null : null,
            },
        };
    });
}

/**
 * G-5 (Gesamttest 21.12.), Volltest 3 W-3: alle Zeilen aus „Jetzt zu tun“ mit Arbeit. „Meine Aufgaben“ zeigt davon die, zu denen es
 * keine Positionskarten hat (`workWithoutCards`), damit Zähler und Liste aus derselben Quelle kommen. Seit Zählvertrag 1.44 stehen
 * fremde Stationen (Opus, Proba, Vectura, Pecunia) als normale Zeilen darin, nicht mehr in `foreignStations`.
 */
export function otherWork(items) {
    const now = (items || []).find((item) => item.key === NOW);

    return (now?.data?.rows || []).filter((row) => Number(row.value) > 0);
}

/** W-3: Zeilen aus `otherWork`, deren Station keine Karte in „Meine Aufgaben“ hat (fremde Stationen, „Mir zugewiesen“, nicht geladene). */
export function workWithoutCards(rows, cardStations) {
    const covered = cardStations instanceof Set ? cardStations : new Set(cardStations || []);

    return (rows || []).filter((row) => Number(row.value) > 0 && (!row.stationId || !covered.has(row.stationId)));
}

/** Gruppe der Widgets ohne Arbeitsplatz auf „Mein Tag“ (Uhr, Notiz, Suche, Chef-Zahlen …). */
export const GENERAL_GROUP = 'general';

/**
 * E-5 „eine Startseite je Person“ (Admin-Design 4.16/4.17, DESIGN.md 7.20/7.34): Gruppen für `ldd-widget-grid` auf „Mein Tag“ –
 * die eigenen Arbeitsplätze zum Bearbeiten in Reihenfolge der Leiste, dahinter „Allgemein“. Ohne Ordo-Arbeitsplätze keine Gruppen.
 */
export function homeGroups(nav, generalTitle) {
    const mine = (nav?.workspaces || []).filter((workspace) => workspace.mode !== 'view' && workspace.id);
    if (!mine.length) {
        return [];
    }

    return [
        ...mine.map((workspace) => ({ id: workspace.id, title: workspace.name || workspace.label || '', icon: workspace.icon || null })),
        { id: GENERAL_GROUP, title: generalTitle, icon: null },
    ];
}

/**
 * Arbeitsplatz eines Widgets auf „Mein Tag“ (wird nicht gespeichert, das Layout bleibt eine Liste): feste Pflicht-Widgets („Jetzt zu tun“)
 * ohne Gruppe ganz oben, bewegliche („Meine Aufgaben“) im ersten eigenen Arbeitsplatz; sonst der Arbeitsplatz aus der Antwort (`workspaceId`), aus dem Ziel (`to.query.ws`) oder der erste eigene
 * Arbeitsplatz mit der Station; alles andere unter „Allgemein“.
 */
export function withGroups(items, groups, nav = null) {
    if (!groups?.length) {
        return items;
    }
    const known = new Set(groups.map((group) => group.id));
    const byStation = new Map();
    (nav?.workspaces || []).forEach((workspace) => (workspace.stations || []).forEach((station) => {
        if (known.has(workspace.id) && !byStation.has(station.id)) {
            byStation.set(station.id, workspace.id);
        }
    }));

    return (items || []).map((item) => {
        if (isFixed(item)) {
            return { ...item, group: null };
        }
        const candidates = [item.workspaceId, item.to?.query?.ws, byStation.get(item.stationId || item.settings?.stationId)];
        // Pflicht, aber beweglich („Meine Aufgaben“, 1.53.8): in eine Gruppe, sonst läge es im festen Kopfblock und jedes Ziehen schaltete
        // auf „frei“ (Browser-Prüfung 27.12.); ohne eigenen Arbeitsplatz-Treffer in den ersten eigenen Arbeitsplatz, wo es bisher stand
        const fallback = item.required ? groups[0].id : GENERAL_GROUP;
        const group = candidates.find((id) => id && known.has(id)) || fallback;

        return { ...item, group };
    });
}

/** ISO-Kalenderwoche. */
export function isoWeek(date) {
    const day = new Date(Date.UTC(date.getFullYear(), date.getMonth(), date.getDate()));
    const weekday = day.getUTCDay() || 7;
    day.setUTCDate(day.getUTCDate() + 4 - weekday);
    const yearStart = new Date(Date.UTC(day.getUTCFullYear(), 0, 1));

    return Math.ceil((((day - yearStart) / 86400000) + 1) / 7);
}

/** Restzeit als „2 Std. 5 Min.“ bzw. „3 Tage 4 Std.“; null ohne Ziel, „jetzt“ bei 0. */
export function remaining(targetIso, now, german = true) {
    if (!targetIso) {
        return null;
    }
    const diff = Math.max(0, Math.floor((new Date(targetIso).getTime() - now.getTime()) / 60000));
    if (diff === 0) {
        return german ? 'jetzt' : 'now';
    }
    const days = Math.floor(diff / 1440);
    const hours = Math.floor((diff % 1440) / 60);
    const minutes = diff % 60;
    const parts = [];
    if (days) {
        parts.push(german ? `${days} ${days === 1 ? 'Tag' : 'Tage'}` : `${days} ${days === 1 ? 'day' : 'days'}`);
    }
    if (hours) {
        parts.push(german ? `${hours} Std.` : `${hours} h`);
    }
    if (!days && minutes) {
        parts.push(german ? `${minutes} Min.` : `${minutes} min`);
    }

    return parts.join(' ');
}

/**
 * Suchbegriff der Schnellsuche → Ziel. RT-/AF-Nummern öffnen Retouren bzw. Anfragen, alles andere die Auftragsliste mit Suchbegriff.
 */
export function searchTarget(term) {
    const value = String(term || '').trim();
    if (!value) {
        return null;
    }
    if (/^RT-?\d+$/i.test(value)) {
        return { name: 'ld.ordo.returns', query: { term: value.toUpperCase() } };
    }
    if (/^AF-?\d+$/i.test(value)) {
        return { name: 'ld.ordo.inquiries', query: { term: value.toUpperCase() } };
    }

    return { name: 'ld.ordo.list', query: { term: value } };
}
