import * as design from '../../ld-admin-design/workspace';
import { OPUS_ROUTE, OPUS_TYPE } from './station-model';
import './station.scss';

/**
 * Stationen und Arbeitsplätze, Stufe 1 „Baukasten“ (KONZEPT-STATIONEN, Vertrag 1.21 Entwurf, admin-api.md 5.12).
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
            meta: { privilege: 'ld_ordo.admin' },
        },
        // Startseiten (A1 c, Komponente ldd-workspace-home aus Admin-Design 4.0): /ordo/start/:workspaceId?, jeder angemeldete Benutzer
        ...(typeof design.workspaceHomeRoutes === 'function' ? design.workspaceHomeRoutes({ path: '/ordo/start' }) : {}),
    },
});

export const HOME_ROUTE = 'ld.ordo.station.home';

export const SETUP_ROUTE = 'ld.ordo.station.setup';

if (typeof design.registerStationNav === 'function') {
    design.registerStationNav({ endpoint: '/_action/ld-ordo/stations/mine', homeRoute: HOME_ROUTE, setupRoute: SETUP_ROUTE });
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
