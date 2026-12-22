import * as design from '../../ld-admin-design/workspace';
import { OPUS_ROUTE, OPUS_TYPE } from './station-model';
import './station.scss';
// Karte „Ordo“ in Shopwares Rolle (Vertrag 1.23, 5.14.7)
import './extension/sw-users-permissions-role-detail';
import { authHeaders } from '../../ld-admin-design/api';

/**
 * Stationen und Arbeitsplätze, Stufe 1 „Baukasten“ (KONZEPT-STATIONEN, Vertrag 1.21, admin-api.md 5.12), Stufe 3 „Rechte“ (1.23, 5.14).
 * Eigenes Modul, später aus Ordo herauslösbar. Ohne eingerichtete Ordo-Arbeitsplätze bleibt alles wie bisher (registerWorkspace 3.0).
 *
 * - Einrichtung: Route `ld.ordo.station.setup` (Vollbild im Ordo-Rahmen, Eintrag „Stationen und Arbeitsplätze“ unter „Einrichtung“).
 * - Admin-Design 4.0 (ab dem Stichtag): `registerStationNav` (Quelle der Leiste) und der Übergangstyp `opus.station` im Browser.
 *   Mit Vorlage 3.x fehlen diese Funktionen; dann passiert hier nichts weiter.
 */
const { Module, Component } = Shopware;

Component.register('lo-station-setup', () => import('./page/lo-station-setup'));
Component.register('lo-station-modal', () => import('./component/lo-station-modal'));
Component.register('lo-station-workspace', () => import('./component/lo-station-workspace'));
Component.register('lo-station-roles', () => import('./component/lo-station-roles'));
Component.register('lo-role-card', () => import('./component/lo-role-card'));
Component.register('lo-station-queue', () => import('./page/lo-station-queue'));
// Arbeitstage-Kalender (Vertrag 1.29, 5.19): Reiter „Kalender“ der Einrichtung
Component.register('lo-calendar-setup', () => import('./component/lo-calendar-setup'));

Module.register('ld-ordo-station', {
    type: 'plugin',
    name: 'ld-ordo-station',
    title: 'ld-ordo-station.setup.title',
    description: 'ld-ordo-station.setup.description',
    color: '#0B6E79',
    icon: 'regular-layout',

    routes: {
        setup: {
            component: 'lo-station-setup',
            path: '/ordo-einrichtung/:tab?',
            coreRoute: true,
            props: { default: (route) => ({ tab: route.params.tab || null }) },
            // F3 (DESIGN.md 7.46): ohne meta.privilege, sonst zeigt Shopware „Zugriff verweigert“; die Seite prüft `ld_ordo.setup`
            // selbst und zeigt ohne Recht nur eine Hinweiszeile. Menüeintrag und Server behalten das Recht.
            meta: {},
        },
        // Liste einer Ordo-Station (Vertrag 1.22, 5.13.10): Lieferant/INTERN, Bestellen, Wareneingang, Lagerprüfung, Aufgaben, Weg verlassen
        queue: {
            component: 'lo-station-queue',
            path: '/ordo-station/:stationId',
            coreRoute: true,
            props: { default: (route) => ({ stationId: route.params.stationId }) },
            meta: { privilege: 'ld_ordo_position:read' },
        },
    },
});

export const QUEUE_ROUTE = 'ld.ordo.station.queue';

/** Startseiten (A1 c): Route `ld.ordo.home` im Modul ld-ordo (nur mit Admin-Design 4.0, siehe module/ld-ordo/index.js). */
export const HOME_ROUTE = 'ld.ordo.home';

export const SETUP_ROUTE = 'ld.ordo.station.setup';

if (typeof design.registerStationNav === 'function') {
    // Ohne setupRoute: „Stationen und Arbeitsplätze“ steht schon als setup-Eintrag im Ordo-Arbeitsplatz (sonst doppelt)
    // ab 1.25 (5.16.4): Kacheln der Startseiten aus einer Anfrage `GET /home` (Admin-Design ab 4.2 liest `homeEndpoint`, ältere ignorieren es)
    design.registerStationNav({ endpoint: '/_action/ld-ordo/stations/mine', homeRoute: HOME_ROUTE, homeEndpoint: '/_action/ld-ordo/home' });
}

