// Startseite aus Widgets (Vertrag 1.32, admin-api.md 5.20; KONZEPT-STATIONEN §11.11): Layout, Leisten-Zähler, Uhr, Countdown, Suche.
import test from 'node:test';
import assert from 'node:assert/strict';
import {
    addWidget, applySettings, isoWeek, layoutOf, NOW, otherWork, workWithoutCards, removeWidget, remaining, reorder, resizeWidget, searchTarget, widgetId, withNav,
    GENERAL_GROUP, homeGroups, withGroups, arrangementOf, isFixed, FREE, GROUPED,
} from '../../src/Resources/app/administration/src/module/ld-ordo-insight/widget-model.js';

const now = { id: NOW, key: NOW, kind: 'tile', size: 'M', sizes: ['M', 'L'], required: true, settings: {},
    data: { value: 2, rows: [{ label: 'Lagerprüfung', value: 2, warn: 0, stationId: 's1', to: { name: 'x' } }],
        foreignStations: [{ id: 'p1', name: 'Datenprüfung' }, { id: 'p2', name: 'Leer' }] } };
const clock = { id: 'ordo.clock', key: 'ordo.clock', kind: 'clock', size: 'S', sizes: ['S', 'M'], settings: {} };

test('Layout zum Speichern', () => {
    assert.deepEqual(layoutOf([now, { ...clock, size: 'm', settings: { a: 1 } }]),
        [{ key: NOW, size: 'M', settings: {} }, { key: 'ordo.clock', size: 'M', settings: { a: 1 } }]);
});

test('Hinzufügen, Entfernen, Größe, Einstellungen', () => {
    let items = [now];
    items = addWidget(items, { key: 'ordo.clock', kind: 'clock', size: 'S', sizes: ['S', 'M'], settings: [] }, 'm');
    assert.equal(items.length, 2);
    assert.equal(items[1].size, 'M');
    assert.equal(addWidget(items, { key: 'ordo.clock', sizes: ['S'] }).length, 2, 'nicht doppelt');
    assert.equal(addWidget(items, { key: NOW, required: true }).length, 2, 'Pflicht nicht doppelt');
    items = addWidget(items, { key: 'ordo.station', kind: 'station', sizes: ['S'] }, null, { stationId: 'a' });
    items = addWidget(items, { key: 'ordo.station', kind: 'station', sizes: ['S'] }, null, { stationId: 'b' });
    assert.deepEqual(items.map((i) => i.id), [NOW, 'ordo.clock', 'ordo.station#a', 'ordo.station#b']);
    assert.equal(widgetId('ordo.station', { stationId: 'a' }), 'ordo.station#a');
    items = resizeWidget(items, 'ordo.clock', 'l');
    assert.equal(items[1].size, 'M', 'L nicht erlaubt');
    items = resizeWidget(items, 'ordo.clock', 's');
    assert.equal(items[1].size, 'S');
    items = applySettings(items, 'ordo.clock', { x: true });
    assert.deepEqual(items[1].settings, { x: true });
    assert.equal(removeWidget(items, NOW).length, 4, 'Jetzt zu tun bleibt');
    assert.equal(removeWidget(items, 'ordo.clock').length, 3);
});

test('Reihenfolge aus dem Raster, Pflicht vorn', () => {
    const b = { id: 'b', key: 'b' };
    const result = reorder([now, clock, b], [{ id: 'b' }, { id: NOW }]);
    assert.deepEqual(result.map((i) => i.id), [NOW, 'b', 'ordo.clock']);
});

test('„Boxen verschieben“: Meine Aufgaben wandert, Jetzt zu tun bleibt vorn', () => {
    const mine = { id: 'ordo.my_day', key: 'ordo.my_day', kind: 'mytasks', required: true, movable: true };
    const b = { id: 'b', key: 'b' };
    assert.equal(isFixed(now), true);
    assert.equal(isFixed(mine), false);
    assert.equal(isFixed(b), false);
    // „Meine Aufgaben“ ans Ende gezogen bleibt dort, „Jetzt zu tun“ springt zurück nach vorn
    const result = reorder([now, mine, clock, b], [{ id: 'b' }, { id: 'ordo.clock' }, { id: NOW }, { id: 'ordo.my_day' }]);
    assert.deepEqual(result.map((i) => i.id), [NOW, 'b', 'ordo.clock', 'ordo.my_day']);
    // nicht entfernbar bleibt es trotzdem
    assert.equal(removeWidget([now, mine], 'ordo.my_day').length, 2);
    // neues Widget aus der Bibliothek kommt ans Ende
    assert.equal(addWidget(result, { key: 'ordo.note', kind: 'note', sizes: ['M'] }).at(-1).id, 'ordo.note');
    // im gespeicherten Layout bleibt die Reihenfolge (das Raster kennt kein position)
    assert.deepEqual(layoutOf(result).map((i) => i.key), [NOW, 'b', 'ordo.clock', 'ordo.my_day']);
});

test('Anordnung grouped/free', () => {
    assert.equal(arrangementOf('free'), FREE);
    assert.equal(arrangementOf(undefined), GROUPED);
    assert.equal(arrangementOf('egal'), GROUPED);
});

test('Zähler der Leiste in „Jetzt zu tun“ und Stations-Widgets', () => {
    const nav = { workspaces: [{ stations: [
        { id: 'p1', count: 5, warn: true, to: { name: 'ld.proba.workspace' }, label: 'Datenprüfung' },
        { id: 'p2', count: 0, to: { name: 'y' } },
        { id: 's1', count: 2, to: { name: 'ld.ordo.station.queue', params: { stationId: 's1' }, query: { ws: 'w' } } },
    ] }] };
    const station = { id: 'ordo.station#p1', key: 'ordo.station', kind: 'station', stationId: 'p1', data: null, to: null };
    const [mixedNow, mixedStation] = withNav([now, station], nav);
    assert.equal(mixedNow.data.value, 7);
    assert.equal(mixedNow.data.state, 'warn');
    assert.deepEqual(mixedNow.data.rows.map((r) => r.label), ['Datenprüfung', 'Lagerprüfung']);
    assert.deepEqual(mixedNow.data.rows[1].to.query, { ws: 'w' });
    assert.equal(mixedStation.data.value, 5);
    assert.equal(mixedStation.to.name, 'ld.proba.workspace');
    assert.deepEqual(withNav([clock], null), [clock]);
});

test('Volltest 2 A-1/A-2: Infolisten zählen nicht in „Jetzt zu tun“ und sind grau', () => {
    const nav = { workspaces: [{ stations: [
        { id: 'p1', count: 10, warn: true, info: true, to: { name: 'ld.vectura.dispatch' }, label: 'Heute versendet' },
        { id: 's1', count: 2, to: { name: 'x' } },
    ] }] };
    const station = { id: 'ordo.station#p1', key: 'ordo.station', kind: 'station', stationId: 'p1', data: null, to: null };
    const [mixedNow, mixedStation] = withNav([now, station], nav);
    assert.equal(mixedNow.data.value, 2, 'nur die Arbeit an s1');
    assert.deepEqual(mixedNow.data.rows.map((r) => r.label), ['Lagerprüfung']);
    assert.equal(mixedStation.data.value, 10);
    assert.equal(mixedStation.data.state, 'muted');
});

test('Kalenderwoche und Restzeit', () => {
    assert.equal(isoWeek(new Date(2026, 11, 16)), 51);
    assert.equal(isoWeek(new Date(2027, 0, 1)), 53);
    assert.equal(isoWeek(new Date(2026, 0, 1)), 1);
    const at = new Date('2026-12-16T10:30:00+01:00');
    assert.equal(remaining('2026-12-16T17:00:00+01:00', at), '6 Std. 30 Min.');
    assert.equal(remaining('2026-12-18T17:00:00+01:00', at), '2 Tage 6 Std.');
    assert.equal(remaining('2026-12-16T10:00:00+01:00', at), 'jetzt');
    assert.equal(remaining(null, at), null);
    assert.equal(remaining('2026-12-16T11:00:00+01:00', at, false), '30 min');
});

test('Schnellsuche', () => {
    assert.deepEqual(searchTarget(' rt-12 '), { name: 'ld.ordo.returns', query: { term: 'RT-12' } });
    assert.deepEqual(searchTarget('AF-3'), { name: 'ld.ordo.inquiries', query: { term: 'AF-3' } });
    assert.deepEqual(searchTarget('260163-2'), { name: 'ld.ordo.list', query: { term: '260163-2' } });
    assert.equal(searchTarget('  '), null);
});