/**
 * Übergangstyp `opus.station` (bis Opus ihn selbst anmeldet): Ziel = erste Maschine im Opus-Arbeitsplatz, Zähler = Summe der Maschinen
 * aus den `counts` des Opus-Arbeitsplatzes (eine Abfrage für alle Stationen). Ohne Opus gibt es den Arbeitsplatz nicht; die Station
 * fällt dann aus der Leiste.
 */
if (typeof design.registerStationType === 'function') {
    const opus = () => design.workspaces()?.workspaces?.find((workspace) => workspace.route === OPUS_ROUTE) || null;
    const ids = (station) => (station?.config?.opusStationIds || []).map(String);
    const register = () => {
        const registry = design.workspaces();
        if (registry?.types instanceof Map && registry.types.has(OPUS_TYPE) && registry.types.get(OPUS_TYPE).plugin !== 'LdOrdo') {
            return; // Opus meldet den Typ selbst
        }
        design.registerStationType({
            key: OPUS_TYPE,
            plugin: 'LdOrdo',
            label: 'ld-ordo-station.types.opusStation',
            icon: 'regular-cog',
            kind: 'flow',
            privilege: 'ld_opus.viewer',
            editPrivilege: 'ld_opus.worker',
            list: (station) => (opus() && ids(station).length ? { name: OPUS_ROUTE, params: { stationId: ids(station)[0] } } : null),
            counts: async (stations) => {
                const workspace = opus();
                const counts = workspace && typeof workspace.counts === 'function' ? (await workspace.counts()) || {} : {};

                return Object.fromEntries(stations.map((station) => {
                    const values = ids(station).map((id) => counts[id]).filter((value) => value && value.count !== undefined && value.count !== null);

                    return [station.id, values.length
                        ? { count: values.reduce((sum, value) => sum + Number(value.count || 0), 0), warn: values.some((value) => value.warn) }
                        : { count: null }];
                }));
            },
        });
    };
    // Erst nach dem Laden aller Plugins prüfen, ob Opus den Typ selbst meldet
    window.setTimeout(register, 0);
}

/**
 * Ordo-Stationstypen (Vertrag 1.22, 5.13.6): Ziel ist die Stationsliste `ld.ordo.station.queue`, Zähler aus einer Abfrage für alle
 * Ordo-Stationen (`POST /stations/counts`). Knöpfe kommen in der Akte vom Server (`order/{id}/actions`), deshalb hier keine `actions`.
 */
// wie OrdoStationTypesSubscriber::TYPES (Icon, Art, Bearbeiten-Recht); Ansehen: ld_ordo_position:read
export const ORDO_TYPES = {
    'ordo.supplier': { icon: 'regular-truck', kind: 'flow', editPrivilege: 'ld_ordo.editor' },
    'ordo.order_supplier': { icon: 'regular-shopping-cart', kind: 'flow', editPrivilege: 'ld_ordo.editor' },
    'ordo.goods_in': { icon: 'regular-inbox', kind: 'flow', editPrivilege: 'ld_ordo.editor' },
    'ordo.stock_check': { icon: 'regular-check-circle', kind: 'flow', editPrivilege: 'ld_ordo_position:update' },
    'ordo.tasks': { icon: 'regular-check-square', kind: 'overview', editPrivilege: 'ld_ordo_position:update' },
    'ordo.off_path': { icon: 'regular-exclamation-triangle', kind: 'overview', editPrivilege: 'ld_ordo.chef' },
    // Stationen Stufe 4 (Vertrag 1.24, 5.15.9); ohne Pecunia gelten die Ordo-Rechte (Server)
    'ordo.payment_proof': { icon: 'regular-file-signature', kind: 'flow', editPrivilege: 'ld_pecunia.payment' },
    'ordo.handover': { icon: 'regular-inbox', kind: 'flow', editPrivilege: 'ld_pecunia.payment' },
    'ordo.partial_delivery': { icon: 'regular-truck', kind: 'overview', editPrivilege: 'ld_ordo.service' },
    // Stationen Stufe 5 (Vertrag 1.25, 5.16.8): Chef-Statistik, eigene Seite statt Stationsliste, ohne Zähler
    'ordo.statistics': { icon: 'regular-chart-bar', kind: 'overview', editPrivilege: 'ld_ordo.chef', privilege: 'ld_ordo.chef', route: 'ld.ordo.statistics' },
    // Stationen Stufe 6 (Vertrag 1.26, 5.17): eigene Seiten, Zähler über stations/counts (countable)
    'ordo.offers_open': { icon: 'regular-file-text', kind: 'flow', editPrivilege: 'ld_ordo.service', privilege: 'ld_ordo.viewer', route: 'ld.ordo.offers-open', countable: true },
    'ordo.inquiries': { icon: 'regular-comments', kind: 'flow', editPrivilege: 'ld_ordo.service', privilege: 'ld_ordo.viewer', route: 'ld.ordo.inquiries', countable: true },
    'ordo.returns': { icon: 'regular-undo', kind: 'flow', editPrivilege: 'ld_ordo.complaint', privilege: 'ld_ordo.complaint', route: 'ld.ordo.returns', countable: true },
    // F16 (Vertrag 1.43.5): offene Reklamationen, Kundenservice bearbeitet, Chefin sieht an
    'ordo.complaints': { icon: 'regular-exclamation-triangle', kind: 'flow', editPrivilege: 'ld_ordo.complaint', privilege: 'ld_ordo.viewer', route: 'ld.ordo.complaints-open', countable: true },
};