test('G-5: Meine Aufgaben zeigt die Arbeit fremder Stationen und „Mir zugewiesen“ aus „Jetzt zu tun“', () => {
    const items = [{ key: NOW, data: {
        foreignStations: [{ id: 'proba-1' }, { id: 'vectura-1' }],
        rows: [
            { label: 'Datenprüfung', value: 8, stationId: 'proba-1' },
            { label: 'Zu versenden', value: 0, stationId: 'vectura-1' },
            { label: 'Bestellen', value: 2, stationId: 'ordo-1' },
            { label: 'Mir zugewiesen', value: 1, stationId: null },
        ],
    } }];
    assert.deepEqual(otherWork(items).map((row) => row.label), ['Datenprüfung', 'Bestellen', 'Mir zugewiesen']);
    assert.deepEqual(otherWork([]), []);
    // Ordo-Station mit Karten fällt weg, alles ohne Karte bleibt
    assert.deepEqual(workWithoutCards(otherWork(items), new Set(['ordo-1'])).map((row) => row.label), ['Datenprüfung', 'Mir zugewiesen']);
});

test('W-3: fremde Stationen als normale Zeile (Zählvertrag 1.44) erscheinen in Meine Aufgaben', () => {
    const items = [{ key: NOW, data: { foreignStations: [], rows: [{ label: 'RIP', value: 3, warn: 0, stationId: 'opus-rip' }] } }];
    assert.deepEqual(workWithoutCards(otherWork(items), new Set()).map((row) => row.label), ['RIP']);
    // Ordo-Station mit Zahl, aber ohne geladene Karte (z. B. über acht Stationen): auch als Zeile
    assert.deepEqual(workWithoutCards([{ label: 'Anfragen', value: 2, stationId: 'o2' }], ['o1']).map((row) => row.label), ['Anfragen']);
    assert.deepEqual(workWithoutCards(null, null), []);
});

// E-5 „eine Startseite je Person“ (Admin-Design 4.16/4.17): „Mein Tag“ nach Arbeitsplatz gruppiert, Layout bleibt unverändert
const groupNav = { workspaces: [
    { id: 'w1', name: 'Kundenservice', mode: 'edit', stations: [{ id: 's1' }, { id: 's2' }] },
    { id: 'w2', name: 'Buchhaltung', mode: 'edit', stations: [{ id: 's3' }] },
    { id: 'w3', name: 'Logistik', mode: 'view', stations: [{ id: 's4' }] },
] };

test('Gruppen: eigene Arbeitsplätze zum Bearbeiten, dahinter Allgemein; ohne Arbeitsplätze keine', () => {
    assert.deepEqual(homeGroups(groupNav, 'Allgemein').map((group) => group.id), ['w1', 'w2', GENERAL_GROUP]);
    assert.equal(homeGroups(groupNav, 'Allgemein')[0].title, 'Kundenservice');
    assert.deepEqual(homeGroups(null, 'Allgemein'), []);
    assert.deepEqual(homeGroups({ workspaces: [groupNav.workspaces[2]] }, 'Allgemein'), []);
});

test('Widgets einem Arbeitsplatz zuordnen, Pflicht oben, Rest unter Allgemein', () => {
    const groups = homeGroups(groupNav, 'Allgemein');
    const items = withGroups([
        now,
        { id: 'ordo.station#s3', key: 'ordo.station', kind: 'station', stationId: 's3', workspaceId: 'w2', settings: { stationId: 's3' } },
        { id: 'ordo.station#s2', key: 'ordo.station', kind: 'station', settings: { stationId: 's2' } },
        { id: 'ordo.inquiries_open', key: 'ordo.inquiries_open', kind: 'tile', to: { name: 'x', query: { ws: 'w1' } }, settings: {} },
        { id: 'ordo.station#s4', key: 'ordo.station', kind: 'station', stationId: 's4', workspaceId: 'w3', settings: { stationId: 's4' } },
        clock,
    ], groups, groupNav);
    assert.deepEqual(items.map((item) => item.group), [null, 'w2', 'w1', 'w1', GENERAL_GROUP, GENERAL_GROUP]);
});

test('Gruppen ändern das gespeicherte Layout nicht', () => {
    const items = withGroups([now, clock], homeGroups(groupNav, 'Allgemein'), groupNav);
    assert.deepEqual(layoutOf(items), layoutOf([now, clock]));
    assert.deepEqual(withGroups([now, clock], [], groupNav), [now, clock]);
});