/**
 * Zählvertrag 1.44 (admin-api.md 5.27): Antwort von `stations/counts` (`{todo, info, warn}`) in die Form des Rahmens bis Admin-Design 4.16
 * (`{count, warn, info: bool}`): Arbeit zählt, reine Info grau; `todo: null` bleibt unbekannt (nie 0).
 */
export function toFrame(row) {
    if (!row || row.todo === null || row.todo === undefined) {
        return row && row.count !== undefined && row.count !== null && row.todo === undefined
            ? { count: Number(row.count || 0), warn: !!row.warn }
            : { count: null };
    }
    const todo = Number(row.todo || 0);
    const info = Number(row.info || 0);
    if (todo === 0 && info > 0) {
        return { count: info, info: true, todo, infoCount: info };
    }

    return { count: todo, warn: !!row.warn, todo, infoCount: info };
}

if (typeof design.registerStationType === 'function') {
    const http = () => Shopware.Application.getContainer('init').httpClient;
    let pending = null;
    // Mehrere Typen fragen beim selben Leistenaufbau gleichzeitig: eine Anfrage für alle Ordo-Stationen
    const counts = (stations) => {
        if (!pending) {
            pending = { ids: new Set(), promise: null };
            pending.promise = new Promise((resolve) => { window.setTimeout(resolve, 0); }).then(() => {
                const ids = [...pending.ids];
                pending = null;

                return http().post('/_action/ld-ordo/stations/counts', { stationIds: ids }, {
                    headers: authHeaders(),
                }).then((response) => response.data || {}).catch(() => ({}));
            });
        }
        stations.forEach((station) => pending.ids.add(station.id));
        const { promise } = pending;

        // Zählvertrag 1.44 (5.27): `todo` ist Arbeit; nur Info (Lieferanten, INTERN, Leitstand) erscheint grau (`info: true`, Admin-Design 4.9)
        return promise.then((data) => Object.fromEntries(stations.map((station) => [station.id, toFrame(data[station.id])])));
    };

    Object.entries(ORDO_TYPES).forEach(([key, type]) => {
        design.registerStationType({
            key,
            plugin: 'LdOrdo',
            label: `ld-ordo-station.types.${key.replace('ordo.', '').replace(/_([a-z])/g, (match, letter) => letter.toUpperCase())}`,
            icon: type.icon,
            kind: type.kind,
            privilege: type.privilege || 'ld_ordo_position:read',
            editPrivilege: type.editPrivilege,
            list: (station) => (type.route ? { name: type.route } : { name: QUEUE_ROUTE, params: { stationId: station.id } }),
            counts: type.route && !type.countable ? (stations) => Promise.resolve(Object.fromEntries(stations.map((station) => [station.id, { count: null }]))) : counts,
        });
    });
}
